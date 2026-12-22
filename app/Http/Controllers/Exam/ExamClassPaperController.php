<?php

namespace App\Http\Controllers\Exam;

use App\Http\Controllers\Controller;
use App\Http\Requests\Exam\BulkPrintPapersRequest;
use App\Http\Requests\Exam\StoreExamClassPaperRequest;
use App\Http\Requests\StoreExamPaperSectionRequest;
use App\Http\Requests\UpdateExamClassPaperRequest;
use App\Http\Requests\UpdateExamPaperSectionRequest;
use App\Models\ExamClassPaper;
use App\Models\ExamPaperSection;
use App\Models\ExamPaperSectionQuestion;
use App\Models\ExamSession;
use App\Models\QuestionBank;
use App\Models\SchoolClass;
use App\Models\Subject;
use App\Models\SystemSetting;
use App\Services\Exam\ExamClassPaperService;
use App\Services\Exam\MarksAndResultService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ExamClassPaperController extends Controller
{
    protected ExamClassPaperService $paperService;

    public function __construct(ExamClassPaperService $paperService)
    {
        $this->paperService = $paperService;
    }

    public function index(Request $request): Response
    {
        $activeTab = $request->get('tab', 'overview');

        // Main Papers Query with Search & Hierarchy Filters (Class, Exam Session / Term, Subject, Print Status)
        $papers = ExamClassPaper::with(['schoolClass', 'subject', 'examSession', 'examSchedule.examSession', 'sections.questions.questionBank'])
            ->when($request->search, function ($q, $search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('paper_title', 'like', "%{$search}%")
                        ->orWhere('instructions', 'like', "%{$search}%");
                });
            })
            ->when($request->school_class_id, fn ($q, $id) => $q->where('school_class_id', $id))
            ->when($request->exam_session_id, function ($q, $sessionId) {
                $q->where(function ($sq) use ($sessionId) {
                    $sq->where('exam_session_id', $sessionId)
                        ->orWhereHas('examSchedule', fn ($sched) => $sched->where('exam_session_id', $sessionId));
                });
            })
            ->when($request->subject_id, fn ($q, $id) => $q->where('subject_id', $id))
            ->when($request->print_status, fn ($q, $status) => $q->where('print_status', $status))
            ->latest()
            ->paginate(15)
            ->withQueryString();

        // Load Sections with Attached Question Details
        $sections = ExamPaperSection::with(['examClassPaper', 'questions.questionBank'])
            ->latest()
            ->paginate(15, ['*'], 'sections_page')
            ->withQueryString();

        // Question Bank pool for Section Builder
        $questionBanks = QuestionBank::with(['chapter', 'topic'])->get();

        // Classes with counts
        $classes = SchoolClass::withCount(['sections', 'classPapers'])
            ->orderBy('numeric_value')
            ->get();

        // Exam Sessions / Terms
        $examSessions = ExamSession::withCount(['classPapers', 'schedules'])
            ->orderBy('id')
            ->get();

        // Load Marks Entry & Evaluation Data
        $selectedSessionId = (int) ($request->get('exam_session_id')
            ?: ExamSession::whereHas('results')->orderByDesc('id')->value('id')
            ?: $examSessions->first()?->id
            ?: 1);
        $selectedClassId = (int) ($request->get('school_class_id') ?: $classes->first()?->id ?: 1);
        $selectedSectionId = $request->get('section_id') ? (int) $request->get('section_id') : null;

        $marksData = app(MarksAndResultService::class)->getMarksEntryData(
            $selectedSessionId,
            $selectedClassId,
            $selectedSectionId
        );

        return Inertia::render('ExamClassPapers/Index', [
            'papers' => $papers,
            'sections' => $sections,
            'classes' => $classes,
            'examSessions' => $examSessions,
            'subjects' => Subject::orderBy('subject_name')->get(),
            'questionBanks' => $questionBanks,
            'filters' => array_merge(
                $request->only(['search', 'school_class_id', 'exam_session_id', 'subject_id', 'print_status', 'section_id']),
                [
                    'school_class_id' => $selectedClassId,
                    'exam_session_id' => $selectedSessionId,
                ]
            ),
            'activeTab' => $activeTab,
            'markPapers' => $marksData['subjects'],
            'markStudents' => $marksData['students'],
            'examTerm' => [
                'id' => $marksData['session']?->id ?? $selectedSessionId,
                'name' => $marksData['session']?->title ?? 'Exam Session',
                'session_year' => $marksData['session']?->session_year ?? '',
            ],
            'classDetails' => [
                'id' => $marksData['class']?->id ?? $selectedClassId,
                'name' => $marksData['class']?->name ?? 'Class',
                'sections' => $marksData['class']?->sections ?? [],
            ],
            'teacher' => [
                'id' => auth()->id() ?? 1,
                'name' => auth()->user()?->name ?? 'Admin / Teacher',
                'emp_id' => 'EMP-001',
                'designation' => 'Class Teacher / Exam Controller',
            ],
        ]);
    }

    // --- Paper CRUD ---

    public function create(): Response
    {
        return Inertia::render('ExamClassPapers/Create', [
            'classes' => SchoolClass::orderBy('numeric_value')->get(),
            'subjects' => Subject::orderBy('subject_name')->get(),
            'examSessions' => ExamSession::orderBy('id')->get(),
        ]);
    }

    public function store(StoreExamClassPaperRequest $request): RedirectResponse
    {
        $this->paperService->createPaper($request->validated());

        return redirect()->route('exam-class-papers.index', ['tab' => 'papers'])
            ->with('success', 'Exam paper created successfully.');
    }

    public function update(UpdateExamClassPaperRequest $request, ExamClassPaper $exam_class_paper): RedirectResponse
    {
        $this->paperService->updatePaper($exam_class_paper, $request->validated());

        return redirect()->route('exam-class-papers.index', ['tab' => 'papers'])
            ->with('success', 'Exam paper updated successfully.');
    }

    public function destroy(ExamClassPaper $exam_class_paper): RedirectResponse
    {
        $this->paperService->deletePaper($exam_class_paper);

        return redirect()->route('exam-class-papers.index', ['tab' => 'papers'])
            ->with('success', 'Exam paper deleted successfully.');
    }

    // --- Section & Attached Questions Builder ---

    public function storeSection(StoreExamPaperSectionRequest $request): RedirectResponse
    {
        $this->paperService->addSection($request->validated());

        return redirect()->route('exam-class-papers.index', ['tab' => 'sections'])
            ->with('success', 'Section created and questions attached successfully.');
    }

    public function updateSection(UpdateExamPaperSectionRequest $request, ExamPaperSection $section): RedirectResponse
    {
        $this->paperService->updateSection($section, $request->validated());

        return redirect()->route('exam-class-papers.index', ['tab' => 'sections'])
            ->with('success', 'Section updated successfully.');
    }

    public function destroySection(ExamPaperSection $section): RedirectResponse
    {
        $this->paperService->deleteSection($section);

        return redirect()->route('exam-class-papers.index', ['tab' => 'sections'])
            ->with('success', 'Section deleted successfully.');
    }

    public function storeSectionQuestion(Request $request, ExamPaperSection $section): RedirectResponse
    {
        $validated = $request->validate([
            'question_bank_id' => 'required|exists:question_banks,id',
            'marks' => 'nullable|numeric|min:0.01',
            'order' => 'nullable|integer|min:1',
        ]);

        $this->paperService->addQuestionToSection($section, $validated);

        return back()->with('success', 'Question attached to section successfully.');
    }

    public function updateSectionQuestion(Request $request, ExamPaperSectionQuestion $sectionQuestion): RedirectResponse
    {
        $validated = $request->validate([
            'question_bank_id' => 'nullable|exists:question_banks,id',
            'marks' => 'nullable|numeric|min:0.01',
            'order' => 'nullable|integer|min:1',
        ]);

        $this->paperService->updateSectionQuestion($sectionQuestion, $validated);

        return back()->with('success', 'Section question updated successfully.');
    }

    public function destroySectionQuestion(ExamPaperSectionQuestion $sectionQuestion): RedirectResponse
    {
        $this->paperService->removeQuestionFromSection($sectionQuestion);

        return back()->with('success', 'Question removed from section successfully.');
    }

    // --- Printing & Bulk Actions ---

    public function printSingle(ExamClassPaper $examClassPaper)
    {
        $examClassPaper->load([
            'schoolClass',
            'subject',
            'examSession',
            'sections.questions.questionBank',
        ]);

        return view('prints.exam-paper-single', [
            'paper' => $examClassPaper,
            'settings' => SystemSetting::first(),
        ]);
    }

    public function bulkPrint(Request $request)
    {
        $ids = array_filter(array_map('intval', explode(',', (string) $request->get('ids', ''))));

        $papers = ExamClassPaper::with([
            'schoolClass',
            'subject',
            'examSession',
            'sections.questions.questionBank',
        ])->whereIn('id', $ids)->get();

        return view('prints.exam-paper-bulk', [
            'papers' => $papers,
            'settings' => SystemSetting::first(),
        ]);
    }

    public function markPrinted(BulkPrintPapersRequest $request): RedirectResponse
    {
        $this->paperService->updatePrintStatuses($request->validated('paper_ids'), 'printed');

        return redirect()->route('exam-class-papers.index', ['tab' => 'print'])
            ->with('success', 'Selected paper print statuses updated.');
    }

    public function show(ExamClassPaper $examClassPaper)
    {
        // 1. Eager load paper relations (sections and their attached question bank items)
        $examClassPaper->load([
            'schoolClass',
            'subject',
            'examSession',
            'sections.questions.questionBank',
        ]);

        // 2. Fetch question bank items matching this paper's subject (for section question picker)
        $questionBank = QuestionBank::where('subject_id', $examClassPaper->subject_id)->get();

        // 3. Render your Paper Detail / Section Management view
        return Inertia::render('ExamClassPapers/Show', [
            'paper' => $examClassPaper,
            'sections' => $examClassPaper->sections,
            'questionBank' => $questionBank,
        ]);
    }

    public function preview(ExamClassPaper $examClassPaper)
    {
        $examClassPaper->load([
            'schoolClass',
            'subject',
            'examSession',
            'sections.questions.questionBank',
        ]);

        return Inertia::render('ExamClassPapers/components/PaperPreview', [
            'paper' => $examClassPaper,
            'sections' => $examClassPaper->sections,
        ]);
    }
}
