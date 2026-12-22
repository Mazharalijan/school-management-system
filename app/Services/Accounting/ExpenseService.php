<?php

namespace App\Services\Accounting;

use App\Models\ExamPaperExpense;
use App\Models\ExamPaperFee;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\FeePayment;
use App\Models\StaffSalaryAdvance;
use App\Models\StaffSalarySettlement;
use App\Models\StudentFine;
use App\Models\SystemSetting;
use Carbon\Carbon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator as LengthAwarePaginatorContract;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Pagination\LengthAwarePaginator;

class ExpenseService
{
    /**
     * Unified cash ledger built from the same sources and rules as the P&L: fee receipts,
     * standalone fine collections (when fines are part of the financial flow), exam paper
     * fees, operating expenses, exam paper expenses, salary settlements and advances.
     * Expenses that are not yet paid, voided fee receipts and reversed salary payments are
     * listed but excluded from the totals, as in the P&L.
     *
     * @param  array<string, mixed>  $filters
     * @return array{paginator: LengthAwarePaginatorContract, summary: array<string, mixed>}
     */
    public function getFinancialLedger(array $filters = [], int $perPage = 15): array
    {
        $startDate = ! empty($filters['start_date']) ? $filters['start_date'] : null;
        $endDate = ! empty($filters['end_date']) ? Carbon::parse($filters['end_date'])->endOfDay()->format('Y-m-d H:i:s') : null;
        $search = ! empty($filters['search']) ? trim($filters['search']) : null;
        $type = ! empty($filters['type']) ? $filters['type'] : 'all'; // all | incoming | outgoing | operating | payroll | exam_papers
        $categoryId = ! empty($filters['category_id']) ? $filters['category_id'] : null;
        $paymentMethod = ! empty($filters['payment_method']) ? $filters['payment_method'] : null;
        $includeFines = (bool) (SystemSetting::first()?->include_fines_in_financial_flow ?? true);

        $wants = fn (array $types): bool => in_array($type, ['all', ...$types], true);
        $inPeriod = fn (string $column) => fn ($q) => $q->whereBetween($column, [$startDate, $endDate]);
        $hasPeriod = $startDate && $endDate;
        $studentSearch = fn ($q) => $q->where('first_name', 'like', "%{$search}%")
            ->orWhere('last_name', 'like', "%{$search}%")
            ->orWhere('admission_number', 'like', "%{$search}%");
        $staffSearch = fn ($q) => $q->where('first_name', 'like', "%{$search}%")
            ->orWhere('last_name', 'like', "%{$search}%")
            ->orWhere('employee_id', 'like', "%{$search}%");
        $dateOf = fn ($value): ?string => $value ? Carbon::parse($value)->format('Y-m-d') : null;

        $row = function (array $attributes) {
            $amount = (float) $attributes['amount'];
            $counts = $attributes['counts_in_totals'] ?? true;

            return array_merge([
                'counts_in_totals' => $counts,
                'can_edit' => false,
                'can_reverse' => false,
                'reference_no' => null,
                'notes' => null,
                'party_subtitle' => null,
            ], $attributes, [
                'amount' => $amount,
                'signed_amount' => $attributes['direction'] === 'in' ? $amount : -$amount,
            ]);
        };

        $voidNote = fn ($model): string => 'Voided: '.($model->void_reason ?: 'no reason recorded')
            .($model->voider?->name ? ' (by '.$model->voider->name.')' : '');

        $withoutCategory = empty($categoryId);

        /**
         * Each source lists its records cheaply first (for sorting and totals); related
         * models are loaded and rows built only for the page that is shown.
         *
         * @var array<string, array{prefix: string, query: Builder, relations: array<int, string>, date: string, amount: string, direction: string, counts: \Closure, build: \Closure}> $sources
         */
        $sources = [];

        // Inflow: fee receipts. Voided receipts stay listed for the audit trail, outside the totals.
        if ($wants(['incoming']) && $withoutCategory) {
            $sources['fee_payment'] = [
                'prefix' => 'fee_',
                'query' => FeePayment::withTrashed()
                    ->when($hasPeriod, $inPeriod('payment_date'))
                    ->when($paymentMethod, fn ($q) => $q->where('payment_method', $paymentMethod))
                    ->when($search, fn ($q) => $q->where(fn ($sub) => $sub->where('receipt_no', 'like', "%{$search}%")
                        ->orWhere('transaction_reference', 'like', "%{$search}%")
                        ->orWhere('note', 'like', "%{$search}%")
                        ->orWhereHas('student', $studentSearch))),
                'relations' => ['student.current_enrollment.school_class', 'receiver', 'voider'],
                'date' => 'payment_date',
                'amount' => 'amount_paid',
                'direction' => 'in',
                'counts' => fn (FeePayment $fee) => ! $fee->trashed(),
                'build' => function (FeePayment $fee) use ($row, $dateOf, $voidNote) {
                    $student = $fee->student;
                    $className = $student?->current_enrollment?->school_class?->name;
                    $voided = $fee->trashed();

                    return $row(array_merge([
                        'id' => 'fee_'.$fee->id,
                        'source_id' => $fee->id,
                        'source_type' => 'fee_payment',
                        'voucher_no' => $fee->receipt_no,
                        'direction' => 'in',
                        'type_label' => 'Fee Receipt',
                        'title' => 'Fee Collection: '.($student ? $student->full_name.($className ? " ({$className})" : '') : 'Student Fee'),
                        'category' => ['id' => 'fee_collection', 'name' => 'Fee Collection', 'badge_color' => 'emerald'],
                        'party' => $student?->full_name ?? 'Student',
                        'party_subtitle' => $student ? 'Adm: '.$student->admission_number.($className ? ' • '.$className : '') : null,
                        'date' => $dateOf($fee->payment_date),
                        'payment_method' => $fee->payment_method ?? 'cash',
                        'reference_no' => $fee->transaction_reference,
                        'notes' => $voided ? $voidNote($fee) : $fee->note,
                        'amount' => $fee->amount_paid,
                        'recorded_by' => $fee->receiver?->name ?? 'Accounts Admin',
                        'can_reverse' => ! $voided,
                        'counts_in_totals' => ! $voided,
                    ], $voided ? ['status' => 'voided'] : []));
                },
            ];
        }

        // Inflow: fines collected on their own (fines on an invoice are inside the fee receipt)
        if ($includeFines && $wants(['incoming']) && $withoutCategory) {
            $sources['fine'] = [
                'prefix' => 'fine_',
                'query' => StudentFine::where('status', 'paid')
                    ->whereNull('fee_invoice_id')
                    ->when($hasPeriod, $inPeriod('paid_date'))
                    ->when($paymentMethod, fn ($q) => $q->where('payment_method', $paymentMethod))
                    ->when($search, fn ($q) => $q->where(fn ($sub) => $sub->where('receipt_no', 'like', "%{$search}%")
                        ->orWhere('reason', 'like', "%{$search}%")
                        ->orWhereHas('student', $studentSearch))),
                'relations' => ['student', 'collectedBy'],
                'date' => 'paid_date',
                'amount' => 'paid_amount',
                'direction' => 'in',
                'counts' => fn () => true,
                'build' => fn (StudentFine $fine) => $row([
                    'id' => 'fine_'.$fine->id,
                    'source_id' => $fine->id,
                    'source_type' => 'fine',
                    'voucher_no' => $fine->receipt_no ?? 'FINE-'.$fine->id,
                    'direction' => 'in',
                    'type_label' => 'Fine Collection',
                    'title' => 'Fine: '.$fine->reason,
                    'category' => ['id' => 'fine_collection', 'name' => 'Student Fines', 'badge_color' => 'amber'],
                    'party' => $fine->student?->full_name ?? 'Student',
                    'date' => $dateOf($fine->paid_date),
                    'payment_method' => $fine->payment_method ?? 'cash',
                    'amount' => $fine->paid_amount,
                    'recorded_by' => $fine->collectedBy?->name ?? 'Accounts Admin',
                ]),
            ];
        }

        // Inflow: exam paper fees
        if ($wants(['incoming', 'exam_papers']) && $withoutCategory) {
            $sources['paper_fee'] = [
                'prefix' => 'pfee_',
                'query' => ExamPaperFee::where('status', 'paid')
                    ->when($hasPeriod, $inPeriod('paid_date'))
                    ->when($paymentMethod, fn ($q) => $q->where('payment_method', $paymentMethod))
                    ->when($search, fn ($q) => $q->where(fn ($sub) => $sub->where('receipt_no', 'like', "%{$search}%")
                        ->orWhereHas('student', $studentSearch))),
                'relations' => ['student', 'examSession'],
                'date' => 'paid_date',
                'amount' => 'paid_amount',
                'direction' => 'in',
                'counts' => fn () => true,
                'build' => fn (ExamPaperFee $paperFee) => $row([
                    'id' => 'pfee_'.$paperFee->id,
                    'source_id' => $paperFee->id,
                    'source_type' => 'paper_fee',
                    'voucher_no' => $paperFee->receipt_no ?? 'PMR-'.$paperFee->id,
                    'direction' => 'in',
                    'type_label' => 'Paper Fee',
                    'title' => 'Exam Paper Fee'.($paperFee->examSession ? ': '.$paperFee->examSession->title : ''),
                    'category' => ['id' => 'paper_fee', 'name' => 'Exam Paper Fees', 'badge_color' => 'sky'],
                    'party' => $paperFee->student?->full_name ?? 'Student',
                    'date' => $dateOf($paperFee->paid_date),
                    'payment_method' => $paperFee->payment_method ?? 'cash',
                    'amount' => $paperFee->paid_amount,
                    'recorded_by' => 'Exam Office',
                ]),
            ];
        }

        // Outflow: operating expenses (unpaid ones are listed but not totalled)
        if ($wants(['outgoing', 'operating'])) {
            $sources['expense'] = [
                'prefix' => 'exp_',
                'query' => Expense::query()
                    ->when($hasPeriod, $inPeriod('expense_date'))
                    ->when($categoryId, fn ($q) => $q->where('expense_category_id', $categoryId))
                    ->when($paymentMethod, fn ($q) => $q->where('payment_method', $paymentMethod))
                    ->when($search, fn ($q) => $q->where(fn ($sub) => $sub->where('title', 'like', "%{$search}%")
                        ->orWhere('expense_no', 'like', "%{$search}%")
                        ->orWhere('paid_to', 'like', "%{$search}%")
                        ->orWhere('reference_no', 'like', "%{$search}%")
                        ->orWhere('notes', 'like', "%{$search}%"))),
                'relations' => ['category', 'creator'],
                'date' => 'expense_date',
                'amount' => 'amount',
                'direction' => 'out',
                'counts' => fn (Expense $exp) => $exp->status === 'paid',
                'build' => fn (Expense $exp) => $row([
                    'id' => 'exp_'.$exp->id,
                    'source_id' => $exp->id,
                    'source_type' => 'expense',
                    'voucher_no' => $exp->expense_no,
                    'direction' => 'out',
                    'type_label' => 'Operating Expense',
                    'title' => $exp->title,
                    'category' => ['id' => $exp->expense_category_id, 'name' => $exp->category?->name ?? 'General Expense', 'badge_color' => 'rose'],
                    'party' => $exp->paid_to ?: 'Vendor / Payee',
                    'party_subtitle' => $exp->reference_no ? 'Ref: '.$exp->reference_no : null,
                    'date' => $dateOf($exp->expense_date),
                    'payment_method' => $exp->payment_method ?? 'cash',
                    'reference_no' => $exp->reference_no,
                    'notes' => $exp->notes,
                    'amount' => $exp->amount,
                    'status' => $exp->status,
                    'counts_in_totals' => $exp->status === 'paid',
                    'recorded_by' => $exp->creator?->name ?? 'Finance Admin',
                    'can_edit' => true,
                    'raw' => [
                        'id' => $exp->id,
                        'expense_no' => $exp->expense_no,
                        'expense_category_id' => $exp->expense_category_id,
                        'title' => $exp->title,
                        'amount' => $exp->amount,
                        'expense_date' => $dateOf($exp->expense_date),
                        'payment_method' => $exp->payment_method,
                        'reference_no' => $exp->reference_no,
                        'paid_to' => $exp->paid_to,
                        'notes' => $exp->notes,
                        'status' => $exp->status,
                    ],
                ]),
            ];
        }

        // Outflow: exam paper expenses
        if ($wants(['outgoing', 'exam_papers']) && $withoutCategory) {
            $sources['paper_expense'] = [
                'prefix' => 'pexp_',
                'query' => ExamPaperExpense::query()
                    ->when($hasPeriod, $inPeriod('expense_date'))
                    ->when($paymentMethod, fn ($q) => $q->where('payment_method', $paymentMethod))
                    ->when($search, fn ($q) => $q->where(fn ($sub) => $sub->where('title', 'like', "%{$search}%")
                        ->orWhere('vendor_name', 'like', "%{$search}%")
                        ->orWhere('invoice_bill_no', 'like', "%{$search}%"))),
                'relations' => ['examSession', 'createdBy'],
                'date' => 'expense_date',
                'amount' => 'amount',
                'direction' => 'out',
                'counts' => fn () => true,
                'build' => fn (ExamPaperExpense $paperExpense) => $row([
                    'id' => 'pexp_'.$paperExpense->id,
                    'source_id' => $paperExpense->id,
                    'source_type' => 'paper_expense',
                    'voucher_no' => $paperExpense->invoice_bill_no ?: 'PEX-'.str_pad((string) $paperExpense->id, 5, '0', STR_PAD_LEFT),
                    'direction' => 'out',
                    'type_label' => 'Paper Expense',
                    'title' => $paperExpense->title,
                    'category' => ['id' => 'paper_expense', 'name' => 'Exam Paper Expenses', 'badge_color' => 'sky'],
                    'party' => $paperExpense->vendor_name ?: 'Vendor',
                    'party_subtitle' => $paperExpense->examSession?->title,
                    'date' => $dateOf($paperExpense->expense_date),
                    'payment_method' => $paperExpense->payment_method ?? 'cash',
                    'notes' => $paperExpense->notes,
                    'amount' => $paperExpense->amount,
                    'recorded_by' => $paperExpense->createdBy?->name ?? 'Exam Office',
                ]),
            ];
        }

        // Outflow: salary settlements. Reversed settlements stay listed, outside the totals.
        if ($wants(['outgoing', 'payroll']) && $withoutCategory) {
            $sources['salary_settlement'] = [
                'prefix' => 'sal_',
                'query' => StaffSalarySettlement::withTrashed()
                    ->when($hasPeriod, $inPeriod('payment_date'))
                    ->when($paymentMethod, fn ($q) => $q->where('payment_method', $paymentMethod))
                    ->when($search, fn ($q) => $q->where(fn ($sub) => $sub->where('voucher_no', 'like', "%{$search}%")
                        ->orWhere('reference_no', 'like', "%{$search}%")
                        ->orWhere('notes', 'like', "%{$search}%")
                        ->orWhere('month_year', 'like', "%{$search}%")
                        ->orWhereHas('staff', $staffSearch))),
                'relations' => ['staff', 'processor', 'voider'],
                'date' => 'payment_date',
                'amount' => 'net_paid',
                'direction' => 'out',
                'counts' => fn (StaffSalarySettlement $sal) => ! $sal->trashed(),
                'build' => function (StaffSalarySettlement $sal) use ($row, $dateOf, $voidNote) {
                    $staff = $sal->staff;
                    $reversed = $sal->trashed();

                    return $row(array_merge([
                        'id' => 'sal_'.$sal->id,
                        'source_id' => $sal->id,
                        'source_type' => 'salary_settlement',
                        'voucher_no' => $sal->voucher_no,
                        'direction' => 'out',
                        'type_label' => 'Staff Payroll',
                        'title' => 'Payroll Settlement: '.($staff ? "{$staff->full_name} ({$sal->month_year})" : "Staff Salary ({$sal->month_year})"),
                        'category' => ['id' => 'staff_payroll', 'name' => 'Staff Payroll', 'badge_color' => 'purple'],
                        'party' => $staff?->full_name ?? 'Staff Member',
                        'party_subtitle' => $staff ? ($staff->designation ?? 'Faculty').' • Emp #'.$staff->employee_id : null,
                        'date' => $dateOf($sal->payment_date),
                        'payment_method' => $sal->payment_method ?? 'bank_transfer',
                        'reference_no' => $sal->reference_no,
                        'notes' => $reversed ? $voidNote($sal) : $sal->notes,
                        'amount' => $sal->net_paid,
                        'recorded_by' => $sal->processor?->name ?? 'Payroll Dept',
                        'can_reverse' => ! $reversed,
                        'counts_in_totals' => ! $reversed,
                    ], $reversed ? ['status' => 'reversed'] : []));
                },
            ];
        }

        // Outflow: salary advances
        if ($wants(['outgoing', 'payroll']) && $withoutCategory) {
            $sources['salary_advance'] = [
                'prefix' => 'adv_',
                'query' => StaffSalaryAdvance::query()
                    ->when($hasPeriod, $inPeriod('issued_date'))
                    ->when($paymentMethod, fn ($q) => $q->where('payment_method', $paymentMethod))
                    ->when($search, fn ($q) => $q->where(fn ($sub) => $sub->where('reason', 'like', "%{$search}%")
                        ->orWhereHas('staff', $staffSearch))),
                'relations' => ['staff', 'issuer'],
                'date' => 'issued_date',
                'amount' => 'amount',
                'direction' => 'out',
                'counts' => fn () => true,
                'build' => function (StaffSalaryAdvance $adv) use ($row, $dateOf) {
                    $staff = $adv->staff;

                    return $row([
                        'id' => 'adv_'.$adv->id,
                        'source_id' => $adv->id,
                        'source_type' => 'salary_advance',
                        'voucher_no' => 'ADV-'.str_pad((string) $adv->id, 5, '0', STR_PAD_LEFT),
                        'direction' => 'out',
                        'type_label' => 'Salary Advance',
                        'title' => 'Salary Advance: '.($staff?->full_name ?? 'Staff Advance'),
                        'category' => ['id' => 'salary_advance', 'name' => 'Salary Advance', 'badge_color' => 'amber'],
                        'party' => $staff?->full_name ?? 'Staff Member',
                        'party_subtitle' => $staff ? ($staff->designation ?? 'Staff').' • Emp #'.$staff->employee_id : null,
                        'date' => $dateOf($adv->issued_date),
                        'payment_method' => $adv->payment_method ?? 'cash',
                        'notes' => $adv->reason,
                        'amount' => $adv->amount,
                        'recorded_by' => $adv->issuer?->name ?? 'Finance Dept',
                    ]);
                },
            ];
        }

        // Phase 1: light entries for sorting and totals (no related models loaded)
        $entries = collect();
        foreach ($sources as $key => $source) {
            foreach ($source['query']->get() as $model) {
                $date = $dateOf($model->{$source['date']});

                $entries->push([
                    'source' => $key,
                    'model' => $model,
                    'direction' => $source['direction'],
                    'amount' => (float) $model->{$source['amount']},
                    'counts' => (bool) ($source['counts'])($model),
                    'sort_key' => ($date ?? '1970-01-01').'_'.$source['prefix'].$model->getKey(),
                ]);
            }
        }

        $counted = $entries->where('counts', true);
        $uncounted = $entries->where('counts', false);

        $totalInflow = round((float) $counted->where('direction', 'in')->sum('amount'), 2);
        $totalOutflow = round((float) $counted->where('direction', 'out')->sum('amount'), 2);

        $sorted = $entries->sortByDesc('sort_key')->values();
        $currentPage = LengthAwarePaginator::resolveCurrentPage('page') ?: 1;
        $pageEntries = $sorted->slice(($currentPage - 1) * $perPage, $perPage)->values();

        // Phase 2: load related models and build rows for the shown page only
        $pageEntries->groupBy('source')->each(function ($group, $key) use ($sources) {
            (new EloquentCollection($group->pluck('model')->all()))->load($sources[$key]['relations']);
        });

        $paginator = new LengthAwarePaginator(
            $pageEntries->map(fn (array $entry) => ($sources[$entry['source']]['build'])($entry['model']))->values(),
            $sorted->count(),
            $perPage,
            $currentPage,
            [
                'path' => LengthAwarePaginator::resolveCurrentPath(),
                'query' => request()->query(),
            ]
        );

        return [
            'paginator' => $paginator,
            'summary' => [
                'total_inflow' => $totalInflow,
                'total_outflow' => $totalOutflow,
                'net_balance' => round($totalInflow - $totalOutflow, 2),
                'inflow_count' => $counted->where('direction', 'in')->count(),
                'outflow_count' => $counted->where('direction', 'out')->count(),
                'uncounted_count' => $uncounted->count(),
                'uncounted_amount' => round((float) $uncounted->sum('amount'), 2),
                'total_count' => $entries->count(),
            ],
        ];
    }

    /**
     * Get paginated ledger or expense items.
     *
     * @param  array<string, mixed>  $filters
     */
    public function getExpenses(array $filters = [], int $perPage = 15): LengthAwarePaginatorContract
    {
        return $this->getFinancialLedger($filters, $perPage)['paginator'];
    }

    /**
     * Store a new expense record.
     *
     * @param  array<string, mixed>  $data
     */
    public function createExpense(array $data, ?int $userId = null): Expense
    {
        $data['created_by'] = $userId;
        $data['status'] = $data['status'] ?? 'paid';

        return Expense::create($data);
    }

    /**
     * Update an existing expense record.
     *
     * @param  array<string, mixed>  $data
     */
    public function updateExpense(Expense $expense, array $data): Expense
    {
        $expense->update($data);

        return $expense->fresh(['category', 'creator']);
    }

    /**
     * Delete an expense record.
     */
    public function deleteExpense(Expense $expense): bool
    {
        return $expense->delete();
    }

    /**
     * Create a new expense category.
     *
     * @param  array<string, mixed>  $data
     */
    public function createCategory(array $data): ExpenseCategory
    {
        if (empty($data['code'])) {
            $slug = strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', $data['name']), 0, 8));
            $data['code'] = 'EXP-'.$slug;
        }

        return ExpenseCategory::create($data);
    }
}
