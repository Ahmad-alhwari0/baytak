<?php
return [
    // Mock payments never perform real financial transactions.
    'mock_payments' => env('BAYTAK_MOCK_PAYMENTS', true),
    'defaults' => [
        'commission_rate' => '5.00',
        'owner_response_hours' => 24,
        'payment_window_minutes' => 30,
        'payout_delay_hours' => 24,
        'cancellation_policy' => 'admin_full_refund_before_check_in',
    ],
];
