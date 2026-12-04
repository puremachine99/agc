<?php

namespace App\Services;

use App\Models\CashDeposit;
use App\Models\Payment;
use App\Models\User;
use App\Notifications\CashDepositReviewed;
use App\Notifications\CashDepositSubmitted;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Setoran: how money a collector took (cash, or a client's transfer to the
 * collector's own account) reaches the office.
 *
 * - The collector submits a setoran for some of the payments they hold,
 *   with a proof of transfer; it waits for verification.
 * - An admin approves it (its payments are stamped deposited) or rejects
 *   it with a reason (its payments go back into the collector's hands).
 * - An admin who gets cash in person records it straight away as an
 *   approved setoran.
 */
class CashDepositService
{
    private const PROOF_FOLDER = 'deposit-proofs';

    /**
     * @param  list<int>  $paymentIds
     * @param  'transfer'|'cash'  $method
     */
    public function submit(User $collector, array $paymentIds, string $method, float $expectedTotal, ?UploadedFile $proof, ?string $notes): CashDeposit
    {
        $proofPath = $proof ? Storage::disk(CashDeposit::PROOF_DISK)->putFile(self::PROOF_FOLDER, $proof) : null;

        if ($proof && $proofPath === false) {
            throw ValidationException::withMessages(['proof' => 'Bukti transfer gagal disimpan di server. Coba lagi.']);
        }

        try {
            $deposit = DB::transaction(function () use ($collector, $paymentIds, $method, $expectedTotal, $proofPath, $notes): CashDeposit {
                $payments = Payment::query()
                    ->availableToDeposit()
                    ->where('collector_id', $collector->id)
                    ->whereKey($paymentIds)
                    ->lockForUpdate()
                    ->get(['id', 'amount']);

                if ($payments->count() !== count(array_unique($paymentIds))) {
                    throw ValidationException::withMessages([
                        'payment_ids' => 'Sebagian pembayaran sudah disetor atau bukan milik Anda. Muat ulang halaman lalu pilih lagi.',
                    ]);
                }

                $total = round((float) $payments->sum('amount'), 2);
                $this->assertTotalMatches($total, $expectedTotal, 'payment_ids');

                $deposit = CashDeposit::create([
                    'collector_id' => $collector->id,
                    'method' => $method,
                    'amount' => $total,
                    'payments_count' => $payments->count(),
                    'proof_path' => $proofPath ?: null,
                    'notes' => $notes,
                    'status' => CashDeposit::PENDING,
                ]);

                Payment::query()->whereKey($payments->modelKeys())->update(['cash_deposit_id' => $deposit->id]);

                return $deposit;
            });
        } catch (\Throwable $exception) {
            if ($proofPath) {
                Storage::disk(CashDeposit::PROOF_DISK)->delete($proofPath);
            }

            throw $exception;
        }

        Log::info('Cash deposit submitted', ['deposit_id' => $deposit->id, 'collector_id' => $collector->id, 'total' => $deposit->amount]);

        User::query()
            ->withPermission('collector.receive_deposits')
            ->whereKeyNot($collector->id)
            ->each(fn (User $user) => $user->notify(new CashDepositSubmitted($deposit)));

        return $deposit;
    }

    /**
     * The office confirms the money arrived: the setoran's payments are
     * deposited, received by the reviewer.
     */
    public function approve(CashDeposit $deposit, User $reviewer): void
    {
        DB::transaction(function () use ($deposit, $reviewer): void {
            $deposit = $this->lockPending($deposit);
            $now = Carbon::now();

            $deposit->update([
                'status' => CashDeposit::APPROVED,
                'reviewed_by' => $reviewer->id,
                'reviewed_at' => $now,
            ]);

            $deposit->payments()->update([
                'deposited_at' => $now,
                'deposit_received_by' => $reviewer->id,
            ]);
        });

        Log::info('Cash deposit approved', ['deposit_id' => $deposit->id, 'admin_id' => $reviewer->id]);

        $this->notifyCollector($deposit->refresh());
    }

    /**
     * The money didn't arrive (or not in full): the payments go back into
     * the collector's hands so they can deposit them again.
     */
    public function reject(CashDeposit $deposit, User $reviewer, string $reason): void
    {
        DB::transaction(function () use ($deposit, $reviewer, $reason): void {
            $deposit = $this->lockPending($deposit);

            $deposit->update([
                'status' => CashDeposit::REJECTED,
                'reviewed_by' => $reviewer->id,
                'reviewed_at' => Carbon::now(),
                'review_note' => $reason,
            ]);

            $deposit->payments()->update(['cash_deposit_id' => null]);
        });

        Log::info('Cash deposit rejected', ['deposit_id' => $deposit->id, 'admin_id' => $reviewer->id]);

        $this->notifyCollector($deposit->refresh());
    }

    /**
     * The collector withdraws a setoran nobody has looked at yet (wrong
     * proof, wrong payments): it's removed and the payments are released.
     */
    public function cancel(CashDeposit $deposit): void
    {
        $proofPath = DB::transaction(function () use ($deposit): ?string {
            $deposit = $this->lockPending($deposit);
            $deposit->payments()->update(['cash_deposit_id' => null]);
            $deposit->delete();

            return $deposit->proof_path;
        });

        if ($proofPath) {
            Storage::disk(CashDeposit::PROOF_DISK)->delete($proofPath);
        }
    }

    /**
     * An admin got the collector's money in person: everything the collector
     * holds that isn't already in a setoran becomes one approved setoran.
     *
     * @return CashDeposit|null Null when there was nothing to receive.
     */
    public function receiveInPerson(User $collector, User $admin, float $expectedTotal): ?CashDeposit
    {
        $deposit = DB::transaction(function () use ($collector, $admin, $expectedTotal): ?CashDeposit {
            $payments = Payment::query()
                ->availableToDeposit()
                ->where('collector_id', $collector->id)
                ->lockForUpdate()
                ->get(['id', 'amount']);

            $total = round((float) $payments->sum('amount'), 2);
            $this->assertTotalMatches($total, $expectedTotal, 'expected_total');

            if ($payments->isEmpty()) {
                return null;
            }

            $now = Carbon::now();

            $deposit = CashDeposit::create([
                'collector_id' => $collector->id,
                'method' => 'cash',
                'amount' => $total,
                'payments_count' => $payments->count(),
                'status' => CashDeposit::APPROVED,
                'reviewed_by' => $admin->id,
                'reviewed_at' => $now,
            ]);

            Payment::query()->whereKey($payments->modelKeys())->update([
                'cash_deposit_id' => $deposit->id,
                'deposited_at' => $now,
                'deposit_received_by' => $admin->id,
            ]);

            return $deposit;
        });

        Log::info('Cash deposit received in person', [
            'admin_id' => $admin->id,
            'collector_id' => $collector->id,
            'deposit_id' => $deposit?->id,
            'total' => $deposit === null ? 0 : $deposit->amount,
        ]);

        return $deposit;
    }

    /**
     * What each collector holds right now: free to deposit, and already in
     * a setoran waiting for verification.
     *
     * @return array<int, array{available: float, available_count: int, pending: float, pending_count: int, oldest_paid_at: Carbon|null}>
     */
    public function balancesByCollector(?int $collectorId = null): array
    {
        return Payment::query()
            ->undepositedCash()
            ->when($collectorId, fn ($query, int $id) => $query->where('collector_id', $id))
            ->toBase()
            ->groupBy('payments.collector_id')
            ->selectRaw('payments.collector_id')
            ->selectRaw('coalesce(sum(case when payments.cash_deposit_id is null then payments.amount else 0 end), 0) as available')
            ->selectRaw('coalesce(sum(case when payments.cash_deposit_id is null then 1 else 0 end), 0) as available_count')
            ->selectRaw('coalesce(sum(case when payments.cash_deposit_id is not null then payments.amount else 0 end), 0) as pending')
            ->selectRaw('coalesce(sum(case when payments.cash_deposit_id is not null then 1 else 0 end), 0) as pending_count')
            ->selectRaw('min(case when payments.cash_deposit_id is null then payments.paid_at end) as oldest_paid_at')
            ->get()
            ->mapWithKeys(fn (object $row): array => [(int) $row->collector_id => [
                'available' => (float) $row->available,
                'available_count' => (int) $row->available_count,
                'pending' => (float) $row->pending,
                'pending_count' => (int) $row->pending_count,
                'oldest_paid_at' => $row->oldest_paid_at ? Carbon::parse($row->oldest_paid_at) : null,
            ]])
            ->all();
    }

    /**
     * Re-total a setoran after an admin corrected or removed one of its
     * payments. A setoran still waiting for verification that has no
     * payment left is withdrawn; a verified one stays as a record.
     */
    public function recalculate(int $depositId): void
    {
        DB::transaction(function () use ($depositId): void {
            $deposit = CashDeposit::query()->lockForUpdate()->find($depositId);

            if (! $deposit) {
                return;
            }

            $payments = $deposit->payments()->get(['id', 'amount']);

            if ($payments->isEmpty() && $deposit->isPending()) {
                $proofPath = $deposit->proof_path;
                $deposit->delete();

                if ($proofPath) {
                    DB::afterCommit(fn () => Storage::disk(CashDeposit::PROOF_DISK)->delete($proofPath));
                }

                return;
            }

            $deposit->update([
                'amount' => round((float) $payments->sum('amount'), 2),
                'payments_count' => $payments->count(),
            ]);
        });
    }

    private function lockPending(CashDeposit $deposit): CashDeposit
    {
        $deposit = CashDeposit::query()->lockForUpdate()->findOrFail($deposit->id);

        if (! $deposit->isPending()) {
            throw ValidationException::withMessages([
                'deposit' => 'Setoran ini sudah diverifikasi sebelumnya.',
            ]);
        }

        return $deposit;
    }

    /**
     * Guards against a payment recorded (or deposited) after the page was
     * opened: what is confirmed must be exactly what is on record.
     */
    private function assertTotalMatches(float $total, float $expectedTotal, string $field): void
    {
        if (abs($total - $expectedTotal) > 0.009) {
            throw ValidationException::withMessages([
                $field => 'Jumlah setoran berubah, silakan muat ulang lalu cek kembali.',
            ]);
        }
    }

    private function notifyCollector(CashDeposit $deposit): void
    {
        $deposit->collector?->notify(new CashDepositReviewed($deposit));
    }
}
