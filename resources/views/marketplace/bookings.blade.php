@extends('layouts.seeker')
@section('title', __('My bookings'))
@section('page', 'bookings')
@section('content')
    <div class="container section" data-bookings data-booking-id="{{ request()->route('booking') ?? '' }}">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4">
            <div><h1>{{ __('My bookings') }}</h1><p class="text-muted mb-0">{{ __('Track requests, complete checkout, and find your receipts.') }}</p></div>
            <a href="{{ route('ui.discover') }}" class="btn btn-outline-primary">{{ __('Discover') }}</a>
        </div>
        <p data-bookings-status class="text-muted" role="status" aria-live="polite">{{ __('Loading booking data...') }}</p>
        <a data-bookings-login href="{{ route('login') }}" class="btn btn-accent" hidden>{{ __('Log in') }}</a>
        <section data-bookings-list hidden>
            <div data-booking-cards class="d-grid gap-3"></div>
            <div class="d-flex gap-3 justify-content-center mt-4" data-booking-pages></div>
        </section>
        <section data-booking-detail hidden>
            <a href="{{ route('ui.bookings') }}" class="d-inline-block mb-3">{{ __('Back to my bookings') }}</a>
            <div class="row g-4 align-items-start">
                <div class="col-lg-8">
                    <article class="panel mb-3"><h2 class="h4" data-booking-title></h2><p data-booking-state class="eyebrow"></p><dl class="booking-totals" data-booking-facts></dl><a data-booked-property class="btn btn-outline-primary">{{ __('View property') }}</a></article>
                    <article class="panel mb-3" data-booked-map-panel hidden><h2 class="h5">{{ __('Booked property location') }}</h2>
                        @include('marketplace.map', ['mapKey' => 'booking', 'mapButton' => __('Show on the map')])
                    </article>
                    <article class="panel"><h2 class="h5">{{ __('Payment history') }}</h2><div data-booking-payments></div></article>
                    <form data-booking-review class="panel mt-3" hidden><h2 class="h5">{{ __('Review your stay') }}</h2>
                        @include('marketplace.review-fields')
                        <button class="btn btn-accent" type="submit">{{ __('Submit review') }}</button>
                        <p data-review-feedback class="small mt-2 mb-0" role="status"></p>
                    </form>
                </div>
                <div class="col-lg-4">
                    <div class="panel mb-3"><h2 class="h5">{{ __('Final total') }}</h2><p class="fs-3 fw-bold" data-booking-total></p><dl class="booking-totals" data-booking-costs></dl><button type="button" data-refresh-booking class="btn btn-outline-primary w-100">{{ __('Refresh booking') }}</button></div>
                    <form data-booking-pay class="panel mb-3" hidden>
                        <h2 class="h5">{{ __('Mock checkout') }}</h2>
                        <p class="small text-muted">{{ __('This is a mock payment. No money is charged and no card details are needed.') }}</p>
                        <label class="form-label w-100">{{ __('Payment method') }}<select name="payment_method" class="form-select" required><option value="card">{{ __('Demo card') }}</option><option value="wallet">{{ __('Demo wallet') }}</option></select></label>
                        <button type="submit" class="btn btn-accent w-100">{{ __('Confirm mock payment') }}</button>
                    </form>
                    <form data-booking-cancel class="panel" hidden>
                        <h2 class="h5">{{ __('Cancel booking') }}</h2>
                        <p class="small text-muted">{{ __('Paid bookings require admin approval before check-in.') }}</p>
                        <label class="form-label w-100">{{ __('Cancellation reason') }}<textarea class="form-control" name="reason" required maxlength="1000" rows="3"></textarea></label>
                        <button type="submit" class="btn btn-outline-danger w-100">{{ __('Request cancellation') }}</button>
                    </form>
                </div>
            </div>
        </section>
    </div>
@endsection
