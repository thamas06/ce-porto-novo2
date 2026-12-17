<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class CreateSuperAdmin extends Command
{
    protected $signature = 'eglise:super-admin {email} {--name=Super administrateur}';

    protected $description = 'Crée un super administrateur, ou change son mot de passe';

    public function handle(): int
    {
        $email = Str::lower($this->argument('email'));
        $password = (string) $this->secret('Mot de passe (10 caractères minimum)');
        if (! filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($password) < 10) {
            $this->error('Adresse invalide ou mot de passe trop court.');

            return self::FAILURE;
        }
        $user = User::firstOrNew(['email' => $email], ['name' => $this->option('name')]);
        $user->forceFill(['password' => $password, 'role' => 'super_admin', 'status' => 'active', 'email_verified_at' => now(), 'consent_at' => now()])->save();
        $user->tokens()->delete();
        $this->info("Super administrateur prêt : {$email}");

        return self::SUCCESS;
    }
}
