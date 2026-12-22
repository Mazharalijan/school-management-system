<?php

namespace App\Http\Controllers;

use App\Models\FeeInvoice;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Services\FeeService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class FeeInvoiceController extends Controller
{
    public function __construct(protected FeeService $feeService) {}

    public function index(Request $request): Response
    {
        $query = FeeInvoice::with(['student:id,first_name,last_name,roll_number,photo_path', 'schoolClass:id,name', 'section:id,name'])
            ->select('fee_invoices.*')
            ->selectSub($this->otherOutstandingSubquery(), 'other_outstanding')
            ->latest();

        if ($request->filled('school_class_id')) {
            $query->where('school_class_id', $request->school_class_id);
        }

        if ($request->input('status') === 'cancelled') {
            $query->onlyTrashed()->with('canceller:id,name');
        } elseif ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('month')) {
            $query->where('month', $request->month);
        }

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('invoice_no', 'like', "%{$search}%")
                    ->orWhereHas('student', function ($s) use ($search) {
                        $s->where('first_name', 'like', "%{$search}%")
                            ->orWhere('last_name', 'like', "%{$search}%")
                            ->orWhere('roll_number', 'like', "%{$search}%");
                    });
            });
        }

        $invoices = $query->paginate(15)->withQueryString();
        $classes = SchoolClass::active()->select('id', 'name')->get();

        return Inertia::render('Fees/Invoices/Index', [
            'invoices' => $invoices,
            'classes' => $classes,
            'filters' => $request->only(['school_class_id', 'status', 'month', 'search']),
        ]);
    }

    public function generate(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'school_class_id' => 'required|exists:school_classes,id',
            'section_id' => 'nullable|exists:sections,id',
            'student_id' => 'nullable|exists:students,id',
            'include_year_end_fines' => 'nullable|boolean',
            'month' => 'required|string',
            'issue_date' => 'required|date',
            'due_date' => 'required|date|after_or_equal:issue_date',
        ]);

        $result = $this->feeService->generateBulkInvoices($validated);

        $message = "{$result['generated']} fee invoice(s) generated successfully.";

        if ($result['already_invoiced'] > 0) {
            $message .= " {$result['already_invoiced']} student(s) already had an invoice for {$validated['month']}.";
        }

        if ($result['generated'] === 0 && $result['skipped'] === [] && $result['already_invoiced'] === 0) {
            return back()->with('error', 'No active students matched this class, section or student.');
        }

        if ($result['skipped'] !== []) {
            $message .= ' Skipped '.count($result['skipped']).' student(s) because the class has no fee structure for the current session: '.implode(', ', $result['skipped']).'.';

            return back()->with($result['generated'] > 0 ? 'success' : 'error', $message);
        }

        return back()->with('success', $message);
    }

    public function show(FeeInvoice $invoice): Response
    {
        $invoice->load([
            'student',
            'schoolClass',
            'section',
            'items.feeHead',
            'payments.receivedBy:id,name',
            'canceller:id,name',
        ]);

        // Voided payments stay on record (soft deleted) so the invoice keeps an audit trail
        $invoice->setAttribute('voided_payments', $invoice->payments()
            ->onlyTrashed()
            ->with('voider:id,name')
            ->get(['fee_payments.id', 'receipt_no', 'payment_date', 'payment_method', 'amount_paid', 'void_reason', 'voided_by', 'fee_payments.deleted_at']));

        $invoice->setAttribute('other_outstanding', (float) FeeInvoice::where('student_id', $invoice->student_id)
            ->whereKeyNot($invoice->id)
            ->where('due_amount', '>', 0)
            ->sum('due_amount'));

        return Inertia::render('Fees/Invoices/Show', [
            'invoice' => $invoice,
        ]);
    }

    /**
     * Active students of a class, for billing one student on their own.
     */
    public function classStudents(Request $request): JsonResponse
    {
        $validated = $request->validate(['school_class_id' => ['required', 'exists:school_classes,id']]);

        $students = Student::where('status', 'active')
            ->whereHas('current_enrollment', fn ($q) => $q->where('school_class_id', $validated['school_class_id']))
            ->orderBy('roll_number')
            ->get(['id', 'first_name', 'last_name', 'roll_number'])
            ->map(fn (Student $s) => ['id' => $s->id, 'name' => $s->full_name, 'roll_number' => $s->roll_number]);

        return response()->json($students);
    }

    /**
     * Cancel an invoice that has not received any payment.
     */
    public function cancel(Request $request, FeeInvoice $invoice): RedirectResponse
    {
        $validated = $request->validate([
            'cancel_reason' => ['required', 'string', 'min:3', 'max:255'],
        ]);

        $this->feeService->cancelInvoice($invoice, $validated['cancel_reason'], (int) auth()->id());

        return to_route('fees.invoices.index')->with('success', "Invoice {$invoice->invoice_no} cancelled.");
    }

    public function collectPayment(Request $request, FeeInvoice $invoice): RedirectResponse
    {
        $maxAmount = max(0.01, (float) $invoice->due_amount);
        $validated = $request->validate([
            'amount_paid' => 'required|numeric|min:0.01|max:'.$maxAmount,
            'payment_date' => 'required|date|before_or_equal:today',
            'payment_method' => 'required|in:cash,bank_transfer,cheque,online',
            'transaction_reference' => 'nullable|string|max:255',
            'note' => 'nullable|string|max:500',
        ]);

        $validated['student_id'] = $invoice->student_id;
        $validated['invoice_id'] = $invoice->id;

        $this->feeService->processPayment($validated, (int) auth()->id());

        return back()->with('success', 'Payment recorded and ledger updated successfully.');
    }

    /**
     * Unpaid balance of the same student's other invoices (live, not a snapshot).
     */
    protected function otherOutstandingSubquery(): Builder
    {
        return FeeInvoice::query()
            ->from('fee_invoices as other')
            ->selectRaw('COALESCE(SUM(other.due_amount), 0)')
            ->whereColumn('other.student_id', 'fee_invoices.student_id')
            ->whereColumn('other.id', '!=', 'fee_invoices.id')
            ->whereNull('other.deleted_at')
            ->where('other.due_amount', '>', 0);
    }
}
