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
        $payload = [
            "web" => [
                "notification" => [
                    "title" => $title,
                    "body" => $body,
                    "deep_link" => $url,
                    "icon" => 'https://mirecetariotest.web.app/assets/icons/icon-192x192.png'
                ]
            ]
        ];

        $response = $this->beamsClient->publishToInterests(
            ["user-{$userId}"],
            $payload
        );

        return $response;
    }
}
