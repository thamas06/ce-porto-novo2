<?php

namespace Tests\Feature;

use App\Models\Announcement;
use App\Models\AppNotification;
use App\Models\Department;
use App\Models\Member;
use App\Models\Program;
use App\Models\PushToken;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ContentTest extends TestCase
{
    /** Fichier réel : son type est lu dans son contenu, comme en production. */
    private function realFile(string $name, string $content): UploadedFile
    {
        file_put_contents($path = tempnam(sys_get_temp_dir(), 'up'), $content);

        return new UploadedFile($path, $name, null, null, true);
    }

    private function wav(): UploadedFile
    {
        return $this->realFile('message.wav', 'RIFF'.pack('V', 136).'WAVEfmt '.pack('VvvVVvv', 16, 1, 1, 8000, 8000, 1, 8).'data'.pack('V', 100).str_repeat(chr(128), 100));
    }

    public function test_bibliotheque(): void
    {
        $admin = $this->as('admin');
        $t = $this->as();
        $audio = $this->upload($admin, 'resources', ['type' => 'audio', 'title' => 'La foi', 'author' => 'Pasteur', 'file' => $this->wav()])->assertOk()->json();
        $this->upload($admin, 'resources', ['type' => 'audio', 'title' => 'X', 'file' => $this->realFile('x.mp3', '<!doctype html><html><script>1</script></html>')])->assertUnprocessable();
        $this->upload($admin, 'resources', ['type' => 'book', 'title' => 'X', 'file' => UploadedFile::fake()->createWithContent('x.php', '<?php')])->assertUnprocessable();
        $this->upload($admin, 'resources', ['type' => 'book', 'title' => 'Vide'])->assertUnprocessable();
        $future = $this->upload($admin, 'resources', ['type' => 'written', 'title' => 'Plus tard', 'body' => 'Texte', 'published_at' => now()->addDay()->toIso8601String()])->assertOk()->json('id');

        $this->api($t, 'GET', 'resources')->assertJsonPath('total', 1);
        $this->api($admin, 'GET', 'resources?manage=1')->assertJsonPath('total', 2);
        $this->api($t, 'GET', 'resources?manage=1')->assertJsonPath('total', 1);
        $this->api($t, 'GET', "resources/{$future}")->assertNotFound();
        $this->api($t, 'GET', 'resources?search=foi')->assertJsonPath('total', 1);
        $this->get($audio['file'], ['Range' => 'bytes=0-9'])->assertStatus(206); // écoute en continu
        $this->api($t, 'POST', "plays/resource/{$audio['id']}")->assertNoContent();
        $this->api($t, 'POST', "favorites/resource/{$audio['id']}")->assertOk();
        $this->api($t, 'GET', 'resources?favorites=1')->assertJsonPath('total', 1)->assertJsonPath('data.0.plays', 1);
        $this->upload($t, 'resources', ['type' => 'written', 'title' => 'X', 'body' => 'x'])->assertForbidden();
        $this->api($admin, 'DELETE', "resources/{$audio['id']}")->assertNoContent();
        $this->get($audio['file'])->assertNotFound();
    }

    public function test_musique_et_playlists(): void
    {
        $admin = $this->as('admin');
        $t = $this->as();
        $a = $this->upload($admin, 'songs', ['title' => 'Premier', 'category' => 'louange', 'file' => $this->wav(), 'lyrics' => 'Que ta paix demeure'])->assertOk()->json('id');
        $b = $this->upload($admin, 'songs', ['title' => 'Second', 'category' => 'adoration', 'lyrics' => 'Autre texte'])->assertOk()->json('id');
        $this->api($t, 'GET', 'songs?search=paix demeure')->assertJsonPath('total', 1)->assertJsonPath('data.0.id', $a);
        $list = $this->api($t, 'POST', 'playlists', ['name' => 'Matin', 'song_ids' => [$b, $a]])->assertOk()->assertJsonPath('0.songs.0.id', $b)->json('0.id');
        $this->api($this->as(), 'DELETE', "playlists/{$list}")->assertNotFound();
        $this->api($t, 'PUT', "playlists/{$list}", ['song_ids' => [$a]])->assertJsonCount(1, '0.songs');
    }

    public function test_programmes_recurrents(): void
    {
        $p = new Program(['starts_at' => '2026-01-31 09:00', 'recurrence' => 'monthly']);
        $dates = fn ($p, $a, $b) => array_map(fn ($d) => $d->format('Y-m-d'), $p->occurrences(CarbonImmutable::parse($a), CarbonImmutable::parse($b)));
        $this->assertSame(['2026-02-28', '2026-03-31', '2026-04-30'], $dates($p, '2026-02-01', '2026-04-30 23:59'));
        $w = new Program(['starts_at' => '2026-01-04 09:00', 'recurrence' => 'weekly', 'recurrence_until' => '2026-12-20', 'excluded_dates' => ['2026-12-13']]);
        $this->assertSame(['2026-12-06', '2026-12-20'], $dates($w, '2026-12-01', '2026-12-31 23:59'));

        $admin = $this->as('admin');
        $start = now()->addDay()->setTime(9, 0);
        $id = $this->upload($admin, 'programs', ['title' => 'Culte', 'type' => 'culte', 'starts_at' => $start->toDateTimeString(), 'ends_at' => $start->copy()->addHours(2)->toDateTimeString(), 'recurrence' => 'weekly'])->assertOk()->json('id');
        $url = 'programs?from='.$start->toDateString().'&to='.$start->copy()->addWeeks(3)->toDateString();
        $this->api(null, 'GET', $url)->assertOk()->assertJsonCount(4, 'data');
        $this->api($admin, 'DELETE', "programs/{$id}?date=".$start->copy()->addWeek()->toDateString())->assertNoContent();
        $this->api(null, 'GET', $url)->assertJsonCount(3, 'data');
    }

    public function test_annonces_ciblees(): void
    {
        $admin = $this->as('admin');
        $leader = $this->as('leader');
        $singer = $this->as();
        $other = $this->as();
        $guest = $this->as('member', 'pending');
        $choir = Department::create(['name' => 'Chorale', 'leader_id' => Member::where('user_id', $this->idOf($leader))->value('id')]);
        $youth = Department::create(['name' => 'Jeunesse']);
        Member::where('user_id', $this->idOf($singer))->first()->departments()->attach($choir);

        $base = ['content' => 'Texte', 'level' => 'normal'];
        $this->upload($admin, 'announcements', $base + ['title' => 'Publique', 'target' => 'all', 'is_public' => '1'])->assertOk();
        $this->upload($admin, 'announcements', $base + ['title' => 'Membres', 'target' => 'all'])->assertOk();
        $secret = $this->upload($admin, 'announcements', $base + ['title' => 'Leaders', 'target' => 'leaders'])->assertOk()->json('id');
        $this->upload($leader, 'announcements', $base + ['title' => 'Chorale', 'target' => 'department', 'department_id' => $choir->id])->assertOk();
        $this->upload($leader, 'announcements', $base + ['title' => 'Non', 'target' => 'all'])->assertForbidden();
        $this->upload($leader, 'announcements', $base + ['title' => 'Non', 'target' => 'department', 'department_id' => $youth->id])->assertForbidden();
        $this->upload($leader, "announcements/{$secret}", $base + ['title' => 'Détournée', 'target' => 'department', 'department_id' => $choir->id])->assertForbidden();
        $this->upload($singer, 'announcements', $base + ['title' => 'Non', 'target' => 'all'])->assertForbidden();

        $titles = fn ($t) => collect($this->api($t, 'GET', 'announcements')->json('data'))->pluck('title')->sort()->values()->all();
        $this->assertSame(['Publique'], $titles(null));
        $this->assertSame(['Publique'], $titles($guest));
        $this->assertSame(['Membres', 'Publique'], $titles($other));
        $this->assertSame(['Chorale', 'Membres', 'Publique'], $titles($singer));
        $this->assertSame(['Chorale', 'Leaders', 'Membres', 'Publique'], $titles($leader));
        $this->api($other, 'GET', "announcements/{$secret}")->assertNotFound();
        $this->api($leader, 'GET', "announcements/{$secret}")->assertOk()->assertJsonPath('read', true);
        $this->assertSame(1, $this->api($admin, 'GET', 'announcements?manage=1&search=leaders')->json('data.0.views'));

        // Notifications : uniquement les personnes visées, une seule fois.
        $count = fn ($title) => AppNotification::where('title', $title)->count();
        $this->assertSame([6 - 1, 2, 2], [$count('Publique'), $count('Leaders'), $count('Chorale')]);
        $this->artisan('eglise:publier');
        $this->assertSame(5, $count('Publique'));
    }

    public function test_verset_programme_et_rappels(): void
    {
        $admin = $this->as('admin');
        $t = $this->as();
        $this->travelTo(now()->setTime(5, 0));
        $today = $this->upload($admin, 'verses', ['date' => now()->toDateString(), 'text' => 'Texte', 'reference' => 'Jean 3:16', 'version' => 'LSG', 'audio' => $this->wav()])->assertOk()->json('id');
        $tomorrow = $this->upload($admin, 'verses', ['date' => now()->addDay()->toDateString(), 'text' => 'Demain', 'reference' => 'Psaumes 1:1', 'version' => 'LSG'])->assertOk()->json('id');
        $this->upload($admin, 'verses', ['date' => now()->toDateString(), 'text' => 'Double', 'reference' => 'X', 'version' => 'LSG'])->assertUnprocessable();
        $this->api(null, 'GET', 'verses')->assertJsonPath('total', 1);
        $this->api($t, 'GET', "verses/{$tomorrow}")->assertNotFound();
        $this->api($t, 'POST', "verses/{$today}/react", ['type' => 'amen'])->assertJsonPath('reactions.amen', 1)->assertJsonPath('my_reaction', 'amen');

        $this->artisan('eglise:publier');
        $this->assertSame(0, AppNotification::where('type', 'verse')->count());
        $this->api($t, 'PUT', 'me/preferences', ['notifications' => ['program' => false]])->assertOk();
        Program::create(['title' => 'Prière', 'type' => 'priere', 'starts_at' => now()->setTime(7, 0), 'reminder_minutes' => 60]);
        $this->travelTo(now()->setTime(6, 5));
        $this->artisan('eglise:publier');
        $this->artisan('eglise:publier');
        $this->assertSame(2, AppNotification::where('type', 'verse')->count());
        $this->assertSame(1, AppNotification::where('type', 'program')->count(), 'Le membre a désactivé ce type');
        $this->assertStringContainsString('à 07h00', AppNotification::where('type', 'program')->value('body'));
    }

    public function test_push_et_anniversaires(): void
    {
        $leader = $this->as('leader');
        $this->as('member', 'active', ['first_names' => 'Rose', 'birth_date' => now()->subYears(20)->toDateString()]);
        $this->api($leader, 'POST', 'me/push-token', ['token' => 'pirate'])->assertUnprocessable();
        $this->api($leader, 'POST', 'me/push-token', ['token' => 'ExponentPushToken[abc]'])->assertNoContent();
        Http::fake(['exp.host/*' => Http::response(['data' => [['status' => 'error', 'details' => ['error' => 'DeviceNotRegistered']]]])]);
        $this->travelTo(now()->setTime(7, 1));
        $this->artisan('eglise:publier');
        $this->artisan('eglise:publier');
        Http::assertSentCount(1);
        $this->assertSame(0, PushToken::count());
        $this->assertStringContainsString('Joyeux anniversaire Rose', AppNotification::where('title', 'Joyeux anniversaire !')->sole()->body);
    }

    public function test_envoi_manuel_et_reglages(): void
    {
        $super = $this->as('super_admin');
        $this->as('leader');
        $this->as();
        $this->api($super, 'POST', 'admin/notifications', ['title' => 'Info', 'body' => 'Texte', 'target' => 'leaders'])->assertJsonPath('count', 2);
        $settings = $this->api($super, 'GET', 'admin/settings')->assertOk()->json();
        $this->api($super, 'POST', 'admin/settings', ['church_name' => 'Nouveau nom'] + array_diff_key($settings, ['logo' => 1]))->assertOk();
        $this->api(null, 'GET', 'church')->assertJsonPath('name', 'Nouveau nom');
        $this->assertSame(0, Announcement::count());
        $this->assertSame(3, User::count());
    }
}
