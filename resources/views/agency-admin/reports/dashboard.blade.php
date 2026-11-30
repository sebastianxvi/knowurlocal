<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>{{ $reportTitle }}</title>
    @include('admin.reports._styles')
</head>
<body>
@php
    $totalRequests = (int) ($counts['total'] ?? 0);
    $pendingRequests = (int) ($counts['pending'] ?? 0);
    $followUpRequests = (int) ($counts['follow_up'] ?? 0);
    $awaitingConfirmation = (int) ($counts['awaiting_confirmation'] ?? 0);
    $resolvedRequests = (int) ($counts['answered'] ?? 0);
    $openRequests = $pendingRequests + $followUpRequests + $awaitingConfirmation;
    $resolutionRate = $totalRequests > 0 ? (int) round(($resolvedRequests / $totalRequests) * 100) : 0;
    $publishedEvaluations = (int) ($evaluationCounts['total'] ?? 0);
    $unansweredEvaluations = (int) ($evaluationCounts['unanswered'] ?? 0);
    $evaluationResponseRate = $publishedEvaluations > 0
        ? (int) round((($publishedEvaluations - $unansweredEvaluations) / $publishedEvaluations) * 100)
        : 0;
    $faqCandidates = $popularQuestions->filter(fn ($item) => !($item['faq_match'] ?? false))->count();
@endphp
@include('admin.reports._header')
<main class="report-shell">
    <div class="report-intro">
        <strong>Agency snapshot</strong> for {{ $agency->agency_name }}. Support counts exclude deleted tickets; evaluation figures include published evaluations. The report summarizes aggregate activity and does not include citizen names or ticket conversations.
    </div>

    <section class="section">
        <div class="section-kicker">At a glance</div>
        <h2 class="section-title">Current service workload</h2>
        <p class="section-subtitle">All-time request totals and current response performance as of the report generation time.</p>
        <table class="metric-table"><tr>
            <td class="metric-cell metric-cell-blue"><div class="metric-label">Support requests</div><div class="metric-value blue">{{ number_format($totalRequests) }}</div><div class="metric-note">Active, non-deleted requests</div></td>
            <td class="metric-cell metric-cell-amber"><div class="metric-label">Open workload</div><div class="metric-value amber">{{ number_format($openRequests) }}</div><div class="metric-note">Pending, follow-up, or awaiting citizen</div></td>
            <td class="metric-cell metric-cell-green"><div class="metric-label">Citizen-confirmed resolutions</div><div class="metric-value green">{{ number_format($resolvedRequests) }}</div><div class="metric-note">{{ $resolutionRate }}% of all recorded requests</div></td>
            <td class="metric-cell metric-cell-purple"><div class="metric-label">Average first reply</div><div class="metric-value purple">{{ $firstResponseTime ?? 'Not available' }}</div><div class="metric-note">{{ number_format($firstResponseSampleSize) }} requests with an official reply</div></td>
        </tr></table>
    </section>

    <section class="section">
        <div class="section-kicker">Current queue</div>
        <h2 class="section-title">Where requests stand now</h2>
        <p class="section-subtitle">Status counts are a current snapshot, not activity limited to a date range.</p>
        <table class="report-table">
            <thead><tr><th>Request status</th><th class="number">Requests</th><th class="number">Share of total</th></tr></thead>
            <tbody>
                @foreach([
                    ['Waiting for agency response', $pendingRequests, 'badge-amber'],
                    ['Needs follow-up', $followUpRequests, 'badge-blue'],
                    ['Awaiting citizen confirmation', $awaitingConfirmation, 'badge-purple'],
                    ['Citizen-confirmed resolved', $resolvedRequests, 'badge-green'],
                ] as [$label, $amount, $badge])
                    <tr><td>{{ $label }}</td><td class="number">{{ number_format($amount) }}</td><td class="number">{{ $totalRequests > 0 ? round(($amount / $totalRequests) * 100) : 0 }}%</td></tr>
                @endforeach
            </tbody>
        </table>
    </section>

    <section class="section">
        <div class="section-kicker">Public feedback</div>
        <h2 class="section-title">Service evaluations</h2>
        <table class="metric-table"><tr>
            <td class="metric-cell metric-cell-blue"><div class="metric-label">Published evaluations</div><div class="metric-value blue">{{ number_format($publishedEvaluations) }}</div><div class="metric-note">Public feedback received</div></td>
            <td class="metric-cell metric-cell-purple"><div class="metric-label">Average rating</div><div class="metric-value purple">{{ $publishedEvaluations > 0 ? number_format((float) $evaluationCounts['average'], 1) . ' / 5' : 'Not available' }}</div><div class="metric-note">Published evaluations only</div></td>
            <td class="metric-cell metric-cell-green"><div class="metric-label">Response coverage</div><div class="metric-value green">{{ $evaluationResponseRate }}%</div><div class="metric-note">{{ number_format($publishedEvaluations - $unansweredEvaluations) }} evaluations have an official reply</div></td>
            <td class="metric-cell metric-cell-amber"><div class="metric-label">Awaiting reply</div><div class="metric-value amber">{{ number_format($unansweredEvaluations) }}</div><div class="metric-note">Published evaluations without an agency response</div></td>
        </tr></table>
    </section>

    <section class="section">
        <div class="section-kicker">Knowledge opportunities</div>
        <h2 class="section-title">Repeated citizen questions</h2>
        <p class="section-subtitle">Repeated question wording can point to FAQ topics that need clearer public answers. Counts reflect the dashboard's recent request sample.</p>
        @if($popularQuestions->isNotEmpty())
            <table class="report-table">
                <thead><tr><th>Question pattern</th><th class="number">Requests</th><th>FAQ signal</th></tr></thead>
                <tbody>
                @foreach($popularQuestions as $question)
                    <tr>
                        <td>{{ \Illuminate\Support\Str::limit($question['question'], 150) }}</td>
                        <td class="number">{{ number_format($question['count']) }}</td>
                        <td>{{ $question['faq_match'] ? 'Related FAQ exists; review it' : 'Potential FAQ candidate' }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @else
            <div class="empty">No repeated question patterns met the reporting threshold.</div>
        @endif
        <div class="callout"><strong>{{ $popularQuestions->count() }} repeated patterns</strong> identified, including <strong>{{ $faqCandidates }} potential FAQ candidates</strong>.</div>
    </section>

    <section class="section">
        <div class="section-kicker">Shared work</div>
        <h2 class="section-title">Administrator collaboration</h2>
        <table class="metric-table"><tr>
            <td class="metric-cell metric-cell-purple"><div class="metric-label">Open tasks</div><div class="metric-value purple">{{ number_format($collaborationOpenCount) }}</div><div class="metric-note">Tasks open or in progress</div></td>
            <td class="metric-cell metric-cell-blue"><div class="metric-label">Assigned to you</div><div class="metric-value blue">{{ number_format($collaborationYourActionCount) }}</div><div class="metric-note">Tasks requiring your action</div></td>
            <td class="metric-cell metric-cell-amber"><div class="metric-label">Overdue for you</div><div class="metric-value amber">{{ number_format($collaborationOverdueCount) }}</div><div class="metric-note">Open tasks past their due date</div></td>
            <td class="metric-cell metric-cell-blue"><div class="metric-label">Visible shared tasks</div><div class="metric-value blue">{{ number_format($collaborationTasks->count()) }}</div><div class="metric-note">Current task list snapshot</div></td>
        </tr></table>
    </section>

    @include('admin.reports._footer')
</main>
</body>
</html>
