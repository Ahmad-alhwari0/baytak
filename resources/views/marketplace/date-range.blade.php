<div data-date-range data-min="{{ now('Asia/Amman')->toDateString() }}" data-max="{{ now('Asia/Amman')->addYears(5)->toDateString() }}"
    data-choose="{{ __('Choose dates') }}" data-start="{{ __('Select check-in date') }}" data-end="{{ __('Select check-out date') }}"
    data-nights="{{ __('Nights') }}" data-invalid="{{ __('Select a valid date range for this rental period.') }}"
    data-unavailable="{{ __('Unavailable dates are crossed out.') }}" data-error="{{ __('Could not load unavailable dates. Check availability before booking.') }}">
    <input type="hidden" name="start_date">
    <input type="hidden" name="{{ $bookingCalendar ? 'duration' : 'end_date' }}">
    <button type="button" data-calendar-open class="bt-date-trigger" aria-haspopup="dialog">
        <span><small>{{ __('Check-in date') }}</small><strong data-start-display>{{ __('Choose dates') }}</strong></span>
        <span><small>{{ __('Check-out date') }}</small><strong data-end-display>{{ __('Choose dates') }}</strong></span>
        <i class="bi bi-calendar3" aria-hidden="true"></i>
    </button>
    <dialog data-calendar-dialog class="bt-date-dialog" aria-label="{{ __('Choose dates') }}">
        <div class="d-flex align-items-start justify-content-between gap-3 mb-3">
            <div><h2 class="h5 mb-1" data-calendar-title>{{ __('Select check-in date') }}</h2><p class="small text-muted mb-0" data-calendar-summary aria-live="polite"></p></div>
            <button type="button" data-calendar-close class="btn btn-sm btn-outline-primary" aria-label="{{ __('Close calendar') }}"><i class="bi bi-x-lg" aria-hidden="true"></i></button>
        </div>
        <div class="bt-calendar-navigation">
            <button type="button" data-calendar-prev class="btn btn-sm btn-outline-primary" aria-label="{{ __('Previous month') }}"><i class="bi bi-chevron-left" aria-hidden="true"></i></button>
            <button type="button" data-calendar-next class="btn btn-sm btn-outline-primary" aria-label="{{ __('Next month') }}"><i class="bi bi-chevron-right" aria-hidden="true"></i></button>
        </div>
        <div data-calendar-months class="bt-calendar-months"></div>
        <p data-calendar-status class="small text-muted mt-3 mb-0" role="status" aria-live="polite"></p>
        <div class="d-flex justify-content-between align-items-center mt-3">
            <button type="button" data-calendar-clear class="btn btn-link px-0">{{ __('Clear dates') }}</button>
            <button type="button" data-calendar-close class="btn btn-primary">{{ __('Close') }}</button>
        </div>
    </dialog>
</div>
