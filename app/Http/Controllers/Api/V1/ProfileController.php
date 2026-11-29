<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\AuthTokenPurpose;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\Conversation;
use App\Models\User;
use App\Support\ApiResponse;
use App\Support\PasswordRules;
use App\Support\PhoneNumber;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class ProfileController extends Controller
{
    public function show(Request $request)
    {
        $user = $request->user();
        $id = $user->id;
        $unread = Conversation::forUser($id)->whereHas('messages', function ($messages) use ($id) {
            $messages->delivered()->where('sender_id', '!=', $id)->where(function ($query) use ($id) {
                foreach (['one', 'two'] as $side) {
                    $query->orWhere(function ($participant) use ($id, $side) {
                        $read = 'conversations.participant_'.$side.'_last_read_at';
                        $participant->where('conversations.participant_'.$side.'_id', $id)
                            ->where(fn ($date) => $date->whereNull($read)->orWhereColumn('messages.sent_at', '>', $read));
                    });
                }
            });
        })->count();

        return ApiResponse::success([
            ...UserResource::make($user)->resolve($request),
            'has_avatar' => $this->avatarPath($user) !== null,
            'has_password' => $user->password !== null,
            'email_alerts' => ($user->notification_preferences['email'] ?? true) !== false,
            'identity_verified' => $user->role === UserRole::OWNER && $user->identityVerifications()->currentApproved()->exists(),
            'unread_notifications' => $user->appNotifications()->whereNull('read_at')->count(),
            'unread_conversations' => $unread,
        ])->header('Cache-Control', 'no-store');
    }

    public function update(Request $request)
    {
        $user = $request->user();
        $data = $request->validate([
            'full_name' => ['required', 'string', 'max:150'],
            'phone' => ['sometimes', 'nullable', 'string', 'regex:/\A(?:\+962|0)7[0-9]{8}\z/'],
            'email_alerts' => ['sometimes', 'boolean'],
        ]);
        $user->full_name = $data['full_name'];
        if (($user->role === UserRole::SEEKER && array_key_exists('phone', $data))
            || ($user->role === UserRole::OWNER && isset($data['phone']))) {
            $user->phone = $data['phone'] === null
                ? null
                : PhoneNumber::normalizeAndCheck($data['phone'], $user->id);
        }
        if ($user->role === UserRole::SEEKER && array_key_exists('email_alerts', $data)) {
            $user->notification_preferences = [...($user->notification_preferences ?? []), 'email' => (bool) $data['email_alerts']];
        }
        PhoneNumber::save($user);

        return $this->show($request);
    }

    public function uploadAvatar(Request $request)
    {
        $request->validate(['avatar' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048', 'dimensions:max_width=3000,max_height=3000']]);
        $user = $request->user();
        $disk = Storage::disk('local');
        $path = $request->file('avatar')->store('avatars/'.$user->id, 'local');
        abort_unless(is_string($path), 500);
        try {
            $old = DB::transaction(function () use ($user, $path) {
                $locked = User::query()->lockForUpdate()->findOrFail($user->id);
                abort_unless($locked->isActiveAndVerified(), 403);
                $previous = $this->avatarPath($locked);
                $locked->avatar_path = $path;
                $locked->save();
                return $previous;
            });
        } catch (\Throwable $error) {
            $disk->delete($path);
            throw $error;
        }
        if ($old !== null) $disk->delete($old);
        $user->refresh();
        return $this->show($request);
    }

    public function deleteAvatar(Request $request)
    {
        $user = $request->user();
        $old = DB::transaction(function () use ($user) {
            $locked = User::query()->lockForUpdate()->findOrFail($user->id);
            abort_unless($locked->isActiveAndVerified(), 403);
            $path = $this->avatarPath($locked);
            $locked->avatar_path = null;
            $locked->save();
            return $path;
        });
        if ($old !== null) Storage::disk('local')->delete($old);
        $user->refresh();
        return $this->show($request);
    }

    public function avatar(Request $request)
    {
        $path = $this->avatarPath($request->user());
        abort_unless($path !== null && Storage::disk('local')->exists($path), 404);
        return Storage::disk('local')->response($path, null, ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function changePassword(Request $request)
    {
        $data = $request->validate([
            'current_password' => PasswordRules::existingPassword(),
            'password' => PasswordRules::newPassword(),
        ]);
        DB::transaction(function () use ($request, $data) {
            $user = User::query()->lockForUpdate()->findOrFail($request->user()->id);
            abort_unless($user->isActiveAndVerified(), 403);
            if ($user->password === null || !Hash::check($data['current_password'], $user->password)) {
                throw ValidationException::withMessages(['current_password' => ['Current password is incorrect.']]);
            }
            $user->password = Hash::make($data['password']);
            $user->save();
            $user->tokens()->delete();
            $user->authTokens()->whereIn('purpose', [AuthTokenPurpose::ADMIN_LOGIN->value, AuthTokenPurpose::PASSWORD_RESET->value])
                ->whereNull('consumed_at')->update(['consumed_at' => now()]);
        });
        return ApiResponse::success(message: 'Password changed. Please log in again.');
    }

    private function avatarPath(User $user): ?string
    {
        $path = $user->avatar_path;
        return is_string($path) && str_starts_with($path, 'avatars/'.$user->id.'/') ? $path : null;
    }
}
