<?php

namespace App\Notifications;

use App\Models\Comment;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class CommentNotification extends Notification implements ShouldBroadcast, ShouldQueue
{
    use Queueable;

    /**
     * Create a new notification instance.
     */
    public function __construct(public Comment $comment)
    {
        $this->comment = $comment;
    }

    /**
     * Get the notification's delivery channels.
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toDatabase() {
        return [
            'id' => $this->comment->id,
            'type' => 'COMMENT',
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

    /**
     * Get the mail representation of the notification.
     */
    /*public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
                    ->line('The introduction to the notification.')
                    ->action('Notification Action', url('/'))
                    ->line('Thank you for using our application!');
    }*/

    /**
     * Get the array representation of the notification.
     *
     * @return array<string, mixed>
     */
    /*public function toArray(object $notifiable): array
    {
        return [
            //
        ];
    } */
}
