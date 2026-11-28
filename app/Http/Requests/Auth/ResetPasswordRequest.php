<?php

namespace App\Http\Requests\Auth;

use App\Support\PasswordRules;

class ResetPasswordRequest extends EmailRequest
{
    public function rules(): array
    {
        return parent::rules() + [
            'code' => ['bail', 'required', 'string', 'regex:/\A[0-9]{6}\z/'],
            'password' => PasswordRules::newPassword(),
        ];
    }
}
