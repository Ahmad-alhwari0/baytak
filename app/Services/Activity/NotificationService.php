<?php

namespace App\Services\Activity;

use App\Models\AppNotification;
use Illuminate\Support\Str;

class NotificationService
{
    public function send(int $userId, string $type, string $title, string $body, array $data = [], ?string $dedup = null, bool $email = false): void
    {
        $record = [
            'id' => (string) Str::uuid(),
            'user_id' => $userId,
            'type' => $type,
            'title' => $title,
            'body' => $body,
            'data' => json_encode($data, JSON_THROW_ON_ERROR),
            'deduplication_key' => $dedup,
            'email_status' => $email && config('baytak_ai.email_alerts') ? 'pending' : 'not_required',
            'created_at' => now(),
            'updated_at' => now(),
        ];
        if ($dedup === null) {
            AppNotification::query()->insert($record);
        } else {
            // A repeated event must not create a second notification for the same user.
            AppNotification::query()->upsert([$record], ['user_id', 'deduplication_key'], ['deduplication_key']);
        }
    }
}
