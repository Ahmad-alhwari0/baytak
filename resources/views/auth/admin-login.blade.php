@extends('layouts.auth')
@section('title', __('Admin login'))
@section('content')
    <span id="login-notice" hidden data-password-changed="{{ __('Password changed. Please log in again.') }}" data-expired="{{ __('Your session has ended. Please log in again.') }}"></span>
    <h1>{{ __('Admin login') }}</h1>
    <p class="text-muted mb-4">{{ __('Administrators must verify their login by email.') }}</p>
    <form method="post" action="/api/v1/admin/auth/login" data-auth-form data-flow="admin" data-next-label="{{ __('Verify and log in') }}">
        <div class="mb-3">
            <label for="email" class="form-label">{{ __('Email address') }}</label>
            <input type="email" name="email" id="email" class="form-control" autocomplete="username" required>
        </div>
        <div class="mb-3">
            <x-password-field />
        </div>
        @include('auth.otp')
        <button type="submit" data-start-otp class="btn btn-accent btn-lg w-100">{{ __('Send verification code') }}</button>
    </form>
    <p class="text-center mt-4"><a href="{{ route('login') }}">{{ __('Back to login') }}</a></p>
@endsection
