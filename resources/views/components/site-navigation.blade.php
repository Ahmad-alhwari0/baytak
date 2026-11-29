<header class="site-header">
    <nav class="container-fluid px-3 px-lg-4 d-flex flex-wrap align-items-center justify-content-between gap-3 py-3" aria-label="{{ __('Main navigation') }}">
        <div class="d-flex align-items-center gap-2">
            <button type="button" class="nav-icon d-lg-none" data-sidebar-mobile data-bs-toggle="offcanvas" data-bs-target="#appSidebar" aria-label="{{ __('Menu') }}" aria-controls="appSidebar" hidden><i class="bi bi-list" aria-hidden="true"></i></button>
            <button type="button" class="nav-icon d-none d-lg-inline-flex" data-sidebar-collapse aria-label="{{ __('Collapse or expand the menu') }}" aria-controls="appSidebar" aria-expanded="true" hidden><i class="bi bi-list" aria-hidden="true"></i></button>
            <a class="brand" data-brand-home href="{{ route('home') }}"><span class="brand-mark">B</span> Baytak | بيتك</a>
        </div>
        <div data-public-links class="d-flex flex-wrap align-items-center gap-3">
            <a class="nav-link" href="{{ route('home') }}">{{ __('Home') }}</a>
            <a class="nav-link" href="{{ route('ui.discover') }}">{{ __('Discover') }}</a>
            <a class="nav-link" href="{{ route('home') }}#owners">{{ __('For owners') }}</a>
        </div>
        <div data-role-links="seeker" class="seeker-nav-main" hidden>
            <a class="nav-link" href="{{ route('ui.discover') }}" @if(request()->routeIs('ui.discover')) aria-current="page" @endif>{{ __('Discover') }}</a>
            <a class="nav-link" href="{{ route('ui.bookings') }}" @if(request()->routeIs('ui.bookings', 'ui.booking')) aria-current="page" @endif>{{ __('My bookings') }}</a>
            <form action="{{ route('ui.ai') }}" method="get" class="nav-search" role="search">
                <i class="bi bi-stars" aria-hidden="true"></i>
                <input name="q" maxlength="1000" required aria-label="{{ __('Describe the property you need') }}" placeholder="{{ __('Ask AI to find a home') }}">
                <button type="submit" aria-label="{{ __('AI search') }}" title="{{ __('AI search') }}"><i class="bi bi-search" aria-hidden="true"></i></button>
            </form>
        </div>
        <div class="d-flex flex-wrap align-items-center gap-2">
            <x-language-switch />
            <span data-guest-nav class="d-flex flex-wrap gap-2">
                <a class="btn btn-outline-primary" href="{{ route(request()->is('admin', 'admin/*') ? 'ui.admin.login' : 'login') }}">{{ __('Log in') }}</a>
                <a data-register-link class="btn btn-outline-primary" href="{{ route('ui.register', ['role' => 'seeker']) }}">{{ __('Register as seeker') }}</a>
                <a data-register-link class="btn btn-accent" href="{{ route('ui.register', ['role' => 'owner']) }}">{{ __('Register as owner') }}</a>
            </span>
            <div data-account-nav class="d-flex gap-2 align-items-center" hidden>
                <a data-seeker-action class="nav-icon" href="{{ route('ui.favorites') }}" title="{{ __('My favorites') }}" aria-label="{{ __('My favorites') }}" hidden><i class="bi bi-heart" aria-hidden="true"></i></a>
                <a data-seeker-action class="nav-icon" href="{{ route('ui.saved') }}" title="{{ __('My saved searches') }}" aria-label="{{ __('My saved searches') }}" hidden><i class="bi bi-bookmark" aria-hidden="true"></i></a>
                <a data-notifications-nav class="nav-icon" href="{{ route('ui.notifications') }}" title="{{ __('My notifications') }}" aria-label="{{ __('My notifications') }}"><i class="bi bi-bell" aria-hidden="true"></i><span data-unread-notifications class="nav-count" hidden></span></a>
                <a data-chat-nav class="nav-icon" href="{{ route('ui.messages') }}" title="{{ __('Messages') }}" aria-label="{{ __('Messages') }}"><i class="bi bi-chat-dots" aria-hidden="true"></i><span data-unread-conversations class="nav-count" hidden></span></a>
                <div class="dropdown">
                    <button type="button" class="nav-avatar" data-bs-toggle="dropdown" aria-expanded="false" aria-label="{{ __('My profile') }}"><i class="bi bi-person-circle" data-avatar-icon aria-hidden="true"></i><img data-avatar-img alt="" hidden></button>
                    <div class="dropdown-menu dropdown-menu-end shadow-sm p-2">
                        <span data-nav-name class="dropdown-header text-wrap"></span>
                        <a class="dropdown-item" data-profile-link href="{{ route('ui.account') }}"><i class="bi bi-person me-2" aria-hidden="true"></i>{{ __('My profile') }}</a>
                        <a data-seeker-action class="dropdown-item" href="{{ route('ui.reviews') }}" hidden><i class="bi bi-star me-2" aria-hidden="true"></i>{{ __('My reviews') }}</a>
                        <hr class="dropdown-divider">
                        <button type="button" data-nav-logout class="dropdown-item text-danger"><i class="bi bi-box-arrow-right me-2" aria-hidden="true"></i>{{ __('Log out') }}</button>
                    </div>
                </div>
            </div>
        </div>
    </nav>
    <p data-nav-error class="container text-danger small mb-0" role="alert" hidden></p>
</header>
