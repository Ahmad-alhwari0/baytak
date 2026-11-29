<form data-owner-discount class="panel mb-4">
    <h2 class="h5">{{ __('Create discount') }}</h2>
    <fieldset disabled><div class="row g-3">
        <label class="col-md-6">{{ __('Discount name') }}<input name="name" class="form-control" required maxlength="100"></label>
        <label class="col-md-6">{{ __('Coupon code (optional)') }}<input name="code" class="form-control" maxlength="40" pattern="[A-Za-z0-9_\-]+"></label>
        <label class="col-md-6">{{ __('Discount scope') }}<select name="scope" class="form-select"><option value="owner_properties">{{ __('All my properties') }}</option><option value="property">{{ __('One property') }}</option></select></label>
        <label class="col-md-6">{{ __('Property number') }}<select name="property_id" class="form-select" disabled><option value="">{{ __('No property selected') }}</option></select></label>
        <label class="col-md-6">{{ __('Discount type') }}<select name="discount_type" class="form-select"><option value="percentage">{{ __('Percentage') }}</option><option value="fixed">{{ __('Fixed amount') }}</option></select></label>
        <label class="col-md-6">{{ __('Discount value') }}<input name="value" type="number" min="0.001" max="100" step="0.001" required class="form-control"></label>
        @foreach(['minimum_amount'=>'Minimum booking amount','maximum_discount'=>'Maximum discount amount'] as $name=>$label)<label class="col-md-6">{{ __($label) }}<input name="{{ $name }}" class="form-control" type="number" min="0.001" max="999999999.999" step="0.001"></label>@endforeach
        @foreach(['usage_limit'=>'Usage limit','per_user_limit'=>'Limit per user'] as $name=>$label)<label class="col-md-6">{{ __($label) }}<input name="{{ $name }}" class="form-control" type="number" min="1" max="1000000"></label>@endforeach
        <label class="col-md-6">{{ __('Rental period') }}<select class="form-select" name="rental_period"><option value="">{{ __('All rental periods') }}</option>@foreach(\App\Models\Property::PERIODS as $period)<option value="{{ $period }}">{{ __($period) }}</option>@endforeach</select></label>
        <label class="col-md-6 align-self-end"><input type="checkbox" name="first_booking_only"> {{ __('First booking only') }}</label>
        <label class="col-md-6">{{ __('Starts at (Jordan time)') }}<input type="datetime-local" name="starts_at" required class="form-control"></label>
        <label class="col-md-6">{{ __('Ends at (Jordan time)') }}<input type="datetime-local" name="ends_at" required class="form-control"></label>
    </div><button class="btn btn-accent mt-3">{{ __('Create discount') }}</button></fieldset>
</form>
