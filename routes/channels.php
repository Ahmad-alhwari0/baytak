<?php

use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

// The same private inbox pattern used by Makan, authenticated with Sanctum.
Broadcast::channel('inbox.{userId}', function (User $user, string $userId): bool {
    return $user->isActiveAndVerified() && (string) $user->id === $userId;
}, ['guards' => ['sanctum']]);
