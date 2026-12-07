<?php

namespace App\Models;

use App\Jobs\SendChatNotificationJob;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;

class Notification extends Model
{
    protected $fillable = [
        'user_id',
        'type',
        'title',
        'message',
        'read',
        'link',
    ];

    protected $casts = [
        'read' => 'boolean',
    ];

    protected $appends = [
        'time',
    ];


    public function getTimeAttribute()
    {
        return $this->created_at ? $this->created_at->diffForHumans() : null;
    }


    public function user()
    {
        return $this->belongsTo(User::class);
    }


    public static function sendToUser($userId, string $type, string $title, string $message, ?string $link = null)
    {
        $notification = self::create([
            'user_id' => $userId,
            'type' => $type,
            'title' => $title,
            'message' => $message,
            'read' => false,
            'link' => $link,
        ]);

        // Send the email in the background so the chat response is not blocked
        // by the SMTP round-trip (previously ~5s per message).
        SendChatNotificationJob::dispatch($notification->id);

        return $notification;
    }


    public static function sendToAdmins(string $type, string $title, string $message, ?string $link = null)
    {
        $admins = User::where('role', 'admin')->get();

        foreach ($admins as $admin) {
            self::sendToUser($admin->id, $type, $title, $message, $link);
        }
    }
}
