<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Member;
use App\Models\User;
use App\Support\Phone;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class PeopleTest extends TestCase
{
    private function lastCode(callable $action): string
    {
        $code = '';
        Log::shouldReceive('info')->andReturnUsing(function ($text) use (&$code) {
            preg_match('/: (\d{6})\./', $text, $m);
            $code = $m[1];
        });
        $action();

        return $code;
    }

    private array $form = ['identifier' => '97 00 00 01', 'password' => 'secret1', 'last_name' => 'Dossou', 'first_names' => 'Marie', 'birth_date' => '1995-02-03', 'gender' => 'female', 'profession' => 'Infirmière', 'consent' => true];

    public function test_numeros_du_benin(): void
    {
        foreach (['97000001', '0197000001', '+229 97 00 00 01', '00229 01 97 00 00 01', '22997000001', '+2290197000001'] as $n) {
            $this->assertSame('+2290197000001', Phone::normalize($n), $n);
        }
        $this->assertSame('+33612345678', Phone::normalize('+33 6 12 34 56 78'));
        $this->assertNull(Phone::normalize('1234'));
    }

    public function test_inscription_puis_validation(): void
    {
        $this->api(null, 'POST', 'auth/register', ['consent' => false] + $this->form)->assertUnprocessable()->assertJsonValidationErrors('consent');
        $code = $this->lastCode(fn () => $this->api(null, 'POST', 'auth/register', $this->form)->assertCreated()->assertJsonMissingPath('token'));
        $this->api(null, 'POST', 'auth/verify', ['identifier' => '0197000001', 'code' => '000000'])->assertUnprocessable();
        $token = $this->api(null, 'POST', 'auth/verify', ['identifier' => '0197000001', 'code' => $code])->assertOk()->assertJsonPath('user.role_label', 'Invité')->json('token');
        $this->api(null, 'POST', 'auth/verify', ['identifier' => '0197000001', 'code' => $code])->assertUnprocessable();

        // Invité : accueil oui, annuaire et discussions non.
        $this->api($token, 'GET', 'home')->assertOk();
        foreach (['members', 'groups', 'resources', 'songs', 'playlists', 'admin/users'] as $url) {
            $this->api($token, 'GET', $url)->assertForbidden();
        }

        $admin = $this->as('admin');
        $card = Member::create(['last_name' => 'DOSSOU', 'first_names' => 'marie', 'phone' => '+2290199999999', 'baptized_at' => '2010-01-01']);
        $row = $this->api($admin, 'GET', 'admin/users?status=pending')->assertJsonPath('total', 1)->assertJsonPath('data.0.matches.0.id', $card->id)->json('data.0');
        $this->api($this->as('leader'), 'POST', "admin/users/{$row['id']}/approve")->assertForbidden();
        $this->api($admin, 'POST', "admin/users/{$row['id']}/approve", ['merge_member_id' => $card->id])->assertNoContent();
        $this->api($admin, 'POST', "admin/users/{$row['id']}/approve")->assertUnprocessable();

        $me = $this->api($token, 'GET', 'me')->assertJsonPath('user.status', 'active')->json('member');
        $this->assertSame([$card->id, '2010-01-01', '+2290197000001'], [$me['id'], $me['baptized_at'], $me['phone']]);
        $this->api($token, 'GET', 'members')->assertOk();
    }

    public function test_connexion_et_code_oublie(): void
    {
        $token = $this->as();
        $phone = User::find($this->idOf($token))->phone;
        $this->api(null, 'POST', 'auth/login', ['identifier' => $phone, 'password' => 'mauvais'])->assertUnprocessable();
        $this->api(null, 'POST', 'auth/login', ['identifier' => '0155555555', 'password' => 'mauvais'])->assertUnprocessable();
        $this->api(null, 'POST', 'auth/login', ['identifier' => $phone, 'password' => 'secret1'])->assertOk()->assertJsonStructure(['token']);
        $code = $this->lastCode(fn () => $this->api(null, 'POST', 'auth/code', ['identifier' => $phone])->assertOk());
        $this->api(null, 'POST', 'auth/code', ['identifier' => $phone])->assertUnprocessable(); // pas deux SMS par minute
        $this->api(null, 'POST', 'auth/code', ['identifier' => '0155555555'])->assertOk();
        $this->api(null, 'POST', 'auth/verify', ['identifier' => $phone, 'code' => $code, 'password' => 'nouveau1'])->assertOk();
        $this->api($token, 'GET', 'me')->assertUnauthorized();
        $this->api(null, 'POST', 'auth/login', ['identifier' => $phone, 'password' => 'nouveau1'])->assertOk();
    }

    public function test_confidentialite_de_l_annuaire(): void
    {
        $awa = $this->as('member', 'active', ['first_names' => 'Awa', 'address' => 'Ouando', 'profession' => 'Coiffeuse', 'hidden_fields' => ['phone', 'birth_date', 'address', 'profession']]);
        $id = $this->api($awa, 'GET', 'me')->assertJsonPath('member.address', 'Ouando')->json('member.id');
        $card = Member::create(['last_name' => 'Sans', 'first_names' => 'Compte']);
        $other = $this->as();
        $admin = $this->as('admin');

        $seen = $this->api($other, 'GET', "members/{$id}")->assertOk()->json();
        $this->assertNull($seen['phone']);
        $this->assertNull($seen['address']);
        $this->assertNull($seen['age']);
        $this->assertArrayNotHasKey('status', $seen);
        $this->api($admin, 'GET', "members/{$id}")->assertJsonPath('address', 'Ouando');

        // Un filtre ne doit pas révéler une information masquée.
        foreach (['profession=coiffeuse', 'address=ouando'] as $filter) {
            $this->api($other, 'GET', "members?{$filter}")->assertJsonPath('total', 0);
            $this->api($admin, 'GET', "members?{$filter}")->assertJsonPath('total', 1);
        }
        $names = fn ($t, $q) => array_column($this->api($t, 'GET', "members?{$q}")->json('data'), 'first_names');
        $this->assertNotContains('Awa', $names($other, 'age_min=20&age_max=60'));
        $this->assertContains('Awa', $names($admin, 'age_min=20&age_max=60'));
        $this->assertNotContains('Compte', $names($other, ''), 'Sans compte = pas de consentement à l\'affichage');
        $this->assertContains('Compte', $names($this->as('leader'), ''));
        $this->api($other, 'GET', "members/{$card->id}")->assertNotFound();

        $this->api($other, 'PUT', "members/{$id}", [])->assertForbidden();
        $this->api($other, 'GET', 'members/export/pdf')->assertForbidden();
        $this->assertStringStartsWith('%PDF', $this->api($admin, 'GET', 'members/export/pdf')->assertOk()->getContent());
        $this->assertStringStartsWith('PK', $this->api($admin, 'GET', 'members/export/xlsx')->assertOk()->getContent());
    }

    public function test_photo_protegee(): void
    {
        $t = $this->as();
        $url = $this->upload($t, 'me/photo', ['photo' => UploadedFile::fake()->image('moi.png', 2000, 1500)])->assertOk()->json('member.photo');
        $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->get(strtok($url, '?'))->assertForbidden();
        $this->travel(3)->days();
        $this->get($url)->assertForbidden();
        $this->upload($t, 'me/photo', ['photo' => UploadedFile::fake()->createWithContent('x.jpg', '<?php echo 1;')])->assertUnprocessable();
    }

    public function test_roles(): void
    {
        $super = $this->as('super_admin');
        $admin = $this->as('admin');
        $member = $this->idOf($this->as());
        $this->api($admin, 'PUT', "admin/users/{$member}", ['role' => 'admin'])->assertForbidden();
        $this->api($admin, 'PUT', "admin/users/{$member}", ['role' => 'leader'])->assertNoContent();
        $this->api($admin, 'PUT', 'admin/users/'.$this->idOf($super), ['role' => 'member'])->assertForbidden();
        $this->api($admin, 'GET', 'admin/settings')->assertForbidden();
        $this->api($admin, 'DELETE', "admin/users/{$member}")->assertForbidden();
        $this->api($super, 'PUT', "admin/users/{$member}", ['role' => 'admin'])->assertNoContent();
        $this->api($super, 'DELETE', "admin/users/{$member}")->assertNoContent();
        $this->assertNull(User::find($member));
        $this->api($admin, 'GET', 'admin/audit')->assertOk();
        $this->api($admin, 'GET', 'admin/dashboard')->assertOk()->assertJsonPath('totals.members', 2);
    }

    public function test_super_admin_depuis_env(): void
    {
        config(['eglise.super_admin' => ['email' => 'Pasteur@test.local', 'password' => 'un-long-motdepasse']]);
        $this->api(null, 'POST', 'auth/login', ['identifier' => 'pasteur@test.local', 'password' => 'mauvais'])->assertUnprocessable();
        $this->api(null, 'POST', 'auth/login', ['identifier' => 'pasteur@test.local', 'password' => 'un-long-motdepasse'])->assertOk()->assertJsonPath('user.is_super', true);
    }

    public function test_anniversaires(): void
    {
        $day = now()->subYears(30)->toDateString();
        $this->as('member', 'active', ['first_names' => 'Visible', 'birth_date' => $day]);
        $this->as('member', 'active', ['first_names' => 'Cache', 'birth_date' => $day, 'hidden_fields' => ['birth_date']]);
        $viewer = $this->as();
        $this->assertCount(1, $this->api($viewer, 'GET', 'home')->json('birthdays'));
        $this->assertCount(1, $this->api($viewer, 'GET', 'members/birthdays')->json());
        $this->assertSame([], $this->api(null, 'GET', 'home')->json('birthdays'));
        $this->assertCount(2, $this->api($this->as('admin'), 'GET', 'members/birthdays')->json());
    }

    public function test_departement(): void
    {
        $admin = $this->as('admin');
        $id = $this->api($admin, 'POST', 'departments', ['name' => 'Chorale'])->assertOk()->json('0.id');
        $m = $this->api($admin, 'POST', 'members', ['last_name' => 'A', 'first_names' => 'B', 'birth_date' => '2000-01-01', 'gender' => 'male', 'profession' => 'X', 'phone' => '97000002', 'status' => 'active', 'department_ids' => [$id]])->assertCreated()->json('id');
        $this->api($admin, 'GET', "members?department_id={$id}")->assertJsonPath('data.0.id', $m);
        $this->assertSame(1, Department::withCount('members')->first()->members_count);
    }
}
