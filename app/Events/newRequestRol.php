<?php

namespace App\Events;

use App\Models\RequestUpdateRole;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PresenceChannel;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class newRequestRol implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public $newRequest;

    /**
     * Create a new event instance.
     */
    public function __construct(RequestUpdateRole $newRequest)
    {
        $this->newRequest = $newRequest;
    }

    /**
     * Get the channels the event should broadcast on.
     *
     * @return array<int, \Illuminate\Broadcasting\Channel>
     */
    public function broadcastOn(): array
    {
        return [
            new PrivateChannel('admin-channel'),
        ];
    }

    public function broadcastAs(): string
    {
        return 'new-request-rol';
    }

    public function broadcastWith(): array
    {
        return [
            'id' => $this->newRequest->id,
            'comment' => $this->newRequest->comment,
            'user' => [
                'id' => $this->newRequest->user->id,
                'name' => $this->newRequest->user->name,
                'last_name' => $this->newRequest->user->last_name,
                'user_name' => $this->newRequest->user->user_name,
                'gender' => $this->newRequest->user->gender
            ],
            'datetime' =>now()->format('d-m-Y H:i:s'),
        ];
    }
}
