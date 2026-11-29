@extends('layouts.marketplace')
@section('title', __('Property details'))
@section('page', 'property')
@section('content')
    <div class="container section" data-property-detail data-property-id="{{ request()->route('property') }}">
        <a href="{{ route('ui.discover') }}" class="mb-3 d-inline-block">{{ __('Back to properties') }}</a>
        <p data-detail-status role="status" aria-live="polite">{{ __('Loading properties...') }}</p>
        <article data-detail-content hidden>
            <div class="d-flex flex-wrap justify-content-between gap-2 align-items-end mb-3"><div><p class="eyebrow mb-1">✓ {{ __('Verified') }}</p><h1 data-detail-title></h1><p data-detail-location class="text-muted mb-0"></p></div><p data-detail-rating class="text-muted"></p></div>
            <div data-gallery class="row g-3 mb-4"></div>
            <div class="row g-4 align-items-start">
                <section class="col-lg-8">
                    <div class="panel mb-3"><h2 class="h5">{{ __('About this property') }}</h2><div data-detail-facts class="property-facts mb-3"></div><p class="preserve-lines mb-0" data-detail-description></p></div>
                    <div class="panel mb-3"><h2 class="h5">{{ __('Amenities') }}</h2><ul data-detail-amenities class="mb-0"></ul></div>
                    <div class="panel mb-3"><h2 class="h5">{{ __('Stay details') }}</h2><dl class="mb-0" data-stay-details></dl></div>
                    <div class="panel mb-3"><h2 class="h5">{{ __('Property location') }}</h2>
                        <p class="small text-muted">{{ __('The pin is the location selected by the owner.') }}</p>
                        @include('marketplace.map', ['mapKey' => 'property', 'mapButton' => __('Show on the map')])
                    </div>
                    <div class="panel" data-property-reviews>
                        <h2 class="h5">{{ __('Guest reviews') }}</h2>
                        <p data-review-status class="text-muted" role="status"></p>
                        <div data-review-list></div>
                        <button data-more-reviews type="button" class="btn btn-outline-primary mt-3" hidden>{{ __('Load more') }}</button>
                    </div>
                </section>
                <aside class="col-lg-4">
                    <div class="panel booking-panel">
                        <h2 class="h5">{{ __('Rental prices') }}</h2>
                        <div data-detail-prices class="property-prices mb-3"></div>
                        <button type="button" data-favorite-button class="btn btn-outline-primary w-100 mb-3" hidden>{{ __('Save property') }}</button>
                        <button data-contact-owner type="button" class="btn btn-outline-primary w-100 mb-2" hidden>{{ __('Message the owner') }}</button>
                        <p data-contact-status class="small text-danger" role="status" hidden></p>
                        <h2 class="h5">{{ __('Request a booking') }}</h2>
                        <p data-booking-access class="small text-muted" role="status">{{ __('Loading account...') }}</p>
                        <a data-booking-login href="{{ route('login') }}" class="btn btn-outline-primary w-100" hidden>{{ __('Log in') }}</a>
                        <form data-booking-request hidden>
                            <fieldset data-booking-fields class="d-grid gap-3">
                                <label class="form-label mb-0">{{ __('Rental period') }}<select name="rental_period" class="form-select" required></select></label>
                                @include('marketplace.date-range', ['bookingCalendar' => true])
                                <label class="form-label mb-0">{{ __('Coupon code (optional)') }}<input name="coupon_code" class="form-control" maxlength="40" pattern="[A-Za-z0-9_\-]+"></label>
                                <label class="form-label mb-0">{{ __('Notes to owner (optional)') }}<textarea name="seeker_notes" class="form-control" maxlength="1000" rows="2"></textarea></label>
                                <dl class="booking-totals mb-0" data-booking-estimate></dl>
                                <p class="small text-muted mb-0">{{ __('The server calculates the final price and discounts when you request a booking. Payment follows owner approval.') }}</p>
                                <button type="button" data-check-availability class="btn btn-outline-primary">{{ __('Check availability') }}</button>
                                <button type="submit" class="btn btn-accent">{{ __('Request a booking') }}</button>
                            </fieldset>
                            <p data-booking-status class="small mt-3 mb-0" role="status" aria-live="polite"></p>
                        </form>
                    </div>
                </aside>
            </div>
        </article>
    </div>
@endsection
