<?php

namespace App\Modules\Admin\Services;

use App\Models\PlatformCommission;
use App\Models\PlatformCommissionCredit;
use App\Models\Tenant;
use App\Models\User;
use Carbon\CarbonInterface;
use DomainException;
use Illuminate\Support\Facades\DB;

final class SettlePlatformCommissionPeriod
{
    public function __construct(private AuditLogger $audit) {}

    public function handle(Tenant $tenant, CarbonInterface $period, User $actor): float
    {
        return DB::transaction(function () use ($tenant, $period, $actor): float {
            Tenant::query()->whereKey($tenant->id)->lockForUpdate()->firstOrFail();

            $commissions = PlatformCommission::query()
                ->where('tenant_id', $tenant->id)
                ->whereDate('period_month', $period->format('Y-m-01'))
                ->where('status', 'pending')
                ->whereNull('voided_at')
                ->lockForUpdate()
                ->get();

            if ($commissions->isEmpty()) {
                throw new DomainException('Tidak ada komisi tertunggak untuk tenant dan periode tersebut.');
            }

            $commissionAmount = (float) $commissions->sum('commission_amount');
            $credits = PlatformCommissionCredit::query()
                ->where('tenant_id', $tenant->id)
                ->whereDate('available_from_period', '<=', $period->format('Y-m-01'))
                ->where('remaining_amount', '>', 0)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();
            $availableCredit = (float) $credits->sum('remaining_amount');
            $creditApplied = min($commissionAmount, $availableCredit);
            $creditToConsume = $creditApplied;
            $settledAt = now();

            foreach ($commissions as $commission) {
                $commissionCredit = min((float) $commission->commission_amount, $creditToConsume);
                $creditToConsume -= $commissionCredit;
                $commission->update([
                    'status' => 'paid',
                    'settled_by_user_id' => $actor->id,
                    'settled_at' => $settledAt,
                    'credit_applied_amount' => $commissionCredit,
                ]);
            }

            $creditToApply = $creditApplied;
            foreach ($credits as $credit) {
                $amountToApply = min((float) $credit->remaining_amount, $creditToApply);
                $creditToApply -= $amountToApply;

                if ($amountToApply > 0) {
                    $credit->update([
                        'remaining_amount' => max(0, (float) $credit->remaining_amount - $amountToApply),
                    ]);
                }
            }

            $settledAmount = max(0, round($commissionAmount - $creditApplied, 4));

            $this->audit->record(
                'platform_commission',
                $tenant->id,
                'settle_period',
                ['due_amount' => $commissionAmount],
                [
                    'period_month' => $period->format('Y-m-01'),
                    'settled_amount' => $settledAmount,
                    'credit_applied' => $creditApplied,
                    'booking_item_count' => $commissions->count(),
                ],
                $tenant->id,
            );

            return $settledAmount;
        });
    }
}
