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

class approvalRequestRol implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public $approvalRequest;

    /**
     * Create a new event instance.
     */
    public function __construct(RequestUpdateRole $approvalRequest)
    {
        $this->approvalRequest = $approvalRequest;
    }

    /**
     * Get the channels the event should broadcast on.
     *
     * @return array<int, \Illuminate\Broadcasting\Channel>
     */
    public function broadcastOn(): array
    {
        return [
            new PrivateChannel('App.Models.User.' . $this->approvalRequest->user_id),
        ];
    }

    public function broadcastAs(): string
    {
        return 'approve.request';
    }

    public function broadcastWith(): array
    {
        return [
            'status' => $this->approvalRequest->status,
            'user' => [
                'id' => $this->approvalRequest->user->id,
                'name' => $this->approvalRequest->user->name,
                'last_name' => $this->approvalRequest->user->last_name,
                'user_name' => $this->approvalRequest->user->user_name,
            ],
            'new_role' => $this->approvalRequest->user->rol->role,
            'datetime' => now()->format('d-m-Y H:i:s'),
        ];
    }
}
