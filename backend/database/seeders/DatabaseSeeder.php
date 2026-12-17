<?php

namespace Database\Seeders;

use App\Models\Announcement;
use App\Models\ChatGroup;
use App\Models\Department;
use App\Models\Member;
use App\Models\Program;
use App\Models\Resource;
use App\Models\Song;
use App\Models\User;
use App\Models\Verse;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;

/** Données de démonstration. Noms, chants et messages sont inventés. À ne jamais lancer en production. */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction()) {
            $this->command?->error('Les données de démonstration ne se chargent pas en production.');

            return;
        }

        $departments = collect(['Chorale' => 'Louange et adoration', 'Jeunesse' => 'Les 13 à 30 ans', 'Accueil' => 'Protocole et accueil', 'Intercession' => 'Prière', 'École du dimanche' => 'Enfants'])
            ->map(fn ($d, $n) => Department::create(['name' => $n, 'description' => $d]));

        $people = [
            ['pasteur', 'Démo', 'Pasteur', 'super_admin', 'male', '1970-03-12', 'Pasteur'], ['secretariat', 'Démo', 'Secrétaire', 'admin', 'female', '1985-07-02', 'Secrétaire'],
            ['leader', 'Démo', 'Leader Chorale', 'leader', 'male', '1990-11-23', 'Enseignant'], ['membre', 'Démo', 'Membre Awa', 'member', 'female', now()->subYears(27)->format('Y-m-d'), 'Couturière'],
            ['membre2', 'Démo', 'Membre Koffi', 'member', 'male', '2003-05-30', 'Étudiant'], ['membre3', 'Démo', 'Membre Grâce', 'member', 'female', '1958-01-19', 'Commerçante'],
        ];
        $users = [];
        foreach ($people as $i => [$mail, $last, $first, $role, $gender, $birth, $job]) {
            $user = new User(['name' => "{$first} {$last}", 'email' => "{$mail}@eglise.local", 'password' => 'password']);
            $user->forceFill(['role' => $role, 'status' => 'active', 'email_verified_at' => now(), 'consent_at' => now()])->save();
            $member = $user->member()->create(['last_name' => $last, 'first_names' => $first, 'gender' => $gender, 'birth_date' => $birth, 'profession' => $job, 'phone' => '+2290100000'.str_pad((string) ($i + 1), 3, '0', STR_PAD_LEFT), 'address' => 'Porto-Novo', 'joined_at' => now()->subMonths($i * 2 + 1)]);
            $member->forceFill(['created_at' => now()->subMonths($i)])->save();
            $users[$mail] = $user;
        }
        $users['leader']->member->departments()->attach($departments['Chorale']);
        $departments['Chorale']->update(['leader_id' => $users['leader']->member->id]);
        $users['membre']->member->departments()->attach([$departments['Chorale']->id, $departments['Accueil']->id]);
        $users['membre2']->member->departments()->attach($departments['Jeunesse']);

        $pending = User::create(['name' => 'Visiteur Démo', 'email' => 'visiteur@eglise.local', 'password' => 'password']);
        $pending->forceFill(['email_verified_at' => now(), 'consent_at' => now()])->save();
        $pending->member()->create(['last_name' => 'Démo', 'first_names' => 'Visiteur', 'gender' => 'male', 'birth_date' => '1999-09-09', 'profession' => 'Mécanicien', 'phone' => '+2290100000099']);
        Member::create(['last_name' => 'Démo', 'first_names' => 'Visiteur', 'gender' => 'male', 'birth_date' => '1999-09-09', 'profession' => 'Mécanicien', 'phone' => '+2290100000099', 'baptized_at' => '2015-04-05']);

        // Textes bibliques : Louis Segond 1910, domaine public.
        foreach ([
            ['Car Dieu a tant aimé le monde qu\'il a donné son Fils unique, afin que quiconque croit en lui ne périsse point, mais qu\'il ait la vie éternelle.', 'Jean 3:16', 'Cet amour est un don : on ne le mérite pas, on le reçoit. Prenez aujourd\'hui un moment pour dire merci.'],
            ['L\'Éternel est mon berger : je ne manquerai de rien.', 'Psaumes 23:1', 'Le berger marche devant. Confiez-lui ce qui vous inquiète cette semaine.'],
            ['Je puis tout par celui qui me fortifie.', 'Philippiens 4:13', 'Paul écrit ces mots en prison. La force dont il parle ne dépend pas des circonstances.'],
            ['Soyez toujours joyeux.', '1 Thessaloniciens 5:16', 'La joie se cultive : commencez la journée par un sujet de reconnaissance.'],
        ] as $i => [$text, $reference, $commentary]) {
            Verse::create(['date' => now()->subDays(2 - $i)->toDateString(), 'text' => $text, 'reference' => $reference, 'version' => 'Louis Segond 1910', 'commentary' => $commentary, 'notified_at' => $i < 3 ? now() : null]);
        }

        $sunday = now()->startOfWeek()->subWeek()->addDays(6)->setTime(9, 0);
        Program::create(['title' => 'Culte du dimanche', 'type' => 'culte', 'starts_at' => $sunday, 'ends_at' => $sunday->copy()->addHours(3), 'location' => 'Temple principal', 'recurrence' => 'weekly', 'description' => 'Louange, prédication et communion fraternelle.']);
        $rehearsal = now()->startOfWeek()->subWeek()->addDays(3)->setTime(18, 30);
        Program::create(['title' => 'Répétition de la chorale', 'type' => 'repetition', 'starts_at' => $rehearsal, 'ends_at' => $rehearsal->copy()->addHours(2), 'location' => 'Salle annexe', 'recurrence' => 'weekly', 'department_id' => $departments['Chorale']->id]);
        Program::create(['title' => 'Veillée de prière', 'type' => 'veillee', 'starts_at' => now()->addDays(8)->setTime(21, 0), 'ends_at' => now()->addDays(9)->setTime(4, 0), 'location' => 'Temple principal', 'reminder_minutes' => 1440]);

        Announcement::create(['title' => 'Bienvenue sur l\'application', 'content' => "Complétez votre fiche dans l'onglet Profil et choisissez ce que les autres membres peuvent voir.", 'level' => 'important', 'is_public' => true, 'published_at' => now()->subHour(), 'notified_at' => now(), 'user_id' => $users['secretariat']->id]);
        Announcement::create(['title' => 'Réunion des responsables samedi', 'content' => 'Présence de tous les responsables de département à 16 h.', 'target' => 'leaders', 'published_at' => now()->subHour(), 'notified_at' => now(), 'user_id' => $users['pasteur']->id]);
        Announcement::create(['title' => 'Tenue de la chorale', 'content' => 'Tenue blanche pour dimanche.', 'target' => 'department', 'department_id' => $departments['Chorale']->id, 'published_at' => now()->subHour(), 'notified_at' => now(), 'user_id' => $users['leader']->id]);

        $audio = $this->tone();
        $file = ['file' => $audio, 'mime' => 'audio/wav', 'size' => Storage::disk('local')->size($audio), 'published_at' => now()->subDay(), 'notified_at' => now()];
        Resource::create(['type' => 'audio', 'title' => 'Message de démonstration', 'author' => 'Pasteur Démo', 'theme' => 'Foi', 'date' => now()->subDays(4), 'description' => 'Un court son de test, à remplacer par vos messages.', 'file_name' => 'demo.wav', 'plays' => 12] + $file);
        Resource::create(['type' => 'written', 'title' => 'Persévérer dans la prière', 'author' => 'Pasteur Démo', 'theme' => 'Prière', 'date' => now()->subDays(10), 'body' => "Ceci est un exemple de message écrit.\n\nIl s'affiche directement dans l'application, avec une taille de texte réglable.", 'published_at' => now()->subDay(), 'notified_at' => now()]);
        Song::create(['title' => 'Chant de démonstration', 'artist' => 'Chorale Démo', 'album' => 'Essais', 'category' => 'louange', 'plays' => 20, 'lyrics' => "[00:00] Première ligne du chant\n[00:03] Deuxième ligne du chant\n[00:06] Troisième ligne du chant\n[00:09] Dernière ligne du chant"] + $file);
        Song::create(['title' => 'Paroles sans audio', 'category' => 'cantique', 'lyrics' => "Premier couplet\nde démonstration\n\nRefrain\nde démonstration\n\nDeuxième couplet\nde démonstration", 'published_at' => now()->subDay(), 'notified_at' => now()]);

        $group = ChatGroup::where('type', 'members')->first();
        foreach ($users as $user) {
            $group->membershipOf($user)->update(['rules_accepted_at' => now()]);
        }
        $group->messages()->create(['user_id' => $users['secretariat']->id, 'body' => 'Bienvenue à tous dans le groupe !', 'pinned_at' => now()]);
        $group->messages()->create(['user_id' => $users['membre2']->id, 'body' => 'Merci ! Qui vient à la veillée ?']);
        ChatGroup::where('type', 'finance')->first()->memberships()->create(['user_id' => $users['membre2']->id, 'status' => 'requested']);
    }

    /** Douze secondes de son doux, générées ici. */
    private function tone(): string
    {
        $rate = 8000;
        $data = '';
        for ($i = 0; $i < $rate * 12; $i++) {
            $note = [262, 330, 392, 330][intdiv($i, $rate * 3)];
            $data .= chr((int) (128 + 40 * sin(2 * M_PI * $note * $i / $rate) * min(1, ($i % ($rate * 3)) / 800, (($rate * 3) - $i % ($rate * 3)) / 800)));
        }
        $path = 'media/demo/tone.wav';
        Storage::disk('local')->put($path, 'RIFF'.pack('V', 36 + strlen($data)).'WAVEfmt '.pack('VvvVVvv', 16, 1, 1, $rate, $rate, 1, 8).'data'.pack('V', strlen($data)).$data);

        return $path;
    }
}
