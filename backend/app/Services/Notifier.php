<?php

namespace App\Services;

use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Support\Collection;

/**
 * Creates in-app notifications. The frontend polls /api/notifications; the
 * command push:send brings them to devices where the app is closed.
 */
class Notifier
{
    public static function send(
        User|int|null $user,
        string $title,
        string $message,
        string $type = 'system',
        ?string $link = null,
    ): ?UserNotification {
        $userId = $user instanceof User ? $user->id : $user;

        if (! $userId) {
            return null;
        }

        return UserNotification::create([
            'user_id' => $userId,
            'title' => $title,
            'message' => $message,
            'type' => $type,
            'link' => $link,
            'is_read' => false,
            'delivery_status' => 'sent',
        ]);
    }

    /** @param  iterable<User>|Collection<int, User>  $users */
    public static function sendMany(iterable $users, string $title, string $message, string $type = 'system', ?string $link = null): void
    {
        foreach ($users as $user) {
            self::send($user, $title, $message, $type, $link);
        }
    }

    public static function admins(string $title, string $message, string $type = 'system', ?string $link = null): void
    {
        self::sendMany(
            User::where('role', User::ROLE_ADMIN)->where('is_active', true)->get(),
            $title,
            $message,
            $type,
            $link
        );
    }
}
