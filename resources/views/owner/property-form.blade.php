<form class="panel mb-3" data-owner-property-form>
    <h2 class="h5">{{ __('Property information') }}</h2>
    <p data-property-state class="text-muted"></p>
    <fieldset disabled>
        <div class="row g-3">
            <label class="col-md-6">{{ __('Property type') }}<select class="form-select" name="property_type" required>@foreach(\App\Models\Property::TYPES as $type)<option value="{{ $type }}">{{ __($type) }}</option>@endforeach</select></label>

            <label class="col-12">{{ __('Property title') }}<input class="form-control" name="title" maxlength="150"></label>
            <label class="col-12">{{ __('Property description') }}<textarea class="form-control" name="description" maxlength="5000" rows="4"></textarea></label>
            <label class="col-md-6">{{ __('Furnishing') }}<select class="form-select" name="furnishing_status"><option value="">—</option>@foreach(['furnished','unfurnished','semi_furnished'] as $value)<option value="{{ $value }}">{{ __($value) }}</option>@endforeach</select></label>
            @foreach(['area'=>['Area (m²)','0.01','99999999.99','0.01'],'bedrooms'=>['Bedrooms',0,100,1],'bathrooms'=>['Bathrooms',0,100,1],'living_rooms'=>['Living rooms',0,100,1],'floor_number'=>['Floor number',-10,200,1]] as $name=>$field)
                <label class="col-md-4">{{ __($field[0]) }}<input type="number" class="form-control" name="{{ $name }}" min="{{ $field[1] }}" max="{{ $field[2] }}" step="{{ $field[3] }}"></label>
            @endforeach
            <h3 class="h6 mb-0">{{ __('Property location') }}</h3>
            <input type="hidden" name="latitude" data-min="29" data-max="33.5">
            <input type="hidden" name="longitude" data-min="34.5" data-max="39.5">
            <div class="col-12"><p class="small text-muted mb-2">{{ __('Search for an address or click on the map to place your property pin.') }}</p>
                <p class="small text-muted mb-2">{{ __('The selected pin will be visible on the published listing.') }}</p>
                @include('marketplace.place-search', ['placeId' => 'property-place'])
                @include('marketplace.map', ['mapKey' => 'owner', 'mapButton' => __('Choose on the map')])
            </div>
            <div class="col-12 row g-3 mx-0 px-0" data-owner-location-fields>
                <input type="hidden" name="location_id">
                <label class="col-md-6">{{ __('Governorate') }}<select data-governorate class="form-select" required><option value="">{{ __('Select a governorate') }}</option></select></label>
                <label class="col-md-6">{{ __('Area / district') }}<input data-area-name list="owner-area-options" class="form-control" maxlength="150" autocomplete="off"><datalist id="owner-area-options" data-area-options></datalist></label>
                <label class="col-12">{{ __('Exact address') }}<textarea class="form-control" name="address_details" maxlength="500" rows="2" required></textarea></label>
            </div>
            <div class="col-12"><h3 class="h6">{{ __('Amenities') }}</h3><div data-owner-amenities class="d-flex gap-3 flex-wrap"></div></div>
        </div>
        <button class="btn btn-accent mt-3">{{ request()->route('property') ? __('Save property details') : __('Create property') }}</button>
    </fieldset>
</form>
@if(request()->route('property'))
    <section data-property-extra hidden>
        <form data-owner-prices class="panel mb-3"><h2 class="h5">{{ __('Rental prices') }}</h2><p class="small text-muted">{{ __('All property prices are replaced when you save.') }}</p>
            <fieldset>
                @foreach(\App\Models\Property::PERIODS as $period)
                    <div class="row g-2 align-items-end mb-3" data-price-row="{{ $period }}">
                        <label class="col-md-3"><input type="checkbox" data-price-enabled> {{ __($period) }}</label>
                        <label class="col-md-3">{{ __('Price per period') }} (JOD)<input type="number" data-price class="form-control" min="0.001" max="999999999.999" step="0.001"></label>
                        <label class="col-md-3">{{ __('Minimum duration') }}<input type="number" data-min class="form-control" min="1" max="3650" value="1"></label>
                        <label class="col-md-3">{{ __('Maximum duration') }}<input type="number" data-max class="form-control" min="1" max="3650"></label>
                    </div>
                @endforeach
                <button class="btn btn-accent">{{ __('Save prices') }}</button>
            </fieldset>
        </form>
        <section class="panel mb-3"><h2 class="h5">{{ __('Property photos') }}</h2><div data-owner-photos class="row g-3 mb-3"></div>
            <form data-owner-image><fieldset><label class="form-label w-100">{{ __('Upload photo') }}<input class="form-control" type="file" name="image" accept="image/jpeg,image/png" required></label><label class="d-block mb-3"><input type="checkbox" name="is_primary" value="1"> {{ __('Primary photo') }}</label><button class="btn btn-accent">{{ __('Upload photo') }}</button></fieldset></form>
        </section>
        <section class="panel mb-3"><h2 class="h5">{{ __('Ownership verification') }}</h2><div data-property-verification></div><p>{{ __('At least three photos, a primary photo, a rental price and approved identity are required for review.') }} <a href="{{ route('ui.owner.verification') }}">{{ __('Owner verification') }}</a></p>
            <form data-owner-submit><fieldset><label class="form-label w-100">{{ __('Title deed image') }}<input type="file" name="document" accept="image/jpeg,image/png" class="form-control" required></label><input type="hidden" name="document_type" value="title_deed"><button class="btn btn-accent">{{ __('Send property for approval') }}</button></fieldset></form>
            <div class="d-flex flex-wrap gap-2 mt-3"><button data-unpublish type="button" class="btn btn-outline-primary" hidden>{{ __('Unpublish property') }}</button><button data-archive type="button" class="btn btn-outline-danger" hidden>{{ __('Archive property') }}</button></div>
        </section>
        <section class="panel"><h2 class="h5">{{ __('Availability blocks') }}</h2><div data-owner-blocks></div><nav data-block-pages class="d-flex gap-2 my-3" aria-label="{{ __('Owner result pages') }}"></nav>
            <form data-owner-block><fieldset><div class="row g-2"><div class="col-12">@include('marketplace.date-range', ['bookingCalendar' => false])</div><label class="col-12">{{ __('Block reason') }}<select name="reason" class="form-select">@foreach(['maintenance'=>'Maintenance','personal_use'=>'Personal use','unavailable'=>'Unavailable dates','other'=>'Other reason'] as $key=>$label)<option value="{{ $key }}">{{ __($label) }}</option>@endforeach</select></label><label class="col-12">{{ __('Notes') }}<input name="notes" maxlength="500" class="form-control"></label></div><button class="btn btn-accent mt-3">{{ __('Block dates') }}</button></fieldset></form>
        </section>
    </section>
@else
    <p class="text-muted">{{ __('After creating the property, add photos, rental prices and the title deed, then submit it for review.') }}</p>
@endif
