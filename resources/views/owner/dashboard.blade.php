@extends('layouts.owner')
@php($titles = ['overview' => 'Owner dashboard', 'properties' => 'My properties', 'property' => request()->route('property') ? 'Edit property' : 'Add property', 'verification' => 'Owner verification', 'bookings' => 'Booking requests', 'payouts' => 'Owner payouts', 'discounts' => 'My discounts', 'reviews' => 'Guest reviews'])
@section('title', __($titles[$section]))
@section('page', 'owner')
@section('content')
@include('owner.labels')
<div class="container section" data-owner-panel data-section="{{ $section }}" data-property="{{ request()->route('property') }}" data-booking="{{ request()->route('booking') }}">
    <p data-owner-access role="status">{{ __('Loading owner data...') }}</p>
    <a data-owner-login href="{{ route('login') }}" class="btn btn-accent" hidden>{{ __('Log in') }}</a>
    <div data-owner-content class="workspace-content" hidden>
        <section class="owner-main">
            <div class="page-head d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
                <h1 class="h3 mb-0">{{ __($titles[$section]) }}</h1>
                <a href="{{ route('ui.owner.new') }}" class="btn btn-accent">{{ __('Add property') }}</a>
            </div>
            <p data-owner-status role="status" aria-live="polite" class="text-muted"></p>
            @if($section === 'overview')
                <label class="form-label">{{ __('Analytics period (days)') }} <select data-owner-days class="form-select"><option value="7">7</option><option value="30" selected>30</option><option value="90">90</option></select></label>
                <div data-owner-summary class="row g-3 mb-4"></div>
                <section class="panel mb-4"><h2 class="h5">{{ __('Views by day') }}</h2><div data-owner-chart class="owner-chart"></div></section>
                <section class="panel"><h2 class="h5">{{ __('Recent bookings') }}</h2><div data-owner-recent></div></section>
            @elseif($section === 'verification')
                <form data-owner-phone class="panel mb-3">
                    <h2 class="h5">{{ __('Owner phone number') }}</h2>
                    <label class="form-label w-100">{{ __('Owner phone number') }}<input class="form-control" name="phone" type="tel" dir="ltr" placeholder="+9627XXXXXXXX" pattern="\+9627[0-9]{8}" required></label>
                    <p class="small text-muted">{{ __('Phone verification is not implemented yet.') }}</p>
                    <button class="btn btn-accent">{{ __('Save phone number') }}</button>
                </form>
                <section class="panel"><h2 class="h5">{{ __('Identity documents') }}</h2><p>{{ __('Identity review is manual.') }}</p><div data-owner-identity></div>
                    <form data-owner-identity-form>
                        <p class="small text-muted">{{ __('Renewal is subject to identity status and expiry.') }}</p>
                        @foreach(['id_front'=>'Front of ID','id_back'=>'Back of ID'] as $name=>$label)
                            <label class="form-label w-100">{{ __($label) }}<input type="file" class="form-control" name="{{ $name }}" accept="image/jpeg,image/png" required></label>
                        @endforeach
                        <button class="btn btn-accent">{{ __('Submit identity documents') }}</button>
                    </form>
                </section>
            @elseif($section === 'property')
                @include('owner.property-form')
            @elseif($section === 'discounts')
                @include('owner.discount-form')
                <div data-owner-list class="d-grid gap-3"></div>
                <nav data-owner-pages class="d-flex gap-2 mt-3" aria-label="{{ __('Owner result pages') }}"></nav>
            @else
                @if($section === 'properties' || $section === 'bookings' || $section === 'payouts')
                    <label class="form-label">{{ __('Filter results') }}
                        <select class="form-select" data-owner-filter><option value="">{{ __('All statuses') }}</option>
                            @foreach(match($section) {'properties'=>\App\Models\Property::STATUSES,'bookings'=>\App\Models\Booking::STATUSES,default=>['pending','available','processing','paid','failed','on_hold','cancelled']} as $status)
                                <option value="{{ $status }}">{{ __($status) }}</option>
                            @endforeach
                        </select>
                    </label>
                @endif
                @if($section === 'payouts')<p class="text-muted">{{ __('Mock payments and payouts') }}</p>@endif
                <div data-owner-list class="d-grid gap-3"></div>
                <nav data-owner-pages class="d-flex gap-2 mt-3" aria-label="{{ __('Owner result pages') }}"></nav>
            @endif
        </section>
    </div>
</div>
@endsection
