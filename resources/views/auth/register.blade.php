@extends('layouts.auth')
@section('title', __('Create an account'))
@section('content')
    @php($role = request()->query('role'))
    @if(!in_array($role, ['seeker', 'owner'], true))
        <h1>{{ __('Create an account') }}</h1>
        <p class="text-muted mb-4">{{ __('Choose how you want to use Baytak.') }}</p>
        @include('auth.registration-choices')
    @else
        <h1>{{ __($role === 'owner' ? 'Register as owner' : 'Register as seeker') }}</h1>
        <form method="post" action="/api/v1/auth/register" data-auth-form data-flow="register" data-next-label="{{ __('Verify email') }}">
            <input type="hidden" name="role" value="{{ $role }}">
            <div class="mb-3"><label class="form-label" for="full_name">{{ __('Full name') }}</label><input name="full_name" id="full_name" class="form-control" autocomplete="name" maxlength="150" required></div>
            <div class="mb-3"><label class="form-label" for="email">{{ __('Email address') }}</label><input type="email" name="email" id="email" class="form-control" autocomplete="email" required></div>
            <div class="mb-3"><x-password-field :new="true" /></div>
            @include('auth.otp')
            <button type="submit" data-start-otp class="btn btn-accent btn-lg w-100">{{ __('Send verification code') }}</button>
        </form>
        <a class="btn btn-outline-secondary w-100 mt-3" href="{{ route('google.redirect', ['ui' => 1, 'role' => $role]) }}"><i class="bi bi-google" aria-hidden="true"></i> {{ __('Continue with Google') }}</a>
        <p class="text-center mt-3"><a href="{{ route('ui.register') }}">{{ __('Change account type') }}</a></p>
    @endif
    <p class="text-center mt-4">{{ __('Already have an account?') }} <a href="{{ route('login') }}">{{ __('Log in') }}</a></p>
@endsection
