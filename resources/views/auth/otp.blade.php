<div class="modal fade" data-otp-modal tabindex="-1" aria-label="{{ __('Verification code') }}" aria-hidden="true" data-bs-backdrop="static">
    <div class="modal-dialog modal-dialog-centered"><div class="modal-content p-3">
        <div class="modal-header"><h2 class="modal-title fs-5">{{ __('Verify your email') }}</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('Close dialog') }}"></button></div>
        <div class="modal-body">
            <p class="text-center"><i class="bi bi-envelope-check fs-1" aria-hidden="true"></i></p>
            <p>{{ __('Enter the six-digit code from your email.') }}</p>
            <div data-otp-message role="alert" hidden></div>
            <fieldset data-otp-fields disabled>
                <label class="form-label" for="{{ $id ?? 'code' }}">{{ __('Verification code') }}</label>
                <input name="code" id="{{ $id ?? 'code' }}" class="form-control otp-input" type="text" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" minlength="6" maxlength="6" required>
                @if($reset ?? false)<div class="mt-3"><x-password-field :new="true" :label="__('New password')" /></div>@endif
            </fieldset>
        </div>
        <div class="modal-footer flex-column align-items-stretch">
            <button type="submit" class="btn btn-accent w-100" data-verify-otp disabled>{{ __('Confirm verification') }}</button>
            <button type="button" class="btn btn-link w-100" data-resend>{{ __('Resend code') }}</button>
        </div>
    </div></div>
</div>
<button type="button" data-open-otp class="btn btn-accent w-100" hidden>{{ __('Enter verification code') }}</button>
