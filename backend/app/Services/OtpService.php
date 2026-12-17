<?php

namespace App\Services;

use App\Models\OtpCode;
use App\Support\Settings;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

/** Codes à 6 chiffres envoyés par SMS ou e-mail. */
class OtpService
{
    public function send(string $destination): void
    {
        $recent = OtpCode::where('destination', $destination)->where('created_at', '>', now()->subMinute())->exists();
        $today = OtpCode::where('destination', $destination)->where('created_at', '>', now()->subDay())->count();
        if ($recent || $today >= 8) {
            // Chaque SMS est payant : on limite les demandes répétées.
            throw ValidationException::withMessages(['identifier' => $recent ? 'Un code vient d\'être envoyé. Patientez une minute avant d\'en demander un autre.' : 'Trop de codes demandés aujourd\'hui. Réessayez demain ou contactez le secrétariat.']);
        }

        $code = (string) random_int(100000, 999999);
        OtpCode::create(['destination' => $destination, 'code' => Hash::make($code), 'expires_at' => now()->addMinutes(10)]);
        $text = "Votre code {$this->church()} : {$code}. Valable 10 minutes. Ne le donnez à personne.";

        try {
            str_contains($destination, '@')
                ? Mail::raw($text, fn ($m) => $m->to($destination)->subject("Votre code {$this->church()}"))
                : $this->sms($destination, $text);
        } catch (\Throwable $e) {
            report($e);
            throw ValidationException::withMessages(['identifier' => 'Le code n\'a pas pu être envoyé. Réessayez plus tard ou contactez le secrétariat.']);
        }
    }

    public function check(string $destination, string $code): bool
    {
        $otp = OtpCode::where('destination', $destination)->where('expires_at', '>', now())->latest('id')->first();
        if (! $otp || $otp->attempts >= 5) {
            return false;
        }
        $otp->increment('attempts');
        if (! Hash::check($code, $otp->code)) {
            return false;
        }
        // Expiré plutôt que supprimé : la ligne compte encore dans la limite quotidienne.
        OtpCode::where('destination', $destination)->update(['expires_at' => now()->subSecond()]);

        return true;
    }

    private function sms(string $to, string $text): void
    {
        $sms = config('eglise.sms');
        if ($sms['driver'] === 'twilio') {
            Http::withBasicAuth($sms['sid'], $sms['token'])->asForm()->timeout(15)
                ->post("https://api.twilio.com/2010-04-01/Accounts/{$sms['sid']}/Messages.json", ['To' => $to, 'From' => $sms['from'], 'Body' => $text])->throw();
        } else {
            Log::info("SMS pour {$to} : {$text}");
        }
    }

    private function church(): string
    {
        return Settings::get('church_name');
    }
}
