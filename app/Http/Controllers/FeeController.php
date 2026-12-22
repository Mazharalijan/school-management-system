<?php

namespace App\Http\Controllers;

use App\Http\Requests\CollectPaymentRequest;
use App\Http\Requests\SaveStudentProfileRequest;
use App\Models\FeeInvoice;
use App\Models\FeePayment;
use App\Models\Student;
use App\Models\StudentFeeProfile;
use App\Models\SystemSetting;
use App\Services\FeeService;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class FeeController extends Controller
{
    public function __construct(protected FeeService $feeService) {}

    /**
     * Set Principal Custom Discount / Student Personal Profile
     */
    public function storeStudentProfile(SaveStudentProfileRequest $request): RedirectResponse
    {
        try {
            $this->feeService->saveStudentFeeProfile(
                studentId: $request->validated('student_id'),
                classId: $request->validated('school_class_id'),
                sessionYear: $request->validated('session_year'),
                baseMonthlyFee: (float) $request->validated('base_monthly_fee'),
                monthlyDiscount: (float) $request->validated('monthly_discount', 0),
                waiveAdmissionFee: $request->boolean('waive_admission_fee'),
                reason: $request->validated('discount_reason'),
                approvedById: auth()->id()
            );
        } catch (Exception $e) {
            return back()->withErrors(['message' => $e->getMessage()]);
        }

        return back()->with('success', 'Student fee profile updated successfully.');
    }

    /**
     * Fee context for the discount form: the class's standard monthly fee for the current
     * session and the student's profile for that session, if any.
     */
    public function studentFeeContext(Student $student): JsonResponse
    {
        $student->load('current_enrollment');
        $classId = $student->current_enrollment?->school_class_id;
        $classFees = $classId ? $this->feeService->classMonthlyFees($classId) : ['session_year' => SystemSetting::currentSessionYear(), 'lines' => [], 'total' => 0.0];

        $profile = StudentFeeProfile::where('student_id', $student->id)
            ->where('session_year', $classFees['session_year'])
            ->first();

        return response()->json([
            'session_year' => $classFees['session_year'],
            'school_class_id' => $classId,
            'class_fee_lines' => $classFees['lines'],
            'class_monthly_total' => $classFees['total'],
            'profile' => $profile,
            'is_locked' => $this->feeService->isFeeProfileLocked($student->id, $classFees['session_year']),
        ]);
    }

    /**
     * Void a recorded fee payment (wrong amount, wrong student, bounced cheque...).
     */
    public function voidPayment(Request $request, FeePayment $payment): RedirectResponse
    {
        $validated = $request->validate([
            'void_reason' => ['required', 'string', 'min:3', 'max:255'],
        ]);

        $this->feeService->voidPayment($payment, $validated['void_reason'], (int) auth()->id());

        return back()->with('success', "Payment {$payment->receipt_no} voided and the invoices re-opened.");
    }

    /**
     * Collect Single, Multi-Month, Partial, or Defaulter Lump-Sum Payment
     */
    public function collectPayment(CollectPaymentRequest $request): RedirectResponse
    {
        $payment = $this->feeService->processPayment(
            $request->validated(),
            (int) (auth()->id() ?? 1)
        );

        // Load full receipt data for the print slip
        $payment->load([
            'student.current_enrollment.schoolClass',
            'student.current_enrollment.section',
            'invoices.items',
            'receivedBy:id,name',
        ]);

        $student = $payment->student;
        $sessionYear = SystemSetting::first(['current_session_year'])?->current_session_year;

        // All invoices for the student in the current session (for history table)
        $sessionInvoices = FeeInvoice::where('student_id', $student->id)
            ->where('session_year', $sessionYear)
            ->orderBy('month_order')
            ->get(['id', 'invoice_no', 'month', 'month_order', 'session_year', 'total_amount', 'paid_amount', 'due_amount', 'status']);

        // Total outstanding balance after this payment
        $totalRemainingDue = FeeInvoice::where('student_id', $student->id)
            ->where('due_amount', '>', 0)
            ->sum('due_amount');

        $receiptData = [
            'receipt_no' => $payment->receipt_no,
            'payment_date' => $payment->payment_date,
            'payment_method' => $payment->payment_method,
            'transaction_reference' => $payment->transaction_reference,
            'note' => $payment->note,
            'amount_paid' => $payment->amount_paid,
            'total_remaining_due' => $totalRemainingDue,
            'received_by' => $payment->receivedBy?->name ?? 'Admin',
            'allocations' => $payment->invoices->map(fn ($inv) => [
                'invoice_no' => $inv->invoice_no,
                'month' => $inv->month,
                'session_year' => $inv->session_year,
                'total_amount' => $inv->total_amount,
                'amount_allocated' => $inv->pivot->amount_allocated,
                'paid_amount' => $inv->paid_amount,
                'due_amount' => $inv->due_amount,
                'status' => $inv->status,
            ]),
            'session_invoices' => $sessionInvoices,
            'student' => [
                'id' => $student->id,
                'first_name' => $student->first_name,
                'last_name' => $student->last_name,
                'full_name' => $student->full_name ?? "{$student->first_name} {$student->last_name}",
                'roll_number' => $student->roll_number,
                'admission_number' => $student->admission_number,
                'photo_path' => $student->photo_path,
                'father_name' => $student->father_name,
                'class_name' => $student->current_enrollment?->schoolClass?->name,
                'section_name' => $student->current_enrollment?->section?->name,
            ],
        ];

        return redirect()->back()
            ->with('success', 'Payment processed and ledger updated successfully.')
            ->with('payment_receipt', $receiptData);
    }
}
