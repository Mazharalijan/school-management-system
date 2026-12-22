@php
    /** @var \App\Models\ExamClassPaper $paper */
    /** @var \App\Models\SystemSetting|null $settings */
    $formatMarks = fn ($value) => rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.');
    $allowedQuestionTags = '<p><br><strong><b><em><i><u><s><mark><ul><ol><li><table><thead><tbody><tr><td><th><sub><sup><span>';
    $sessionLabel = trim(($paper->examSession?->title ?? '').' '.($paper->examSession?->session_year ? '('.$paper->examSession->session_year.')' : ''));
    $questionNumber = 0;
@endphp

<div class="paper-container">
    <div class="header">
        @if ($settings?->logo_url)
            <img src="{{ $settings->logo_url }}" alt="" class="logo">
        @endif
        <div class="school-title">{{ $settings?->school_name ?? config('app.name') }}</div>
        @if ($settings?->school_tagline || $settings?->address)
            <div class="school-subtitle">{{ collect([$settings?->school_tagline, $settings?->address])->filter()->implode(' • ') }}</div>
        @endif
        <div class="exam-title">{{ $paper->paper_title }}</div>
        @if ($sessionLabel !== '')
            <div class="school-subtitle">{{ $sessionLabel }}</div>
        @endif

        <div class="meta-grid">
            <div>Class: {{ $paper->schoolClass?->name ?? 'N/A' }}</div>
            <div>Subject: {{ $paper->subject?->subject_name ?? 'N/A' }}</div>
            <div>Time: {{ $paper->duration_minutes ? $paper->duration_minutes.' Mins' : '—' }}</div>
            <div style="text-align: right;">Total Marks: {{ $formatMarks($paper->total_marks) }}</div>
        </div>
    </div>

    <div class="student-fields">
        <div>Student Name: <span class="fill-line" style="min-width: 200px;"></span></div>
        <div>Roll No: <span class="fill-line" style="min-width: 80px;"></span></div>
        <div>Section: <span class="fill-line" style="min-width: 60px;"></span></div>
    </div>

    @if ($paper->instructions)
        <div class="instructions-box">
            <strong>General Instructions:</strong>
            <div>{!! nl2br(e($paper->instructions)) !!}</div>
        </div>
    @endif

    <div class="sections-container">
        @foreach ($paper->sections as $section)
            <div class="section-header">
                <h3>SECTION {{ $section->section_name }}</h3>
                <p>
                    @if ($section->title)({{ $section->title }}) &bull; @endif
                    [Max Marks: {{ $formatMarks($section->total_marks) }}]
                </p>
            </div>

            <div class="questions-list">
                @forelse ($section->questions as $qItem)
                    @php($questionNumber++)
                    <div class="question-item">
                        <div class="question-row">
                            <div class="question-text">
                                <strong>Q{{ $questionNumber }}.</strong>
                                {!! strip_tags($qItem->questionBank?->question ?? '', $allowedQuestionTags) !!}
                            </div>
                            <div class="question-marks">
                                [{{ $formatMarks($qItem->marks) }} {{ (float) $qItem->marks === 1.0 ? 'Mark' : 'Marks' }}]
                            </div>
                        </div>
                    </div>
                @empty
                    <div class="empty-section no-print">No questions attached to this section yet.</div>
                @endforelse
            </div>
        @endforeach
    </div>
</div>
