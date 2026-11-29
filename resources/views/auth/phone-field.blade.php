<div class="mb-3">
    <label class="form-label" for="phone">{{ __('Phone number') }}</label>
    <input type="tel" class="form-control" id="phone" name="phone" dir="ltr" autocomplete="tel"
           pattern="(?:\+962|0)7[0-9]{8}" maxlength="13" placeholder="0791234567" required>
    <small class="text-muted">{{ __('Use a Jordanian mobile number.') }}</small>
</div>
