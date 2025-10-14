<?php

namespace App\Notifications;

use App\Models\RequestUpdateRole;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class approvalRequestRolNotification extends Notification implements ShouldBroadcast, ShouldQueue
{
    use Queueable;

    /**
     * Create a new notification instance.
     */
    public function __construct(public RequestUpdateRole $approvalRequest)
    {
        $this->approvalRequest = $approvalRequest;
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
            'status' => $this->approvalRequest->status,
            'type' => 'ADMINRESPONSE',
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

    /**
     * Get the mail representation of the notification.
     */
   /* public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
                    ->line('The introduction to the notification.')
                    ->action('Notification Action', url('/'))
                    ->line('Thank you for using our application!');
    } */

    /**
     * Get the array representation of the notification.
     *
     * @return array<string, mixed>
     */
   /* public function toArray(object $notifiable): array
    {
        return [
            //
        ];
    } */
}
