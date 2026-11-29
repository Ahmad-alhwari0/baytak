{{-- Makan's app-sidebar/offcanvas and side-link pattern, with Baytak routes. --}}
@php
    $menus = [
        'owner' => [
            'Property owner' => [
                'ui.owner' => ['Owner dashboard', 'grid-1x2'],
                'ui.owner.properties' => ['My properties', 'house-door', 'ui.owner.property'],
                'ui.owner.new' => ['Add property', 'plus-square'],
                'ui.owner.verification' => ['Owner verification', 'patch-check'],
                'ui.owner.bookings' => ['Booking requests', 'inbox', 'ui.owner.booking'],
                'ui.owner.payouts' => ['Owner payouts', 'cash-stack'],
                'ui.owner.discounts' => ['My discounts', 'tag'],
                'ui.owner.reviews' => ['Guest reviews', 'star'],
            ],
            'Account settings' => ['ui.owner.profile' => ['My profile', 'person-badge'], 'ui.messages' => ['Messages', 'chat-dots']],
        ],
        'admin' => [
            'Administrator' => ['ui.admin' => ['Admin dashboard', 'grid-1x2'], 'ui.admin.users' => ['Manage users', 'people'], 'ui.admin.identity-verifications' => ['Identity requests', 'patch-check'], 'ui.admin.properties' => ['Manage properties', 'house-door', 'ui.admin.property'], 'ui.admin.bookings' => ['Manage bookings', 'inbox', 'ui.admin.booking']],
            'Finance' => ['ui.admin.payments' => ['Platform payments', 'credit-card'], 'ui.admin.payouts' => ['Owner payouts', 'cash-stack'], 'ui.admin.discounts' => ['Manage discounts', 'tag']],
            'Platform management' => ['ui.admin.reviews' => ['Review moderation', 'star'], 'ui.admin.locations' => ['Manage locations', 'geo-alt'], 'ui.admin.amenities' => ['Manage amenities', 'list-check'], 'ui.admin.settings' => ['Booking settings', 'gear'], 'ui.admin.moderation-logs' => ['Moderation logs', 'shield-exclamation'], 'ui.admin.conversations' => ['Manage conversations', 'chat-square-text'], 'ui.admin.audit-logs' => ['Audit history', 'journal-text']],
            'Account settings' => ['ui.admin.profile' => ['My profile', 'person-badge'], 'ui.messages' => ['Messages', 'chat-dots']],
        ],
    ];
@endphp
<aside class="app-sidebar offcanvas-lg {{ app()->isLocale('ar') ? 'offcanvas-end' : 'offcanvas-start' }}" tabindex="-1" id="appSidebar" aria-label="{{ __('Menu') }}" hidden>
    <div class="offcanvas-header border-bottom">
        <span class="brand">Baytak | بيتك</span>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" data-bs-target="#appSidebar" aria-label="{{ __('Close') }}"></button>
    </div>
    <nav class="offcanvas-body">
        @foreach($menus as $role => $groups)
            <div data-sidebar-role="{{ $role }}" hidden>
                @foreach($groups as $group => $links)
                    <div class="side-label">{{ __($group) }}</div>
                    @foreach($links as $name => $item)
                        @php($active = request()->routeIs($name, $item[2] ?? $name))
                        <a @class(['side-link', 'active' => $active]) href="{{ route($name) }}" title="{{ __($item[0]) }}" aria-label="{{ __($item[0]) }}" @if($active) aria-current="page" @endif><i class="bi bi-{{ $item[1] }}" aria-hidden="true"></i><span class="flex-grow-1">{{ __($item[0]) }}</span></a>
                    @endforeach
                @endforeach
            </div>
        @endforeach
        <button type="button" data-nav-logout class="side-link text-danger border-0 bg-transparent w-100" aria-label="{{ __('Log out') }}" title="{{ __('Log out') }}"><i class="bi bi-box-arrow-right" aria-hidden="true"></i><span class="flex-grow-1 text-start">{{ __('Log out') }}</span></button>
    </nav>
</aside>
