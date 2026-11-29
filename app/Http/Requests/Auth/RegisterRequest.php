<?php

namespace App\Http\Requests\Auth;

use App\Enums\UserRole;
use App\Support\PasswordRules;
use Illuminate\Validation\Rule;

class RegisterRequest extends EmailRequest
{
    public function rules(): array
    {
        return parent::rules() + [
            'full_name' => ['bail', 'required', 'string', 'max:150'],
            'password' => PasswordRules::newPassword(),
            'phone' => ['bail', 'required', 'string', 'regex:/\A(?:\+962|0)7[0-9]{8}\z/'],
            'role' => ['bail', 'required', 'string', Rule::enum(UserRole::class)->only([
                UserRole::SEEKER, UserRole::OWNER,
            ])],
        ];
    }
}
