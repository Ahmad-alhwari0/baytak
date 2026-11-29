<label class="form-label w-100">{{ __('Overall rating') }}
    <select name="rating" class="form-select" required><option value="">{{ __('Select rating') }}</option>@for($rating=1; $rating<=5; $rating++)<option value="{{ $rating }}">{{ $rating }} / 5</option>@endfor</select>
</label>
<div class="row g-2 mb-3">
    @foreach(['cleanliness_rating' => 'Cleanliness', 'accuracy_rating' => 'Listing accuracy', 'communication_rating' => 'Communication', 'location_rating' => 'Location rating', 'value_rating' => 'Value for money'] as $field => $label)
        <label class="form-label col-sm-6 mb-0">{{ __($label) }}<select name="{{ $field }}" class="form-select"><option value="">{{ __('Optional') }}</option>@for($rating=1; $rating<=5; $rating++)<option value="{{ $rating }}">{{ $rating }} / 5</option>@endfor</select></label>
    @endforeach
</div>
<label class="form-label w-100">{{ __('Review comment') }}<textarea name="comment" class="form-control" maxlength="2000" rows="3"></textarea></label>
