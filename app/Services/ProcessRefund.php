<?php

namespace App\Services;

use App\Models\RefundRequest;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;

class ProcessRefund
{
    public function handle(
        RefundRequest $refundRequest,
        User $actor,
        string $transferReference,
    ): RefundRequest {
        return DB::transaction(function () use ($refundRequest, $actor, $transferReference): RefundRequest {
            $refundRequest = RefundRequest::query()
                ->whereKey($refundRequest->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($refundRequest->status !== 'pending') {
                throw new DomainException('Permintaan refund ini sudah diproses.');
            }

            if ($refundRequest->booking()->value('status') !== 'cancelled') {
                throw new DomainException('Refund hanya dapat diproses untuk pesanan yang sudah dibatalkan.');
            }

            $refundRequest->update([
                'status' => 'processed',
                'processed_by_user_id' => $actor->id,
                'processed_at' => now(),
                'transfer_reference' => $transferReference,
            ]);

            return $refundRequest->refresh();
        });
    }
}
