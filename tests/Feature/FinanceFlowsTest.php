<?php

namespace Tests\Feature;

use App\Models\ExamPaperExpense;
use App\Models\ExamPaperFee;
use App\Models\ExamSession;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\FeeHead;
use App\Models\FeeInvoice;
use App\Models\FeePayment;
use App\Models\FeeStructure;
use App\Models\InventoryCategory;
use App\Models\InventoryItem;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\Staff;
use App\Models\StaffSalaryAdvance;
use App\Models\StaffSalarySettlement;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\StudentFeeProfile;
use App\Models\StudentFine;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\Accounting\ExpenseService;
use App\Services\Accounting\ProfitAndLossService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class FinanceFlowsTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected SchoolClass $class;

    protected Section $section;

    protected FeeHead $tuitionHead;

    protected FeeHead $transportHead;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();

        SystemSetting::create([
            'school_name' => 'Test School',
            'current_session_year' => '2026-2027',
            'include_fines_in_financial_flow' => true,
        ]);

        $this->class = SchoolClass::create(['name' => 'Class 4', 'numeric_value' => 4, 'code' => 'CLS-4']);
        $this->section = Section::create(['school_class_id' => $this->class->id, 'name' => 'A', 'capacity' => 30]);

        $this->tuitionHead = FeeHead::create(['title' => 'Monthly Tuition Fee', 'type' => 'recurring', 'is_active' => true]);
        $this->transportHead = FeeHead::create(['title' => 'Transport Fee', 'type' => 'recurring', 'is_active' => true]);

        FeeStructure::create(['school_class_id' => $this->class->id, 'fee_head_id' => $this->tuitionHead->id, 'amount' => 3000, 'session_year' => '2026-2027']);
        FeeStructure::create(['school_class_id' => $this->class->id, 'fee_head_id' => $this->transportHead->id, 'amount' => 1000, 'session_year' => '2026-2027']);
    }

    protected function student(string $name = 'Ali', string $status = 'active'): Student
    {
        $student = Student::create([
            'admission_number' => 'ADM-'.$name,
            'first_name' => $name,
            'last_name' => 'Khan',
            'guardian_name' => 'Guardian',
            'guardian_relation' => 'Father',
            'guardian_phone' => '03001234567',
            'gender' => 'male',
            'date_of_birth' => '2016-01-01',
            'admission_date' => '2026-04-01',
            'status' => $status,
        ]);

        StudentEnrollment::create([
            'student_id' => $student->id,
            'school_class_id' => $this->class->id,
            'section_id' => $this->section->id,
            'session_year' => '2026-2027',
            'is_current' => true,
        ]);

        return $student;
    }

    protected function staff(float $salary = 31000, string $status = 'active'): Staff
    {
        return Staff::create([
            'first_name' => 'Sana',
            'last_name' => 'Iqbal',
            'father_name' => 'Iqbal Ahmed',
            'date_of_birth' => '1992-02-02',
            'cnic' => '17301-'.random_int(1000000, 9999999).'-1',
            'designation' => 'Teacher',
            'qualification' => 'Master / M.Sc',
            'address' => 'Peshawar',
            'gender' => 'female',
            'joining_date' => '2024-01-01',
            'phone' => '03001111111',
            'email' => 'sana'.random_int(1, 99999).'@example.com',
            'salary' => $salary,
            'status' => $status,
        ]);
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    protected function generate(string $month = 'September', array $extra = []): void
    {
        $this->actingAs($this->user)->post(route('fees.invoices.generate'), array_merge([
            'school_class_id' => $this->class->id,
            'month' => $month,
            'issue_date' => '2026-09-01',
            'due_date' => '2026-09-10',
        ], $extra))->assertSessionHasNoErrors();
    }

    protected function pay(FeeInvoice $invoice, float $amount, string $date = '2026-09-05'): FeePayment
    {
        $this->actingAs($this->user)->post(route('fees.invoices.collect', $invoice->id), [
            'amount_paid' => $amount,
            'payment_date' => $date,
            'payment_method' => 'cash',
        ])->assertSessionHasNoErrors();

        return FeePayment::latest('id')->firstOrFail();
    }

    protected function fine(Student $student, string $mode, float $amount = 500): StudentFine
    {
        return StudentFine::create([
            'student_id' => $student->id,
            'school_class_id' => $this->class->id,
            'fine_type' => 'discipline',
            'collection_mode' => $mode,
            'amount' => $amount,
            'paid_amount' => 0,
            'reason' => 'Late arrival',
            'fine_date' => '2026-09-01',
            'status' => 'unpaid',
        ]);
    }

    // --- Fees ------------------------------------------------------------

    public function test_discount_profile_keeps_every_class_fee_line_and_applies_discount(): void
    {
        $student = $this->student();

        $this->actingAs($this->user)->getJson(route('fees.student-profile.context', $student->id))
            ->assertOk()
            ->assertJsonPath('class_monthly_total', 4000)
            ->assertJsonPath('session_year', '2026-2027');

        StudentFeeProfile::create([
            'student_id' => $student->id,
            'school_class_id' => $this->class->id,
            'session_year' => '2026-2027',
            'base_monthly_fee' => 4000,
            'monthly_discount' => 500,
            'net_monthly_fee' => 3500,
        ]);

        $this->generate();

        $invoice = FeeInvoice::where('student_id', $student->id)->firstOrFail();
        $this->assertEqualsCanonicalizing(['Monthly Tuition Fee', 'Transport Fee'], $invoice->items->pluck('title')->all());
        $this->assertEquals(3500, (float) $invoice->total_amount);
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    protected function saveProfile(Student $student, float $baseFee, array $extra = []): void
    {
        $this->actingAs($this->user)->post(route('fees.student-profile.store'), array_merge([
            'student_id' => $student->id,
            'school_class_id' => $this->class->id,
            'session_year' => '2026-2027',
            'base_monthly_fee' => $baseFee,
            'monthly_discount' => 0,
        ], $extra))->assertSessionHasNoErrors();
    }

    public function test_custom_rate_profile_bills_one_custom_line(): void
    {
        $student = $this->student();
        $this->saveProfile($student, 2500);

        $this->assertTrue(StudentFeeProfile::firstOrFail()->has_custom_rate);

        $this->generate();

        $invoice = FeeInvoice::where('student_id', $student->id)->firstOrFail();
        $this->assertSame(['Monthly Fee (custom rate)'], $invoice->items->pluck('title')->all());
        $this->assertEquals(2500, (float) $invoice->total_amount);
    }

    public function test_profile_at_class_standard_follows_later_fee_structure_changes(): void
    {
        $standard = $this->student('Ali');
        $custom = $this->student('Omar');
        $this->saveProfile($standard, 4000, ['monthly_discount' => 500]);
        $this->saveProfile($custom, 2500);

        FeeStructure::where('fee_head_id', $this->tuitionHead->id)->update(['amount' => 3500]);

        $this->generate();

        $standardInvoice = FeeInvoice::where('student_id', $standard->id)->firstOrFail();
        $this->assertEqualsCanonicalizing(['Monthly Tuition Fee', 'Transport Fee'], $standardInvoice->items->pluck('title')->all());
        $this->assertEquals(4000, (float) $standardInvoice->total_amount);

        $this->assertEquals(2500, (float) FeeInvoice::where('student_id', $custom->id)->firstOrFail()->total_amount);
    }

    public function test_promotion_uses_only_the_target_session_fee_structure(): void
    {
        $student = $this->student();
        $nextClass = SchoolClass::create(['name' => 'Class 5', 'numeric_value' => 5, 'code' => 'CLS-5']);
        Section::create(['school_class_id' => $nextClass->id, 'name' => 'A', 'capacity' => 30]);

        foreach (['2024-2025', '2025-2026'] as $oldSession) {
            FeeStructure::create(['school_class_id' => $nextClass->id, 'fee_head_id' => $this->tuitionHead->id, 'amount' => 3000, 'session_year' => $oldSession]);
        }

        $this->actingAs($this->user)->post(route('students.promotion.store'), [
            'source_class_id' => $this->class->id,
            'target_class_id' => $nextClass->id,
            'target_session_year' => '2027-2028',
            'student_ids' => [$student->id],
            'fee_strategy' => 'class_default',
            'discount_strategy' => 'reset_zero',
        ])->assertSessionHasNoErrors();

        $profile = StudentFeeProfile::where('session_year', '2027-2028')->firstOrFail();
        $this->assertEquals(0, (float) $profile->base_monthly_fee);
        $this->assertFalse($profile->has_custom_rate);
    }

    public function test_full_concession_invoice_does_not_lock_the_profile(): void
    {
        $student = $this->student();
        $this->saveProfile($student, 4000, ['monthly_discount' => 4000]);

        $this->generate();
        $this->assertSame('paid', FeeInvoice::firstOrFail()->status);

        $this->saveProfile($student, 4000, ['monthly_discount' => 1000]);
        $this->assertEquals(1000, (float) StudentFeeProfile::firstOrFail()->monthly_discount);

        $this->actingAs($this->user)->getJson(route('fees.student-profile.context', $student->id))
            ->assertJsonPath('is_locked', false);
    }

    public function test_profile_locks_once_money_is_received(): void
    {
        $student = $this->student();
        $this->generate();
        $this->pay(FeeInvoice::firstOrFail(), 1000);

        $this->actingAs($this->user)->post(route('fees.student-profile.store'), [
            'student_id' => $student->id,
            'school_class_id' => $this->class->id,
            'session_year' => '2026-2027',
            'base_monthly_fee' => 4000,
            'monthly_discount' => 500,
        ])->assertSessionHasErrors('message');
    }

    public function test_year_end_fines_are_billed_only_when_requested(): void
    {
        $student = $this->student();
        $monthly = $this->fine($student, 'monthly', 200);
        $yearEnd = $this->fine($student, 'year_end', 700);

        $this->generate('September');

        $this->assertSame('invoiced', $monthly->fresh()->status);
        $this->assertSame('unpaid', $yearEnd->fresh()->status);

        $this->generate('March', ['include_year_end_fines' => true]);

        $this->assertSame('invoiced', $yearEnd->fresh()->status);
    }

    public function test_invoice_can_be_generated_for_a_single_student(): void
    {
        $ali = $this->student('Ali');
        $this->student('Omar');

        $this->generate('September', ['student_id' => $ali->id]);

        $this->assertSame([$ali->id], FeeInvoice::pluck('student_id')->all());
    }

    public function test_voiding_a_payment_reopens_invoice_and_fines_and_drops_revenue(): void
    {
        $student = $this->student();
        $fine = $this->fine($student, 'monthly', 500);
        $this->generate();

        $invoice = FeeInvoice::firstOrFail();
        $payment = $this->pay($invoice, 4500);
        $this->assertSame('paid', $fine->fresh()->status);

        $this->actingAs($this->user)->post(route('fees.payments.void', $payment->id), [
            'void_reason' => 'Cheque bounced',
        ])->assertSessionHasNoErrors();

        $invoice->refresh();
        $this->assertSame('unpaid', $invoice->status);
        $this->assertEquals(4500, (float) $invoice->due_amount);
        $this->assertSame('invoiced', $fine->fresh()->status);
        $this->assertSoftDeleted($payment);
        $this->assertSame('Cheque bounced', FeePayment::withTrashed()->find($payment->id)->void_reason);

        $summary = app(ProfitAndLossService::class)->getProfitAndLossSummary('2026-09-01', '2026-09-30');
        $this->assertEquals(0, $summary['revenue']['total']);
    }

    public function test_cancelling_an_invoice_releases_fines_and_allows_rebilling(): void
    {
        $student = $this->student();
        $fine = $this->fine($student, 'monthly');
        $this->generate();
        $invoice = FeeInvoice::firstOrFail();

        $this->actingAs($this->user)->post(route('fees.invoices.cancel', $invoice->id), [
            'cancel_reason' => 'Wrong month',
        ])->assertSessionHasNoErrors();

        $this->assertSoftDeleted($invoice);
        $this->assertSame('unpaid', $fine->fresh()->status);
        $this->assertNull($fine->fresh()->fee_invoice_id);

        $this->generate();
        $this->assertSame(1, FeeInvoice::count());
    }

    public function test_invoice_with_payments_cannot_be_cancelled(): void
    {
        $this->student();
        $this->generate();
        $invoice = FeeInvoice::firstOrFail();
        $this->pay($invoice, 1000);

        $this->actingAs($this->user)->post(route('fees.invoices.cancel', $invoice->id), [
            'cancel_reason' => 'Wrong month',
        ])->assertSessionHasErrors('cancel_reason');

        $this->assertNotSoftDeleted($invoice);
    }

    public function test_fee_set_to_zero_is_removed_from_the_class_structure(): void
    {
        $this->actingAs($this->user)->post(route('fees.structure.store'), [
            'school_class_id' => $this->class->id,
            'session_year' => '2026-2027',
            'fees' => [['fee_head_id' => $this->transportHead->id, 'amount' => 0]],
        ])->assertSessionHasNoErrors();

        $this->assertFalse(FeeStructure::where('fee_head_id', $this->transportHead->id)->exists());
    }

    // --- Ledger -------------------------------------------------------------

    public function test_ledger_totals_match_the_profit_and_loss(): void
    {
        $student = $this->student();
        $this->generate();
        $this->pay(FeeInvoice::firstOrFail(), 4000, '2026-09-30');

        StudentFine::create([
            'student_id' => $student->id,
            'school_class_id' => $this->class->id,
            'fine_type' => 'other',
            'collection_mode' => 'on_the_spot',
            'amount' => 300,
            'paid_amount' => 300,
            'reason' => 'Lost card',
            'fine_date' => '2026-09-12',
            'paid_date' => '2026-09-12',
            'status' => 'paid',
        ]);

        $session = ExamSession::create(['title' => 'Mid Term', 'session_year' => '2026-2027', 'start_date' => '2026-09-15', 'end_date' => '2026-09-20', 'status' => 'published']);
        ExamPaperFee::create(['exam_session_id' => $session->id, 'student_id' => $student->id, 'school_class_id' => $this->class->id, 'amount' => 200, 'paid_amount' => 200, 'status' => 'paid', 'paid_date' => '2026-09-15']);
        ExamPaperExpense::create(['exam_session_id' => $session->id, 'title' => 'Printing', 'category' => 'printing', 'amount' => 150, 'expense_date' => '2026-09-14', 'payment_method' => 'cash']);

        $category = ExpenseCategory::create(['name' => 'Utilities', 'code' => 'EXP-UTIL']);
        Expense::create(['expense_category_id' => $category->id, 'title' => 'Electricity', 'amount' => 900, 'expense_date' => '2026-09-30', 'payment_method' => 'cash', 'status' => 'paid']);
        Expense::create(['expense_category_id' => $category->id, 'title' => 'Plumbing quote', 'amount' => 5000, 'expense_date' => '2026-09-20', 'payment_method' => 'cash', 'status' => 'pending']);

        $staff = $this->staff(30000);
        $this->actingAs($this->user)->post(route('staff.salary.settlement'), [
            'staff_id' => $staff->id,
            'settlement_type' => 'monthly',
            'month_year' => '2026-09',
            'payment_date' => '2026-09-30',
            'apply_leave_cutoff' => false,
            'payment_method' => 'bank_transfer',
        ])->assertSessionHasNoErrors();

        $ledger = app(ExpenseService::class)->getFinancialLedger(['start_date' => '2026-09-01', 'end_date' => '2026-09-30'])['summary'];
        $pnl = app(ProfitAndLossService::class)->getProfitAndLossSummary('2026-09-01', '2026-09-30');

        $this->assertEquals(4500, $ledger['total_inflow']);
        $this->assertEquals(31050, $ledger['total_outflow']);
        $this->assertEquals($pnl['revenue']['total'], $ledger['total_inflow']);
        $this->assertEquals($pnl['expenses']['total'], $ledger['total_outflow']);
        $this->assertSame(1, $ledger['uncounted_count']);
    }

    // --- Salaries & advances -----------------------------------------------

    public function test_salary_month_must_be_year_and_month(): void
    {
        $staff = $this->staff();

        $this->actingAs($this->user)->post(route('staff.salary.settlement'), [
            'staff_id' => $staff->id,
            'settlement_type' => 'monthly',
            'month_year' => 'Oct 2026',
            'payment_date' => '2026-10-31',
            'apply_leave_cutoff' => false,
            'payment_method' => 'cash',
        ])->assertSessionHasErrors('month_year');
    }

    public function test_resignation_is_prorated_by_last_working_day_and_writes_off_unrecovered_advance(): void
    {
        $staff = $this->staff(31000);

        $this->actingAs($this->user)->post(route('staff.salary.advance'), [
            'staff_id' => $staff->id,
            'amount' => 20000,
            'issued_date' => '2026-10-01',
        ])->assertSessionHasNoErrors();

        // Paid in November for October; last working day 10 Oct (October has 31 days)
        $this->actingAs($this->user)->post(route('staff.salary.settlement'), [
            'staff_id' => $staff->id,
            'settlement_type' => 'resignation_prorated',
            'month_year' => '2026-10',
            'last_working_date' => '2026-10-10',
            'payment_date' => '2026-11-20',
            'apply_leave_cutoff' => false,
            'payment_method' => 'cash',
        ])->assertSessionHasNoErrors();

        $settlement = StaffSalarySettlement::firstOrFail();
        $this->assertSame(10, $settlement->worked_days);
        $this->assertSame(31, $settlement->total_days_in_month);
        $this->assertEquals(10000, (float) $settlement->gross_payable);
        $this->assertEquals(10000, (float) $settlement->advance_adjusted);
        $this->assertEquals(0, (float) $settlement->net_paid);

        $advance = StaffSalaryAdvance::firstOrFail();
        $this->assertSame('written_off', $advance->status);
        $this->assertEquals(10000, (float) $advance->written_off_amount);
        $this->assertEquals(0, $staff->fresh()->pending_advances_sum);
        $this->assertSame('resigned', $staff->fresh()->status);
    }

    public function test_advances_are_limited_to_active_staff_and_one_month_salary(): void
    {
        $inactive = $this->staff(30000, 'inactive');
        $this->actingAs($this->user)->post(route('staff.salary.advance'), [
            'staff_id' => $inactive->id,
            'amount' => 1000,
            'issued_date' => '2026-10-01',
        ])->assertSessionHasErrors('staff_id');

        $staff = $this->staff(30000);
        $this->actingAs($this->user)->post(route('staff.salary.advance'), [
            'staff_id' => $staff->id,
            'amount' => 20000,
            'issued_date' => '2026-10-01',
        ])->assertSessionHasNoErrors();

        $this->actingAs($this->user)->post(route('staff.salary.advance'), [
            'staff_id' => $staff->id,
            'amount' => 15000,
            'issued_date' => '2026-10-05',
        ])->assertSessionHasErrors('amount');
    }

    public function test_reversing_a_salary_payment_restores_advance_and_allows_repayment(): void
    {
        $staff = $this->staff(30000);
        $this->actingAs($this->user)->post(route('staff.salary.advance'), [
            'staff_id' => $staff->id,
            'amount' => 5000,
            'issued_date' => '2026-10-01',
        ]);

        $settle = fn () => $this->actingAs($this->user)->post(route('staff.salary.settlement'), [
            'staff_id' => $staff->id,
            'settlement_type' => 'monthly',
            'month_year' => '2026-10',
            'payment_date' => '2026-10-31',
            'apply_leave_cutoff' => false,
            'payment_method' => 'cash',
        ]);

        $settle()->assertSessionHasNoErrors();
        $settlement = StaffSalarySettlement::firstOrFail();
        $this->assertEquals(0, $staff->fresh()->pending_advances_sum);

        $this->actingAs($this->user)->post(route('staff.salary.settlement.reverse', $settlement->id), [
            'void_reason' => 'Paid to the wrong account',
        ])->assertSessionHasNoErrors();

        $this->assertSoftDeleted($settlement);
        $this->assertEquals(5000, $staff->fresh()->pending_advances_sum);

        $summary = app(ProfitAndLossService::class)->getProfitAndLossSummary('2026-10-01', '2026-10-31');
        $this->assertEquals(5000, $summary['expenses']['payroll_total']);

        $settle()->assertSessionHasNoErrors();
        $this->assertSame(1, StaffSalarySettlement::count());
    }

    public function test_only_the_latest_salary_payment_can_be_reversed(): void
    {
        $staff = $this->staff(30000);

        foreach (['2026-09', '2026-10'] as $month) {
            $this->actingAs($this->user)->post(route('staff.salary.settlement'), [
                'staff_id' => $staff->id,
                'settlement_type' => 'monthly',
                'month_year' => $month,
                'payment_date' => $month.'-28',
                'apply_leave_cutoff' => false,
                'payment_method' => 'cash',
            ])->assertSessionHasNoErrors();
        }

        $september = StaffSalarySettlement::where('month_year', '2026-09')->firstOrFail();

        $this->actingAs($this->user)->post(route('staff.salary.settlement.reverse', $september->id), [
            'void_reason' => 'Mistake',
        ])->assertSessionHasErrors('void_reason');

        $this->assertNotSoftDeleted($september);
    }

    // --- Inventory, fines, paper money, categories ---------------------------

    public function test_inventory_purchase_is_recorded_as_an_expense_unless_opted_out(): void
    {
        $category = InventoryCategory::create(['name' => 'IT', 'code' => 'IT']);

        $this->actingAs($this->user)->post(route('inventory.items.store'), [
            'category_id' => $category->id,
            'name' => 'Laptop',
            'asset_code' => 'AST-LAP-001',
            'type' => 'fixed_asset',
            'quantity' => 2,
            'unit_price' => 50000,
            'purchase_date' => '2026-09-10',
            'payment_method' => 'bank_transfer',
        ])->assertSessionHasNoErrors();

        $item = InventoryItem::where('asset_code', 'AST-LAP-001')->firstOrFail();
        $this->assertEquals(100000, (float) $item->total_price);
        $this->assertNotNull($item->expense_id);
        $this->assertEquals(100000, (float) Expense::findOrFail($item->expense_id)->amount);

        $this->actingAs($this->user)->post(route('inventory.items.store'), [
            'category_id' => $category->id,
            'name' => 'Donated Chairs',
            'asset_code' => 'AST-CHR-001',
            'type' => 'fixed_asset',
            'quantity' => 10,
            'unit_price' => 2000,
            'record_as_expense' => false,
        ])->assertSessionHasNoErrors();

        $this->assertSame(1, Expense::count());
    }

    public function test_on_the_spot_fine_collection_can_be_reversed(): void
    {
        $student = $this->student();
        $fine = $this->fine($student, 'on_the_spot', 300);

        $this->actingAs($this->user)->post(route('fines.collect', $fine->id), [
            'payment_method' => 'cash',
            'paid_date' => '2026-09-03',
        ]);
        $this->assertSame('paid', $fine->fresh()->status);

        $this->actingAs($this->user)->post(route('fines.reverse', $fine->id), [
            'reason' => 'Wrong student',
        ])->assertSessionHasNoErrors();

        $this->assertSame('unpaid', $fine->fresh()->status);
        $this->assertNull($fine->fresh()->receipt_no);
    }

    public function test_paper_fees_skip_students_who_left_and_collections_can_be_reversed(): void
    {
        $active = $this->student('Ali');
        $this->student('Omar', 'inactive');
        $session = ExamSession::create(['title' => 'Finals', 'session_year' => '2026-2027', 'start_date' => '2027-03-01', 'end_date' => '2027-03-10', 'status' => 'published']);

        $this->actingAs($this->user)->post(route('exam-paper-accounting.fees.generate-class'), [
            'exam_session_id' => $session->id,
            'school_class_id' => $this->class->id,
            'amount' => 250,
        ])->assertSessionHasNoErrors();

        $this->assertSame([$active->id], ExamPaperFee::pluck('student_id')->all());

        $paperFee = ExamPaperFee::firstOrFail();
        $this->actingAs($this->user)->post(route('exam-paper-accounting.fees.collect', $paperFee->id), [
            'payment_method' => 'cash',
            'paid_date' => '2026-12-01',
        ])->assertSessionHasNoErrors();
        $this->assertSame('paid', $paperFee->fresh()->status);

        $this->actingAs($this->user)->post(route('exam-paper-accounting.fees.reverse', $paperFee->id), [
            'reason' => 'Entered twice',
        ])->assertSessionHasNoErrors();

        $this->assertSame('unpaid', $paperFee->fresh()->status);
        $this->assertEquals(0, (float) $paperFee->fresh()->paid_amount);
    }

    public function test_category_with_expenses_can_only_be_deactivated_and_then_is_not_selectable(): void
    {
        $category = ExpenseCategory::create(['name' => 'Events', 'code' => 'EXP-EVT']);
        Expense::create(['expense_category_id' => $category->id, 'title' => 'Sports day', 'amount' => 100, 'expense_date' => '2026-09-01', 'payment_method' => 'cash', 'status' => 'paid']);

        $this->actingAs($this->user)->delete(route('expenses.categories.destroy', $category->id))->assertSessionHas('error');
        $this->assertModelExists($category);

        $this->actingAs($this->user)->put(route('expenses.categories.update', $category->id), [
            'name' => 'Events',
            'is_active' => false,
        ])->assertSessionHasNoErrors();

        $this->actingAs($this->user)->post(route('expenses.store'), [
            'expense_category_id' => $category->id,
            'title' => 'Annual gala',
            'amount' => 500,
            'expense_date' => '2026-09-05',
            'payment_method' => 'cash',
        ])->assertSessionHasErrors('expense_category_id');
    }

    // --- Staff logins ------------------------------------------------------

    public function test_creating_staff_does_not_create_a_login_account(): void
    {
        $this->actingAs($this->user)->post(route('staff.store'), [
            'first_name' => 'Hina',
            'last_name' => 'Shah',
            'father_name' => 'Shah Ali',
            'cnic' => '17301-1234567-1',
            'gender' => 'female',
            'date_of_birth' => '1990-01-01',
            'designation' => 'Teacher',
            'joining_date' => '2026-01-01',
            'qualification' => 'B.Ed',
            'phone' => '03001234567',
            'email' => 'hina@example.com',
        ])->assertSessionHasNoErrors();

        $this->assertSame(1, User::count());
        $this->assertNull(Staff::where('email', 'hina@example.com')->firstOrFail()->user_id);
    }

    // --- Salaries ------------------------------------------------------------

    /**
     * @param  array<string, mixed>  $extra
     */
    protected function settle(Staff $staff, array $extra = []): TestResponse
    {
        return $this->actingAs($this->user)->post(route('staff.salary.settlement'), array_merge([
            'staff_id' => $staff->id,
            'settlement_type' => 'monthly',
            'month_year' => '2026-10',
            'payment_date' => '2026-11-01',
            'apply_leave_cutoff' => false,
            'payment_method' => 'cash',
        ], $extra));
    }

    public function test_staff_who_left_only_get_a_final_settlement(): void
    {
        $resigned = $this->staff(30000, 'resigned');

        $this->settle($resigned)->assertSessionHasErrors('month_year');

        $this->settle($resigned, [
            'settlement_type' => 'resignation_prorated',
            'last_working_date' => '2026-10-15',
        ])->assertSessionHasNoErrors();

        $this->assertSame('resigned', $resigned->fresh()->status);

        $this->settle($resigned, [
            'settlement_type' => 'resignation_prorated',
            'month_year' => '2026-11',
            'last_working_date' => '2026-11-15',
            'payment_date' => '2026-12-01',
        ])->assertSessionHasErrors('month_year');
    }

    public function test_salary_cannot_be_paid_for_a_future_month_or_with_a_future_date(): void
    {
        $staff = $this->staff();

        $this->settle($staff, ['month_year' => now()->addMonth()->format('Y-m'), 'payment_date' => now()->toDateString()])
            ->assertSessionHasErrors('month_year');
        $this->settle($staff, ['payment_date' => now()->addDay()->toDateString()])
            ->assertSessionHasErrors('payment_date');
    }

    public function test_resignation_in_an_already_paid_month_explains_how_to_correct_it(): void
    {
        $staff = $this->staff();
        $this->settle($staff)->assertSessionHasNoErrors();

        $response = $this->settle($staff, [
            'settlement_type' => 'resignation_prorated',
            'last_working_date' => '2026-10-15',
        ]);

        $response->assertSessionHasErrors('month_year');
        $this->assertStringContainsString('Reverse that salary payment', session('errors')->first('month_year'));
    }

    // --- Fines, receipts and dates ---------------------------------------

    public function test_fines_setting_off_also_removes_invoiced_fines_from_fee_revenue(): void
    {
        SystemSetting::query()->update(['include_fines_in_financial_flow' => false]);
        $student = $this->student();
        $this->fine($student, 'monthly', 500);

        $this->generate();
        $this->pay(FeeInvoice::firstOrFail(), 4500);

        $summary = app(ProfitAndLossService::class)->getProfitAndLossSummary('2026-09-01', '2026-09-30');

        $this->assertEquals(4000, $summary['revenue']['fee_collections']);
        $this->assertEquals(500, $summary['revenue']['invoiced_fines_excluded']);
        $this->assertEquals(4000, $summary['revenue']['total']);
    }

    public function test_fine_on_a_partly_paid_invoice_can_be_waived(): void
    {
        $student = $this->student();
        $fine = $this->fine($student, 'monthly', 500);
        $this->generate();
        $invoice = FeeInvoice::firstOrFail();
        $this->pay($invoice, 1000);

        $this->actingAs($this->user)->post(route('fines.waive', $fine->id), [
            'waived_reason' => 'Principal excused',
        ])->assertSessionHasNoErrors();

        $invoice->refresh();
        $this->assertEquals(4000, (float) $invoice->total_amount);
        $this->assertEquals(3000, (float) $invoice->due_amount);
        $this->assertEquals(0, (float) $invoice->fine);
        $this->assertSame('partially_paid', $invoice->status);
        $this->assertSame(2, $invoice->items()->count());
        $this->assertSame('waived', $fine->fresh()->status);
        $this->assertNull($fine->fresh()->fee_invoice_id);
    }

    public function test_fine_cannot_be_waived_when_invoice_balance_is_smaller_than_the_fine(): void
    {
        $student = $this->student();
        $fine = $this->fine($student, 'monthly', 500);
        $this->generate();
        $this->pay(FeeInvoice::firstOrFail(), 4200);

        $this->actingAs($this->user)->post(route('fines.waive', $fine->id), [
            'waived_reason' => 'Principal excused',
        ])->assertSessionHasErrors('waived_reason');

        $this->assertSame('invoiced', $fine->fresh()->status);
    }

    public function test_recollected_fine_gets_a_new_receipt_number(): void
    {
        $fine = $this->fine($this->student(), 'on_the_spot', 300);
        $collect = fn () => $this->actingAs($this->user)->post(route('fines.collect', $fine->id), [
            'payment_method' => 'cash',
            'paid_date' => '2026-09-03',
        ]);

        $collect();
        $first = $fine->fresh()->receipt_no;
        $this->actingAs($this->user)->post(route('fines.reverse', $fine->id), ['reason' => 'Wrong student']);
        $collect();

        $this->assertSame($first.'-R1', $fine->fresh()->receipt_no);
        $this->assertStringContainsString($first, (string) $fine->fresh()->waived_reason);
    }

    public function test_fee_payment_cannot_be_dated_in_the_future(): void
    {
        $this->student();
        $this->generate();

        $this->actingAs($this->user)->post(route('fees.invoices.collect', FeeInvoice::firstOrFail()->id), [
            'amount_paid' => 1000,
            'payment_date' => now()->addDays(3)->toDateString(),
            'payment_method' => 'cash',
        ])->assertSessionHasErrors('payment_date');
    }

    public function test_expense_number_comes_from_the_expense_date_and_never_repeats(): void
    {
        $category = ExpenseCategory::create(['name' => 'Utilities', 'code' => 'EXP-UTIL', 'is_active' => true]);
        $make = fn (string $date) => Expense::create([
            'expense_category_id' => $category->id,
            'title' => 'Bill',
            'amount' => 100,
            'expense_date' => $date,
            'payment_method' => 'cash',
            'status' => 'paid',
        ]);

        $first = $make('2026-09-15');
        $second = $make('2026-09-16');

        $this->assertStringStartsWith('EXP-202609-', $first->expense_no);
        $this->assertNotSame($first->expense_no, $second->expense_no);
    }

    // --- Audit trail -------------------------------------------------------

    public function test_cancelled_invoices_and_voided_payments_stay_visible(): void
    {
        $student = $this->student();
        $this->generate();
        $invoice = FeeInvoice::firstOrFail();
        $payment = $this->pay($invoice, 1000);

        $this->actingAs($this->user)->post(route('fees.payments.void', $payment->id), ['void_reason' => 'Cheque bounced']);

        $this->actingAs($this->user)->get(route('fees.invoices.show', $invoice->id))
            ->assertInertia(fn ($page) => $page->where('invoice.voided_payments.0.void_reason', 'Cheque bounced'));

        $ledger = app(ExpenseService::class)->getFinancialLedger(['start_date' => '2026-09-01', 'end_date' => '2026-09-30']);
        $row = collect($ledger['paginator']->items())->firstWhere('id', 'fee_'.$payment->id);
        $this->assertSame('voided', $row['status']);
        $this->assertFalse($row['counts_in_totals']);
        $this->assertEquals(0, $ledger['summary']['total_inflow']);

        $this->actingAs($this->user)->post(route('fees.invoices.cancel', $invoice->id), ['cancel_reason' => 'Wrong month']);

        $this->actingAs($this->user)->get(route('fees.invoices.index', ['status' => 'cancelled']))
            ->assertInertia(fn ($page) => $page->where('invoices.data.0.cancel_reason', 'Wrong month'));

        $this->actingAs($this->user)->get(route('fees.invoices.show', $invoice->id))->assertOk();
    }

    // --- Inventory -----------------------------------------------------------

    public function test_inventory_item_can_be_corrected_or_deleted_with_its_expense(): void
    {
        $category = InventoryCategory::create(['name' => 'IT', 'code' => 'IT']);
        $this->actingAs($this->user)->post(route('inventory.items.store'), [
            'category_id' => $category->id,
            'name' => 'Laptop',
            'asset_code' => 'AST-LAP-001',
            'type' => 'consumable',
            'quantity' => 2,
            'unit_price' => 50000,
            'purchase_date' => '2026-09-10',
        ])->assertSessionHasNoErrors();
        $item = InventoryItem::firstOrFail();

        $this->actingAs($this->user)->put(route('inventory.items.update', $item->id), [
            'category_id' => $category->id,
            'name' => 'Laptop',
            'asset_code' => 'AST-LAP-001',
            'type' => 'consumable',
            'quantity' => 3,
            'unit_price' => 40000,
            'purchase_date' => '2026-09-10',
        ])->assertSessionHasNoErrors();

        $this->assertEquals(120000, (float) $item->fresh()->total_price);
        $this->assertSame(3, (int) $item->fresh()->available_quantity);
        $this->assertEquals(120000, (float) Expense::findOrFail($item->expense_id)->amount);

        $this->actingAs($this->user)->delete(route('inventory.items.destroy', $item->id))->assertSessionHas('success');

        $this->assertNull(InventoryItem::find($item->id));
        $this->assertSame(0, Expense::count());
    }
}
