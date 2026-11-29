@extends($profileRole ? 'layouts.'.$profileRole : 'layouts.workspace')
@section('title', __('My profile'))
@section('page', 'profile')
@section('content')
<div class="container section profile-page" data-profile data-role="{{ $profileRole }}" data-login-label="{{ __('Log in to use your account.') }}" data-verified="{{ __('Identity approved') }}" data-unverified="{{ __('Identity not approved') }}" data-saved="{{ __('Changes saved.') }}" data-confirm-avatar="{{ __('Remove your profile photo?') }}" data-no-password="{{ __('You sign in with Google. Your account has no local password.') }}" data-password-changed="{{ __('Password changed. Please log in again.') }}">
    <div class="page-head mb-4"><p class="eyebrow mb-2">{{ __('Account settings') }}</p><h1>{{ __('My profile') }}</h1></div>
    <p data-profile-status role="status">{{ __('Loading account...') }}</p>
    <section id="account-details" data-profile-content hidden>
        <div class="row g-4">
            <div class="col-lg-4">
                <div class="panel text-center h-100">
                    <div class="profile-picture mx-auto mb-3"><i class="bi bi-person-circle" data-avatar-icon aria-hidden="true"></i><img data-avatar-img alt="" hidden></div>
                    <h2 data-profile-name class="h4"></h2><p data-profile-email class="text-muted text-break"></p>
                    <span class="badge text-bg-light" data-profile-role data-seeker="{{ __('Home seeker') }}" data-owner="{{ __('Property owner') }}" data-admin="{{ __('Administrator') }}"></span>
                    <p class="small text-success mt-3"><i class="bi bi-shield-check"></i> {{ __('Verified email') }}</p>
                    <form data-avatar-form class="mt-4 text-start">
                        <label for="avatar" class="form-label">{{ __('Profile photo') }}</label>
                        <input type="file" class="form-control" id="avatar" name="avatar" accept="image/jpeg,image/png,image/webp" required>
                        <small class="text-muted">JPG, PNG, WEBP · 2 MB</small>
                        <button type="submit" class="btn btn-outline-primary w-100 mt-3">{{ __('Upload photo') }}</button>
                    </form>
                    <button type="button" data-remove-avatar class="btn btn-outline-danger w-100 mt-2" hidden><i class="bi bi-trash" aria-hidden="true"></i> {{ __('Remove profile photo') }}</button>
                    <div data-owner-identity class="border-top mt-4 pt-3" hidden><p data-identity-status></p><a class="btn btn-outline-primary" href="{{ route('ui.owner.verification') }}">{{ __('Owner verification') }}</a></div>
                </div>
            </div>
            <div class="col-lg-8 d-grid gap-4">
                <section class="panel">
                    <h2 class="h5 mb-3">{{ __('Personal information') }}</h2>
                    <form data-profile-form>
                        <div class="mb-3"><label for="profile-name" class="form-label">{{ __('Full name') }}</label><input class="form-control" id="profile-name" name="full_name" maxlength="150" required></div>
                        <div class="mb-3"><label for="profile-email" class="form-label">{{ __('Email address') }}</label><input type="email" class="form-control" id="profile-email" readonly><small class="text-muted">{{ __('Verified email cannot be changed here.') }}</small></div>
                        <div class="mb-3" data-profile-phone><label for="profile-phone" class="form-label">{{ __('Phone number') }}</label><input type="tel" class="form-control" id="profile-phone" name="phone" pattern="(?:\+962|0)7[0-9]{8}" placeholder="+9627XXXXXXXX"><small class="text-muted">{{ __('Phone verification is not implemented yet.') }}</small></div>
                        <div class="form-check mb-3" data-profile-preferences hidden><input class="form-check-input" type="checkbox" id="email-alerts" name="email_alerts"><label class="form-check-label" for="email-alerts">{{ __('Email matching alerts') }}</label></div>
                        <button class="btn btn-accent" type="submit">{{ __('Save changes') }}</button>
                    </form>
                </section>
                <section class="panel">
                    <h2 class="h5 mb-3">{{ __('Account security') }}</h2>
                    <p data-google-password-note class="text-muted" hidden></p>
                    <form data-password-form>
                        <div class="mb-3"><x-password-field id="current-password" name="current_password" :label="__('Current password')" /></div>
                        <div class="mb-3"><x-password-field id="new-password" :new="true" :label="__('New password')" /></div>
                        <button type="submit" class="btn btn-accent">{{ __('Change password') }}</button>
                    </form>
                </section>
            </div>
        </div>
    </section>
</div>
@endsection
