<?php

namespace App\Services;

use Illuminate\Support\Facades\Log;
use Pusher\PushNotifications\PushNotifications;

class BeamsService
{
    protected $beamsClient;

    public function __construct()
    {
        $this->beamsClient = new PushNotifications([
            "instanceId" => config('services.beams.instance_id'),
            "secretKey" => config('services.beams.secret_key'),
        ]);
    }

    /**
     * Envía notificación a un usuario específico usando "interest"
     */
    public function sendToUser(string $userId, string $title, string $body, string $url = '/')
    {
        return $this->publishToInterest("user-{$userId}", $title, $body, $url);
    }

    public function sendToAdmin(string $adminId, string $title, string $body, string $url = '/')
    {
        return $this->publishToInterest("admin-{$adminId}", $title, $body, $url);
    }

    protected function publishToInterest(string $interest, string $title, string $body, string $url)
    {
        $payload = [
            "web" => [
                "notification" => [
                    "title" => $title,
                    "body" => $body,
                    "deep_link" => $url,
                    "icon" => rtrim(config('app.url'), '/') . '/assets/icons/icon-192x192.png'
                ]
            ]
        ];

        return $this->beamsClient->publishToInterests([$interest], $payload);
    }
}
