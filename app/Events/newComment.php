<?php

namespace App\Events;

use App\Models\Comment;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PresenceChannel;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class newComment implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public $comment;

    /**
     * Create a new event instance.
     */
    public function __construct(Comment $comment)
    {
        $this->comment = $comment;
    }

    /**
     * Get the channels the event should broadcast on.
     *
     * @return array<int, \Illuminate\Broadcasting\Channel>
     */
    public function broadcastOn(): array
    {
        return [
            new PrivateChannel('App.Models.User.' . $this->comment->recipe->user_id),
        ];
    }

    public function broadcastAs(): string
    {
        return 'new.comment';
    }

    public function broadcastWith(): array
    {
        return [
            'id' => $this->comment->id,
            'content' => $this->comment->content,
            'score' => $this->comment->score,
            'user' => [
                'id' => $this->comment->user->id,
                'user_name' => $this->comment->user->user_name,
                'gender' => $this->comment->user->gender
            ],
            'recipe' => [
                'id' => $this->comment->recipe->id,
                'title' => $this->comment->recipe->title,
                'image_path' => $this->comment->recipe->image_path
            ],
            'datetime' => now()->format('d-m-Y H:i:s'),
        ];
    }
}
