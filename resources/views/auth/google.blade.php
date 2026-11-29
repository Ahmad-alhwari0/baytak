@extends('layouts.auth')
@section('title', __('Continue with Google'))
@section('content')
    <h1>{{ __('Continue with Google') }}</h1>
    <p class="text-muted" id="google-loading">{{ __('Checking your Google session...') }}</p>
    <section id="google-options" hidden>
        <p class="mb-1 fw-semibold" id="google-name"></p><p class="text-muted mb-4" id="google-email"></p>
        <form hidden method="post" action="/auth/google/register" data-google-register data-auth-form data-flow="google-register" data-next-label="{{ __('Verify and log in') }}">
            <input name="role" type="hidden">
            <p data-choose-google-role>{{ __('Choose how you want to use Baytak.') }}</p>
            <div data-choose-google-role class="d-grid gap-2">
                <button type="button" class="btn btn-outline-primary" data-google-role="seeker">{{ __('Register as seeker') }}</button>
                <button type="button" class="btn btn-accent" data-google-role="owner">{{ __('Register as owner') }}</button>
            </div>
            @include('auth.otp', ['id' => 'google-code'])
            <button type="submit" data-start-otp class="btn btn-accent w-100" hidden>{{ __('Send verification code') }}</button>
        </form>
        <form hidden method="post" action="/auth/google/link" data-google-link data-auth-form data-flow="login">
            <p>{{ __('Confirm your existing account once to link Google securely.') }}</p>
            <div class="mb-3"><x-password-field id="link-password" :label="__('Current Baytak password')" /></div>
            <button type="submit" class="btn btn-accent w-100">{{ __('Link account') }}</button>
        </form>
    </section>
    <p class="text-center mt-4"><a href="{{ route('login') }}">{{ __('Back to login') }}</a></p>
@endsection
