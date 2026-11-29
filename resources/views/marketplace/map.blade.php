<div data-map="{{ $mapKey }}" class="baytak-map" @if(in_array($mapKey, ['owner', 'discover', 'property'])) data-map-auto @endif
    data-selection="{{ __('Search center') }}"
    data-loading="{{ __('Loading the map...') }}"
    data-error="{{ __('Map unavailable. You can still use the page without it.') }}"
    data-empty="{{ __('No coordinates have been recorded for this location.') }}"
    data-outside="{{ __('Choose a point within the supported Jordan coordinates.') }}"
    data-zoom-in="{{ __('Zoom in') }}" data-zoom-out="{{ __('Zoom out') }}">
    <button type="button" class="btn btn-outline-primary btn-sm mb-2" data-map-open @if(in_array($mapKey, ['property', 'booking'])) hidden @endif>{{ $mapButton }}</button>
    <p data-map-status role="status" class="small text-muted mb-1" aria-live="polite"></p>
    <div data-map-canvas class="baytak-map-canvas" hidden></div>
</div>
