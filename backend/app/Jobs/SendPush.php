<?php

namespace App\Jobs;

use App\Models\PushToken;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Http;

/** Envoi par le service Expo, qui transmet à Firebase (Android) et Apple (iOS). */
class SendPush implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 60;

    public function __construct(public array $tokens, public string $title, public string $body, public array $data = []) {}

    public function handle(): void
    {
        if (! config('eglise.push.enabled')) {
            return;
        }

        $results = Http::timeout(20)->when(config('eglise.push.access_token'), fn ($h, $t) => $h->withToken($t))
            ->post('https://exp.host/--/api/v2/push/send', array_map(fn ($to) => [
                'to' => $to, 'title' => $this->title, 'body' => mb_substr($this->body, 0, 300), 'data' => (object) $this->data,
                'sound' => 'default', 'priority' => 'high', 'channelId' => 'default',
            ], $this->tokens))->throw()->json('data', []);

        // Application désinstallée : ce jeton ne servira plus.
        foreach ($results as $i => $result) {
            if (($result['details']['error'] ?? null) === 'DeviceNotRegistered') {
                PushToken::where('token', $this->tokens[$i])->delete();
            }
        }
    }
}
