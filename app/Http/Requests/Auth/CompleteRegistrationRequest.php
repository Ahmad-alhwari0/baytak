<?php

namespace App\Http\Requests\Auth;

class CompleteRegistrationRequest extends RegisterRequest
{
    public function rules(): array
    {
        return parent::rules() + ['code' => ['bail', 'required', 'string', 'regex:/\A[0-9]{6}\z/']];
    }
}
