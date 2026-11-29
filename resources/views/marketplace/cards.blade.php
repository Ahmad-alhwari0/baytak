{{-- Cards are populated from the public properties API, not sample listings. --}}
<p data-list-status role="status" aria-live="polite" class="text-muted">{{ __('Loading properties...') }}</p>
<div data-property-list class="row g-4"></div>
<nav data-pagination class="d-flex flex-wrap align-items-center justify-content-center gap-3 mt-4"
    aria-label="{{ __('Property result pages') }}" hidden></nav>
<template id="property-card-template">
    <div class="col-sm-6 col-xl-4">
        <article class="prop-card">
            <a class="prop-media" data-property-link>
                <img data-photo alt="" loading="lazy" hidden>
                <span data-no-photo class="photo-placeholder">{{ __('No property photo') }}</span>
                <span class="badge-verified">✓ {{ __('Verified') }}</span>
            </a>
            <div class="prop-body">
                <div class="d-flex flex-wrap justify-content-between gap-2 small text-muted"><span
                        data-location></span><span data-rating></span></div>
                <h3 class="h5 mb-1"><a class="prop-title" data-property-link data-title></a></h3>
                <p class="small text-muted mb-2" data-description></p>
                <div class="property-facts" data-facts></div>
                <div class="property-prices mt-auto" data-prices></div>
                <button type="button" data-favorite-button class="btn btn-outline-primary mt-2" hidden>{{ __('Save property') }}</button>
                <a class="btn btn-outline-primary mt-2" data-property-link>{{ __('View details') }}</a>
            </div>
        </article>
    </div>
</template>
