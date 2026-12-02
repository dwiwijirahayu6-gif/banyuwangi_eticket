<?php

namespace App\Modules\Admin\Services;

use App\Models\Tenant;
use App\Models\User;
use App\Models\Withdrawal;
use App\Services\LedgerService;
use DomainException;
use Illuminate\Support\Facades\DB;

class ManageWithdrawal
{
    public function __construct(
        private LedgerService $ledgerService,
        private AuditLogger $auditLogger
    ) {}

    public function handle(Withdrawal $withdrawal, string $action, User $actor): Withdrawal
    {
        [$expectedStatus, $nextStatus] = match ($action) {
            'approve' => ['pending', 'approved'],
            'reject' => ['pending', 'rejected'],
            'disburse' => ['approved', 'disbursed'],
            default => throw new DomainException('Aksi pencairan tidak dikenal.'),
        };

        return DB::transaction(function () use ($withdrawal, $action, $actor, $expectedStatus, $nextStatus): Withdrawal {
            $tenantId = Withdrawal::query()->whereKey($withdrawal->id)->value('tenant_id');

            if ($tenantId === null) {
                throw new DomainException('Pengajuan pencairan tidak ditemukan.');
            }

            Tenant::query()->lockForUpdate()->findOrFail($tenantId);

            $lockedWithdrawal = Withdrawal::query()->lockForUpdate()->findOrFail($withdrawal->id);

            if ($lockedWithdrawal->status !== $expectedStatus) {
                throw new DomainException('Status pengajuan tidak sesuai untuk aksi ini.');
            }

            $beforeStatus = $lockedWithdrawal->status;

            if ($action === 'disburse') {
                $this->ledgerService->recordWithdrawalDisbursement($lockedWithdrawal);
            }

            $lockedWithdrawal->status = $nextStatus;

            if ($action === 'approve') {
                $lockedWithdrawal->approved_by_user_id = $actor->id;
            }

            $lockedWithdrawal->save();

            $this->auditLogger->record(
                'withdrawal',
                $lockedWithdrawal->id,
                $action,
                ['status' => $beforeStatus],
                ['status' => $nextStatus, 'amount' => (string) $lockedWithdrawal->amount],
                $lockedWithdrawal->tenant_id
            );

            return $lockedWithdrawal;
        });
    }
}
