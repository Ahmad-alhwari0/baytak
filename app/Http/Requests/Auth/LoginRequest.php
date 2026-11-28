<?php

namespace App\Http\Requests\Auth;

use App\Support\PasswordRules;

class LoginRequest extends EmailRequest
{
    public function rules(): array
    {
        return parent::rules() + ['password' => PasswordRules::existingPassword()];
    }
}
