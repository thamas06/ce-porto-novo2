<?php

namespace Tests;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Storage::fake('local');
    }

    /** Crée un compte avec sa fiche et renvoie son jeton. */
    protected function as(string $role = 'member', string $status = 'active', array $member = []): string
    {
        $user = new User(['name' => 'X', 'phone' => '+22901'.random_int(10000000, 99999999), 'password' => 'secret1']);
        $user->forceFill(compact('role', 'status') + ['phone_verified_at' => now(), 'consent_at' => now()])->save();
        $user->member()->create($member + ['last_name' => 'Nom'.$user->id, 'first_names' => ucfirst($role), 'birth_date' => '1990-01-15', 'gender' => 'male', 'profession' => 'Métier', 'phone' => $user->phone]);
        $user->update(['name' => $user->member->fullName()]);
        $plain = Str::random(64);
        $user->tokens()->create(['token' => hash('sha256', $plain), 'expires_at' => now()->addYear(), 'last_used_at' => now()]);

        return $plain;
    }

    protected function idOf(string $token): int
    {
        return $this->api($token, 'GET', 'me')->json('user.id');
    }

    protected function api(?string $token, string $method, string $url, array $data = [])
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeaders(['Authorization' => $token ? "Bearer {$token}" : ''])->json($method, "/api/{$url}", $data);
    }

    protected function upload(string $token, string $url, array $data)
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeaders(['Authorization' => "Bearer {$token}"])->post("/api/{$url}", $data, ['Accept' => 'application/json']);
    }
}
