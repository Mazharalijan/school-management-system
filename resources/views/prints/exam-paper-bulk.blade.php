<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Bulk Print Exam Papers</title>
    @include('prints.partials.exam-paper-styles')
</head>
<body>

    <div class="no-print-bar">
        <div>
            <strong>Bulk Paper Printing</strong> &bull; Total Papers: {{ count($papers) }}
        </div>
        <div style="display: flex; gap: 8px;">
            <button onclick="window.print()" class="btn btn-primary">Print All ({{ count($papers) }})</button>
            <button onclick="window.history.back()" class="btn btn-secondary">Back</button>
        </div>
    </div>

    @forelse ($papers as $paper)
        @include('prints.partials.exam-paper', ['paper' => $paper, 'settings' => $settings])
    @empty
        <div class="paper-container">No papers were selected for printing.</div>
    @endforelse

</body>
</html>
