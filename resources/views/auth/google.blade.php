@extends('layouts.auth')
@section('title', __('Continue with Google'))
@section('content')
    <h1>{{ __('Continue with Google') }}</h1>
    <p class="text-muted" id="google-loading">{{ __('Checking your Google session...') }}</p>
    <section id="google-options" hidden>
        <p class="mb-1 fw-semibold" id="google-name"></p><p class="text-muted mb-4" id="google-email"></p>
        <form hidden method="post" action="/auth/google/register" data-google-register data-auth-form data-flow="google-register" data-next-label="{{ __('Verify and log in') }}">
            <h2 class="h5">{{ __('Choose your account type') }}</h2>
            @include('auth.registration-choices', ['role' => ''])
            @include('auth.phone-field')
            @include('auth.otp', ['id' => 'google-code'])
            <button type="submit" data-start-otp data-direct-label="{{ __('Create account and continue') }}" class="btn btn-accent w-100">{{ __('Send verification code') }}</button>
        </form>
        <form hidden method="post" action="/auth/google/link" data-google-link data-auth-form data-flow="login">
            <p>{{ __('Confirm your existing account once to link Google securely.') }}</p>
            <div class="mb-3"><x-password-field id="link-password" :label="__('Current Baytak password')" /></div>
            <button type="submit" class="btn btn-accent w-100">{{ __('Link account') }}</button>
        </form>
    </section>
    <p class="text-center mt-4"><a href="{{ route('login') }}">{{ __('Back to login') }}</a></p>
@endsection
