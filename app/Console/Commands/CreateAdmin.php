<?php

namespace App\Console\Commands;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\User;
use App\Support\PasswordRules;
use Illuminate\Console\Command;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class CreateAdmin extends Command
{
    protected $signature = 'baytak:create-admin';

    protected $description = 'Provision an administrator from a trusted console';

    public function handle(): int
    {
        $name = trim((string) $this->ask('Full name'));
        $email = Str::lower(trim((string) $this->ask('Admin email')));
        $password = $this->secret('Password (at least 12 characters)');
        $confirmation = $this->secret('Confirm password');

        $validator = Validator::make([
            'full_name' => $name, 'email' => $email,
            'password' => $password, 'password_confirmation' => $confirmation,
        ], [
            'full_name' => ['required', 'string', 'max:150'],
            'email' => ['bail', 'required', 'string', 'max:254', 'email:rfc', 'unique:users,email'],
            'password' => [...PasswordRules::newPassword(), 'confirmed'],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }
            return self::FAILURE;
        }

        if (!$this->confirm('Provision this email as a verified admin? Admin login still requires an email OTP.')) {
            return self::FAILURE;
        }

        $user = new User();
        $user->full_name = $name;
        $user->email = $email;
        $user->role = UserRole::ADMIN;
        $user->status = UserStatus::ACTIVE;
        $user->password = Hash::make($password);
        $user->email_verified_at = now();

        try {
            $user->save();
        } catch (UniqueConstraintViolationException) {
            $this->error('An account with that email already exists. No account was modified.');
            return self::FAILURE;
        }

        $this->info('Administrator created successfully.');
        return self::SUCCESS;
    }
}
