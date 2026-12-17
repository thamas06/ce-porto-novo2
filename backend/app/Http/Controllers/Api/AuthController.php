<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Member;
use App\Models\PushToken;
use App\Models\User;
use App\Services\Notifier;
use App\Services\OtpService;
use App\Support\Phone;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function __construct(private OtpService $otp) {}

    /** @return array{0:string,1:string} colonne et valeur normalisée */
    private function identifier(Request $request): array
    {
        $value = trim((string) $request->validate(['identifier' => 'required|string|max:190'])['identifier']);
        if (str_contains($value, '@')) {
            if (! filter_var($value, FILTER_VALIDATE_EMAIL)) {
                throw ValidationException::withMessages(['identifier' => 'Adresse e-mail invalide.']);
            }

            return ['email', Str::lower($value)];
        }

        return ['phone', Phone::normalize($value) ?? throw ValidationException::withMessages(['identifier' => 'Numéro invalide. Exemple : 01 97 00 00 00.'])];
    }

    private function isVerified(User $user): bool
    {
        // Un compte validé par l'église est considéré comme vérifié.
        return $user->isActive() || $user->phone_verified_at || $user->email_verified_at;
    }

    public function register(Request $request)
    {
        [$column, $value] = $this->identifier($request);
        $data = $request->validate([
            'password' => 'required|string|min:6|max:200', 'last_name' => 'required|string|max:80', 'first_names' => 'required|string|max:120',
            'birth_date' => 'required|date|before:today|after:1900-01-01', 'gender' => ['required', Rule::in(array_keys(Member::GENDERS))],
            'profession' => 'required|string|max:120', 'phone' => 'nullable|string|max:30', 'consent' => 'accepted',
        ], ['consent.accepted' => 'Votre accord est nécessaire pour enregistrer vos informations.']);
        $phone = $column === 'phone' ? $value : (Phone::normalize($data['phone'] ?? null) ?? throw ValidationException::withMessages(['phone' => 'Numéro de téléphone invalide.']));

        $existing = User::where($column, $value)->first();
        if ($existing && $this->isVerified($existing)) {
            throw ValidationException::withMessages(['identifier' => 'Un compte existe déjà. Connectez-vous, ou utilisez « Mot de passe oublié ».']);
        }

        DB::transaction(function () use ($existing, $column, $value, $data, $phone) {
            // Inscription jamais confirmée : le vrai propriétaire du numéro peut recommencer.
            $existing?->member?->delete();
            $existing?->delete();
            $user = new User(['name' => trim("{$data['first_names']} {$data['last_name']}"), $column => $value, 'password' => $data['password']]);
            $user->forceFill(['consent_at' => now()])->save();
            $user->member()->create([
                'last_name' => $data['last_name'], 'first_names' => $data['first_names'], 'birth_date' => $data['birth_date'], 'gender' => $data['gender'],
                'profession' => $data['profession'], 'phone' => $phone, 'email' => $column === 'email' ? $value : null,
            ]);
        });
        $this->otp->send($value);

        return response()->json(['verify' => true, 'identifier' => $value], 201);
    }

    public function login(Request $request)
    {
        [$column, $value] = $this->identifier($request);
        $password = (string) $request->validate(['password' => 'required|string|max:200'])['password'];
        if ($column === 'email') {
            $this->ensureSuperAdmin($value);
        }
        $user = User::where($column, $value)->first();

        // Comparer même sans compte : le temps de réponse ne révèle pas quels numéros sont inscrits.
        $valid = Hash::check($password, $user?->password ?? '$2y$12$EqK3mUi4.wU3BKXZriksJOSdRt1EfZ8YGj7Ap8CORvLT.imwBUag2');
        if (! $user || ! $valid || $user->password === null) {
            throw ValidationException::withMessages(['identifier' => 'Identifiant ou mot de passe incorrect.']);
        }
        if (! $this->isVerified($user)) {
            $this->otp->send($value);

            return response()->json(['verify' => true, 'identifier' => $value]);
        }

        return response()->json($this->open($user, $request));
    }

    /** Code pour se connecter sans mot de passe, ou pour en choisir un nouveau. */
    public function sendCode(Request $request)
    {
        [$column, $value] = $this->identifier($request);
        if (User::where($column, $value)->where('status', '!=', 'suspended')->exists()) {
            $this->otp->send($value);
        }

        return response()->json(['message' => 'Si un compte correspond, un code vient d\'être envoyé.']);
    }

    public function verify(Request $request, Notifier $notifier)
    {
        [$column, $value] = $this->identifier($request);
        $data = $request->validate(['code' => 'required|digits:6', 'password' => 'nullable|string|min:6|max:200']);
        $user = User::where($column, $value)->first();
        if (! $user || ! $this->otp->check($value, $data['code'])) {
            throw ValidationException::withMessages(['code' => 'Code incorrect ou expiré.']);
        }

        $first = ! $this->isVerified($user);
        $user->forceFill([$column.'_verified_at' => now()]);
        if (! empty($data['password'])) {
            $user->password = $data['password'];
            $user->tokens()->delete();
        }
        $user->save();
        if ($first) {
            $notifier->send(User::query()->active()->whereIn('role', ['super_admin', 'admin']), 'announcement', 'Nouvelle inscription à valider', $user->name, 'admin:registrations');
        }

        return response()->json($this->open($user, $request));
    }

    private function ensureSuperAdmin(string $email): void
    {
        ['email' => $configured, 'password' => $password] = config('eglise.super_admin');
        if (! $configured || Str::lower(trim($configured)) !== $email || mb_strlen((string) $password) < 10 || User::where('role', 'super_admin')->orWhere('email', $email)->exists()) {
            return;
        }
        (new User(['name' => 'Super administrateur', 'email' => $email, 'password' => $password]))
            ->forceFill(['role' => 'super_admin', 'status' => 'active', 'email_verified_at' => now(), 'consent_at' => now()])->save();
    }

    private function open(User $user, Request $request): array
    {
        if ($user->status === 'suspended') {
            throw ValidationException::withMessages(['identifier' => 'Ce compte est suspendu. Contactez le secrétariat de l\'église.']);
        }
        $plain = Str::random(64);
        $user->tokens()->create([
            'token' => hash('sha256', $plain), 'device' => mb_substr((string) ($request->input('device') ?: $request->userAgent()), 0, 250), 'ip' => $request->ip(),
            'last_used_at' => now(), 'expires_at' => now()->addDays(config('eglise.token_days')),
        ]);
        $user->forceFill(['last_login_at' => now()])->save();

        return ['token' => $plain] + ProfileController::present($user->load('member.departments'));
    }

    public function logout(Request $request)
    {
        if ($push = $request->input('push_token')) {
            PushToken::where('user_id', $request->user()->id)->where('token', $push)->delete();
        }
        $request->attributes->get('access_token')->delete();

        return response()->noContent();
    }

    public function sessions(Request $request)
    {
        $current = $request->attributes->get('access_token')->id;

        return response()->json($request->user()->tokens()->latest('last_used_at')->get()->map(fn ($t) => $t->only('id', 'device', 'ip', 'last_used_at') + ['current' => $t->id === $current]));
    }

    /** Déconnexion à distance. */
    public function revoke(Request $request, int $id)
    {
        $request->user()->tokens()->whereKey($id)->firstOrFail()->delete();

        return response()->noContent();
    }
}
