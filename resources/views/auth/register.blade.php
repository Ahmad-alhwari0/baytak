@extends('layouts.auth')
@section('title', __('Register'))
@section('content')
    @php($role = request()->query('role') === 'owner' ? 'owner' : 'seeker')
    <h1>{{ __('Create an account') }}</h1>
    <a data-google-register-link class="btn btn-outline-secondary w-100 mt-3" href="{{ route('google.redirect', ['ui' => 1]) }}"><i class="bi bi-google" aria-hidden="true"></i> {{ __('Continue with Google') }}</a>
    <div class="d-flex align-items-center gap-3 my-3 text-muted small">
        <span class="flex-grow-1 border-top"></span>{{ __('Or register with email') }}<span class="flex-grow-1 border-top"></span>
    </div>
    <form method="post" action="/api/v1/auth/register" data-auth-form data-flow="register" data-next-label="{{ __('Verify email') }}">
        @include('auth.registration-choices')
        <div class="mb-3"><label class="form-label" for="full_name">{{ __('Full name') }}</label><input name="full_name" id="full_name" class="form-control" autocomplete="name" maxlength="150" required></div>
        <div class="mb-3"><label class="form-label" for="email">{{ __('Email address') }}</label><input type="email" name="email" id="email" class="form-control" autocomplete="email" required></div>
        @include('auth.phone-field')
        <div class="mb-3"><x-password-field :new="true" /></div>
        @include('auth.otp')
        <button type="submit" data-start-otp class="btn btn-accent btn-lg w-100">{{ __('Send verification code') }}</button>
    </form>
    <p class="text-center mt-4">{{ __('Already have an account?') }} <a href="{{ route('login') }}">{{ __('Login') }}</a></p>
@endsection
