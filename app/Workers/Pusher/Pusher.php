<?php

namespace App\Workers\Pusher;

use App\PushSubscription;
use Minishlink\WebPush\ContentEncoding;
use Minishlink\WebPush\MessageSentReport;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;

class Pusher
{
    private WebPush $webPush;

    private const TTL = 60 * 60 * 24;

    public function __construct()
    {
        $keys = json_decode(file_get_contents(CACHE_PATH . 'vapid_keys.json'));

        $this->webPush = new WebPush(auth: [
            'VAPID' => [
                'subject' => 'https://movim.eu',
                'publicKey' => $keys->publicKey,
                'privateKey' => $keys->privateKey,
            ],
        ], defaultOptions: [
            'TTL' => self::TTL,
            'urgency' => 'high',
        ]);

        $this->webPush->setReuseVAPIDHeaders(true);
    }

    public function send(
        string $userId,
        array $linkerPushEndpoints,
        string $tag,
        string $title,
        string $body,
        ?string $picture = null,
        ?array $actions = [],
        ?array $data = [],
    ): void {
        foreach (
            PushSubscription::where('user_id', $userId)
                ->where('enabled', true)
                ->whereNotIn('endpoint', $linkerPushEndpoints)
                ->whereNotNull('activity_at')->get() as $pushSubscription
        ) {
            $this->webPush->queueNotification(
                new Subscription(
                    endpoint: $pushSubscription->endpoint,
                    publicKey: $pushSubscription->p256dh,
                    authToken: $pushSubscription->auth,
                    contentEncoding: ContentEncoding::aes128gcm
                ),
                json_encode([
                    'tag' => $tag,
                    'title' => $title,
                    'body' => $body,
                    'picture' => $picture,
                    'actions' => $actions,
                    'data' => $data,
                    'timestamp' => time(),
                ])
            );
        }

        foreach ($this->webPush->flush() as $report) {
            if ($report->isSuccess()) {
                continue;
            }

            if ($report->isSubscriptionExpired()) {
                PushSubscription::where('user_id', $userId)
                    ->where('endpoint', $report->getEndpoint())
                    ->delete();
            }

            $this->logFailure($report);
        }
    }

    private function logFailure(MessageSentReport $report): void
    {
        \logError('Push notification failed', [
            'endpoint' => parse_url($report->getEndpoint(), PHP_URL_HOST),
            'status' => $report->getResponse()?->getStatusCode(),
            'reason' => $report->getReason(),
        ]);
    }
}
