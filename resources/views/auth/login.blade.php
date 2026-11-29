@extends('layouts.auth')
@section('title', __('Log in'))
@section('content')
    <span id="login-notice" hidden
        data-verified="{{ __('Email verified. You can now log in.') }}"
        data-password-changed="{{ __('Password changed. Please log in again.') }}"
        data-reset="{{ __('Password reset successfully.') }}"
        data-expired="{{ __('Your session has ended. Please log in again.') }}"></span>
    <h1>{{ __('Welcome back') }}</h1>
    <p class="text-muted mb-4">{{ __('Log in to pick up where you left off.') }}</p>
    <form method="post" action="/api/v1/auth/login" data-auth-form data-flow="login">
        <div class="mb-3">
            <label for="email" class="form-label">{{ __('Email address') }}</label>
            <input type="email" name="email" id="email" class="form-control" autocomplete="username" required>
        </div>
        <div class="mb-3">
            <x-password-field />
        </div>
        <p class="text-end"><a href="{{ route('ui.forgot') }}">{{ __('Forgot password?') }}</a></p>
        <button class="btn btn-accent btn-lg w-100" type="submit">{{ __('Log in') }}</button>
    </form>
    <a class="btn btn-outline-secondary w-100 mt-3" href="{{ route('google.redirect', ['ui' => 1]) }}"><i class="bi bi-google" aria-hidden="true"></i> {{ __('Continue with Google') }}</a>
    <p class="text-center mt-4">{{ __('New to Baytak?') }}</p>
    @include('auth.registration-choices')
    <p class="text-center small"><a href="{{ route('ui.admin.login') }}">{{ __('Admin login') }}</a></p>
@endsection
