<!doctype html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->isLocale('ar') ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="referrer" content="no-referrer">
    <title>Baytak — @yield('title')</title>
    <link rel="stylesheet" href="{{ asset('assets/vendor/bootstrap.min.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/auth.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/vendor/icons/bootstrap-icons.min.css') }}">
    <script src="{{ asset('assets/vendor/bootstrap.bundle.min.js') }}" defer></script>
    @vite('resources/js/app.js')
</head>
<body>
<main class="auth-wrap">
    <aside class="auth-side">
        <a class="brand" href="{{ route('home') }}"><span class="brand-mark">B</span> Baytak | بيتك</a>
        <div>
            <h2>{{ __('Your next home is waiting') }}</h2>
            <ul class="list-unstyled d-grid gap-3 mt-4 mb-0">
                <li>{{ __('Verified rental properties across Jordan') }}</li>
                <li>{{ __('Find a home that matches your priorities') }}</li>
                <li>{{ __('Book directly through Baytak') }}</li>
            </ul>
        </div>
        <small class="opacity-75">{{ __('Rental marketplace for Jordan') }}</small>
    </aside>
    <section class="auth-main">
        <header class="auth-top">
            <a class="brand" href="{{ route('home') }}"><span class="brand-mark">B</span> Baytak</a>
            <x-language-switch />
        </header>
        <div class="auth-form" data-auth-page data-phone-unavailable="{{ __('This phone number is unavailable. Please use another number.') }}" data-connection-error="{{ __('Could not reach Baytak. Try again.') }}" data-otp-sent="{{ __('If the account is eligible, a code will be sent. Check your email.') }}" data-google-unavailable="{{ __('Google authentication could not be completed.') }}" data-session-expired="{{ __('Your session has ended. Please log in again.') }}">
            <noscript><p class="alert alert-warning">{{ __('Enable JavaScript to use the forms.') }}</p></noscript>
            <div id="auth-message" class="alert" role="status" aria-live="polite" hidden></div>
            @yield('content')
        </div>
    </section>
</main>
</body>
</html>
