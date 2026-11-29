@extends('layouts.marketplace')
@section('title', __('Discover'))
@section('page', 'discover')
@section('content')
    <div class="container section">
        <a data-ai-nav href="{{ route('ui.ai') }}" class="btn btn-outline-primary float-end" hidden>{{ __('AI search') }}</a>
        <div class="page-head mb-4"><span class="eyebrow">{{ __('Discover') }}</span><h1>{{ __('Find your next rental') }}</h1><p class="text-muted">{{ __('Filter published properties by location, type and rental price.') }}</p></div>
        <div class="row g-4 align-items-start">
            <aside class="col-lg-3">
                <form id="discover-filters" data-filters action="{{ route('ui.discover') }}" method="get" class="panel">
                    <h2 class="h5 mb-3">{{ __('Filters') }}</h2>
                    <fieldset data-filter-fields disabled>
                        <div class="mb-3"><label class="form-label" for="q">{{ __('Property name') }}</label><input class="form-control" id="q" name="q" maxlength="100" type="search"></div>
                        <div class="mb-3"><label class="form-label" for="location_id">{{ __('Location') }}</label><select class="form-select" id="location_id" name="location_id"><option value="">{{ __('All locations') }}</option></select></div>
                        <div class="mb-3"><label class="form-label" for="property_type">{{ __('Property type') }}</label><select class="form-select" id="property_type" name="property_type"><option value="">{{ __('All') }}</option>@foreach(\App\Models\Property::TYPES as $type)<option value="{{ $type }}">{{ __($type) }}</option>@endforeach</select></div>
                        <div class="mb-3"><label class="form-label" for="furnishing_status">{{ __('Furnishing') }}</label><select class="form-select" id="furnishing_status" name="furnishing_status"><option value="">{{ __('All') }}</option>@foreach(['furnished', 'unfurnished', 'semi_furnished'] as $status)<option value="{{ $status }}">{{ __($status) }}</option>@endforeach</select></div>
                        <div class="mb-3"><label class="form-label" for="rental_period">{{ __('Rental period') }}</label><select class="form-select" id="rental_period" name="rental_period"><option value="">{{ __('All') }}</option>@foreach(\App\Models\Property::PERIODS as $period)<option value="{{ $period }}">{{ __($period) }}</option>@endforeach</select></div>
                        <div class="mb-3"><label class="form-label" for="min_price">{{ __('Minimum price (JOD)') }}</label><input type="number" min="0" step="0.001" name="min_price" id="min_price" class="form-control"></div>
                        <div class="mb-3"><label class="form-label" for="max_price">{{ __('Maximum price (JOD)') }}</label><input type="number" min="0" step="0.001" name="max_price" id="max_price" class="form-control"></div>
                        <div class="mb-3"><label class="form-label" for="bedrooms">{{ __('Minimum bedrooms') }}</label><input type="number" min="0" max="100" name="bedrooms" id="bedrooms" class="form-control"></div>
                        <fieldset class="mb-3"><legend class="form-label">{{ __('Amenities') }}</legend><div data-amenities class="d-grid gap-1"></div></fieldset>
                        <input type="hidden" name="latitude" data-min="29" data-max="33.5">
                        <input type="hidden" name="longitude" data-min="34.5" data-max="39.5">
                        <button class="btn btn-accent w-100" type="submit">{{ __('Apply filters') }}</button>
                    </fieldset>
                    <a class="btn btn-link w-100 mt-2" href="{{ route('ui.discover') }}">{{ __('Clear filters') }}</a>
                    <p data-filter-status role="status" class="small text-danger mb-0" hidden></p>
                </form>
                <form data-save-manual class="panel mt-3" hidden>
                    <h2 class="h5">{{ __('Save search filters') }}</h2>
                    <p class="small text-muted">{{ __('Apply filters first. Saved searches do not use property name keywords.') }}</p>
                    <label class="form-label w-100">{{ __('Search name') }}<input name="name" maxlength="100" required class="form-control"></label>
                    <button class="btn btn-outline-primary w-100" type="submit">{{ __('Save this search') }}</button>
                    <p data-save-status class="small mt-2 mb-0" role="status"></p>
                </form>
            </aside>
            <section class="col-lg-9" aria-label="{{ __('Search results') }}">
                <div class="panel mb-3">
                    <h2 class="h6">{{ __('Search on the map') }}</h2>
                    <p class="small text-muted">{{ __('Find a place or click the map, then search the selected area. Property markers link to the listing.') }}</p>
                    @include('marketplace.place-search', ['placeId' => 'discover-place'])
                    @include('marketplace.map', ['mapKey' => 'discover', 'mapButton' => __('Show on the map')])
                    <div class="row g-2 align-items-end mt-2" data-geo-filter hidden>
                        <label class="col-sm-5 form-label mb-0">{{ __('Search radius (km)') }}<input type="number" name="radius_km" form="discover-filters" min="1" max="100" step="0.01" class="form-control" disabled></label>
                        <div class="col-sm-7 d-flex flex-wrap gap-2"><button form="discover-filters" type="submit" class="btn btn-accent">{{ __('Search this area') }}</button><button type="button" data-clear-geo class="btn btn-outline-primary">{{ __('Clear map selection') }}</button></div>
                    </div>
                </div>
                @include('marketplace.cards')
            </section>
        </div>
    </div>
@endsection
