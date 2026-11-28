<?php

namespace App\Services\Activity;

use App\Models\Booking;
use App\Models\Property;
use App\Models\Review;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class DashboardService
{
    public function summary(?int $ownerId, int $days): array
    {
        $properties = DB::table('properties')->whereNull('deleted_at');
        $bookings = DB::table('bookings');
        $payouts = DB::table('payouts')->where('currency', 'JOD');
        $views = DB::table('property_daily_views as v')
            ->join('properties as p', 'p.id', '=', 'v.property_id');
        $visible = Property::visible();

        // Owners see their own data; administrators see the whole marketplace.
        if ($ownerId !== null) {
            $properties->where('owner_id', $ownerId);
            $bookings->where('owner_id', $ownerId);
            $payouts->where('owner_id', $ownerId);
            $views->where('p.owner_id', $ownerId);
            $visible->where('owner_id', $ownerId);
        }

        $timeline = $this->dailyViews($views, $days);

        $result = [
            'currency' => 'JOD',
            'mock_payments' => true,
            'properties' => [
                'total' => (clone $properties)->count(),
                'visible' => $visible->count(),
                'by_status' => $this->counts($properties, 'status', Property::STATUSES),
            ],
            'bookings' => [
                'total' => (clone $bookings)->count(),
                'by_status' => $this->counts($bookings, 'status', Booking::STATUSES),
            ],
            'payouts' => [
                'paid' => $this->amount((clone $payouts)->where('status', 'paid'), 'net_amount'),
                'pending' => $this->amount((clone $payouts)->whereIn('status', [
                    'pending', 'available', 'processing', 'on_hold', 'failed',
                ]), 'net_amount'),
            ],
            'analytics' => [
                'days' => $days,
                'detail_views' => array_sum(array_column($timeline, 'views')),
                'daily_views' => $timeline,
            ],
            'recent_bookings' => (clone $bookings)->latest('id')->limit(10)->get([
                'id', 'booking_reference', 'property_id', 'status', 'total_amount',
                'start_date', 'end_date', 'created_at',
            ]),
        ];

        if ($ownerId === null) {
            $result = array_merge($result, $this->adminSummary($properties, $bookings));
        }

        return $result;
    }

    private function dailyViews(Builder $views, int $days): array
    {
        $today = now('Asia/Amman')->toImmutable();
        $start = $today->subDays($days - 1);
        $counts = $views->whereBetween('view_date', [$start->toDateString(), $today->toDateString()])
            ->selectRaw('view_date, SUM(views_count) AS total')
            ->groupBy('view_date')
            ->orderBy('view_date')
            ->pluck('total', 'view_date');

        // Include days with no views so the chart has a continuous timeline.
        $timeline = [];
        for ($i = 0; $i < $days; $i++) {
            $date = $start->addDays($i)->toDateString();
            $timeline[] = ['date' => $date, 'views' => (int) ($counts[$date] ?? 0)];
        }

        return $timeline;
    }

    private function adminSummary(Builder $properties, Builder $bookings): array
    {
        $users = DB::table('users')->whereNull('deleted_at');
        $payments = DB::table('payments')->where('status', 'succeeded')->where('currency', 'JOD');
        $confirmedBookings = (clone $bookings)->whereIn('status', ['confirmed', 'in_progress', 'completed']);

        return [
            'users' => [
                'total' => (clone $users)->count(),
                'verified' => (clone $users)->whereNotNull('email_verified_at')->count(),
                'by_role' => $this->counts($users, 'role', ['seeker', 'owner', 'admin']),
                'by_status' => $this->counts($users, 'status', ['active', 'suspended', 'banned']),
            ],
            'moderation' => [
                'identity_pending' => DB::table('identity_verifications')->whereIn('status', ['pending', 'under_review'])->count(),
                'property_pending' => (clone $properties)->where('status', 'pending_review')->count(),
                'review_pending' => Review::where('status', 'pending')->count(),
                'reply_pending' => Review::where('owner_reply_status', 'pending')->count(),
            ],
            'payments' => [
                'charges' => $this->amount((clone $payments)->where('transaction_type', 'payment'), 'amount'),
                'refunds' => $this->amount((clone $payments)->where('transaction_type', 'refund'), 'amount'),
                'booking_commission' => $this->amount($confirmedBookings, 'commission_amount'),
                'platform_discounts' => $this->amount($confirmedBookings, 'platform_discount_amount'),
            ],
            'recent_activity' => DB::table('audit_logs')->latest('id')->limit(15)->get([
                'id', 'user_id', 'action', 'auditable_type', 'auditable_id', 'created_at',
            ]),
        ];
    }

    private function counts(Builder $query, string $field, array $values): array
    {
        $counts = (clone $query)->selectRaw($field.', COUNT(*) AS total')
            ->groupBy($field)->pluck('total', $field);

        $result = [];
        foreach ($values as $value) {
            $result[$value] = (int) ($counts[$value] ?? 0);
        }

        return $result;
    }

    private function amount(Builder $query, string $field): string
    {
        // Keep monetary totals as decimal strings, including empty totals.
        return (string) (clone $query)
            ->selectRaw('CAST(COALESCE(SUM('.$field.'),0) AS DECIMAL(24,3)) AS total')
            ->value('total');
    }
}
