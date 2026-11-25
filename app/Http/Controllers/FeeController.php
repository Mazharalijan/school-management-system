<?php

namespace App\Http\Controllers;

use App\Http\Requests\CollectPaymentRequest;
use App\Http\Requests\GenerateInvoicesRequest;
use App\Http\Requests\SaveFeeStructureRequest;
use App\Http\Requests\SaveStudentProfileRequest;
use App\Models\FeeInvoice;
use App\Models\SystemSetting;
use App\Services\FeeService;
use Exception;
use Illuminate\Http\JsonResponse;

class FeeController extends Controller
{
    public function __construct(protected FeeService $feeService) {}

    /**
     * Set Class Level Default Fees
     */
    public function storeClassStructure(SaveFeeStructureRequest $request): JsonResponse
    {
        $this->feeService->saveClassFeeStructure(
            $request->validated('school_class_id'),
            $request->validated('session_year'),
            $request->validated('fees')
        );

        return response()->json(['message' => 'Class fee structure saved successfully.']);
    }

    /**
     * Set Principal Custom Discount / Student Personal Profile
     */
    public function storeStudentProfile(SaveStudentProfileRequest $request): JsonResponse
    {
        try {
            $profile = $this->feeService->saveStudentFeeProfile(
                studentId: $request->validated('student_id'),
                classId: $request->validated('school_class_id'),
                sessionYear: $request->validated('session_year'),
                baseMonthlyFee: (float) $request->validated('base_monthly_fee'),
                monthlyDiscount: (float) $request->validated('monthly_discount', 0),
                waiveAdmissionFee: $request->boolean('waive_admission_fee'),
                reason: $request->validated('discount_reason'),
                approvedById: auth()->id()
            );

            return response()->json([
                'message' => 'Student fee profile updated successfully.',
                'data' => $profile,
            ]);
        } catch (Exception $e) {
            return response()->json([
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Bulk Generate Monthly Invoices
     */
    public function generateInvoices(GenerateInvoicesRequest $request): JsonResponse
    {
        $count = $this->feeService->generateMonthlyInvoices(
            $request->validated('session_year'),
            $request->validated('month'),
            $request->validated('month_order'),
            $request->validated('issue_date'),
            $request->validated('due_date'),
            $request->validated('school_class_id'),
            $request->boolean('include_one_time')
        );

        return response()->json([
            'message' => "Successfully generated {$count} invoices.",
            'generated_count' => $count,
        ]);
    }

    /**
     * Collect Single, Multi-Month, Partial, or Defaulter Lump-Sum Payment
     */
    public function collectPayment(CollectPaymentRequest $request)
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
