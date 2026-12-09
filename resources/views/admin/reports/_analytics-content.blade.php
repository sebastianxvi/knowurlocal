<div class="report-intro">
    <strong>Reporting window:</strong> {{ $periodLabel }}. Request activity and published evaluation ratings follow this period. Current queue counts are a snapshot at generation time. Chatbot, FAQ, and feedback totals are all-time unless a section says otherwise.
</div>

<section class="section">
    <div class="section-kicker">Executive summary</div>
    <h2 class="section-title">System activity during {{ $periodLabel }}</h2>
    <table class="metric-table"><tr>
        <td class="metric-cell metric-cell-blue"><div class="metric-label">Requests received</div><div class="metric-value blue">{{ number_format($trendSubmitted) }}</div><div class="metric-note">Submitted during the selected period</div></td>
        <td class="metric-cell metric-cell-green"><div class="metric-label">Citizen-confirmed resolutions</div><div class="metric-value green">{{ number_format($trendAnswered) }}</div><div class="metric-note">Confirmed during the selected period</div></td>
        <td class="metric-cell metric-cell-amber"><div class="metric-label">Current open workload</div><div class="metric-value amber">{{ number_format($openInquiries) }}</div><div class="metric-note">Awaiting response, follow-up, or confirmation</div></td>
        <td class="metric-cell metric-cell-purple"><div class="metric-label">First-reply coverage</div><div class="metric-value purple">{{ $firstResponseCoverage }}%</div><div class="metric-note">{{ number_format($firstResponseSampleSize) }} of {{ number_format($trendSubmitted) }} requests received a reply</div></td>
    </tr></table>
    <div class="callout">First-reply timing uses the first response actually sent to a citizen. It covers requests created during {{ $periodLabel }} that have a recorded first reply; coverage is {{ $firstResponseCoverage }}%.</div>
</section>

<section class="section">
    <div class="section-kicker">Support workload</div>
    <h2 class="section-title">Current system-wide queue</h2>
    <p class="section-subtitle">Ticket totals and statuses are current snapshots. The first-reply average below covers requests created during the selected reporting period.</p>
    <table class="metric-table"><tr>
        <td class="metric-cell metric-cell-blue"><div class="metric-label">All requests</div><div class="metric-value blue">{{ number_format($totalInquiries) }}</div><div class="metric-note">Active, non-deleted requests</div></td>
        <td class="metric-cell metric-cell-amber"><div class="metric-label">Not yet resolved</div><div class="metric-value amber">{{ number_format($openInquiries) }}</div><div class="metric-note">Pending, awaiting confirmation, or follow-up</div></td>
        <td class="metric-cell metric-cell-green"><div class="metric-label">Citizen-confirmed resolved</div><div class="metric-value green">{{ number_format($answeredInquiries) }}</div><div class="metric-note">{{ $responseRate }}% of active requests</div></td>
        <td class="metric-cell metric-cell-purple"><div class="metric-label">Average first official reply</div><div class="metric-value purple">{{ $averageResponseTime ?? 'Not available' }}</div><div class="metric-note">{{ number_format($firstResponseSampleSize) }} requests created during the selected period with a reply</div></td>
    </tr></table>
    <table class="status-row">
        <tr><td>Citizens who opened their answer</td><td class="green">{{ number_format($seenAnswers) }}</td></tr>
        <tr><td>Answers not yet opened</td><td class="amber">{{ number_format($unseenAnswers) }}</td></tr>
    </table>
</section>

<section class="section">
    <div class="section-kicker">Request activity</div>
    <h2 class="section-title">What happened during {{ $periodLabel }}?</h2>
    <p class="section-subtitle">Requests are grouped by submission date; resolutions are grouped by the date a citizen confirmed completion. Resolutions may exceed new requests when earlier work is completed.</p>
    <table class="report-table">
        <thead><tr><th>Date</th><th>Period</th><th class="number">Requests received</th><th class="number">Citizen-confirmed resolutions</th></tr></thead>
        <tbody>
        @forelse($inquiryTrend as $day)
            <tr>
                <td>{{ \Carbon\Carbon::parse($day['date'])->format('M d, Y') }}</td>
                <td>{{ $day['label'] }}</td>
                <td class="number">{{ number_format($day['submitted']) }}</td>
                <td class="number">{{ number_format($day['answered']) }}</td>
            </tr>
        @empty
            <tr><td colspan="4">No request activity is available for this period.</td></tr>
        @endforelse
        </tbody>
    </table>
    <div class="callout"><strong>{{ number_format($trendSubmitted) }} requests received</strong> and <strong>{{ number_format($trendAnswered) }} citizen-confirmed resolutions</strong> were recorded during the selected period.</div>
</section>

<section class="section">
    <div class="section-kicker">Current workload</div>
    <h2 class="section-title">Where requests stand now</h2>
    <p class="section-subtitle">These counts show the current queue, not only activity within the selected period.</p>
    <table class="status-row">
        <tr><td>Waiting for an administrator response</td><td class="amber">{{ number_format($pendingInquiries) }}</td></tr>
        <tr><td>Answer sent, waiting for citizen confirmation</td><td class="purple">{{ number_format($awaitingConfirmation) }}</td></tr>
        <tr><td>Citizen requested additional help</td><td class="blue">{{ number_format($needsFollowUp) }}</td></tr>
        <tr><td>Citizen-confirmed resolved</td><td class="green">{{ number_format($answeredInquiries) }}</td></tr>
    </table>
</section>

<section class="section">
    <div class="section-kicker">Citizen demand</div>
    <h2 class="section-title">Which agencies receive the most requests?</h2>
    <p class="section-subtitle">Request totals for {{ $periodLabel }}. A higher number means more demand, not better or worse agency performance.</p>
    @if($topSupportAgencies->isNotEmpty())
        @php
            $maxAgencyRequests = max(1, (int) $topSupportAgencies->max('request_count'));
        @endphp
        <table class="bar-table">
            @foreach($topSupportAgencies as $item)
                @php
                    $barWidth = min(100, round(((int) $item->request_count / $maxAgencyRequests) * 100));
                @endphp
                <tr>
                    <td class="bar-name">{{ $item->agency?->agency_name ?? 'Unassigned agency' }}</td>
                    <td><div class="bar-track"><div class="bar-fill" style="width:{{ $barWidth }}%"></div></div></td>
                    <td class="bar-value">{{ number_format($item->request_count) }}</td>
                </tr>
            @endforeach
        </table>
    @else
        <div class="empty">No agency-linked support requests have been recorded.</div>
    @endif
</section>

<section class="section">
    <div class="section-kicker">Citizen satisfaction</div>
    <h2 class="section-title">How are citizens rating public services?</h2>
    <p class="section-subtitle">Published evaluations received during {{ $periodLabel }} across all registered agencies. Deleted and unpublished evaluations are excluded.</p>
    <table class="metric-table"><tr>
        <td class="metric-cell metric-cell-blue"><div class="metric-label">Published evaluations</div><div class="metric-value blue">{{ number_format($evaluationPeriodTotal) }}</div><div class="metric-note">Selected period</div></td>
        <td class="metric-cell metric-cell-purple"><div class="metric-label">Average rating</div><div class="metric-value purple">{{ $evaluationPeriodAverage !== null ? number_format((float) $evaluationPeriodAverage, 1) . ' / 5' : '—' }}</div><div class="metric-note">Out of five stars</div></td>
        <td class="metric-cell metric-cell-green"><div class="metric-label">Response coverage</div><div class="metric-value green">{{ $evaluationPeriodResponseRate }}%</div><div class="metric-note">{{ number_format($evaluationPeriodResponded) }} evaluations received an official response</div></td>
        <td class="metric-cell metric-cell-amber"><div class="metric-label">Awaiting response</div><div class="metric-value amber">{{ number_format($evaluationPeriodAwaitingResponse) }}</div><div class="metric-note">Published evaluations without an official response</div></td>
    </tr></table>
    <div class="section-subtitle" style="margin-top:9px;margin-bottom:4px;">Rating distribution</div>
    <table class="status-row">
        @foreach(range(5, 1) as $rating)
            <tr><td>{{ $rating }} out of 5 stars</td><td>{{ number_format((int) ($evaluationRatingDistribution[$rating] ?? 0)) }}</td></tr>
        @endforeach
    </table>
</section>

<section class="section">
    <div class="section-kicker">Agency satisfaction comparison</div>
    <h2 class="section-title">Agencies with the lowest average ratings</h2>
    <p class="section-subtitle">Up to 15 active agencies with published evaluations during {{ $periodLabel }}. Agencies with fewer than 10 evaluations have a small sample and should be interpreted cautiously.</p>
    @if($agencyComparison->isNotEmpty())
        <table class="report-table">
            <thead><tr><th>Agency</th><th>Type</th><th class="number">Average rating</th><th class="number">Evaluations</th><th class="number">Response coverage</th></tr></thead>
            <tbody>
                @foreach($agencyComparison as $item)
                    <tr>
                        <td>{{ $item['name'] }}</td>
                        <td>{{ $item['type'] }}</td>
                        <td class="number">{{ number_format($item['average_rating'], 1) }} / 5</td>
                        <td class="number">{{ number_format($item['evaluation_count']) }}{{ $item['evaluation_count'] < 10 ? ' (small sample)' : '' }}</td>
                        <td class="number">{{ $item['response_rate'] }}%</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @else
        <div class="empty">No agency satisfaction data is available for this period.</div>
    @endif
</section>

<section class="section">
    <div class="section-kicker">Chatbot & FAQ health</div>
    <h2 class="section-title">Is the chatbot finding useful answers?</h2>
    <p class="section-subtitle">All-time figures separate FAQ retrieval from clarification, agency-directory, and scope-check outcomes. FAQ misses include no-match fallbacks, errors, and historical wrong-agency outcomes.</p>
    <table class="metric-table"><tr>
        <td class="metric-cell metric-cell-purple"><div class="metric-label">Chatbot questions</div><div class="metric-value purple">{{ number_format($totalChatbotInteractions) }}</div><div class="metric-note">Total conversations recorded</div></td>
        <td class="metric-cell metric-cell-green"><div class="metric-label">FAQ answer coverage</div><div class="metric-value green">{{ $faqAnswerRate }}%</div><div class="metric-note">{{ number_format($faqAnswered) }} FAQ answers from {{ number_format($knowledgeQuestions) }} FAQ lookups</div></td>
        <td class="metric-cell metric-cell-amber"><div class="metric-label">FAQ lookup without verified answer</div><div class="metric-value amber">{{ $fallbackRate }}%</div><div class="metric-note">{{ number_format($faqMisses) }} of {{ number_format($knowledgeQuestions) }} FAQ lookups</div></td>
        <td class="metric-cell metric-cell-blue"><div class="metric-label">Needed clarification</div><div class="metric-value blue">{{ number_format($clarificationQuestions) }}</div><div class="metric-note">Questions where more context was needed</div></td>
    </tr></table>

    <table class="status-row">
        <tr><td>Answered from the agency directory</td><td>{{ number_format($agencyDirectoryAnswers) }}</td></tr>
        <tr><td>Too broad or outside the system's scope</td><td class="amber">{{ number_format($scopeRejectedQuestions) }}</td></tr>
        <tr><td>Logged chatbot errors</td><td class="amber">{{ number_format($chatbotErrors) }}</td></tr>
    </table>

    <div class="section-subtitle" style="margin-top:9px;margin-bottom:4px;">FAQ matching methods</div>
    @php
        $matchTotal = max(1, array_sum($chatbotMatchMethods));
        $chatbotMethodLabels = [
            'ai_semantic' => 'AI semantic match',
            'fallback' => 'Fallback match',
            'exact_match' => 'Exact question match',
            'legacy_rule' => 'Rule-based match (legacy)',
            'not_recorded' => 'Method not recorded',
            'other_method' => 'Other recorded labels',
        ];
    @endphp
    <table class="bar-table">
        @forelse($chatbotMatchMethods as $method => $count)
            @php
                $methodWidth = round(($count / $matchTotal) * 100);
            @endphp
            <tr><td class="bar-name">{{ $chatbotMethodLabels[$method] ?? 'Other recorded labels' }}</td><td><div class="bar-track"><div class="bar-fill {{ $method === 'ai_semantic' ? 'bar-fill-purple' : '' }}" style="width:{{ $methodWidth }}%"></div></div></td><td class="bar-value">{{ number_format($count) }}</td></tr>
        @empty
            <tr><td colspan="3">No answered FAQ matching methods have been recorded.</td></tr>
        @endforelse
    </table>
    <div class="callout">AI semantic match includes cached and older AI/semantic labels. Fallback match includes the current dynamic fallback and older similarity/fallback labels. Exact question match includes historical exact recovery and canonical question labels. Rule-based matches are identified as legacy. Direct agency-directory answers are reported separately because they do not come from FAQ retrieval.</div>
</section>

<section class="section">
    <div class="section-kicker">Knowledge usage</div>
    <h2 class="section-title">Which information do citizens use most?</h2>
    <p class="section-subtitle">Usage totals highlight the FAQ answers and agency directory topics citizens rely on most.</p>
    @php
        $showPopularFaqs = $popularFaqs->isNotEmpty();
        $showPopularAgencies = $popularAgencies->isNotEmpty();
        $showBothKnowledgeTables = $showPopularFaqs && $showPopularAgencies;
    @endphp
    @if($showPopularFaqs || $showPopularAgencies)
        <table class="two-column {{ $showBothKnowledgeTables ? 'two-column-split' : 'two-column-single' }}">
            <tr>
                @if($showPopularFaqs)
                    <td class="two-column-cell">
                        <table class="report-table">
                            <colgroup><col style="width: 9%"><col style="width: 71%"><col style="width: 20%"></colgroup>
                            <thead><tr><th>#</th><th>FAQ</th><th class="number">Uses</th></tr></thead>
                            <tbody>
                                @foreach($popularFaqs as $faq)
                                    <tr><td>{{ $loop->iteration }}</td><td>{{ $faq->faq?->question ?? 'FAQ unavailable' }}<br><span class="muted">{{ $faq->faq?->agency?->agency_name ?? 'No agency' }}</span></td><td class="number">{{ number_format($faq->usage_count) }}</td></tr>
                                @endforeach
                            </tbody>
                        </table>
                    </td>
                @endif
                @if($showPopularAgencies)
                    <td class="two-column-cell">
                        <table class="report-table">
                            <colgroup><col style="width: 9%"><col style="width: 71%"><col style="width: 20%"></colgroup>
                            <thead><tr><th>#</th><th>Agency topic</th><th class="number">Questions</th></tr></thead>
                            <tbody>
                                @foreach($popularAgencies as $agency)
                                    <tr><td>{{ $loop->iteration }}</td><td>{{ $agency->agency?->agency_name ?? 'Agency unavailable' }}</td><td class="number">{{ number_format($agency->interaction_count) }}</td></tr>
                                @endforeach
                            </tbody>
                        </table>
                    </td>
                @endif
            </tr>
        </table>
    @else
        <div class="empty">No FAQ usage or agency-related chatbot questions have been recorded.</div>
    @endif
</section>

<section class="section">
    <div class="section-kicker">Citizen feedback</div>
    <h2 class="section-title">Which FAQ answers may need improvement?</h2>
    <p class="section-subtitle">All-time feedback is summarized per FAQ so repeated ratings help identify answers to review rather than creating duplicate work items.</p>
    <table class="metric-table"><tr>
        <td class="metric-cell metric-cell-amber"><div class="metric-label">FAQs to review</div><div class="metric-value amber">{{ number_format($faqFeedbackNeedsReview) }}</div><div class="metric-note">Enough ratings received and negative ratings outweigh positive ratings</div></td>
        <td class="metric-cell metric-cell-green"><div class="metric-label">Helpful ratings</div><div class="metric-value green">{{ number_format($faqFeedbackHelpful) }}</div><div class="metric-note">Citizens marked answers helpful</div></td>
        <td class="metric-cell metric-cell-blue"><div class="metric-label">Not helpful</div><div class="metric-value blue">{{ number_format($faqFeedbackNotHelpful) }}</div><div class="metric-note">Citizens marked answers not helpful</div></td>
        <td class="metric-cell metric-cell-purple"><div class="metric-label">All ratings</div><div class="metric-value purple">{{ number_format($faqFeedbackTotal) }}</div><div class="metric-note">All submitted feedback</div></td>
    </tr></table>
</section>

<section class="section">
    <div class="section-kicker">Information & team health</div>
    <h2 class="section-title">Is the system information being maintained?</h2>
    <table class="metric-table"><tr>
        <td class="metric-cell metric-cell-blue"><div class="metric-label">Agency profiles complete</div><div class="metric-value blue">{{ number_format($completeAgencies) }} / {{ number_format($totalAgencies) }}</div><div class="metric-note">{{ $totalAgencies ? round(($completeAgencies / $totalAgencies) * 100) : 0 }}% have the required public information</div></td>
        <td class="metric-cell metric-cell-green"><div class="metric-label">FAQs complete</div><div class="metric-value green">{{ number_format($completeFaqs) }} / {{ number_format($totalFaqs) }}</div><div class="metric-note">{{ $totalFaqs ? round(($completeFaqs / $totalFaqs) * 100) : 0 }}% contain required English and Filipino content</div></td>
        <td class="metric-cell metric-cell-purple"><div class="metric-label">Open team tasks</div><div class="metric-value purple">{{ number_format($collaborationOpen) }}</div><div class="metric-note">{{ number_format($collaborationOverdue) }} are overdue</div></td>
        <td class="metric-cell metric-cell-green"><div class="metric-label">Tasks completed</div><div class="metric-value green">{{ number_format($collaborationCompleted) }}</div><div class="metric-note">Completed during {{ $periodLabel }}</div></td>
    </tr></table>
</section>
