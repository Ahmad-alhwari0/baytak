@props(['id' => 'password', 'name' => 'password', 'label' => __('Password'), 'new' => false])
<label class="form-label" for="{{ $id }}">{{ $label }}</label>
<div class="password-wrap">
    <input type="password" name="{{ $name }}" id="{{ $id }}" class="form-control" autocomplete="{{ $new ? 'new-password' : 'current-password' }}" @if($new) minlength="12" maxlength="72" @endif required>
    <button type="button" class="password-eye" data-password-toggle="{{ $id }}" aria-label="{{ __('Show password') }}" data-show="{{ __('Show password') }}" data-hide="{{ __('Hide password') }}" aria-pressed="false"><i class="bi bi-eye" aria-hidden="true"></i></button>
</div>
@if($new)<small class="text-muted">{{ __('Use at least 12 characters.') }}</small>@endif
