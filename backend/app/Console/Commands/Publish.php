<?php

namespace App\Console\Commands;

use App\Models\AccessToken;
use App\Models\OtpCode;
use App\Services\PublicationService;
use Illuminate\Console\Command;

class Publish extends Command
{
    protected $signature = 'eglise:publier';

    protected $description = 'Envoie les notifications dues : verset, annonces, rappels, anniversaires, nouveautés';

    public function handle(PublicationService $publication): int
    {
        $publication->run();
        AccessToken::where('expires_at', '<', now())->delete();
        OtpCode::where('created_at', '<', now()->subDays(2))->delete();

        return self::SUCCESS;
    }
}
