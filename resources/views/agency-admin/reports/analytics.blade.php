<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>{{ $reportTitle }}</title>
    @include('admin.reports._styles')
</head>
<body>
@php
    $currentQueueTotal = (int) collect($statusCounts)->sum();
    $pendingRequests = (int) ($statusCounts['pending'] ?? 0);
    $followUpRequests = (int) ($statusCounts['needs_follow_up'] ?? 0);
    $awaitingConfirmation = (int) ($statusCounts['awaiting_confirmation'] ?? 0);
    $resolvedRequests = (int) ($statusCounts['answered'] ?? 0);
    $agencyActionRequired = $pendingRequests + $followUpRequests;
    $completionRate = $total > 0 ? (int) round(($resolvedRequests / $total) * 100) : 0;
@endphp
@include('admin.reports._header')
<main class="report-shell">
    <div class="report-intro">
        <strong>Agency:</strong> {{ $agency->agency_name }}. <strong>Reporting window:</strong> {{ $periodLabel }}. Demand and citizen-confirmed resolution activity are grouped by their event dates. The current queue is an as-of-now snapshot; evaluation ratings include published evaluations in the selected period. FAQ volume is all-time, while repeated question patterns use the most recent 90 days.
    </div>

    <section class="section">
        <div class="section-kicker">Service performance</div>
        <h2 class="section-title">Agency activity during {{ $periodLabel }}</h2>
        <table class="metric-table"><tr>
            <td class="metric-cell metric-cell-blue"><div class="metric-label">Requests received</div><div class="metric-value blue">{{ number_format($periodRequestCount) }}</div><div class="metric-note">Submitted during the selected period</div></td>
            <td class="metric-cell metric-cell-green"><div class="metric-label">Citizen-confirmed resolutions</div><div class="metric-value green">{{ number_format($periodResolutionCount) }}</div><div class="metric-note">Confirmed during the selected period</div></td>
            <td class="metric-cell metric-cell-purple"><div class="metric-label">First-reply coverage</div><div class="metric-value purple">{{ $firstResponseCoverage }}%</div><div class="metric-note">{{ number_format($firstResponseSampleSize) }} of {{ number_format($periodRequestCount) }} requests received a reply</div></td>
            <td class="metric-cell metric-cell-amber"><div class="metric-label">Average first reply</div><div class="metric-value amber">{{ $firstResponseTime ?? 'Not available' }}</div><div class="metric-note">Requests created during this period with a reply</div></td>
        </tr></table>
        <div class="callout">Across all active requests, <strong>{{ $completionRate }}%</strong> have reached citizen-confirmed resolution. The agency currently has <strong>{{ number_format($agencyActionRequired) }}</strong> requests that need an agency response or follow-up.</div>
    </section>

    <section class="section">
        <div class="section-kicker">Request activity</div>
        <h2 class="section-title">Request volume and confirmed outcomes</h2>
        <p class="section-subtitle">The series use different event dates: requests by submission date and resolutions by citizen confirmation date. Resolutions can exceed new requests when earlier work is completed.</p>
        <table class="report-table">
            <thead><tr><th>Period</th><th class="number">Requests received</th><th class="number">Citizen-confirmed resolutions</th></tr></thead>
            <tbody>
            @forelse($reportTrend as $row)
                <tr><td>{{ $row['label'] }}</td><td class="number">{{ number_format($row['submitted']) }}</td><td class="number">{{ number_format($row['answered']) }}</td></tr>
            @empty
                <tr><td colspan="3">No request activity is available for this period.</td></tr>
            @endforelse
            </tbody>
        </table>
    </section>

    <section class="section">
        <div class="section-kicker">Current workload</div>
        <h2 class="section-title">Where requests stand now</h2>
        <p class="section-subtitle">Current status counts, separate from the selected activity period.</p>
        <table class="report-table">
            <thead><tr><th>Request status</th><th class="number">Requests</th><th class="number">Share of current queue</th></tr></thead>
            <tbody>
                @foreach([
                    ['Waiting for agency response', $pendingRequests],
                    ['Needs follow-up from agency', $followUpRequests],
                    ['Awaiting citizen confirmation', $awaitingConfirmation],
                    ['Citizen-confirmed resolved', $resolvedRequests],
                ] as [$label, $amount])
                    <tr><td>{{ $label }}</td><td class="number">{{ number_format($amount) }}</td><td class="number">{{ $currentQueueTotal > 0 ? round(($amount / $currentQueueTotal) * 100) : 0 }}%</td></tr>
                @endforeach
            </tbody>
        </table>
        <div class="callout"><strong>{{ number_format($openCount) }} requests need agency action.</strong> Requests awaiting citizen confirmation are tracked separately because the next step belongs to the citizen.</div>
    </section>

    <section class="section">
        <div class="section-kicker">Citizen satisfaction</div>
        <h2 class="section-title">Published evaluations during {{ $periodLabel }}</h2>
        <table class="metric-table"><tr>
            <td class="metric-cell metric-cell-blue"><div class="metric-label">Evaluations</div><div class="metric-value blue">{{ number_format($evaluationPeriodTotal) }}</div><div class="metric-note">Published in selected period</div></td>
            <td class="metric-cell metric-cell-purple"><div class="metric-label">Average rating</div><div class="metric-value purple">{{ $evaluationPeriodAverage !== null ? number_format((float) $evaluationPeriodAverage, 1) . ' / 5' : 'Not available' }}</div><div class="metric-note">Published evaluations only</div></td>
            <td class="metric-cell metric-cell-green"><div class="metric-label">Response coverage</div><div class="metric-value green">{{ $evaluationPeriodResponseRate }}%</div><div class="metric-note">{{ number_format($evaluationPeriodResponded) }} have an official reply</div></td>
            <td class="metric-cell metric-cell-amber"><div class="metric-label">Awaiting agency reply</div><div class="metric-value amber">{{ number_format($evaluationPeriodAwaitingResponse) }}</div><div class="metric-note">Published evaluations without a reply</div></td>
        </tr></table>
        <div class="section-subtitle" style="margin-top:10px;margin-bottom:4px;">Rating distribution</div>
        <table class="status-row">
            @foreach(range(5, 1) as $rating)
                <tr><td>{{ $rating }} out of 5 stars</td><td>{{ number_format((int) ($evaluationRatingDistribution[$rating] ?? 0)) }}</td></tr>
            @endforeach
        </table>
    </section>

    <section class="section">
        <div class="section-kicker">Knowledge improvement</div>
        <h2 class="section-title">Repeated questions to review</h2>
        <p class="section-subtitle">Repeated wording from the last 90 days can point to topics that may need a clearer public FAQ. Review the source records before publishing an answer.</p>
        @if($popularQuestions->isNotEmpty())
            <table class="report-table">
                <thead><tr><th>Question pattern</th><th class="number">Related requests</th></tr></thead>
                <tbody>
                @foreach($popularQuestions as $question)
                    <tr><td>{{ \Illuminate\Support\Str::limit($question['question'], 150) }}</td><td class="number">{{ number_format($question['count']) }}</td></tr>
                @endforeach
                </tbody>
            </table>
        @else
            <div class="empty">No repeated question patterns met the reporting threshold.</div>
        @endif
        <div class="callout"><strong>{{ number_format($faqCount) }} FAQs</strong> are currently on file for this agency.</div>
    </section>

    @include('admin.reports._footer')
</main>
</body>
</html>
