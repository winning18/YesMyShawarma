<?php

namespace App\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * One event to Facebook's Conversions API (the facebook_pixel module), from
 * the queue so a slow Facebook never holds up the customer's page. Built by
 * FacebookPixel::track(), which has already checked the module, the Pixel ID
 * and the customer's cookie consent. A failure is tried again after 1, then
 * 5 minutes, then logged: tracking must never break ordering.
 */
class SendFacebookConversionEvent implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 300];

    /**
     * @param  array<string, mixed>  $event
     */
    public function __construct(
        public readonly string $pixelId,
        public readonly array $event,
    ) {}

    public function handle(): void
    {
        $token = config('services.facebook.capi_token');
        if (! $token) {
            return;
        }

        $payload = ['data' => [$this->event]];
        if ($code = config('services.facebook.test_event_code')) {
            $payload['test_event_code'] = $code;
        }

        $response = Http::timeout(10)->connectTimeout(5)
            ->post('https://graph.facebook.com/'.config('services.facebook.graph_version').'/'.$this->pixelId.'/events?access_token='.urlencode($token), $payload);

        if ($response->failed()) {
            Log::warning('Facebook Conversions API refused an event', [
                'event' => $this->event['event_name'] ?? null,
                'status' => $response->status(),
                'error' => $response->json('error.message'),
            ]);
            $response->throw();
        }
    }
}
