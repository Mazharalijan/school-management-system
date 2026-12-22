<?php

namespace Tests\Feature;

use App\Models\ExamPaperFee;
use App\Models\ExamSession;
use App\Models\FeeHead;
use App\Models\FeeInvoice;
use App\Models\FeePayment;
use App\Models\FeeStructure;
use App\Models\SchoolClass;
use App\Models\Section;
use App\Models\Staff;
use App\Models\StaffSalarySettlement;
use App\Models\Student;
use App\Models\StudentEnrollment;
use App\Models\StudentFeeProfile;
use App\Models\StudentFine;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\Accounting\ProfitAndLossService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FeeAccountingIntegrityTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected SchoolClass $class;

    protected Section $section;

    protected FeeHead $tuitionHead;

    protected FeeHead $admissionHead;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();

        SystemSetting::create([
            'school_name' => 'Test School',
            'current_session_year' => '2026-2027',
            'include_fines_in_financial_flow' => true,
        ]);

        $this->class = SchoolClass::create(['name' => 'Class 5', 'numeric_value' => 5, 'code' => 'CLS-5']);
        $this->section = Section::create(['school_class_id' => $this->class->id, 'name' => 'A', 'capacity' => 30]);

        $this->tuitionHead = FeeHead::create(['title' => 'Monthly Tuition Fee', 'type' => 'recurring', 'is_active' => true]);
        $this->admissionHead = FeeHead::create(['title' => 'Admission Fee', 'type' => 'one_time', 'is_active' => true]);

        FeeStructure::create(['school_class_id' => $this->class->id, 'fee_head_id' => $this->tuitionHead->id, 'amount' => 3000, 'session_year' => '2026-2027']);
        FeeStructure::create(['school_class_id' => $this->class->id, 'fee_head_id' => $this->admissionHead->id, 'amount' => 5000, 'session_year' => '2026-2027']);

        // A different session's structure must never be added to this session's invoices
        FeeStructure::create(['school_class_id' => $this->class->id, 'fee_head_id' => $this->tuitionHead->id, 'amount' => 2500, 'session_year' => '2025-2026']);
    }

    protected function enrolledStudent(string $firstName = 'Ali'): Student
    {
        $student = Student::create([
            'admission_number' => 'ADM-'.$firstName,
            'first_name' => $firstName,
            'last_name' => 'Khan',
            'guardian_name' => 'Guardian',
            'guardian_relation' => 'Father',
            'guardian_phone' => '03001234567',
            'gender' => 'male',
            'date_of_birth' => '2015-03-10',
            'admission_date' => '2026-04-01',
            'status' => 'active',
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

    protected function generate(string $month, string $issueDate): void
    {
        $this->actingAs($this->user)->post(route('fees.invoices.generate'), [
            'school_class_id' => $this->class->id,
            'month' => $month,
            'issue_date' => $issueDate,
            'due_date' => $issueDate,
        ])->assertSessionHasNoErrors();
    }

    public function test_invoices_use_configured_session_and_bill_one_time_fees_once(): void
    {
        $student = $this->enrolledStudent();

        $this->generate('September', '2026-09-01');
        $this->generate('October', '2026-10-01');

        $september = FeeInvoice::where('student_id', $student->id)->where('month', 'September')->firstOrFail();
        $october = FeeInvoice::where('student_id', $student->id)->where('month', 'October')->firstOrFail();

        $this->assertSame('2026-2027', $september->session_year);
        $this->assertEquals(8000, (float) $september->total_amount);
        $this->assertEquals(3000, (float) $october->total_amount);
        $this->assertSame(1, $september->items()->where('fee_head_id', $this->admissionHead->id)->count());
        $this->assertSame(0, $october->items()->where('fee_head_id', $this->admissionHead->id)->count());
    }

    public function test_previous_arrears_are_not_added_to_the_new_invoice_total(): void
    {
        $student = $this->enrolledStudent();

        $this->generate('September', '2026-09-01');
        $this->generate('October', '2026-10-01');

        $october = FeeInvoice::where('student_id', $student->id)->where('month', 'October')->firstOrFail();

        $this->assertEquals(8000, (float) $october->previous_arrears);
        $this->assertEquals(3000, (float) $october->total_amount);
        $this->assertEquals(11000, (float) FeeInvoice::where('student_id', $student->id)->sum('due_amount'));
    }

    public function test_student_discount_profile_in_current_session_is_applied(): void
    {
        $student = $this->enrolledStudent();

        StudentFeeProfile::create([
            'student_id' => $student->id,
            'school_class_id' => $this->class->id,
            'session_year' => '2026-2027',
            'base_monthly_fee' => 3000,
            'monthly_discount' => 1000,
            'net_monthly_fee' => 2000,
            'waive_admission_fee' => true,
        ]);

        $this->generate('September', '2026-09-01');

        $invoice = FeeInvoice::where('student_id', $student->id)->firstOrFail();
        $this->assertEquals(1000, (float) $invoice->discount);
        $this->assertEquals(2000, (float) $invoice->total_amount);
    }

    public function test_class_without_fee_structure_skips_students_instead_of_billing_zero(): void
    {
        FeeStructure::query()->delete();
        $this->enrolledStudent();

        $this->actingAs($this->user)->post(route('fees.invoices.generate'), [
            'school_class_id' => $this->class->id,
            'month' => 'September',
            'issue_date' => '2026-09-01',
            'due_date' => '2026-09-10',
        ])->assertSessionHas('error');

        $this->assertSame(0, FeeInvoice::count());
    }

    public function test_collecting_on_an_invoice_pays_that_invoice_first(): void
    {
        $student = $this->enrolledStudent();
        $this->generate('September', '2026-09-01');
        $this->generate('October', '2026-10-01');

        $october = FeeInvoice::where('student_id', $student->id)->where('month', 'October')->firstOrFail();

        $this->actingAs($this->user)->post(route('fees.invoices.collect', $october->id), [
            'amount_paid' => 3000,
            'payment_date' => '2026-10-05',
            'payment_method' => 'cash',
        ])->assertSessionHasNoErrors();

        $this->assertSame('paid', $october->fresh()->status);
        $this->assertSame('unpaid', FeeInvoice::where('month', 'September')->first()->status);
    }

    public function test_overpayment_is_rejected_and_receipt_numbers_are_unique(): void
    {
        $student = $this->enrolledStudent();
        $this->generate('September', '2026-09-01');

        $this->actingAs($this->user)->post(route('fees.payments.collect'), [
            'student_id' => $student->id,
            'amount_paid' => 9000,
            'payment_date' => '2026-09-05',
            'payment_method' => 'cash',
        ])->assertSessionHasErrors('amount_paid');

        $this->assertSame(0, FeePayment::count());

        foreach ([1000, 2000] as $amount) {
            $this->actingAs($this->user)->post(route('fees.payments.collect'), [
                'student_id' => $student->id,
                'amount_paid' => $amount,
                'payment_date' => '2026-09-05',
                'payment_method' => 'cash',
            ])->assertSessionHasNoErrors();
        }

        $receipts = FeePayment::orderBy('id')->pluck('receipt_no');
        $this->assertCount(2, $receipts->unique());
        $this->assertStringStartsWith('REC-202609-', $receipts->first());
    }

    public function test_invoiced_fines_are_settled_by_invoice_payment_and_not_counted_twice(): void
    {
        $student = $this->enrolledStudent();

        $fine = StudentFine::create([
            'student_id' => $student->id,
            'school_class_id' => $this->class->id,
            'fine_type' => 'discipline',
            'collection_mode' => 'monthly',
            'amount' => 500,
            'paid_amount' => 0,
            'reason' => 'Uniform',
            'fine_date' => '2026-09-01',
            'status' => 'unpaid',
        ]);

        $this->generate('September', '2026-09-01');
        $this->assertSame('invoiced', $fine->fresh()->status);

        $this->actingAs($this->user)->post(route('fines.collect', $fine->id), [
            'payment_method' => 'cash',
            'paid_date' => '2026-09-02',
        ])->assertSessionHas('error');

        $invoice = FeeInvoice::where('student_id', $student->id)->firstOrFail();
        $this->assertEquals(8500, (float) $invoice->total_amount);

        $this->actingAs($this->user)->post(route('fees.invoices.collect', $invoice->id), [
            'amount_paid' => 8500,
            'payment_date' => '2026-09-05',
            'payment_method' => 'cash',
        ])->assertSessionHasNoErrors();

        $this->assertSame('paid', $fine->fresh()->status);

        $summary = app(ProfitAndLossService::class)->getProfitAndLossSummary('2026-09-01', '2026-09-30');
        $this->assertEquals(8500, $summary['revenue']['total']);
        $this->assertEquals(0, $summary['revenue']['fine_collections']);
    }

    public function test_paid_or_invoiced_fines_cannot_be_deleted(): void
    {
        $student = $this->enrolledStudent();

        $fine = StudentFine::create([
            'student_id' => $student->id,
            'school_class_id' => $this->class->id,
            'fine_type' => 'other',
            'collection_mode' => 'on_the_spot',
            'amount' => 200,
            'paid_amount' => 200,
            'reason' => 'Late',
            'fine_date' => '2026-09-01',
            'status' => 'paid',
        ]);

        $this->actingAs($this->user)->delete(route('fines.destroy', $fine->id))->assertSessionHas('error');
        $this->assertModelExists($fine);
    }

    public function test_reassigning_a_paid_paper_fee_does_not_reset_it(): void
    {
        $student = $this->enrolledStudent();
        $session = ExamSession::create(['title' => 'Mid Term', 'session_year' => '2026-2027', 'start_date' => '2026-10-01', 'end_date' => '2026-10-10', 'status' => 'published']);

        $paperFee = ExamPaperFee::create([
            'exam_session_id' => $session->id,
            'student_id' => $student->id,
            'school_class_id' => $this->class->id,
            'amount' => 300,
            'paid_amount' => 300,
            'status' => 'paid',
            'receipt_no' => 'PMR-1',
            'paid_date' => '2026-10-01',
        ]);

        $this->actingAs($this->user)->post(route('exam-paper-accounting.fees.store'), [
            'exam_session_id' => $session->id,
            'student_id' => $student->id,
            'amount' => 400,
        ])->assertSessionHas('error');

        $this->assertSame('paid', $paperFee->fresh()->status);
        $this->assertEquals(300, (float) $paperFee->fresh()->paid_amount);
    }

    public function test_salary_cannot_be_settled_twice_and_advances_count_as_payroll(): void
    {
        $staff = Staff::create([
            'first_name' => 'Sana',
            'last_name' => 'Iqbal',
            'father_name' => 'Iqbal Ahmed',
            'date_of_birth' => '1992-02-02',
            'cnic' => '17301-7654321-1',
            'designation' => 'Teacher',
            'qualification' => 'Master / M.Sc',
            'address' => 'Peshawar',
            'gender' => 'female',
            'joining_date' => '2024-01-01',
            'phone' => '03001111111',
            'email' => 'sana@example.com',
            'salary' => 30000,
            'status' => 'active',
        ]);

        $this->actingAs($this->user)->post(route('staff.salary.advance'), [
            'staff_id' => $staff->id,
            'amount' => 5000,
            'issued_date' => '2026-10-05',
        ])->assertSessionHasNoErrors();

        $settle = fn () => $this->actingAs($this->user)->post(route('staff.salary.settlement'), [
            'staff_id' => $staff->id,
            'settlement_type' => 'monthly',
            'month_year' => '2026-10',
            'payment_date' => '2026-10-31',
            'unpaid_leaves' => 0,
            'apply_leave_cutoff' => false,
            'advance_adjusted' => 5000,
            'payment_method' => 'cash',
        ]);

        $settle()->assertSessionHasNoErrors();
        $settle()->assertSessionHasErrors('month_year');

        $this->assertSame(1, StaffSalarySettlement::count());
        $this->assertStringStartsWith('SAL-202610-', StaffSalarySettlement::first()->voucher_no);

        $summary = app(ProfitAndLossService::class)->getProfitAndLossSummary('2026-10-01', '2026-10-31');
        $this->assertEquals(30000, $summary['expenses']['payroll_total']);
    }
}
