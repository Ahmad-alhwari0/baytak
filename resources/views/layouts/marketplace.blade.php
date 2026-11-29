<!doctype html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->isLocale('ar') ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="referrer" content="no-referrer">
    <title>Baytak — @yield('title')</title>
    <link rel="stylesheet" href="{{ asset('assets/vendor/bootstrap.min.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/auth.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/css/marketplace.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/vendor/icons/bootstrap-icons.min.css') }}">
    <script src="{{ asset('assets/vendor/bootstrap.bundle.min.js') }}" defer></script>
    @vite('resources/js/app.js')
</head>
<body class="marketplace" data-workspace="@yield('workspace', 'public')">
    <x-site-navigation />
    <div class="app-shell">
    @include('components.workspace-sidebar')
    <main class="app-main" data-marketplace data-page="@yield('page')"
        data-labels="{{ json_encode([
            'loading' => __('Loading properties...'), 'empty' => __('No properties found'),
            'phoneUnavailable' => __('This phone number is unavailable. Please use another number.'),
            'error' => __('Could not reach Baytak. Try again.'), 'noImage' => __('No property photo'),
            'noReviews' => __('No reviews'), 'noPrice' => __('No available price'),
            'results' => __('Properties found'), 'bedrooms' => __('Bedrooms'), 'bathrooms' => __('Bathrooms'),
            'area' => __('Area (m²)'), 'unavailable' => __('This property is not available.'),
            'choosePeriod' => __('Choose a rental period to filter by price.'), 'previous' => __('Previous'), 'next' => __('Next'),
            'booking' => [
                'login' => __('Log in to request a booking.'), 'seekerOnly' => __('Only seekers can request bookings.'),
                'noBookings' => __('You have no booking requests yet.'), 'loading' => __('Loading booking data...'),
                'available' => __('These dates are currently available.'), 'unavailable' => __('These dates are not available.'),
                'estimate' => __('Estimated subtotal before discounts'), 'endDate' => __('Estimated checkout date'),
                'selectDates' => __('Select a valid date range for this rental period.'), 'details' => __('Booking details'),
                'reference' => __('Booking reference'), 'period' => __('Rental period'), 'duration' => __('Number of rental periods'),
                'dates' => __('Rental dates'), 'status' => __('Booking status'),
                'subtotal' => __('Subtotal'), 'ownerDiscount' => __('Owner discount'), 'platformDiscount' => __('Platform discount'),
                'total' => __('Final total'), 'refund' => __('Refund amount'), 'expires' => __('Response or payment deadline'),
                'policy' => __('Cancellation policy'), 'cancellation' => __('Cancellation request status'),
                'reason' => __('Cancellation reason'), 'rejection' => __('Rejection reason'), 'property' => __('View property'),
                'checkIn' => __('Check-in time'), 'checkOut' => __('Check-out time'),
                'address' => __('Property address'), 'paid' => __('Mock payment recorded successfully.'),
                'cancelled' => __('Cancellation request processed.'), 'payments' => __('Payment history'),
                'noPayments' => __('No payment transactions yet.'), 'method' => __('Payment method'),
                'amount' => __('Transaction amount'), 'transaction' => __('Transaction reference'),
                'type' => __('Transaction type'), 'processed' => __('Processed at'), 'reply' => __('Owner reply'),
                'loadMore' => __('Load more'), 'refresh' => __('Refresh booking'), 'noReviews' => __('No reviews'),
                'statuses' => [
                    'pending' => __('Pending owner response'), 'awaiting_payment' => __('Awaiting payment'),
                    'confirmed' => __('Confirmed booking'), 'in_progress' => __('Stay in progress'),
                    'completed' => __('Completed booking'), 'rejected' => __('Rejected booking'),
                    'cancelled' => __('Cancelled booking'), 'expired' => __('Expired booking'),
                    'approved' => __('Approved request'), 'succeeded' => __('Successful transaction'),
                    'failed' => __('Failed transaction'), 'payment' => __('Payment transaction'), 'refund' => __('Refund transaction'),
                    'card' => __('Demo card'), 'wallet' => __('Demo wallet'),
                    'admin_full_refund_before_check_in' => __('Admin-approved full refund before check-in'),
                    'admin_no_paid_cancellation' => __('Paid cancellation is not allowed'),
                ],
            ],
            'seeker' => [
                'loading' => __('Loading account data...'),
                'empty' => __('Nothing to show yet'),
                'login' => __('Log in to use your account.'),
                'seekerOnly' => __('This page is for seekers only.'),
                'favorites' => __('My favorites'),
                'saved' => __('My saved searches'),
                'ai' => __('AI search'),
                'notifications' => __('My notifications'),
                'reviews' => __('My reviews'),
                'bookings' => __('My bookings'),
                'saveProperty' => __('Save property'),
                'savedProperty' => __('Saved to favorites'),
                'save' => __('Save changes'),
                'remove' => __('Remove item'),
                'confirmRemove' => __('Remove this item?'),
                'done' => __('Changes saved.'),
                'priceAlert' => __('Price drop alert'),
                'choosePeriod' => __('Choose an active rental period'),
                'alerts' => __('Matching alerts'),
                'active' => __('Active saved search'),
                'minimum' => __('Minimum match score (%)'),
                'matches' => __('View matching properties'),
                'score' => __('Match score'),
                'searchName' => __('Search name'),
                'saveSearch' => __('Save this search'),
                'criteria' => __('Search criteria'),
                'manualNote' => __('Choose at least one supported filter before saving.'),
                'keywordNote' => __('Clear the property name keyword before saving filters.'),
                'geoNote' => __('Optional geographic search'),
                'history' => __('AI search history'),
                'clearHistory' => __('Clear search history'),
                'confirmHistory' => __('Clear all AI search history?'),
                'historyResults' => __('Find matching properties'),
                'unread' => __('Unread notifications'),
                'markRead' => __('Mark as read'),
                'read' => __('Read notification'),
                'rating' => __('Overall rating'),
                'reviewSaved' => __('Review submitted for moderation.'),
                'edit' => __('Edit review'),
                'viewBooking' => __('View booking'),
                'viewConversation' => __('Open conversation'),
                'viewProperty' => __('View property'),
                'reviewStatus' => __('Review status'),
                'reply' => __('Owner reply'),
                'pending' => __('Pending review'),
                'published' => __('Published review'),
                'rejected' => __('Rejected review'),
                'hidden' => __('Hidden review'),
                'completed' => __('Search completed'),
                'failed' => __('Search failed'),
                'location_id' => __('Location ID'),
                'property_type' => __('Property type'),
                'furnishing_status' => __('Furnishing'),
                'rental_period' => __('Rental period'),
                'min_price' => __('Minimum price (JOD)'),
                'max_price' => __('Maximum price (JOD)'),
                'bedrooms' => __('Minimum bedrooms'),
                'amenity_ids' => __('Amenities'),
                'latitude' => __('Latitude'),
                'longitude' => __('Longitude'),
                'radius_km' => __('Search radius (km)'),
            ],
            'types' => array_combine(\App\Models\Property::TYPES, array_map(fn ($type) => __($type), \App\Models\Property::TYPES)),
            'periods' => array_combine(\App\Models\Property::PERIODS, array_map(fn ($period) => __($period), \App\Models\Property::PERIODS)),
            'furnishing' => array_combine(['furnished', 'unfurnished', 'semi_furnished'], array_map(fn ($value) => __($value), ['furnished', 'unfurnished', 'semi_furnished'])),
        ], JSON_UNESCAPED_UNICODE) }}">
        <noscript><p class="container alert alert-warning mt-3">{{ __('Enable JavaScript to browse properties.') }}</p></noscript>
        @yield('content')
    </main>
    </div>
    <footer class="site-footer" data-public-footer>
        <div class="container d-flex flex-wrap justify-content-between align-items-center gap-3 py-4">
            <div><a class="brand" href="{{ route('home') }}"><span class="brand-mark">B</span> Baytak</a><p class="small text-muted mb-0 mt-2">{{ __('Rental marketplace for Jordan') }}</p></div>
            <div class="d-flex flex-wrap gap-3"><a href="{{ route('ui.discover') }}">{{ __('Discover') }}</a><a href="{{ route('home') }}#how">{{ __('How it works') }}</a><a href="{{ route('home') }}#owners">{{ __('For owners') }}</a></div>
            <small class="text-muted">© {{ now()->year }} Baytak</small>
        </div>
    </footer>
</body>
</html>
