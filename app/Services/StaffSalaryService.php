<?php

namespace App\Services;

use App\Models\Staff;
use App\Models\StaffLedger;
use App\Models\StaffSalaryAdvance;
use App\Models\StaffSalarySettlement;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StaffSalaryService
{
    /**
     * Issue a salary advance. Only active staff qualify, and outstanding advances may not
     * exceed one month's salary, since they are recovered from salary.
     *
     * @param  array{staff_id: int, amount: float|string, issued_date: string, reason?: string|null, payment_method?: string|null}  $data
     */
    public function issueAdvance(array $data, int $userId): StaffSalaryAdvance
    {
        return DB::transaction(function () use ($data, $userId) {
            $staff = Staff::lockForUpdate()->findOrFail($data['staff_id']);

            if ($staff->status !== 'active') {
                throw ValidationException::withMessages([
                    'staff_id' => "{$staff->full_name} is not active, so no advance can be issued.",
                ]);
            }

            $outstanding = (float) $staff->pending_advances_sum;
            $salary = (float) ($staff->salary ?? 0);

            if ($outstanding + (float) $data['amount'] > $salary) {
                throw ValidationException::withMessages([
                    'amount' => 'Outstanding advances cannot exceed one month\'s salary ('.number_format($salary, 2).'). Already outstanding: '.number_format($outstanding, 2).'.',
                ]);
            }

            $advance = StaffSalaryAdvance::create([
                'staff_id' => $data['staff_id'],
                'amount' => $data['amount'],
                'adjusted_amount' => 0.00,
                'issued_date' => $data['issued_date'],
                'reason' => $data['reason'] ?? 'Advance against salary',
                'issued_by' => $userId,
                'status' => 'pending_adjustment',
                'payment_method' => $data['payment_method'] ?? 'cash',
            ]);

            $lastBalance = (float) (StaffLedger::where('staff_id', $data['staff_id'])->latest('id')->value('balance') ?? 0);

            StaffLedger::create([
                'staff_id' => $data['staff_id'],
                'transaction_date' => $data['issued_date'],
                'description' => 'Advance Salary Issued'.(! empty($data['reason']) ? " ({$data['reason']})" : ''),
                'type' => 'debit',
                'amount' => $data['amount'],
                'balance' => $lastBalance - (float) $data['amount'],
                'reference_type' => StaffSalaryAdvance::class,
                'reference_id' => $advance->id,
            ]);

            return $advance;
        });
    }

    public function processSettlement(array $data, int $userId): StaffSalarySettlement
    {
        return DB::transaction(function () use ($data, $userId) {
            $staff = Staff::whereKey($data['staff_id'])->lockForUpdate()->firstOrFail();
            $isResignation = $data['settlement_type'] === 'resignation_prorated';
            $hasLeft = in_array($staff->status, ['resigned', 'terminated'], true);

            if (Carbon::createFromFormat('Y-m-d', $data['month_year'].'-01')->startOfMonth()->isAfter(now()->startOfMonth())) {
                throw ValidationException::withMessages([
                    'month_year' => 'Salary cannot be paid for a future month.',
                ]);
            }

            $finalSettlementExists = StaffSalarySettlement::where('staff_id', $staff->id)
                ->where('settlement_type', 'resignation_prorated')
                ->exists();

            if ($finalSettlementExists) {
                throw ValidationException::withMessages([
                    'month_year' => "{$staff->full_name} has already received a final settlement. Reverse it first to pay any further salary.",
                ]);
            }

            if ($hasLeft && ! $isResignation) {
                throw ValidationException::withMessages([
                    'month_year' => "{$staff->full_name} is marked {$staff->status}. Only a final (resignation) settlement can be paid.",
                ]);
            }

            $alreadySettled = StaffSalarySettlement::where('staff_id', $staff->id)
                ->where('month_year', $data['month_year'])
                ->lockForUpdate()
                ->exists();

            if ($alreadySettled) {
                throw ValidationException::withMessages([
                    'month_year' => $isResignation
                        ? "Salary for {$data['month_year']} was already paid in full. Reverse that salary payment in the ledger first, then process the final settlement for the days actually worked; recover the difference from the employee."
                        : "Salary for {$data['month_year']} has already been settled for {$staff->full_name}.",
                ]);
            }

            $baseSalary = (float) ($staff->salary ?? 0);

            // Day counts come from the salary month, not from when the payment happens
            $salaryMonth = Carbon::createFromFormat('Y-m-d', $data['month_year'].'-01')->startOfDay();
            $daysInMonth = $salaryMonth->daysInMonth;
            $date = Carbon::parse($data['payment_date']);
            $lastWorkingDate = $isResignation ? Carbon::parse($data['last_working_date']) : null;

            if ($lastWorkingDate && ! $lastWorkingDate->isSameMonth($salaryMonth)) {
                throw ValidationException::withMessages([
                    'last_working_date' => 'The last working day must fall within '.$salaryMonth->format('F Y').'.',
                ]);
            }

            $workedDays = $isResignation ? $lastWorkingDate->day : $daysInMonth;

            $dailyRate = $daysInMonth > 0 ? ($baseSalary / $daysInMonth) : 0;
            $grossPayable = round($dailyRate * $workedDays, 2);

            $leaveCutoffAmount = 0.0;
            if (! empty($data['apply_leave_cutoff']) && ! empty($data['unpaid_leaves'])) {
                $leaveCutoffAmount = round($dailyRate * (int) $data['unpaid_leaves'], 2);
                $grossPayable = max(0.0, $grossPayable - $leaveCutoffAmount);
            }

            // Retrieve all pending and partially adjusted advances in FIFO order
            $pendingAdvances = StaffSalaryAdvance::where('staff_id', $staff->id)
                ->whereIn('status', ['pending_adjustment', 'partially_adjusted'])
                ->orderBy('issued_date', 'asc')
                ->orderBy('id', 'asc')
                ->get();

            $totalPendingAdvanceDebt = (float) $pendingAdvances->sum(fn ($adv) => max(0.0, (float) $adv->amount - (float) ($adv->adjusted_amount ?? 0)));

            // Calculate advance to adjust (either full, custom partial, or none)
            $requestedAdjustment = array_key_exists('advance_adjusted', $data) && $data['advance_adjusted'] !== null
                ? (float) $data['advance_adjusted']
                : $totalPendingAdvanceDebt;

            $advanceToAdjust = min($requestedAdjustment, $totalPendingAdvanceDebt);
            $advanceToAdjust = min($advanceToAdjust, $grossPayable);
            $advanceToAdjust = round(max(0.0, $advanceToAdjust), 2);

            $netPaid = round(max(0.0, $grossPayable - $advanceToAdjust), 2);

            $settlement = StaffSalarySettlement::create([
                'staff_id' => $staff->id,
                'voucher_no' => DocumentNumberService::placeholder(),
                'settlement_type' => $data['settlement_type'],
                'month_year' => $data['month_year'],
                'base_salary' => $baseSalary,
                'worked_days' => $workedDays,
                'total_days_in_month' => $daysInMonth,
                'unpaid_leaves' => $data['unpaid_leaves'] ?? 0,
                'apply_leave_cutoff' => ! empty($data['apply_leave_cutoff']),
                'leave_cutoff_amount' => $leaveCutoffAmount,
                'advance_adjusted' => $advanceToAdjust,
                'gross_payable' => $grossPayable,
                'net_paid' => $netPaid,
                'payment_method' => $data['payment_method'],
                'reference_no' => $data['reference_no'] ?? null,
                'payment_date' => $data['payment_date'],
                'last_working_date' => $lastWorkingDate?->toDateString(),
                'processed_by' => $userId,
                'notes' => $data['notes'] ?? null,
            ]);

            $voucherNo = DocumentNumberService::assign($settlement, 'voucher_no', 'SAL', $date->format('Ym'));

            // Allocate deduction across pending advances (FIFO)
            $remainingToDeduct = $advanceToAdjust;
            foreach ($pendingAdvances as $advance) {
                if ($remainingToDeduct <= 0) {
                    break;
                }
                $currentAdjusted = (float) ($advance->adjusted_amount ?? 0);
                $advanceBalance = max(0.0, (float) $advance->amount - $currentAdjusted);
                if ($advanceBalance <= 0) {
                    continue;
                }

                $deductThis = min($remainingToDeduct, $advanceBalance);
                $newAdjusted = round($currentAdjusted + $deductThis, 2);
                $newStatus = ($newAdjusted >= (float) $advance->amount) ? 'adjusted' : 'partially_adjusted';

                $advance->update([
                    'adjusted_amount' => $newAdjusted,
                    'status' => $newStatus,
                ]);

                $remainingToDeduct = round($remainingToDeduct - $deductThis, 2);
            }

            // Ledger records
            $lastBalance = (float) (StaffLedger::where('staff_id', $staff->id)->latest('id')->value('balance') ?? 0);

            // 1. Credit earned gross salary
            $earnedBalance = $lastBalance + $grossPayable;
            StaffLedger::create([
                'staff_id' => $staff->id,
                'transaction_date' => $data['payment_date'],
                'description' => $data['settlement_type'] === 'resignation_prorated'
                    ? "Resignation Prorated Salary ({$workedDays}/{$daysInMonth} Days)"
                    : "Monthly Salary ({$data['month_year']})",
                'type' => 'credit',
                'amount' => $grossPayable,
                'balance' => $earnedBalance,
                'reference_type' => StaffSalarySettlement::class,
                'reference_id' => $settlement->id,
            ]);

            // 2. Debit disbursed net salary
            $finalBalance = $earnedBalance - $netPaid;
            StaffLedger::create([
                'staff_id' => $staff->id,
                'transaction_date' => $data['payment_date'],
                'description' => "Salary Disbursed ({$data['payment_method']}) - Voucher: {$voucherNo}".($advanceToAdjust > 0 ? ' (Advance Adjusted: '.number_format($advanceToAdjust, 2).')' : ''),
                'type' => 'debit',
                'amount' => $netPaid,
                'balance' => $finalBalance,
                'reference_type' => StaffSalarySettlement::class,
                'reference_id' => $settlement->id,
            ]);

            if ($isResignation) {
                $this->writeOffRemainingAdvances($staff, $settlement, $finalBalance);

                if (! $hasLeft) {
                    $staff->update(['status' => 'resigned']);
                }
            }

            return $settlement;
        });
    }

    /**
     * A leaving employee's final pay may not cover their advances. The cash already left
     * when the advance was issued (and was counted then), so the rest is written off here
     * instead of staying outstanding forever.
     */
    protected function writeOffRemainingAdvances(Staff $staff, StaffSalarySettlement $settlement, float $balance): void
    {
        $remaining = StaffSalaryAdvance::where('staff_id', $staff->id)
            ->whereIn('status', ['pending_adjustment', 'partially_adjusted'])
            ->get();

        $total = 0.0;
        foreach ($remaining as $advance) {
            $left = $advance->remaining_amount;
            if ($left <= 0) {
                continue;
            }

            $advance->update(['written_off_amount' => $left, 'status' => 'written_off']);
            $total += $left;
        }

        if ($total > 0) {
            StaffLedger::create([
                'staff_id' => $staff->id,
                'transaction_date' => $settlement->payment_date,
                'description' => "Unrecovered advance written off on leaving - Voucher: {$settlement->voucher_no}",
                'type' => 'credit',
                'amount' => $total,
                'balance' => $balance + $total,
                'reference_type' => StaffSalarySettlement::class,
                'reference_id' => $settlement->id,
            ]);
        }
    }

    /**
     * Reverse a salary payment made in error. Only a staff member's latest settlement can be
     * reversed, so advance recoveries and the running ledger unwind in the right order.
     */
    public function reverseSettlement(StaffSalarySettlement $settlement, string $reason, int $userId): void
    {
        DB::transaction(function () use ($settlement, $reason, $userId) {
            $latestId = StaffSalarySettlement::where('staff_id', $settlement->staff_id)
                ->lockForUpdate()
                ->orderByDesc('payment_date')
                ->orderByDesc('id')
                ->value('id');

            if ($latestId !== $settlement->id) {
                throw ValidationException::withMessages([
                    'void_reason' => 'Only the most recent salary payment of this staff member can be reversed. Reverse the later ones first.',
                ]);
            }

            $staff = $settlement->staff;

            // Undo a leaving write-off first, then give back the recovered advance (latest first)
            if ($settlement->settlement_type === 'resignation_prorated') {
                StaffSalaryAdvance::where('staff_id', $staff->id)
                    ->where('status', 'written_off')
                    ->get()
                    ->each(fn (StaffSalaryAdvance $advance) => $advance->update([
                        'written_off_amount' => 0,
                        'status' => (float) $advance->adjusted_amount > 0 ? 'partially_adjusted' : 'pending_adjustment',
                    ]));

                if ($staff->status === 'resigned') {
                    $staff->update(['status' => 'active']);
                }
            }

            $toRestore = (float) $settlement->advance_adjusted;
            $adjusted = StaffSalaryAdvance::where('staff_id', $staff->id)
                ->where('adjusted_amount', '>', 0)
                ->orderByDesc('issued_date')
                ->orderByDesc('id')
                ->get();

            foreach ($adjusted as $advance) {
                if ($toRestore <= 0) {
                    break;
                }

                $giveBack = min($toRestore, (float) $advance->adjusted_amount);
                $newAdjusted = round((float) $advance->adjusted_amount - $giveBack, 2);

                $advance->update([
                    'adjusted_amount' => $newAdjusted,
                    'written_off_amount' => 0,
                    'status' => $newAdjusted > 0 ? 'partially_adjusted' : 'pending_adjustment',
                ]);

                $toRestore = round($toRestore - $giveBack, 2);
            }

            // Mirror entries in the staff ledger so its running balance stays correct
            $balance = (float) (StaffLedger::where('staff_id', $staff->id)->latest('id')->value('balance') ?? 0);
            $writtenOff = (float) StaffLedger::where('reference_type', StaffSalarySettlement::class)
                ->where('reference_id', $settlement->id)
                ->where('description', 'like', 'Unrecovered advance written off%')
                ->sum('amount');

            $balance -= (float) $settlement->gross_payable + $writtenOff;
            StaffLedger::create([
                'staff_id' => $staff->id,
                'transaction_date' => now()->toDateString(),
                'description' => "Reversal of salary earned - Voucher: {$settlement->voucher_no} ({$reason})",
                'type' => 'debit',
                'amount' => (float) $settlement->gross_payable + $writtenOff,
                'balance' => $balance,
                'reference_type' => StaffSalarySettlement::class,
                'reference_id' => $settlement->id,
            ]);

            $balance += (float) $settlement->net_paid;
            StaffLedger::create([
                'staff_id' => $staff->id,
                'transaction_date' => now()->toDateString(),
                'description' => "Reversal of salary disbursed - Voucher: {$settlement->voucher_no}",
                'type' => 'credit',
                'amount' => (float) $settlement->net_paid,
                'balance' => $balance,
                'reference_type' => StaffSalarySettlement::class,
                'reference_id' => $settlement->id,
            ]);

            $settlement->update(['voided_by' => $userId, 'void_reason' => $reason]);
            $settlement->delete();
        });
    }
}
