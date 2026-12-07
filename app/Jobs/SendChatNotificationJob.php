<?php

namespace App\Jobs;

use App\Models\Notification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Log;

class SendChatNotificationJob implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public int $notificationId,
    ) {}

    public function handle(): void
    {
        $notification = Notification::find($this->notificationId);

        if (! $notification) {
            return;
        }

        $user = $notification->user;
        if (! $user || ! $user->email) {
            return;
        }

        try {
            Mail::to($user->email)->send(new \App\Mail\AdminNotificationMail($notification));
        } catch (\Exception $e) {
            Log::error("Failed to send chat email notification to {$user->email}: " . $e->getMessage());
        }
    }
}
