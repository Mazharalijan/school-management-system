<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $paper->paper_title }} - Print</title>
    @include('prints.partials.exam-paper-styles')
</head>
<body>

    <div class="no-print-bar">
        <div>
            <strong>{{ $paper->paper_title }}</strong> &bull; Class: {{ $paper->schoolClass?->name }} ({{ $paper->subject?->subject_name }})
        </div>
        <div style="display: flex; gap: 8px;">
            <button onclick="window.print()" class="btn btn-primary">Print Paper</button>
            <button onclick="window.history.back()" class="btn btn-secondary">Back</button>
        </div>
    </div>

    @include('prints.partials.exam-paper', ['paper' => $paper, 'settings' => $settings])

</body>
</html>
