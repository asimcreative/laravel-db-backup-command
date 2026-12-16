<?php

declare(strict_types=1);

namespace AsimCreative\DbBackup\Notifications;

use AsimCreative\DbBackup\Events\BackupFailed;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Date;

class BackupFailedNotification extends Notification
{
    use Queueable;

    public function __construct(public readonly BackupFailed $event) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $app = (string) config('app.name', 'Laravel');

        return (new MailMessage)
            ->error()
            ->subject("Database backup failed: {$app} ({$this->event->connection})")
            ->line("The backup of the [{$this->event->connection}] database connection to the [{$this->event->disk}] disk failed.")
            ->line('Error: '.$this->event->exception->getMessage())
            ->line('Time: '.Date::now()->toDateTimeString())
            ->line('Run `php artisan db:backup` on the server to see the full output.');
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'connection' => $this->event->connection,
            'disk' => $this->event->disk,
            'error' => $this->event->exception->getMessage(),
        ];
    }
}
