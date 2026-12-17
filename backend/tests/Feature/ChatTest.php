<?php

namespace Tests\Feature;

use App\Models\AppNotification;
use App\Models\ChatGroup;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class ChatTest extends TestCase
{
    private function gid(string $type): int
    {
        return ChatGroup::where('type', $type)->value('id');
    }

    private function enter(string $token, string $type = 'members'): int
    {
        $this->api($token, 'PUT', 'groups/'.$this->gid($type).'/preferences', ['accept_rules' => true])->assertOk();

        return $this->gid($type);
    }

    public function test_acces_aux_trois_groupes(): void
    {
        $member = $this->as();
        $leader = $this->as('leader');
        $types = fn ($t) => array_column($this->api($t, 'GET', 'groups')->json(), 'membership', 'type');
        $this->assertSame(['members' => 'active', 'finance' => null], $types($member));
        $this->assertSame(['members' => 'active', 'leaders' => 'active', 'finance' => null], $types($leader));
        $this->api($member, 'GET', 'groups/'.$this->gid('leaders').'/messages')->assertForbidden();
        $this->api($member, 'GET', 'groups/'.$this->gid('finance').'/messages')->assertForbidden();
        $this->api($member, 'POST', 'groups/'.$this->gid('leaders').'/join')->assertForbidden();
        $this->api($this->as('member', 'pending'), 'GET', 'groups')->assertForbidden();

        $g = $this->gid('finance');
        $this->api($member, 'POST', "groups/{$g}/join")->assertJsonPath('membership', 'requested');
        $this->api($member, 'GET', "groups/{$g}/messages")->assertForbidden();
        $id = $this->idOf($member);
        $this->api($leader, 'POST', "groups/{$g}/participants/{$id}", ['action' => 'approve'])->assertForbidden();
        $admin = $this->as('admin');
        $this->api($admin, 'POST', "groups/{$g}/participants/{$id}", ['action' => 'approve'])->assertOk();
        $this->api($member, 'GET', "groups/{$g}/messages")->assertOk();

        // Un leader rétrogradé perd aussitôt l'accès.
        $this->api($admin, 'PUT', 'admin/users/'.$this->idOf($leader), ['role' => 'member'])->assertNoContent();
        $this->api($leader, 'GET', 'groups/'.$this->gid('leaders').'/messages')->assertForbidden();
    }

    public function test_messages(): void
    {
        $a = $this->as();
        $b = $this->as();
        $g = $this->gid('members');
        $this->api($b, 'GET', 'groups');
        $this->api($a, 'POST', "groups/{$g}/messages", ['body' => 'Bonjour'])->assertUnprocessable(); // règles non acceptées
        $this->enter($a);
        $this->enter($b);
        $first = $this->api($a, 'POST', "groups/{$g}/messages", ['body' => 'Bonjour', 'client_id' => 'x1'])->assertCreated()->json('id');
        $this->api($a, 'POST', "groups/{$g}/messages", ['body' => 'Bonjour', 'client_id' => 'x1'])->assertOk()->assertJsonPath('id', $first);
        $this->api($b, 'GET', 'groups')->assertJsonPath('0.unread', 1);
        $this->api($b, 'GET', "groups/{$g}/messages")->assertJsonCount(1, 'messages')->assertJsonPath('messages.0.mine', false);
        $this->api($b, 'GET', 'groups')->assertJsonPath('0.unread', 0);
        $this->api($a, 'GET', "groups/{$g}/messages?after={$first}")->assertJsonCount(0, 'messages')->assertJsonPath("read_counts.{$first}", 1);

        $reply = $this->api($b, 'POST', "groups/{$g}/messages", ['body' => 'Salut @A', 'reply_to_id' => $first, 'mentions' => [$this->idOf($a)]])->assertCreated()->assertJsonPath('reply_to.id', $first)->json('id');
        $this->assertSame(1, AppNotification::where('user_id', $this->idOf($a))->where('type', 'message')->count());
        $this->api($a, 'GET', "groups/{$g}/messages?after={$first}")->assertJsonPath('messages.0.mentions_me', true);

        $photo = $this->upload($a, "groups/{$g}/messages", ['kind' => 'image', 'file' => UploadedFile::fake()->image('p.jpg')])->assertCreated()->json();
        $this->get($photo['file'])->assertOk();
        $this->upload($a, "groups/{$g}/messages", ['kind' => 'document', 'file' => UploadedFile::fake()->createWithContent('virus.exe', 'MZ')])->assertUnprocessable();

        // Suppression : l'auteur oui, un autre membre non ; le changement parvient aux autres.
        $this->travel(5)->seconds();
        $since = urlencode(now()->toIso8601String());
        $this->api($b, 'DELETE', "messages/{$photo['id']}")->assertForbidden();
        $this->api($a, 'DELETE', "messages/{$photo['id']}")->assertNoContent();
        $this->get($photo['file'])->assertNotFound();
        $this->api($b, 'GET', "groups/{$g}/messages?after={$photo['id']}&since={$since}")->assertJsonPath('changed.0.removed', true)->assertJsonPath('changed.0.body', null);
        $this->assertGreaterThan($first, $reply);
    }

    public function test_moderation(): void
    {
        $admin = $this->as('admin');
        $mod = $this->as();
        $bad = $this->as();
        $g = $this->enter($bad);
        $this->enter($mod);
        $badId = $this->idOf($bad);
        $act = fn ($t, $data, $id = null) => $this->api($t, 'POST', "groups/{$g}/participants/".($id ?? $badId), $data);
        $act($mod, ['action' => 'warn'])->assertForbidden();
        $act($mod, ['action' => 'set_moderator'], $this->idOf($mod))->assertForbidden();
        $act($admin, ['action' => 'set_moderator'], $this->idOf($mod))->assertOk();

        $m = $this->api($bad, 'POST', "groups/{$g}/messages", ['body' => 'Envoyez-moi de l\'argent'])->json('id');
        $reporter = $this->as();
        $this->api($reporter, 'POST', "messages/{$m}/report", ['reason' => 'Arnaque'])->assertOk();
        $this->api($reporter, 'GET', 'reports')->assertForbidden();
        $this->api($mod, 'GET', 'reports')->assertJsonPath('0.reason', 'Arnaque')->assertJsonPath('0.message.text', 'Envoyez-moi de l\'argent');
        $this->api($mod, 'DELETE', "messages/{$m}")->assertNoContent();
        $this->api($mod, 'GET', 'reports')->assertJsonPath('0.status', 'resolved');

        $act($mod, ['action' => 'suspend', 'days' => 2])->assertOk();
        $this->api($bad, 'POST', "groups/{$g}/messages", ['body' => 'x'])->assertForbidden();
        $this->travel(3)->days();
        $this->api($bad, 'POST', "groups/{$g}/messages", ['body' => 'x'])->assertCreated();
        $act($mod, ['action' => 'ban'])->assertOk();
        $this->api($bad, 'GET', "groups/{$g}/messages")->assertForbidden();
        $act($mod, ['action' => 'ban'], $this->idOf($admin))->assertForbidden();

        $this->api($mod, 'PUT', "groups/{$g}", ['announcement_only' => true])->assertOk();
        $this->enter($reporter);
        $this->api($reporter, 'POST', "groups/{$g}/messages", ['body' => 'x'])->assertForbidden();
        $this->api($mod, 'POST', "groups/{$g}/messages", ['body' => 'Officiel'])->assertCreated();
        $this->api($reporter, 'PUT', "groups/{$g}", ['announcement_only' => false])->assertForbidden();
    }
}
