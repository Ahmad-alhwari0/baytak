<fieldset class="mb-3">
    <legend class="form-label fs-6">{{ __('Account type') }}</legend>
    <div class="account-type d-flex gap-2">
        <input type="radio" class="btn-check" id="role-seeker" name="role" value="seeker" @checked(($role ?? 'seeker') === 'seeker') required>
        <label class="btn btn-outline-primary flex-fill" for="role-seeker">{{ __('Home seeker') }}</label>
        <input type="radio" class="btn-check" id="role-owner" name="role" value="owner" @checked(($role ?? 'seeker') === 'owner') required>
        <label class="btn btn-outline-primary flex-fill" for="role-owner">{{ __('Property owner') }}</label>
    </div>
</fieldset>
