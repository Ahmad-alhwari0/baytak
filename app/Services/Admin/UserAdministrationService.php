<?php

namespace App\Services\Admin;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\User;
use App\Services\Activity\AuditService;
use App\Services\Activity\NotificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class UserAdministrationService
{
    public function __construct(
        private readonly AuditService $audit,
        private readonly NotificationService $notifications,
    ) {}

    public function changeStatus(Request $request, int $id, UserStatus $status): User
    {
        return DB::transaction(function () use ($request, $id, $status) {
            $user = User::lockForUpdate()->findOrFail($id);
            abort_if($user->role === UserRole::ADMIN, 403, 'Admin accounts cannot be modified through this endpoint.');

            $old = $user->status;
            if ($old === $status) {
                return $user;
            }

            $user->status = $status;
            $user->save();

            $user->tokens()->delete();
            $user->authTokens()->whereNull('consumed_at')->update(['consumed_at' => now()]);

            $this->audit->record(
                $request,
                'user.status_changed',
                'user',
                $id,
                ['status' => $old->value],
                ['status' => $status->value],
            );

            $this->notifications->send(
                $id,
                'account_status_changed',
                'Account status',
                'Your account status is now '.$status->value.'.',
                ['status' => $status->value],
            );

            return $user->refresh();
        }, attempts: 3);
    }
}
