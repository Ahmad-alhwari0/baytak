<?php

namespace App\Services\Activity;

use App\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class AuditService
{
    // Callers must supply only explicitly selected, non-secret metadata.
    public function record(
        Request $request,
        string $action,
        ?string $type = null,
        ?int $id = null,
        ?array $old = null,
        ?array $new = null
    ): void {
        (new AuditLog())->forceFill([
            'user_id' => $request->user()?->id,
            'action' => $action,
            'auditable_type' => $type,
            'auditable_id' => $id,
            'old_values' => $old,
            'new_values' => $new,
            'ip_address' => $request->ip(),
            'user_agent' => Str::substr((string) $request->userAgent(), 0, 500),
            'created_at' => now(),
        ])->save();
    }
}
