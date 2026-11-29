@extends('layouts.marketplace')
@section('title', __('Home'))
@section('page', 'home')
@section('content')
    <section class="hero" aria-labelledby="hero-title">
        <div class="container">
            <div class="row align-items-center g-4 g-lg-5">
                <div class="col-lg-6">
                    <p class="hero-kicker">{{ __('RENTAL HOMES IN JORDAN') }}</p>
                    <h1 id="hero-title">{{ __('Your next home,') }} <em>{{ __('made to fit') }}</em> {{ __('your life.') }}</h1>
                    <p class="lead text-muted">{{ __('Discover verified apartments, farms, chalets, offices and student homes. Choose the rental period and budget that fit you.') }}</p>
                    <form action="{{ route('ui.discover') }}" method="get" class="d-flex flex-wrap gap-2 my-4" role="search">
                        <input type="search" name="q" maxlength="100" class="form-control flex-grow-1 hero-search" placeholder="{{ __('Search by property name') }}" aria-label="{{ __('Search by property name') }}">
                        <button class="btn btn-accent" type="submit">{{ __('Search properties') }}</button>
                    </form>
                    <div class="hero-trust"><span>✓ {{ __('Verified properties') }}</span><span>✓ {{ __('Flexible rental periods') }}</span><span>✓ {{ __('Book directly through Baytak') }}</span></div>
                </div>
                <div class="col-lg-6">
                    <div class="hero-visual"><img class="hero-photo" src="{{ asset('assets/images/hero.jpg') }}" alt="{{ __('Illustrative home photograph') }}" width="1450" height="962" fetchpriority="high"></div>
                </div>
            </div>
        </div>
    </section>
    <section class="section section-alt" id="homes">
        <div class="container">
            <div class="d-flex flex-wrap align-items-end justify-content-between gap-3 mb-4">
                <div><span class="eyebrow">{{ __('Homes on Baytak') }}</span><h2>{{ __('Latest published properties') }}</h2><p class="text-muted mb-0">{{ __('Explore verified listings and their actual rental prices.') }}</p></div>
                <a class="btn btn-outline-primary" href="{{ route('ui.discover') }}">{{ __('Browse all properties') }}</a>
            </div>
            @include('marketplace.cards')
        </div>
    </section>
    <section class="section" id="how">
        <div class="container">
            <span class="eyebrow">{{ __('How it works') }}</span><h2>{{ __('Find your next rental in three steps') }}</h2>
            <div class="row g-3 mt-2">
                <div class="col-md-4"><article class="panel h-100"><span class="step-number">01</span><h3 class="h5 mt-3">{{ __('Discover') }}</h3><p class="text-muted mb-0">{{ __('Filter published properties by location, type and rental price.') }}</p></article></div>
                <div class="col-md-4"><article class="panel h-100"><span class="step-number">02</span><h3 class="h5 mt-3">{{ __('Request a booking') }}</h3><p class="text-muted mb-0">{{ __('Choose your dates and send a booking request to the owner.') }}</p></article></div>
                <div class="col-md-4"><article class="panel h-100"><span class="step-number">03</span><h3 class="h5 mt-3">{{ __('Confirm your stay') }}</h3><p class="text-muted mb-0">{{ __('After approval, complete the payment to confirm your reservation.') }}</p></article></div>
            </div>
        </div>
    </section>
    <section class="section section-alt" id="owners">
        <div class="container d-flex flex-wrap align-items-center justify-content-between gap-3">
            <div><span class="eyebrow">{{ __('For owners') }}</span><h2>{{ __('List your property on Baytak') }}</h2><p class="text-muted mb-0">{{ __('Submit your ownership documents for review and manage your rental requests in one place.') }}</p></div>
            <a class="btn btn-accent" href="{{ route('ui.register', ['role' => 'owner']) }}">{{ __('Create an owner account') }}</a>
        </div>
    </section>
@endsection
