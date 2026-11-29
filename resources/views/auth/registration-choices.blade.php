<div class="d-grid gap-2">
    <a class="btn btn-outline-primary" href="{{ route('ui.register', ['role' => 'seeker']) }}"><i class="bi bi-search" aria-hidden="true"></i> {{ __('Register as seeker') }}</a>
    <a class="btn btn-accent" href="{{ route('ui.register', ['role' => 'owner']) }}"><i class="bi bi-house-door" aria-hidden="true"></i> {{ __('Register as owner') }}</a>
</div>
