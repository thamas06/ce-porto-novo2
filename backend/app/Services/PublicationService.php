<?php

namespace App\Services;

use App\Models\Announcement;
use App\Models\Member;
use App\Models\Program;
use App\Models\Resource;
use App\Models\Song;
use App\Models\User;
use App\Models\Verse;
use App\Support\Settings;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Envoie les notifications au bon moment. Chaque contenu n'est annoncé qu'une fois. */
class PublicationService
{
    public function __construct(private Notifier $notifier) {}

    public function run(): void
    {
        // Un type en erreur ne bloque pas les autres.
        foreach (['announcements', 'resources', 'verse', 'reminders', 'birthdays'] as $task) {
            rescue(fn () => $this->{$task}());
        }
    }

    /** Réserve la ligne : même lancé deux fois en même temps, un seul envoi. */
    private function claim($model): bool
    {
        return (bool) $model->newQuery()->whereKey($model->id)->whereNull('notified_at')->update(['notified_at' => now()]);
    }

    public function announcements(): void
    {
        foreach (Announcement::current()->whereNull('notified_at')->get() as $a) {
            // Un contenu ancien importé n'a pas à réveiller toute l'église.
            if ($this->claim($a) && $a->published_at->gt(now()->subDay())) {
                $title = ['urgent' => 'URGENT : ', 'important' => 'Important : '][$a->level] ?? '';
                $this->notifier->send($this->notifier->audience($a), 'announcement', $title.$a->title, Str::limit($a->content, 160), "announcement:{$a->id}");
            }
        }
    }

    public function resources(): void
    {
        foreach ([Resource::class => 'resource', Song::class => 'song'] as $class => $type) {
            $items = $class::published()->whereNull('notified_at')->get()->filter(fn ($i) => $this->claim($i) && $i->published_at->gt(now()->subDay()));
            if ($items->isEmpty()) {
                continue;
            }
            // Dix chants ajoutés d'un coup font une seule notification.
            $one = $items->count() === 1 ? $items->first() : null;
            $label = $type === 'song' ? 'chant' : 'ressource';
            $this->notifier->send(User::query()->active(), 'resource',
                $one ? ($type === 'song' ? "Nouveau chant : {$one->title}" : "Nouveau dans la bibliothèque : {$one->title}") : ($type === 'song' ? "{$items->count()} nouveaux chants" : "{$items->count()} nouvelles ressources"),
                $one ? ($one->artist ?? $one->author) : $items->pluck('title')->take(3)->join(', '), $one ? "{$type}:{$one->id}" : "{$type}s");
        }
    }

    public function verse(): void
    {
        if (now()->format('H:i') < Settings::get('verse_time')) {
            return;
        }
        $verse = Verse::where('date', now()->toDateString())->whereNull('notified_at')->first();
        if ($verse && $this->claim($verse)) {
            $this->notifier->send(User::query()->whereIn('status', ['active', 'pending']), 'verse', "Verset du jour — {$verse->reference}", Str::limit($verse->text, 200), "verse:{$verse->id}");
        }
    }

    public function reminders(): void
    {
        $now = now()->toImmutable();
        foreach (Program::whereNotNull('reminder_minutes')->where('starts_at', '<=', $now->addDays(15))->get() as $program) {
            foreach ($program->occurrences($now, $now->addMinutes($program->reminder_minutes)) as $start) {
                if (! DB::table('program_reminders')->insertOrIgnore(['program_id' => $program->id, 'occurrence' => $start])) {
                    continue;
                }
                $when = $start->isSameDay($now) ? 'aujourd\'hui à '.$start->format('H\hi') : ($start->isSameDay($now->addDay()) ? 'demain à ' : 'le '.$start->format('d/m').' à ').$start->format('H\hi');
                $this->notifier->send(User::query()->whereIn('status', ['active', 'pending']), 'program', $program->title, ucfirst($when).($program->location ? " — {$program->location}" : ''), "program:{$program->id}");
            }
        }
    }

    public function birthdays(): void
    {
        $today = now();
        if ($today->format('H:i') < Settings::get('birthday_time') || ! Cache::add('birthdays:'.$today->toDateString(), true, now()->addDays(2))) {
            return;
        }

        $members = Member::with('user')->whereIn('status', ['active', 'away'])->whereMonth('birth_date', $today->month)->whereDay('birth_date', $today->day)->get();
        if ($members->isEmpty()) {
            return;
        }
        $this->notifier->send(User::query()->leaders(), 'birthday', $members->count() === 1 ? "Anniversaire de {$members->first()->fullName()}" : "{$members->count()} anniversaires aujourd'hui", $members->map->fullName()->join(', '), 'birthdays');
        foreach ($members as $m) {
            if ($m->birthday_message && $m->user?->isActive()) {
                $this->notifier->send(User::whereKey($m->user_id), 'birthday', 'Joyeux anniversaire !', str_replace('{prenom}', $m->first_names, Settings::get('birthday_message')), null);
            }
        }
    }
}
