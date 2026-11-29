@extends('layouts.auth')
@section('title', __('Reset password'))
@section('content')
    <h1>{{ __('Reset password') }}</h1>
    <p class="text-muted mb-4">{{ __('Enter your email to request a reset code.') }}</p>
    <form method="post" action="/api/v1/auth/forgot-password" data-auth-form data-flow="reset" data-next-label="{{ __('Save new password') }}">
        <div class="mb-3">
            <label class="form-label" for="email">{{ __('Email address') }}</label>
            <input type="email" name="email" id="email" class="form-control" autocomplete="email" required>
        </div>
        @include('auth.otp', ['reset' => true])
        <button type="submit" data-start-otp class="btn btn-accent btn-lg w-100">{{ __('Send verification code') }}</button>
    </form>
    <p class="text-center mt-4"><a href="{{ route('login') }}">{{ __('Back to login') }}</a></p>
@endsection
