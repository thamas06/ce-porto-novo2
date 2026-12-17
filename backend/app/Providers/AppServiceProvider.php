<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        if ($this->app->isProduction()) {
            URL::forceScheme('https');
        }

        $who = fn (Request $r) => $r->user()?->id ? 'u:'.$r->user()->id : 'ip:'.$r->ip();
        RateLimiter::for('auth', fn (Request $r) => [
            // Toute l'église peut s'inscrire depuis le même Wi-Fi un dimanche.
            Limit::perMinute(60)->by('auth:'.$r->ip()),
            Limit::perMinute(8)->by('auth:'.Str::lower((string) $r->input('identifier')).'|'.$r->ip()),
        ]);
        RateLimiter::for('api', fn (Request $r) => Limit::perMinute($r->user() ? 300 : 600)->by('api:'.$who($r)));
        RateLimiter::for('sensitive', fn (Request $r) => Limit::perMinute(10)->by('s:'.$who($r)));
        RateLimiter::for('messages', fn (Request $r) => Limit::perMinute(30)->by('m:'.$who($r)));
    }
}
