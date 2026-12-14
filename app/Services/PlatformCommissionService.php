<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\CommissionScheme;
use App\Models\PlatformCommission;
use App\Models\PlatformCommissionCredit;
use App\Models\Tenant;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class PlatformCommissionService
{
    public function recordPaidBooking(Booking $booking): void
    {
        $booking->loadMissing('items');
        $paidAt = $booking->paid_at ?? now();
        $periodMonth = $paidAt->copy()->startOfMonth()->toDateString();

        DB::transaction(function () use ($booking, $paidAt, $periodMonth): void {
            foreach ($booking->items as $item) {
                $rate = $this->commissionRateForTenantAt($item->tenant_id, $paidAt);
                $grossAmount = (float) $item->subtotal;

                PlatformCommission::query()->firstOrCreate(
                    ['booking_item_id' => $item->id],
                    [
                        'tenant_id' => $item->tenant_id,
                        'period_month' => $periodMonth,
                        'gross_amount' => $grossAmount,
                        'commission_rate' => $rate,
                        'commission_amount' => round($grossAmount * $rate, 4),
                        'status' => 'pending',
                    ],
                );
            }
        });
    }

    public function voidForCancelledBooking(Booking $booking): void
    {
        $bookingItemIds = $booking->items()->pluck('id');

        if ($bookingItemIds->isEmpty()) {
            return;
        }

        DB::transaction(function () use ($bookingItemIds): void {
            $commissions = PlatformCommission::query()
                ->whereIn('booking_item_id', $bookingItemIds)
                ->whereNull('voided_at')
                ->lockForUpdate()
                ->get();

            foreach ($commissions as $commission) {
                $commission->update(['voided_at' => now()]);

                if ($commission->status !== 'paid' || (float) $commission->commission_amount <= 0) {
                    continue;
                }

                PlatformCommissionCredit::query()->firstOrCreate(
                    ['platform_commission_id' => $commission->id],
                    [
                        'tenant_id' => $commission->tenant_id,
                        'available_from_period' => now('Asia/Jakarta')->startOfMonth()->toDateString(),
                        'credit_amount' => $commission->commission_amount,
                        'remaining_amount' => $commission->commission_amount,
                    ],
                );
            }
        });
    }

    /**
     * @return Collection<int, PlatformCommission>
     */
    public function monthlySummary(CarbonInterface $period, ?int $tenantId = null): Collection
    {
        $periodMonth = $period->format('Y-m-01');
        $commissionRows = PlatformCommission::query()
            ->whereDate('period_month', $period->format('Y-m-01'))
            ->whereNull('voided_at')
            ->when($tenantId !== null, fn ($query) => $query->where('tenant_id', $tenantId))
            ->selectRaw('
                tenant_id,
                COUNT(*) as booking_item_count,
                SUM(gross_amount) as gross_revenue,
                SUM(commission_amount) as total_commission,
                SUM(CASE WHEN status = ? THEN commission_amount - credit_applied_amount ELSE 0 END) as paid_commission,
                SUM(CASE WHEN status = ? THEN commission_amount ELSE 0 END) as due_commission,
                SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as pending_commission_count
            ', ['paid', 'pending', 'pending'])
            ->groupBy('tenant_id')
            ->get()
            ->keyBy('tenant_id');

        $creditRows = PlatformCommissionCredit::query()
            ->whereDate('available_from_period', '<=', $periodMonth)
            ->where('remaining_amount', '>', 0)
            ->when($tenantId !== null, fn ($query) => $query->where('tenant_id', $tenantId))
            ->selectRaw('tenant_id, SUM(remaining_amount) as credit_available')
            ->groupBy('tenant_id')
            ->get()
            ->keyBy('tenant_id');

        $tenantIds = $commissionRows->keys()
            ->merge($creditRows->keys())
            ->unique()
            ->values();

        if ($tenantIds->isEmpty()) {
            return collect();
        }

        $tenants = Tenant::query()
            ->with('destination')
            ->whereIn('id', $tenantIds)
            ->get()
            ->keyBy('id');

        return $tenantIds
            ->map(function ($id) use ($commissionRows, $creditRows, $tenants) {
                $commission = $commissionRows->get($id);
                $credit = $creditRows->get($id);
                $pendingAmount = (float) ($commission->due_commission ?? 0);
                $creditAvailable = (float) ($credit->credit_available ?? 0);
                $creditApplied = min($pendingAmount, $creditAvailable);

                return (object) [
                    'tenant_id' => (int) $id,
                    'tenant' => $tenants->get($id),
                    'booking_item_count' => (int) ($commission->booking_item_count ?? 0),
                    'gross_revenue' => (float) ($commission->gross_revenue ?? 0),
                    'total_commission' => (float) ($commission->total_commission ?? 0),
                    'paid_commission' => (float) ($commission->paid_commission ?? 0),
                    'pending_commission_count' => (int) ($commission->pending_commission_count ?? 0),
                    'credit_available' => $creditAvailable,
                    'credit_applied' => $creditApplied,
                    'credit_remaining' => $creditAvailable - $creditApplied,
                    'due_commission' => max(0, $pendingAmount - $creditApplied),
                ];
            })
            ->filter(fn (object $summary): bool => $summary->tenant !== null)
            ->sortBy('tenant_id')
            ->values();
    }

    /**
     * @return array{gross_revenue: float, commission_total: float, commission_paid: float, commission_due: float, credit_available: float, credit_applied: float, credit_remaining: float}
     */
    public function totalsForTenant(int $tenantId): array
    {
        $totals = PlatformCommission::query()
            ->where('tenant_id', $tenantId)
            ->selectRaw('
                COALESCE(SUM(gross_amount), 0) as gross_revenue,
                COALESCE(SUM(commission_amount), 0) as commission_total,
                COALESCE(SUM(CASE WHEN status = ? THEN commission_amount - credit_applied_amount ELSE 0 END), 0) as commission_paid,
                COALESCE(SUM(CASE WHEN status = ? THEN commission_amount ELSE 0 END), 0) as commission_due
            ', ['paid', 'pending'])
            ->whereNull('voided_at')
            ->first();

        $creditAvailable = (float) PlatformCommissionCredit::query()
            ->where('tenant_id', $tenantId)
            ->where('remaining_amount', '>', 0)
            ->sum('remaining_amount');
        $pendingAmount = (float) $totals->commission_due;
        $creditApplied = min($pendingAmount, $creditAvailable);

        return [
            'gross_revenue' => (float) $totals->gross_revenue,
            'commission_total' => (float) $totals->commission_total,
            'commission_paid' => (float) $totals->commission_paid,
            'commission_due' => max(0, $pendingAmount - $creditApplied),
            'credit_available' => $creditAvailable,
            'credit_applied' => $creditApplied,
            'credit_remaining' => $creditAvailable - $creditApplied,
        ];
    }

    /**
     * @return array{commission_total: float, commission_paid: float, commission_due: float, credit_available: float, credit_applied: float, credit_remaining: float}
     */
    public function totalsForPeriod(
        int $tenantId,
        ?CarbonInterface $start,
        ?CarbonInterface $end,
    ): array {
        $totals = PlatformCommission::query()
            ->where('tenant_id', $tenantId)
            ->when($start !== null, fn ($query) => $query->whereDate('created_at', '>=', $start->toDateString()))
            ->when($end !== null, fn ($query) => $query->whereDate('created_at', '<=', $end->toDateString()))
            ->selectRaw('
                COALESCE(SUM(commission_amount), 0) as commission_total,
                COALESCE(SUM(CASE WHEN status = ? THEN commission_amount - credit_applied_amount ELSE 0 END), 0) as commission_paid,
                COALESCE(SUM(CASE WHEN status = ? THEN commission_amount ELSE 0 END), 0) as commission_due
            ', ['paid', 'pending'])
            ->whereNull('voided_at')
            ->first();

        $creditsQuery = PlatformCommissionCredit::query()
            ->where('tenant_id', $tenantId)
            ->where('remaining_amount', '>', 0)
            ->when($end !== null, fn ($query) => $query->whereDate('available_from_period', '<=', $end->toDateString()));
        $creditAvailable = (float) $creditsQuery->sum('remaining_amount');
        $pendingAmount = (float) $totals->commission_due;
        $creditApplied = min($pendingAmount, $creditAvailable);

        return [
            'commission_total' => (float) $totals->commission_total,
            'commission_paid' => (float) $totals->commission_paid,
            'commission_due' => max(0, $pendingAmount - $creditApplied),
            'credit_available' => $creditAvailable,
            'credit_applied' => $creditApplied,
            'credit_remaining' => $creditAvailable - $creditApplied,
        ];
    }

    private function commissionRateForTenantAt(int $tenantId, CarbonInterface $paidAt): float
    {
        $scheme = CommissionScheme::query()
            ->where(function ($query) use ($tenantId): void {
                $query->where('tenant_id', $tenantId)->orWhereNull('tenant_id');
            })
            ->where('valid_from', '<=', $paidAt)
            ->where(function ($query) use ($paidAt): void {
                $query->whereNull('valid_to')->orWhere('valid_to', '>', $paidAt);
            })
            ->orderByRaw('CASE WHEN tenant_id = ? THEN 0 ELSE 1 END', [$tenantId])
            ->latest('valid_from')
            ->first();

        $rate = (float) ($scheme?->commission_rate ?? 0.05);

        return $rate > 1 ? $rate / 100 : $rate;
    }
}
