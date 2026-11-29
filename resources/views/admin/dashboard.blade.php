@extends('layouts.admin')
@php
    $titles = ['overview'=>'Admin dashboard', 'users'=>'Manage users', 'identity-verifications'=>'Identity requests', 'properties'=>'Manage properties', 'bookings'=>'Manage bookings', 'payments'=>'Platform payments', 'payouts'=>'Owner payouts', 'discounts'=>'Manage discounts', 'reviews'=>'Review moderation', 'locations'=>'Manage locations', 'amenities'=>'Manage amenities', 'settings'=>'Booking settings', 'moderation-logs'=>'Moderation logs', 'conversations'=>'Manage conversations', 'audit-logs'=>'Audit history'];
    $filters = match($section) {
        'users'=>['role'=>['seeker','owner','admin'], 'status'=>['active','suspended','banned']],
        'identity-verifications'=>['status'=>['pending','under_review','approved','rejected','expired','revoked']],
        'properties'=>['status'=>\App\Models\Property::STATUSES],
        'bookings'=>['status'=>\App\Models\Booking::STATUSES],
        'payments'=>['status'=>['pending','processing','succeeded','failed','cancelled'], 'transaction_type'=>['payment','refund']],
        'payouts'=>['status'=>['pending','available','processing','paid','failed','on_hold','cancelled']],
        'reviews'=>['status'=>['pending','published','rejected','hidden'], 'reply_status'=>['pending','published','rejected','hidden']],
        'moderation-logs'=>['decision'=>['allow','block','error'], 'review_status'=>['pending','resolved','not_required']],
        default=>[],
    };
@endphp
@section('title', __($titles[$section]))
@section('page', 'admin')
@section('content')
@include('admin.labels')
<div class="container section" data-admin-panel data-section="{{ $section }}" data-property="{{ request()->route('property') }}" data-booking="{{ request()->route('booking') }}" data-types="{{ json_encode(\App\Models\Property::TYPES) }}" data-periods="{{ json_encode(\App\Models\Property::PERIODS) }}">
    <p data-admin-access role="status">{{ __('Loading admin data...') }}</p>
    <a data-admin-login href="{{ route('ui.admin.login') }}" class="btn btn-accent" hidden>{{ __('Admin sign in') }}</a>
    <div data-admin-content class="workspace-content" hidden>
        <section class="owner-main">
            <h1 class="h3 mb-4">{{ __($titles[$section]) }}</h1>
            <p data-admin-status role="status" aria-live="polite" class="text-muted"></p>
            @if($section === 'overview')
                <label class="form-label">{{ __('Analytics period (days)') }} <select data-admin-days class="form-select"><option value="7">7</option><option value="30" selected>30</option><option value="90">90</option></select></label>
                <div data-admin-summary class="row g-3 mb-4"></div>
                <section class="panel mb-3"><h2 class="h5">{{ __('Views by day') }}</h2><div class="owner-chart" data-admin-chart></div></section>
            @elseif(in_array($section, ['payments','payouts']))
                <p class="text-muted">{{ __('Mock payments and payouts') }}</p>
            @endif
            @if(!request()->route('property') && !request()->route('booking') && ($filters || in_array($section, ['users','properties','audit-logs'])))
                <form data-admin-filter class="panel mb-3 row g-2 align-items-end">
                    @if(in_array($section, ['users','properties']))
                        <label class="col-md-4">{{ __('Search records') }}<input name="q" class="form-control" maxlength="100"></label>
                    @elseif($section === 'audit-logs')
                        <label class="col-md-4">{{ __('User number') }}<input name="user_id" class="form-control" type="number" min="1"></label>
                        <label class="col-md-4">{{ __('Audit action') }}<input name="action" class="form-control" maxlength="150"></label>
                    @endif
                    @foreach($filters as $field => $options)
                        <label class="col-md-4">{{ __(str_replace('_', ' ', ucfirst($field))) }}<select name="{{ $field }}" class="form-select"><option value="">{{ __('All records') }}</option>@foreach($options as $option)<option value="{{ $option }}">{{ __($option) }}</option>@endforeach</select></label>
                    @endforeach
                    <div class="col-auto"><button class="btn btn-accent">{{ __('Filter results') }}</button></div>
                </form>
            @endif
            @if($section === 'locations')
                <template id="catalog-map-template">
                    @include('marketplace.map', ['mapKey' => 'catalog', 'mapButton' => __('Choose on the map')])
                </template>
            @endif
            <div data-admin-editor></div>
            <div data-admin-list class="d-grid gap-3"></div>
            <nav data-admin-pages class="d-flex gap-2 mt-3" aria-label="{{ __('Admin result pages') }}"></nav>
        </section>
    </div>
</div>
@endsection
