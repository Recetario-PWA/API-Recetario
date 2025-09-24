<?php

namespace App\Services;

use Pusher\PushNotifications\PushNotifications;

class BeamsService
{
    protected $beamsClient;

    public function __construct()
    {
        $this->beamsClient = new PushNotifications([
            "instanceId" => config('services.beams.instance_id'),
            "secretKey"  => config('services.beams.secret_key'),
        ]);
    }

    /**
     * Genera un token para autenticar al usuario con Beams.
     */
    public function generateToken(string $userId): array
    {
        return $this->beamsClient->generateToken($userId);
    }

    /**
     * Envía notificación a un usuario autenticado
     */
    public function sendToUser(string $userId, string $title, string $body, string $url = '/')
    {
        return $this->beamsClient->publishToUsers(
            [$userId],
            [
                "web" => [
                    "notification" => [
                        "title"      => $title,
                        "body"       => $body,
                        "deep_link"  => $url,
                    ]
                ]
            ]
        );
    }
}
