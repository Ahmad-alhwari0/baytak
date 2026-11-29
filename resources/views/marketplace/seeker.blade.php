@extends($section === 'notifications' ? 'layouts.workspace' : 'layouts.seeker')
@php($titles = ['favorites' => 'My favorites', 'saved' => 'My saved searches', 'ai' => 'AI search', 'notifications' => 'My notifications', 'reviews' => 'My reviews'])
@section('title', __($titles[$section]))
@section('page', 'seeker')
@section('content')
<div class="container section" data-seeker-panel data-section="{{ $section }}">
    <div class="page-head mb-4 d-flex flex-wrap gap-3 align-items-center justify-content-between">
        <h1 class="mb-0">{{ __($titles[$section]) }}</h1>
        <a class="btn btn-outline-primary" href="{{ route('ui.discover') }}">{{ __('Browse properties') }}</a>
    </div>
    <p data-seeker-access role="status" class="text-muted">{{ __('Loading account...') }}</p>
    <a data-seeker-login href="{{ route('login') }}" class="btn btn-accent" hidden>{{ __('Log in') }}</a>
    <section data-seeker-content hidden>
        <p data-seeker-status role="status" aria-live="polite" class="text-muted"></p>
        @if($section === 'favorites')
            @include('marketplace.cards')
        @elseif($section === 'saved')
            <p class="text-muted">{{ __('Save filters from Discover or an AI search. Manage matching and price alerts here.') }}</p>
            <div data-seeker-list class="d-grid gap-3 mb-3"></div>
            <nav data-seeker-pages class="d-flex gap-2 mb-4" aria-label="{{ __('Account result pages') }}"></nav>
            <section data-match-panel hidden><h2 data-match-heading class="h4"></h2>@include('marketplace.cards')</section>
        @elseif($section === 'ai')
            <form data-ai-search class="panel mb-3">
                <label class="form-label w-100">{{ __('Describe the property you need') }}<textarea name="query" class="form-control" maxlength="1000" required rows="3"></textarea></label>
                <button class="btn btn-accent" type="submit">{{ __('Find matching properties') }}</button>
            </form>
            <p data-ai-status class="text-muted" role="status"></p>
            <section data-match-panel hidden><h2 data-match-heading class="h4"></h2><div data-match-filters class="panel mb-3"></div><form data-save-ai class="panel mb-3" hidden><label class="form-label w-100">{{ __('Search name') }}<input name="name" class="form-control" maxlength="100" required></label><button class="btn btn-outline-primary" type="submit">{{ __('Save this search') }}</button></form>@include('marketplace.cards')</section>
            <section class="mt-5"><div class="d-flex flex-wrap gap-3 align-items-center justify-content-between mb-3"><h2 class="h4 mb-0">{{ __('AI search history') }}</h2><button data-clear-history type="button" class="btn btn-outline-danger">{{ __('Clear search history') }}</button></div><div data-seeker-list class="d-grid gap-3"></div><nav data-seeker-pages class="d-flex gap-2 mt-3" aria-label="{{ __('Account result pages') }}"></nav></section>
        @elseif($section === 'notifications')
            <div class="d-flex flex-wrap gap-3 align-items-center mb-3"><strong data-unread-count></strong><label><input type="checkbox" data-unread-only> {{ __('Unread notifications only') }}</label><button type="button" class="btn btn-outline-primary" data-read-all>{{ __('Mark all as read') }}</button></div>
            <div data-seeker-list class="d-grid gap-3"></div><nav data-seeker-pages class="d-flex gap-2 mt-3" aria-label="{{ __('Account result pages') }}"></nav>
        @elseif($section === 'reviews')
            <p class="text-muted">{{ __('Review completed paid stays from My bookings. Reviews are moderated before publication.') }}</p>
            <div data-seeker-list class="d-grid gap-3"></div><nav data-seeker-pages class="d-flex gap-2 mt-3" aria-label="{{ __('Account result pages') }}"></nav>
            <template id="review-edit-template"><form class="mt-3">@include('marketplace.review-fields')<button class="btn btn-accent" type="submit">{{ __('Save review changes') }}</button></form></template>
        @endif
    </section>
</div>
@endsection
