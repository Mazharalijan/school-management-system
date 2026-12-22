<?php

use App\Http\Controllers\Accounting\ExpenseController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\RegisteredUserController;
use App\Http\Controllers\CertificateController;
use App\Http\Controllers\ClassMatrixController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Exam\ExamClassPaperController;
use App\Http\Controllers\Exam\ExamPaperController;
use App\Http\Controllers\Exam\ExamScheduleController;
use App\Http\Controllers\Exam\ExamSessionController;
use App\Http\Controllers\Exam\StudentMarkController;
use App\Http\Controllers\ExamPaperAccountingController;
use App\Http\Controllers\FeeController;
use App\Http\Controllers\FeeHeadController;
use App\Http\Controllers\FeeInvoiceController;
use App\Http\Controllers\FeeStructureController;
use App\Http\Controllers\InventoryController;
use App\Http\Controllers\QuestionBankController;
use App\Http\Controllers\StaffController;
use App\Http\Controllers\StaffSalaryController;
use App\Http\Controllers\StudentController;
use App\Http\Controllers\StudentFineController;
use App\Http\Controllers\StudentPromotionController;
use App\Http\Controllers\SystemSettingController;
use App\Http\Controllers\TimetableController;
use Illuminate\Support\Facades\Route;

// --- Guest Authentication Routes ---
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('/login', [AuthenticatedSessionController::class, 'store']);
    Route::get('/register', [RegisteredUserController::class, 'create'])->name('register');
    Route::post('/register', [RegisteredUserController::class, 'store']);
});

// --- Authenticated Operator Routes ---
Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');

    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');

    // --- Class Matrix Routes ---
    Route::get('/classes', [ClassMatrixController::class, 'index'])->name('classes.index');
    Route::post('/classes', [ClassMatrixController::class, 'storeClass'])->name('classes.store');
    Route::put('/classes/{class}', [ClassMatrixController::class, 'updateClass'])->name('classes.update');
    Route::delete('/classes/{class}', [ClassMatrixController::class, 'destroyClass'])->name('classes.destroy');

    Route::post('/sections', [ClassMatrixController::class, 'storeSection'])->name('sections.store');
    Route::put('/sections/{section}', [ClassMatrixController::class, 'updateSection'])->name('sections.update');
    Route::delete('/sections/{section}', [ClassMatrixController::class, 'destroySection'])->name('sections.destroy');

    // --- Student Promotion Routes ---
    Route::prefix('students/promotion')->name('students.promotion.')->group(function () {
        Route::get('/', [StudentPromotionController::class, 'index'])->name('index');
        Route::post('/', [StudentPromotionController::class, 'promote'])->name('store');
        Route::post('/{student}/single', [StudentPromotionController::class, 'promoteSingle'])->name('single');
    });

    // --- Student & Staff Routes ---
    Route::get('students/search', [StudentController::class, 'search'])->name('students.search');
    Route::resource('students', StudentController::class)->except(['create', 'edit', 'show']);
    Route::get('students/{student}', [StudentController::class, 'show'])->name('students.show');
    Route::resource('staff', StaffController::class)->except(['create', 'edit', 'show']);

    // --- Student Certificates & Document Print Routes ---
    Route::prefix('certificates')->name('certificates.')->group(function () {
        Route::get('/', [CertificateController::class, 'index'])->name('index');
        Route::post('/', [CertificateController::class, 'store'])->name('store');
        Route::post('/{certificate}/print', [CertificateController::class, 'recordPrint'])->name('record-print');
        Route::delete('/{certificate}', [CertificateController::class, 'destroy'])->name('destroy');
    });

    // --- System Settings Routes ---
    Route::get('/settings', [SystemSettingController::class, 'edit'])->name('settings.edit');
    Route::post('/settings', [SystemSettingController::class, 'update'])->name('settings.update');

    // --- Fee Management Routes ---
    Route::prefix('fees')->name('fees.')->group(function () {
        // Fee Heads
        Route::resource('heads', FeeHeadController::class)->except(['create', 'edit', 'show']);

        // Class Fee Structure Setup
        Route::get('structure', [FeeStructureController::class, 'index'])->name('structure.index');
        Route::post('structure', [FeeStructureController::class, 'store'])->name('structure.store');

        // Invoices & Voucher Generation
        Route::get('invoices', [FeeInvoiceController::class, 'index'])->name('invoices.index');
        Route::post('invoices/generate', [FeeInvoiceController::class, 'generate'])->name('invoices.generate');
        Route::get('invoices/class-students', [FeeInvoiceController::class, 'classStudents'])->name('invoices.class-students');
        Route::get('invoices/{invoice}', [FeeInvoiceController::class, 'show'])->name('invoices.show')->withTrashed();
        Route::post('invoices/{invoice}/collect', [FeeInvoiceController::class, 'collectPayment'])->name('invoices.collect');
        Route::post('invoices/{invoice}/cancel', [FeeInvoiceController::class, 'cancel'])->name('invoices.cancel');

        // Additional Fee Configurations
        Route::post('/student-profile', [FeeController::class, 'storeStudentProfile'])->name('student-profile.store');
        Route::get('/student-profile/{student}/context', [FeeController::class, 'studentFeeContext'])->name('student-profile.context');
        Route::post('/payments/collect', [FeeController::class, 'collectPayment'])->name('payments.collect');
        Route::post('/payments/{payment}/void', [FeeController::class, 'voidPayment'])->name('payments.void');
    });

    // --- Staff Salary Routes ---
    Route::post('/staff/salary/advance', [StaffSalaryController::class, 'issueAdvance'])->name('staff.salary.advance');
    Route::post('/staff/salary/settlement', [StaffSalaryController::class, 'processSettlement'])->name('staff.salary.settlement');
    Route::post('/staff/salary/settlement/{settlement}/reverse', [StaffSalaryController::class, 'reverseSettlement'])->name('staff.salary.settlement.reverse');

    // --- Inventory Routes ---
    Route::get('/inventory', [InventoryController::class, 'index'])->name('inventory.index');
    Route::post('/inventory/items', [InventoryController::class, 'store'])->name('inventory.items.store');
    Route::put('/inventory/items/{item}', [InventoryController::class, 'update'])->name('inventory.items.update');
    Route::delete('/inventory/items/{item}', [InventoryController::class, 'destroy'])->name('inventory.items.destroy');
    Route::post('/inventory/allocate', [InventoryController::class, 'allocate'])->name('inventory.allocate');
    Route::post('/inventory/return/{id}', [InventoryController::class, 'returnAsset'])->name('inventory.return');
    Route::post('/inventory/report-damaged', [InventoryController::class, 'reportDamaged'])->name('inventory.report-damaged');

    // --- Question Bank & Hierarchy Routes ---
    Route::prefix('question-bank')->name('question-bank.')->group(function () {
        Route::get('/', [QuestionBankController::class, 'index'])->name('index');
        Route::get('/create', [QuestionBankController::class, 'create'])->name('create');
        Route::post('/', [QuestionBankController::class, 'store'])->name('store');
        Route::post('/batch', [QuestionBankController::class, 'storeBatch'])->name('batch.store');
        Route::get('/{questionBank}', [QuestionBankController::class, 'show'])->name('show');
        Route::get('/{questionBank}/edit', [QuestionBankController::class, 'edit'])->name('edit');
        Route::put('/{questionBank}', [QuestionBankController::class, 'update'])->name('update');
        Route::delete('/{questionBank}', [QuestionBankController::class, 'destroy'])->name('destroy');

        // Subjects CRUD
        Route::post('/subjects', [QuestionBankController::class, 'storeSubject'])->name('subjects.store');
        Route::put('/subjects/{subject}', [QuestionBankController::class, 'updateSubject'])->name('subjects.update');
        Route::delete('/subjects/{subject}', [QuestionBankController::class, 'destroySubject'])->name('subjects.destroy');

        // Chapters CRUD
        Route::post('/chapters', [QuestionBankController::class, 'storeChapter'])->name('chapters.store');
        Route::put('/chapters/{chapter}', [QuestionBankController::class, 'updateChapter'])->name('chapters.update');
        Route::delete('/chapters/{chapter}', [QuestionBankController::class, 'destroyChapter'])->name('chapters.destroy');

        // Topics CRUD
        Route::post('/topics', [QuestionBankController::class, 'storeTopic'])->name('topics.store');
        Route::put('/topics/{topic}', [QuestionBankController::class, 'updateTopic'])->name('topics.update');
        Route::delete('/topics/{topic}', [QuestionBankController::class, 'destroyTopic'])->name('topics.destroy');

        // AJAX Dependent Dropdown Helpers
        Route::get('/ajax/subjects/{subject}/chapters', [QuestionBankController::class, 'getChapters'])->name('ajax.chapters');
        Route::get('/ajax/chapters/{chapter}/topics', [QuestionBankController::class, 'getTopics'])->name('ajax.topics');
    });

    // --- Exam Class Papers & Printing Management Routes ---
    Route::prefix('exam-class-papers')->name('exam-class-papers.')->group(function () {
        // Print Views & Bulk Printing (registered before resource to prevent route parameter collision)
        Route::get('/bulk-print', [ExamClassPaperController::class, 'bulkPrint'])->name('bulk-print');
        Route::post('/mark-printed', [ExamClassPaperController::class, 'markPrinted'])->name('mark-printed');
        Route::get('/{examClassPaper}/print-single', [ExamClassPaperController::class, 'printSingle'])->name('print-single');

        // Section Management under Paper context
        Route::post('/{examClassPaper}/sections', [ExamClassPaperController::class, 'storeSection'])->name('sections.store');
    });

    Route::get('/exam-class-papers/{exam_class_paper}/preview', [ExamClassPaperController::class, 'preview'])
        ->name('exam-class-papers.preview');

    Route::resource('exam-class-papers', ExamClassPaperController::class)->except(['edit']);

    // Flat Section Management Alias Route
    Route::post('paper/sections', [ExamClassPaperController::class, 'storeSection'])->name('paper.sections.store');

    // --- Exam Paper Sections & Questions Management Routes ---
    Route::prefix('exam-paper-sections/{section}')->name('exam-paper-sections.')->group(function () {
        Route::put('/', [ExamClassPaperController::class, 'updateSection'])->name('update');
        Route::delete('/', [ExamClassPaperController::class, 'destroySection'])->name('destroy');

        // Section Questions Management
        Route::post('/questions', [ExamClassPaperController::class, 'storeSectionQuestion'])->name('questions.store');
    });

    Route::prefix('exam-paper-section-questions/{sectionQuestion}')->name('exam-paper-section-questions.')->group(function () {
        Route::put('/', [ExamClassPaperController::class, 'updateSectionQuestion'])->name('update');
        Route::delete('/', [ExamClassPaperController::class, 'destroySectionQuestion'])->name('destroy');
    });

    // --- Exam Sessions & Schedules Routes ---
    Route::resource('sessions', ExamSessionController::class)->except(['create', 'edit', 'show']);
    Route::resource('schedules', ExamScheduleController::class)->except(['create', 'edit', 'show']);

    // --- Question Papers Legacy Routes ---
    Route::resource('papers', ExamPaperController::class)->only(['index', 'create', 'store', 'show']);
    Route::patch('papers/{examPaper}/print-status', [ExamPaperController::class, 'updatePrintStatus'])
        ->name('papers.update-print-status');

    // --- Marks Entry, Processing & DMC Routes ---
    Route::get('marks/entry', [StudentMarkController::class, 'entryForm'])->name('marks.entry');
    Route::post('marks/bulk-store', [StudentMarkController::class, 'storeBulkMarks'])->name('marks.bulk-store');
    Route::post('marks/process-results', [StudentMarkController::class, 'processResults'])->name('marks.process-results');
    Route::get('marks/dmc/{examResult}', [StudentMarkController::class, 'dmcView'])->name('marks.dmc');
    Route::post('marks/dmc/{examResult}/print', [StudentMarkController::class, 'recordDmcPrint'])->name('marks.dmc.print');

    // --- Timetable Generator & Schedule Routes ---

    Route::prefix('timetable')->name('timetable.')->group(function () {
        Route::get('/', [TimetableController::class, 'index'])->name('index');
        Route::post('/slot', [TimetableController::class, 'storeSlot'])->name('slot.store');
        Route::post('/slots', [TimetableController::class, 'storeSlot'])->name('slots.store');
        Route::post('/update-school-timings', [TimetableController::class, 'updateSchoolTimings'])->name('update-school-timings');
        Route::post('/fulltime-teacher-config', [TimetableController::class, 'updateFullTimeTeacherConfig'])->name('fulltime-teacher-config');
        Route::post('/auto-generate', [TimetableController::class, 'autoGenerate'])
            ->name('auto-generate');
        Route::post('/generate', [TimetableController::class, 'generate'])
            ->name('generate');
        Route::post('/update-break-config', [TimetableController::class, 'updateBreakConfig'])
            ->name('break-config.update');
    });

    // --- Expenses & Profit and Loss (P&L) Routes ---
    Route::prefix('expenses')->name('expenses.')->group(function () {
        Route::get('/', [ExpenseController::class, 'index'])->name('index');
        Route::post('/', [ExpenseController::class, 'store'])->name('store');
        Route::put('/{expense}', [ExpenseController::class, 'update'])->name('update');
        Route::delete('/{expense}', [ExpenseController::class, 'destroy'])->name('destroy');
        Route::post('/categories', [ExpenseController::class, 'storeCategory'])->name('categories.store');
        Route::put('/categories/{category}', [ExpenseController::class, 'updateCategory'])->name('categories.update');
        Route::delete('/categories/{category}', [ExpenseController::class, 'destroyCategory'])->name('categories.destroy');
    });

    // --- Student Fines Routes ---
    Route::prefix('fines')->name('fines.')->group(function () {
        Route::get('/', [StudentFineController::class, 'index'])->name('index');
        Route::post('/', [StudentFineController::class, 'store'])->name('store');
        Route::post('/{fine}/collect', [StudentFineController::class, 'collect'])->name('collect');
        Route::post('/{fine}/waive', [StudentFineController::class, 'waive'])->name('waive');
        Route::post('/{fine}/reverse', [StudentFineController::class, 'reverseCollection'])->name('reverse');
        Route::delete('/{fine}', [StudentFineController::class, 'destroy'])->name('destroy');
    });

    // --- Exam Paper Money & P&L Module Routes ---
    Route::prefix('exam-paper-accounting')->name('exam-paper-accounting.')->group(function () {
        Route::get('/', [ExamPaperAccountingController::class, 'index'])->name('index');
        Route::post('/fees/generate-class', [ExamPaperAccountingController::class, 'generateClassFees'])->name('fees.generate-class');
        Route::post('/fees/store', [ExamPaperAccountingController::class, 'storeFee'])->name('fees.store');
        Route::post('/fees/{paperFee}/collect', [ExamPaperAccountingController::class, 'collectFee'])->name('fees.collect');
        Route::delete('/fees/{paperFee}', [ExamPaperAccountingController::class, 'destroyFee'])->name('fees.destroy');
        Route::post('/fees/{paperFee}/reverse', [ExamPaperAccountingController::class, 'reverseFeeCollection'])->name('fees.reverse');
        Route::put('/expenses/{expense}', [ExamPaperAccountingController::class, 'updateExpense'])->name('expenses.update');
        Route::post('/expenses', [ExamPaperAccountingController::class, 'storeExpense'])->name('expenses.store');
        Route::delete('/expenses/{expense}', [ExamPaperAccountingController::class, 'destroyExpense'])->name('expenses.destroy');
    });

});
