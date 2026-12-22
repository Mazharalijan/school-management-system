<?php

namespace App\Http\Controllers;

use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\StudentDocumentPrint;
use App\Services\DocumentNumberService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class CertificateController extends Controller
{
    public function index(Request $request): Response
    {
        $query = StudentDocumentPrint::with([
            'student.current_enrollment.school_class',
            'student.current_enrollment.section',
            'creator:id,name',
            'printLogs.printedBy:id,name',
        ])
            ->latest('id');

        if ($request->filled('type')) {
            $query->where('document_type', $request->type);
        }

        if ($request->filled('sub_type')) {
            $query->where('sub_type', $request->sub_type);
        }

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('document_number', 'like', "%{$search}%")
                    ->orWhere('title', 'like', "%{$search}%")
                    ->orWhereHas('student', function ($sq) use ($search) {
                        $sq->where('first_name', 'like', "%{$search}%")
                            ->orWhere('last_name', 'like', "%{$search}%")
                            ->orWhere('roll_number', 'like', "%{$search}%")
                            ->orWhere('admission_number', 'like', "%{$search}%");
                    });
            });
        }

        $certificates = $query->paginate(12)->withQueryString();
        $classes = SchoolClass::with('sections')->get();

        return Inertia::render('Certificates/Index', [
            'certificates' => $certificates,
            'classes' => $classes,
            'filters' => $request->only(['type', 'sub_type', 'search']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'student_id' => 'required|exists:students,id',
            'sub_type' => 'required|string|in:leaving,character,bonafide,merit',
            'issue_date' => 'required|date',
            'conduct' => 'nullable|string|max:100',
            'reason' => 'nullable|string|max:255',
            'remarks' => 'nullable|string|max:1000',
            'achievement' => 'nullable|string|max:255',
            'leaving_date' => 'nullable|date',
        ]);

        $student = Student::with(['current_enrollment.school_class', 'current_enrollment.section'])
            ->findOrFail($validated['student_id']);
        $enrollment = $student->current_enrollment;
        $isLeaving = $validated['sub_type'] === 'leaving';

        $prefixMap = [
            'leaving' => 'SLC',
            'character' => 'CC',
            'bonafide' => 'BON',
            'merit' => 'MER',
        ];

        $titleMap = [
            'leaving' => 'School Leaving Certificate',
            'character' => 'Character Certificate',
            'bonafide' => 'Bonafide Student Certificate',
            'merit' => 'Certificate of Academic Merit',
        ];

        $prefix = $prefixMap[$validated['sub_type']] ?? 'CERT';

        $document = DB::transaction(function () use ($validated, $student, $enrollment, $isLeaving, $prefix, $titleMap) {
            $document = StudentDocumentPrint::create([
                'student_id' => $validated['student_id'],
                'document_type' => 'certificate',
                'sub_type' => $validated['sub_type'],
                'document_number' => DocumentNumberService::placeholder(),
                'title' => $titleMap[$validated['sub_type']] ?? 'Certificate',
                'issue_date' => $validated['issue_date'],
                'metadata' => [
                    'conduct' => $validated['conduct'] ?? 'Good',
                    'reason' => $validated['reason'] ?? '',
                    'remarks' => $validated['remarks'] ?? '',
                    'achievement' => $validated['achievement'] ?? '',
                    'leaving_date' => $isLeaving ? ($validated['leaving_date'] ?? $validated['issue_date']) : null,
                    'class_name' => $enrollment?->school_class?->name,
                    'section_name' => $enrollment?->section?->name,
                    'session_year' => $enrollment?->session_year,
                ],
                'print_count' => 1,
                'last_printed_at' => now(),
                'created_by' => auth()->id(),
            ]);

            DocumentNumberService::assign($document, 'document_number', $prefix, now()->format('Y'), 4);

            // Record the initial 1st print (ORIGINAL)
            $document->printLogs()->create([
                'print_number' => 1,
                'printer_type' => 'standard',
                'copy_label' => 'ORIGINAL',
                'printed_by' => auth()->id(),
                'printed_at' => now(),
                'notes' => 'Initial Certificate Issuance',
            ]);

            // A leaving certificate means the student has left: stop billing and promoting them
            if ($isLeaving && $student->status === 'active') {
                $student->update(['status' => 'inactive']);
            }

            return $document;
        });

        $message = "Certificate {$document->document_number} issued successfully.";
        if ($isLeaving) {
            $message .= " {$student->full_name} is now marked inactive and will no longer be billed or promoted.";
        }

        return redirect()->back()
            ->with('success', $message)
            ->with('issued_certificate', $document->fresh()->toArray());
    }

    public function recordPrint(Request $request, StudentDocumentPrint $certificate): JsonResponse
    {
        $printerType = $request->input('printer_type', 'standard');
        $notes = $request->input('notes');

        $log = $certificate->recordPrint($printerType, auth()->id(), $notes, true);

        return response()->json([
            'success' => true,
            'print_count' => $certificate->print_count,
            'copy_label' => $certificate->copy_label,
            'last_printed_at' => $certificate->last_printed_at?->format('Y-m-d H:i:s'),
            'log' => $log,
        ]);
    }

    public function destroy(StudentDocumentPrint $certificate): RedirectResponse
    {
        $certificate->delete();

        return redirect()->back()->with('success', 'Certificate record deleted.');
    }
}
