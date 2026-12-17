<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ApplicationStatusUpdated extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 30;

    // Plain values, so the email reports this change even if the status changes
    // again before the queue worker runs.
    public function __construct(public string $jobTitle, public string $status)
    {
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject("Your application for {$this->jobTitle}")
            ->greeting("Hello {$notifiable->name},")
            ->line("The status of your application for {$this->jobTitle} is now: {$this->status}.");
    }
}
