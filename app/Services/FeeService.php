<?php

namespace App\Services;

use App\Models\FeeInvoice;
use App\Models\FeeInvoiceItem;
use App\Models\FeePayment;
use App\Models\FeeStructure;
use App\Models\Student;
use App\Models\StudentFeeProfile;
use App\Models\StudentFine;
use App\Models\SystemSetting;
use Carbon\Carbon;
use Exception;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class FeeService
{
    /**
     * Save a principal-approved discount / personal fee profile for a student.
     *
     * A base fee that differs from the class's standard monthly total is stored as a custom
     * rate; otherwise the profile keeps following the class fee structure, so later changes
     * to the structure reach the student. Locked once the session has received money.
     */
    public function saveStudentFeeProfile(
        int $studentId,
        int $classId,
        string $sessionYear,
        float $baseMonthlyFee,
        float $monthlyDiscount = 0,
        bool $waiveAdmissionFee = false,
        ?string $reason = null,
        ?int $approvedById = null
    ): StudentFeeProfile {
        return DB::transaction(function () use (
            $studentId,
            $classId,
            $sessionYear,
            $baseMonthlyFee,
            $monthlyDiscount,
            $waiveAdmissionFee,
            $reason,
            $approvedById
        ) {
            if ($this->isFeeProfileLocked($studentId, $sessionYear)) {
                throw new Exception('Discount cannot be modified after payments have been processed for this session.');
            }

            $classTotal = $this->classMonthlyFees($classId, $sessionYear)['total'];
            $hasCustomRate = $this->isCustomRate($baseMonthlyFee, $classTotal, $classTotal <= 0);

            return StudentFeeProfile::updateOrCreate(
                [
                    'student_id' => $studentId,
                    'session_year' => $sessionYear,
                ],
                [
                    'school_class_id' => $classId,
                    'base_monthly_fee' => $baseMonthlyFee,
                    'has_custom_rate' => $hasCustomRate,
                    'monthly_discount' => $monthlyDiscount,
                    'net_monthly_fee' => max(0, $baseMonthlyFee - $monthlyDiscount),
                    'waive_admission_fee' => $waiveAdmissionFee,
                    'discount_reason' => $reason,
                    'approved_by' => $approvedById,
                ]
            );
        });
    }

    /**
     * A student's fee profile is locked once any invoice of the session holds money.
     * Voided payments reduce `paid_amount`, so a voided session unlocks again.
     */
    public function isFeeProfileLocked(int $studentId, string $sessionYear): bool
    {
        return FeeInvoice::where('student_id', $studentId)
            ->where('session_year', $sessionYear)
            ->where('paid_amount', '>', 0)
            ->exists();
    }

    /**
     * Whether a base fee is a hand-set custom rate rather than the class's standard total.
     * With no class structure set up yet, a positive base only counts as custom when the
     * caller says so (an explicit edit), never for an automatic snapshot.
     */
    public function isCustomRate(float $baseMonthlyFee, float $classMonthlyTotal, bool $treatAsCustomWithoutStructure = false): bool
    {
        if ($classMonthlyTotal <= 0) {
            return $treatAsCustomWithoutStructure && $baseMonthlyFee > 0;
        }

        return abs($baseMonthlyFee - $classMonthlyTotal) > 0.009;
    }

    /**
     * Resolve the academic session invoices belong to. The configured current session
     * (e.g. "2026-2027") is authoritative so invoices, fee structures and fee profiles agree.
     */
    public function resolveSessionYear(): string
    {
        return SystemSetting::currentSessionYear();
    }

    /**
     * Generate one invoice per active student of a class/section for a month.
     *
     * Each invoice bills only the month's own charges (recurring heads, once-per-session
     * one-time heads such as admission, and bundled fines). Older unpaid invoices keep their
     * own balance; `previous_arrears` is an informational snapshot and is never added to the
     * invoice total, so outstanding balances are not counted twice.
     *
     * Pass `student_id` to bill a single student (e.g. a mid-month admission). Year-end fines are
     * only bundled when `include_year_end_fines` is set; monthly fines are always bundled.
     *
     * @param  array{school_class_id: int|string, section_id?: int|string|null, student_id?: int|string|null, month: string, issue_date: string, due_date: string, include_year_end_fines?: bool}  $data
     * @return array{generated: int, skipped: array<int, string>, already_invoiced: int}
     */
    public function generateBulkInvoices(array $data): array
    {
        try {
            return Cache::lock('fee-invoice-generation', 300)->block(15, fn () => $this->generateInvoicesUnlocked($data));
        } catch (LockTimeoutException) {
            throw ValidationException::withMessages([
                'month' => 'Invoices are already being generated. Wait a moment and try again.',
            ]);
        }
    }

    /**
     * Invoice generation itself; callers hold the generation lock so a double click or two
     * open tabs cannot bill the same student and month twice.
     *
     * @param  array{school_class_id: int|string, section_id?: int|string|null, student_id?: int|string|null, month: string, issue_date: string, due_date: string, include_year_end_fines?: bool}  $data
     * @return array{generated: int, skipped: array<int, string>, already_invoiced: int}
     */
    protected function generateInvoicesUnlocked(array $data): array
    {
        $classId = (int) $data['school_class_id'];
        $sectionId = ! empty($data['section_id']) ? (int) $data['section_id'] : null;
        $studentId = ! empty($data['student_id']) ? (int) $data['student_id'] : null;
        $fineModes = ! empty($data['include_year_end_fines']) ? ['monthly', 'year_end'] : ['monthly'];
        $month = $data['month'];
        $issueDate = $data['issue_date'];
        $dueDate = $data['due_date'];
        $sessionYear = $this->resolveSessionYear();
        $monthOrder = $this->resolveMonthOrder($month, $issueDate);

        $classStructure = FeeStructure::with('feeHead')
            ->where('school_class_id', $classId)
            ->where('session_year', $sessionYear)
            ->get();

        $students = Student::where('status', 'active')
            ->whereHas('current_enrollment', function ($q) use ($classId, $sectionId) {
                $q->where('school_class_id', $classId);
                if ($sectionId) {
                    $q->where('section_id', $sectionId);
                }
            })
            ->when($studentId, fn ($q) => $q->whereKey($studentId))
            ->with('current_enrollment')
            ->get();

        $generated = 0;
        $alreadyInvoicedCount = 0;
        $skipped = [];

        foreach ($students as $student) {
            $created = DB::transaction(function () use ($student, $classStructure, $sessionYear, $month, $monthOrder, $issueDate, $dueDate, $classId, $sectionId, $fineModes) {
                $alreadyInvoiced = FeeInvoice::where('student_id', $student->id)
                    ->where('month', $month)
                    ->where('session_year', $sessionYear)
                    ->exists();

                if ($alreadyInvoiced) {
                    return null;
                }

                $profile = StudentFeeProfile::with('items.feeHead')
                    ->where('student_id', $student->id)
                    ->where('session_year', $sessionYear)
                    ->first();

                $items = $this->buildInvoiceItems($student, $profile, $classStructure, $sessionYear);

                if ($items->isEmpty() && ! $profile) {
                    return false;
                }

                $subtotal = (float) $items->sum('amount');
                $discount = min($subtotal, (float) ($profile?->monthly_discount ?? 0));

                $fines = StudentFine::where('student_id', $student->id)
                    ->where('status', 'unpaid')
                    ->whereIn('collection_mode', $fineModes)
                    ->whereNull('fee_invoice_id')
                    ->get();
                $totalFines = (float) $fines->sum('amount');

                $previousArrears = (float) FeeInvoice::where('student_id', $student->id)
                    ->where('due_amount', '>', 0)
                    ->sum('due_amount');

                $totalAmount = round($subtotal - $discount + $totalFines, 2);

                $invoice = FeeInvoice::create([
                    'invoice_no' => DocumentNumberService::placeholder(),
                    'student_id' => $student->id,
                    'school_class_id' => $student->current_enrollment?->school_class_id ?? $classId,
                    'section_id' => $student->current_enrollment?->section_id ?? $sectionId,
                    'month' => $month,
                    'month_order' => $monthOrder,
                    'session_year' => $sessionYear,
                    'issue_date' => $issueDate,
                    'due_date' => $dueDate,
                    'subtotal' => $subtotal,
                    'discount' => $discount,
                    'previous_arrears' => $previousArrears,
                    'fine' => $totalFines,
                    'total_amount' => $totalAmount,
                    'paid_amount' => 0,
                    'due_amount' => $totalAmount,
                    'status' => $totalAmount > 0 ? 'unpaid' : 'paid',
                ]);

                DocumentNumberService::assign($invoice, 'invoice_no', 'INV', Carbon::parse($issueDate)->format('Ym'));

                foreach ($items as $item) {
                    FeeInvoiceItem::create(['fee_invoice_id' => $invoice->id, ...$item]);
                }

                foreach ($fines as $fine) {
                    $fine->update(['fee_invoice_id' => $invoice->id, 'status' => 'invoiced']);

                    FeeInvoiceItem::create([
                        'fee_invoice_id' => $invoice->id,
                        'fee_head_id' => null,
                        'title' => ucfirst($fine->fine_type).' Fine: '.$fine->reason,
                        'amount' => $fine->amount,
                    ]);
                }

                return true;
            });

            if ($created === true) {
                $generated++;
            } elseif ($created === false) {
                $skipped[] = $student->full_name;
            } else {
                $alreadyInvoicedCount++;
            }
        }

        return ['generated' => $generated, 'skipped' => $skipped, 'already_invoiced' => $alreadyInvoicedCount];
    }

    /**
     * Build the fee lines for one student's monthly invoice.
     *
     * Recurring heads are billed every month; one-time heads (e.g. admission) only once per
     * session; optional heads are never billed automatically. A profile flagged
     * `has_custom_rate` bills its `base_monthly_fee` as one custom-rate line; every other
     * student is billed the class's current recurring lines.
     *
     * @param  Collection<int, FeeStructure>  $classStructure
     * @return Collection<int, array{fee_head_id: int|null, title: string, amount: float}>
     */
    protected function buildInvoiceItems(Student $student, ?StudentFeeProfile $profile, Collection $classStructure, string $sessionYear): Collection
    {
        $items = collect();

        $recurring = $classStructure->filter(fn ($s) => $s->feeHead?->type === 'recurring' && (float) $s->amount > 0);
        $hasCustomRate = (bool) $profile?->has_custom_rate;

        if ($hasCustomRate) {
            if ((float) $profile->base_monthly_fee > 0) {
                $items->push([
                    'fee_head_id' => null,
                    'title' => 'Monthly Fee (custom rate)',
                    'amount' => (float) $profile->base_monthly_fee,
                ]);
            }
        } else {
            foreach ($recurring as $structure) {
                $items->push([
                    'fee_head_id' => $structure->fee_head_id,
                    'title' => $structure->feeHead->title,
                    'amount' => (float) $structure->amount,
                ]);
            }
        }

        $alreadyBilledHeadIds = FeeInvoiceItem::whereNotNull('fee_head_id')
            ->whereHas('invoice', fn ($q) => $q->where('student_id', $student->id)->where('session_year', $sessionYear))
            ->pluck('fee_head_id')
            ->all();

        $oneTimeStructures = $classStructure->filter(fn ($s) => $s->feeHead?->type === 'one_time')->keyBy('fee_head_id');
        $oneTimeOverrides = $profile?->items?->keyBy('fee_head_id') ?? collect();
        $oneTimeHeads = $oneTimeStructures->keys()->merge(
            $oneTimeOverrides->filter(fn ($item) => $item->feeHead?->type === 'one_time')->keys()
        )->unique();

        foreach ($oneTimeHeads as $headId) {
            if (in_array($headId, $alreadyBilledHeadIds)) {
                continue;
            }

            $head = $oneTimeStructures->get($headId)?->feeHead ?? $oneTimeOverrides->get($headId)?->feeHead;
            $isAdmission = str_contains(strtolower((string) $head?->title), 'admission');

            if ($isAdmission && $profile?->waive_admission_fee) {
                continue;
            }

            $amount = (float) ($oneTimeOverrides->get($headId)?->amount ?? $oneTimeStructures->get($headId)?->amount ?? 0);

            if ($amount > 0) {
                $items->push([
                    'fee_head_id' => $headId,
                    'title' => $head?->title ?? 'One-Time Fee',
                    'amount' => $amount,
                ]);
            }
        }

        return $items;
    }

    /**
     * Month number for display/sorting: taken from the month name when given ("September"),
     * otherwise from the issue date.
     */
    protected function resolveMonthOrder(string $month, string $issueDate): int
    {
        $names = ['january', 'february', 'march', 'april', 'may', 'june', 'july', 'august', 'september', 'october', 'november', 'december'];

        foreach ($names as $index => $name) {
            if (str_contains(strtolower($month), $name)) {
                return $index + 1;
            }
        }

        return (int) Carbon::parse($issueDate)->format('n');
    }

    /**
     * The class's standard monthly (recurring) fee lines for a session.
     *
     * @return array{session_year: string, lines: array<int, array{title: string, amount: float}>, total: float}
     */
    public function classMonthlyFees(int $classId, ?string $sessionYear = null): array
    {
        $sessionYear ??= $this->resolveSessionYear();

        $lines = FeeStructure::with('feeHead')
            ->where('school_class_id', $classId)
            ->where('session_year', $sessionYear)
            ->whereHas('feeHead', fn ($q) => $q->where('type', 'recurring'))
            ->where('amount', '>', 0)
            ->get()
            ->map(fn (FeeStructure $s) => ['title' => $s->feeHead->title, 'amount' => (float) $s->amount])
            ->values()
            ->all();

        return [
            'session_year' => $sessionYear,
            'lines' => $lines,
            'total' => round((float) collect($lines)->sum('amount'), 2),
        ];
    }

    /**
     * Total unpaid balance of a student across all invoices.
     */
    public function outstandingBalance(int $studentId): float
    {
        return (float) FeeInvoice::where('student_id', $studentId)->where('due_amount', '>', 0)->sum('due_amount');
    }

    /**
     * Record a payment and allocate it to invoices.
     *
     * When `invoice_id` is given that invoice is settled first; any remainder (and payments
     * without a target) clear the oldest unpaid invoices first. A payment larger than the
     * student's outstanding balance is rejected instead of being silently lost.
     *
     * @param  array{student_id: int, amount_paid: float|string, payment_date: string, payment_method: string, transaction_reference?: string|null, note?: string|null, invoice_id?: int|null}  $data
     */
    public function processPayment(array $data, int $collectorId): FeePayment
    {
        return DB::transaction(function () use ($data, $collectorId) {
            $amount = round((float) $data['amount_paid'], 2);

            $unpaidInvoices = FeeInvoice::where('student_id', $data['student_id'])
                ->where('due_amount', '>', 0)
                ->orderBy('issue_date')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $outstanding = round((float) $unpaidInvoices->sum('due_amount'), 2);

            if ($amount > $outstanding) {
                throw ValidationException::withMessages([
                    'amount_paid' => 'The amount exceeds the student\'s outstanding balance of '.number_format($outstanding, 2).'.',
                ]);
            }

            if (! empty($data['invoice_id'])) {
                $unpaidInvoices = $unpaidInvoices->sortBy(fn (FeeInvoice $invoice) => $invoice->id === (int) $data['invoice_id'] ? 0 : 1)->values();
            }

            $payment = FeePayment::create([
                'receipt_no' => DocumentNumberService::placeholder(),
                'student_id' => $data['student_id'],
                'received_by' => $collectorId,
                'amount_paid' => $amount,
                'payment_date' => $data['payment_date'],
                'payment_method' => $data['payment_method'],
                'transaction_reference' => $data['transaction_reference'] ?? null,
                'note' => $data['note'] ?? null,
            ]);

            DocumentNumberService::assign($payment, 'receipt_no', 'REC', Carbon::parse($data['payment_date'])->format('Ym'));

            $remaining = $amount;

            foreach ($unpaidInvoices as $invoice) {
                if ($remaining <= 0) {
                    break;
                }

                $allocation = round(min($remaining, (float) $invoice->due_amount), 2);
                $newPaid = round((float) $invoice->paid_amount + $allocation, 2);
                $newDue = round((float) $invoice->total_amount - $newPaid, 2);

                $invoice->update([
                    'paid_amount' => $newPaid,
                    'due_amount' => max(0, $newDue),
                    'status' => $newDue <= 0 ? 'paid' : 'partially_paid',
                ]);

                StudentFeeProfile::where('student_id', $data['student_id'])
                    ->where('session_year', $invoice->session_year)
                    ->update(['is_locked' => true]);

                $payment->invoices()->attach($invoice->id, ['amount_allocated' => $allocation]);

                if ($newDue <= 0) {
                    $this->settleInvoicedFines($invoice, $payment, $collectorId);
                }

                $remaining = round($remaining - $allocation, 2);
            }

            return $payment;
        });
    }

    /**
     * Mark fines bundled into a fully paid invoice as paid. Their money is already counted
     * in the fee payment, so reports must not count `fee_invoice_id` fines a second time.
     */
    protected function settleInvoicedFines(FeeInvoice $invoice, FeePayment $payment, int $collectorId): void
    {
        StudentFine::where('fee_invoice_id', $invoice->id)
            ->where('status', 'invoiced')
            ->get()
            ->each(fn (StudentFine $fine) => $fine->update([
                'status' => 'paid',
                'paid_amount' => $fine->amount,
                'paid_date' => $payment->payment_date,
                'payment_method' => $payment->payment_method,
                'receipt_no' => $payment->receipt_no,
                'collected_by' => $collectorId,
            ]));
    }

    /**
     * Void a payment: take its allocations back off every invoice, re-open fines that were
     * settled through those invoices, and soft delete the payment so all totals drop it.
     */
    public function voidPayment(FeePayment $payment, string $reason, int $userId): void
    {
        DB::transaction(function () use ($payment, $reason, $userId) {
            $invoices = $payment->invoices()->withTrashed()->lockForUpdate()->get();

            foreach ($invoices as $invoice) {
                $allocated = (float) $invoice->pivot->amount_allocated;
                $newPaid = round(max(0, (float) $invoice->paid_amount - $allocated), 2);
                $newDue = round((float) $invoice->total_amount - $newPaid, 2);

                $invoice->update([
                    'paid_amount' => $newPaid,
                    'due_amount' => max(0, $newDue),
                    'status' => $newDue <= 0 ? 'paid' : ($newPaid > 0 ? 'partially_paid' : 'unpaid'),
                ]);

                if ($newDue > 0) {
                    StudentFine::where('fee_invoice_id', $invoice->id)
                        ->where('status', 'paid')
                        ->update([
                            'status' => 'invoiced',
                            'paid_amount' => 0,
                            'paid_date' => null,
                            'payment_method' => null,
                            'receipt_no' => null,
                            'collected_by' => null,
                        ]);
                }
            }

            $payment->update(['voided_by' => $userId, 'void_reason' => $reason]);
            $payment->delete();
        });
    }

    /**
     * Waive a fine that is billed on an invoice: its line comes off the invoice and the
     * invoice total and balance drop by the fine. Only possible while the invoice's unpaid
     * balance still covers the fine, so money already received is never touched.
     */
    public function waiveInvoicedFine(StudentFine $fine, string $reason): void
    {
        DB::transaction(function () use ($fine, $reason) {
            $invoice = FeeInvoice::whereKey($fine->fee_invoice_id)->lockForUpdate()->first();

            if (! $invoice) {
                $fine->update(['status' => 'waived', 'fee_invoice_id' => null, 'waived_reason' => $reason]);

                return;
            }

            $amount = round((float) $fine->amount, 2);

            if ((float) $invoice->due_amount + 0.009 < $amount) {
                throw ValidationException::withMessages([
                    'waived_reason' => "Invoice {$invoice->invoice_no} has only ".number_format((float) $invoice->due_amount, 2).' unpaid, less than this fine. Void its payment first to waive the fine.',
                ]);
            }

            FeeInvoiceItem::where('fee_invoice_id', $invoice->id)
                ->whereNull('fee_head_id')
                ->where('title', ucfirst($fine->fine_type).' Fine: '.$fine->reason)
                ->where('amount', $fine->amount)
                ->orderBy('id')
                ->first()
                ?->delete();

            $newTotal = round(max(0, (float) $invoice->total_amount - $amount), 2);
            $newDue = round(max(0, $newTotal - (float) $invoice->paid_amount), 2);

            $invoice->update([
                'fine' => round(max(0, (float) $invoice->fine - $amount), 2),
                'total_amount' => $newTotal,
                'due_amount' => $newDue,
                'status' => $newDue <= 0 ? 'paid' : ((float) $invoice->paid_amount > 0 ? 'partially_paid' : 'unpaid'),
            ]);

            $fine->update(['status' => 'waived', 'fee_invoice_id' => null, 'waived_reason' => $reason]);

            $lastPayment = $invoice->payments()->latest('payment_date')->latest('id')->first();

            if ($newDue <= 0 && $lastPayment) {
                $this->settleInvoicedFines($invoice, $lastPayment, (int) $lastPayment->received_by);
            }
        });
    }

    /**
     * Cancel an invoice that has received no money. Its fines go back to unpaid so they can
     * be billed again, and the soft-deleted invoice drops out of balances and duplicate checks.
     */
    public function cancelInvoice(FeeInvoice $invoice, string $reason, int $userId): void
    {
        DB::transaction(function () use ($invoice, $reason, $userId) {
            $invoice = FeeInvoice::whereKey($invoice->id)->lockForUpdate()->firstOrFail();

            if ((float) $invoice->paid_amount > 0 || $invoice->payments()->exists()) {
                throw ValidationException::withMessages([
                    'cancel_reason' => 'This invoice has payments. Void those payments before cancelling it.',
                ]);
            }

            StudentFine::where('fee_invoice_id', $invoice->id)
                ->where('status', 'invoiced')
                ->update(['status' => 'unpaid', 'fee_invoice_id' => null]);

            $invoice->update(['cancelled_by' => $userId, 'cancel_reason' => $reason]);
            $invoice->delete();
        });
    }
}
