@extends('layouts.admin')

@section('title', 'KNOWURLOCAL | Analytics')
@section('page-title', 'Analytics')
@section('page-subtitle', 'A clearer view of service demand, response performance, chatbot coverage, and data quality')
@section('admin-page', 'analytics')

@push('styles')
<link rel="stylesheet" href="{{ asset('cssfiles/admin/analytics.1bf36762c2fe.css') }}?v={{ filemtime(public_path('cssfiles/admin/analytics.1bf36762c2fe.css')) }}">
@endpush

@section('content')
@php
    if (in_array($period, ['all', '365d'], true)) {
        $chartGrain = 'month';
    } elseif ($period === '90d') {
        $chartGrain = 'week';
    } else {
        $chartGrain = 'day';
    }
@endphp
<div
    class="analytics-page"
    data-analytics-root
    data-analytics-url="{{ route('admin.analytics.data') }}"
    data-analytics-channel="admin.support-requests"
    data-analytics-current-period="{{ $period }}"
    data-analytics-current-month="{{ $selectedMonth }}"
    data-analytics-period-label="{{ $periodLabel }}"
    data-analytics-current-agency-type="{{ $selectedAgencyType ?? "" }}"
    data-analytics-initial-trend='@json($inquiryTrend)'
    data-analytics-initial-status='@json($queueStatusCounts)'
    data-analytics-initial-chatbot-methods='@json($chatbotMatchMethods)'
    data-analytics-initial-feedback='@json($feedbackBreakdown)'
    data-analytics-initial-evaluation-ratings='@json($evaluationRatingDistribution)'
    data-analytics-initial-evaluation-trend='@json($evaluationTrend)'
    data-analytics-initial-agency-comparison='@json($agencyComparison)'
>
    <header class="analytics-header">
        <div class="analytics-header-actions">
            <span class="analytics-updated" data-last-updated>
                <i class="ph-light ph-clock-counter-clockwise" aria-hidden="true"></i>
                Snapshot loaded just now
            </span>
            <details class="analytics-export-menu">
                <summary class="analytics-export-button" aria-label="Export report">
                    <i class="ph-light ph-export" aria-hidden="true"></i><span>Export</span><i class="ph-light ph-caret-down export-caret" aria-hidden="true"></i>
                </summary>
                <div class="analytics-export-dropdown">
                    <a href="{{ route('admin.analytics.export', ['period' => $period, 'month' => $selectedMonth, 'agency_type' => $selectedAgencyType]) }}" target="_blank" rel="noopener">
                        <i class="ph-light ph-file-pdf"></i><span><strong>Analytics PDF</strong><small>{{ $periodLabel }} selected period</small></span>
                    </a>
                    <a href="{{ route('admin.report.full', ['period' => $period, 'month' => $selectedMonth, 'agency_type' => $selectedAgencyType]) }}" target="_blank" rel="noopener">
                        <i class="ph-light ph-files"></i><span><strong>Full PDF report</strong><small>Dashboard + {{ $periodLabel }} analytics</small></span>
                    </a>
                </div>
            </details>
        </div>
    </header>



    <section class="analytics-kpi-grid">
        <article class="analytics-kpi" data-tooltip="The total number of citizen support requests recorded so far. This is the overall workload, not just the period shown in the chart.">
            <div class="analytics-kpi-icon"><i class="ph-light ph-chat-circle-text"></i></div>
            <div><span>Support requests</span><strong data-metric="total_inquiries">{{ number_format($totalInquiries) }}</strong><small>Total requests recorded</small></div>
        </article>
        <article class="analytics-kpi is-warm" data-tooltip="Requests that are not finished yet. These may still need an admin response, a citizen confirmation, or a follow-up.">
            <div class="analytics-kpi-icon"><i class="ph-light ph-hourglass-medium"></i></div>
            <div><span>Needs attention</span><strong data-metric="open_inquiries">{{ number_format($openInquiries) }}</strong><small>Not finished yet</small></div>
        </article>
        <article class="analytics-kpi is-good" data-tooltip="The share of active support requests that citizens have confirmed as resolved.">
            <div class="analytics-kpi-icon"><i class="ph-light ph-check-circle"></i></div>
            <div><span>Resolution share</span><strong data-metric="response_rate">{{ $responseRate }}%</strong><small data-metric-note="response_rate">{{ number_format($answeredInquiries) }} of {{ number_format($totalInquiries) }}</small></div>
        </article>
        <article class="analytics-kpi" data-tooltip="Average time from a request being submitted to the first official reply being sent. This only includes requests created during the selected period that received a reply.">
            <div class="analytics-kpi-icon"><i class="ph-light ph-timer"></i></div>
            <div><span>Average first reply</span><strong data-metric="average_response_time">{{ $averageResponseTime ?? '—' }}</strong><small>From request received to first official reply, for selected-period requests with a reply</small></div>
        </article>
    </section>

    <section class="analytics-panel analytics-trend-panel">
        <div class="analytics-panel-head">
            <div>
                <span class="analytics-eyebrow">Citizen demand</span>
                <h3>How many requests are coming in?</h3>
                <p data-trend-description>Requests submitted and citizen-confirmed resolutions by {{ $chartGrain }} during {{ $periodLabel }}.</p>
            </div>
            <div class="analytics-period-controls">
                <div class="analytics-range-tabs" role="tablist" aria-label="Trend period">
                    <button type="button" class="analytics-range-tab {{ $period === '7d' ? 'is-active' : '' }}" data-analytics-period="7d" role="tab" aria-selected="{{ $period === '7d' ? 'true' : 'false' }}">7 days</button>
                    <button type="button" class="analytics-range-tab {{ $period === '30d' ? 'is-active' : '' }}" data-analytics-period="30d" role="tab" aria-selected="{{ $period === '30d' ? 'true' : 'false' }}">30 days</button>
                    <button type="button" class="analytics-range-tab {{ $period === '90d' ? 'is-active' : '' }}" data-analytics-period="90d" role="tab" aria-selected="{{ $period === '90d' ? 'true' : 'false' }}">90 days</button>
                    <button type="button" class="analytics-range-tab {{ $period === '365d' ? 'is-active' : '' }}" data-analytics-period="365d" role="tab" aria-selected="{{ $period === '365d' ? 'true' : 'false' }}">12 months</button>
                    <button type="button" class="analytics-range-tab {{ $period === 'all' ? 'is-active' : '' }}" data-analytics-period="all" role="tab" aria-selected="{{ $period === 'all' ? 'true' : 'false' }}">All time</button>
                    <button type="button" class="analytics-range-tab {{ $period === 'month' ? 'is-active' : '' }}" data-analytics-period="month" role="tab" aria-selected="{{ $period === 'month' ? 'true' : 'false' }}">Month</button>
                </div>
                <label class="analytics-month-picker {{ $period === 'month' ? 'is-visible' : '' }}">
                    <i class="ph-light ph-calendar-blank" aria-hidden="true"></i>
                    <select data-analytics-month aria-label="Select calendar month">
                        @for($i = 0; $i < 25; $i++)
                            @php $monthOption = now()->startOfMonth()->subMonths($i); @endphp
                            <option value="{{ $monthOption->format('Y-m') }}" @selected($selectedMonth === $monthOption->format('Y-m'))>{{ $monthOption->format('M Y') }}</option>
                        @endfor
                    </select>
                </label>
            </div>
            <div class="analytics-period-total" data-tooltip="Requests that citizens confirmed as resolved during the selected period.">
                <strong data-metric="trend_answered">{{ number_format($trendAnswered) }}</strong><span>confirmed resolved during period</span>
            </div>
        </div>
        <div class="analytics-line-chart" data-trend-chart aria-label="Support request trend chart"></div>
        <div class="analytics-chart-footer">
            <div class="analytics-legend"><span><i class="legend-dot submitted"></i> Submitted</span><span><i class="legend-dot answered"></i> Citizen-confirmed resolved</span></div>
            <span class="analytics-chart-hint" data-trend-hint><i class="ph-light ph-cursor-click" aria-hidden="true"></i> Hover or focus a bar to compare {{ $chartGrain }} totals</span>
        </div>
        <p class="analytics-scope-note">The selected period updates request activity and citizen satisfaction. Queue, chatbot, and information-health figures are current or all-time snapshots.</p>
    </section>

    <section class="analytics-panel analytics-satisfaction-panel">
        <div class="analytics-panel-head">
            <div>
                <span class="analytics-eyebrow">Citizen satisfaction</span>
                <h3>How are citizens rating public services?</h3>
                <p>Published evaluations received during {{ $periodLabel }} across all active agencies.</p>
            </div>
            <span class="analytics-info" tabindex="0" role="img" aria-label="Only published, non-deleted evaluations are included. The reporting period follows the date selector above." data-tooltip="Only published, non-deleted evaluations are included. The reporting period follows the date selector above."><i class="ph-light ph-info" aria-hidden="true"></i></span>
        </div>
        <div class="analytics-satisfaction-grid">
            <article class="analytics-satisfaction-metric" data-tooltip="The number of published evaluations submitted during the selected period.">
                <span>Published evaluations</span>
                <strong data-metric="evaluation_period_total">{{ number_format($evaluationPeriodTotal) }}</strong>
                <small>Selected period</small>
            </article>
            <article class="analytics-satisfaction-metric" data-tooltip="The average star rating from published evaluations submitted during the selected period.">
                <span>Average rating</span>
                <strong data-metric="evaluation_period_average">{{ $evaluationPeriodAverage !== null ? number_format((float) $evaluationPeriodAverage, 1) . ' / 5' : '—' }}</strong>
                <small>Out of 5 stars</small>
            </article>
            <article class="analytics-satisfaction-metric" data-tooltip="The share of published evaluations in this period that have an official agency response.">
                <span>Response coverage</span>
                <strong data-metric="evaluation_period_response_rate">{{ $evaluationPeriodResponseRate }}%</strong>
                <small><span data-metric="evaluation_period_responded">{{ number_format($evaluationPeriodResponded) }}</span> responded</small>
            </article>
            <article class="analytics-satisfaction-metric is-warm" data-tooltip="Published evaluations from this period that do not yet have an official agency response.">
                <span>Awaiting response</span>
                <strong data-metric="evaluation_period_awaiting_response">{{ number_format($evaluationPeriodAwaitingResponse) }}</strong>
                <small>Needs agency attention</small>
            </article>
        </div>
        <div class="analytics-rating-distribution">
            <div class="analytics-rating-distribution-head">
                <strong>Rating distribution</strong>
                <span>Published evaluations in selected period</span>
            </div>
            <div data-evaluation-rating-chart>
                @if($evaluationPeriodTotal > 0)
                @foreach(range(5, 1) as $rating)
                    @php($ratingCount = (int) ($evaluationRatingDistribution[$rating] ?? 0))
                    <div class="analytics-rating-row" data-rating-row="{{ $rating }}">
                        <span>{{ $rating }} <i class="ph-fill ph-star"></i></span>
                        <i class="analytics-rating-track"><em style="width:{{ $evaluationPeriodTotal ? ($ratingCount / $evaluationPeriodTotal) * 100 : 0 }}%"></em></i>
                        <b>{{ number_format($ratingCount) }}</b>
                    </div>
                @endforeach
                @else
                    <div class="analytics-empty">No published evaluations were received during this period.</div>
                @endif
            </div>
        </div>
        <div class="analytics-rating-trend">
            <div class="analytics-rating-distribution-head"><strong>Average rating trend</strong><span data-evaluation-trend-period-label>{{ $period === 'all' ? 'Monthly average' : 'Daily average' }} · published evaluations only</span></div>
            <div data-evaluation-trend-chart aria-label="Average citizen rating over the selected period"></div>
        </div>
    </section>

    <section class="analytics-panel analytics-agency-comparison">
        <div class="analytics-panel-head">
            <div>
                <span class="analytics-eyebrow">Agency performance</span>
                <h3>How do agencies compare?</h3>
                <p>The 15 lowest-rated agencies with response coverage for the selected period. Small evaluation samples are flagged for context.</p>
            </div>
            <label class="analytics-comparison-filter">
                <span class="sr-only">Filter agencies by type</span>
                <select data-agency-type-filter aria-label="Filter agency comparison by agency type">
                    <option value="">All agency types</option>
                    @foreach($agencyTypes as $agencyType)
                        <option value="{{ $agencyType->id }}" @selected((string) $selectedAgencyType === (string) $agencyType->id)>{{ $agencyType->name }}</option>
                    @endforeach
                </select>
            </label>
        </div>
        <div class="analytics-comparison-table-wrap">
            <table class="analytics-comparison-table">
                <thead><tr><th>Agency</th><th>Agency type</th><th>Average rating</th><th>Evaluations</th><th>Response coverage</th></tr></thead>
                <tbody data-agency-comparison>
                    @forelse($agencyComparison as $item)
                        <tr>
                            <td>{{ $item['name'] }}</td><td>{{ $item['type'] }}</td>
                            <td><strong>{{ number_format($item['average_rating'], 1) }} / 5</strong></td>
                            <td>{{ number_format($item['evaluation_count']) }} @if($item['evaluation_count'] < 10)<small class="analytics-small-sample">Small sample</small>@endif</td><td>{{ $item['response_rate'] }}%</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="analytics-empty">No published evaluations were recorded for this period and agency type.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <p class="analytics-scope-note">Only active agencies with published evaluations are included. Agencies with fewer than 10 evaluations are flagged because small samples can change sharply. The overall rating uses individual evaluations, not agency-average averages.</p>
    </section>

    <section class="analytics-grid analytics-grid-2">
        <article class="analytics-panel analytics-donut-panel">
            <div class="analytics-panel-head compact">
                <div><span class="analytics-eyebrow">Current workload</span><h3>What still needs action?</h3><p>See which requests are still in progress and which ones are finished.</p></div>
                <span class="analytics-info" tabindex="0" role="img" aria-label="Pending means an agency response is due. Needs follow-up means the citizen asked for more help. Waiting for confirmation means the agency replied and the citizen has not confirmed the outcome. Answered means the citizen confirmed the issue was resolved." data-tooltip="Pending means an agency response is due. Needs follow-up means the citizen asked for more help. Waiting for confirmation means the agency replied and the citizen has not confirmed the outcome. Answered means the citizen confirmed the issue was resolved."><i class="ph-light ph-info" aria-hidden="true"></i></span>
            </div>
            <div class="analytics-donut-layout">
                <div class="analytics-donut" data-status-chart></div>
                <div class="analytics-donut-legend" data-status-legend>
                    @foreach([
                        ['key'=>'pending','label'=>'Pending','class'=>'pending','description'=>'Waiting for an agency administrator to send the first response.'],
                        ['key'=>'awaiting_confirmation','label'=>'Waiting for confirmation','class'=>'confirmation','description'=>'The agency replied and is waiting for the citizen to confirm the outcome.'],
                        ['key'=>'needs_follow_up','label'=>'Needs follow-up','class'=>'followup','description'=>'The citizen asked for more help after an agency response.'],
                        ['key'=>'answered','label'=>'Answered','class'=>'answered','description'=>'The citizen confirmed that the issue was resolved.'],
                    ] as $item)
                        <div class="analytics-legend-row" tabindex="0" data-status-row="{{ $item['key'] }}" data-tooltip="{{ $item['label'] }}: {{ $item['description'] }}">
                            <span><i class="legend-dot {{ $item['class'] }}"></i>{{ $item['label'] }}</span><strong data-status="{{ $item['key'] }}">{{ number_format($queueStatusCounts[$item['key']] ?? 0) }}</strong>
                        </div>
                    @endforeach
                </div>
            </div>
        </article>

        <article class="analytics-panel analytics-attention-panel">
            <div class="analytics-panel-head compact">
                <div><span class="analytics-eyebrow">Have citizens seen their answers?</span><h3>Have citizens seen their answers?</h3><p>Shows whether citizens have opened the official answers sent to them.</p></div>
            </div>
            <div class="analytics-visibility">
                <div class="visibility-main">
                    <div class="visibility-ring" data-visibility-ring style="--value: {{ $answeredInquiries > 0 ? round(($seenAnswers / $answeredInquiries) * 100) : 0 }}%"><span data-visibility-rate>{{ $answeredInquiries > 0 ? round(($seenAnswers / $answeredInquiries) * 100) : 0 }}%</span></div>
                    <div><strong>Answers opened by citizens</strong><p data-visibility-note>{{ number_format($seenAnswers) }} opened · {{ number_format($unseenAnswers) }} still waiting</p></div>
                </div>
                <div class="visibility-bars">
                    <div class="visibility-bar"><span>Opened</span><b data-metric="seen_answers">{{ number_format($seenAnswers) }}</b><i><em data-visibility-opened style="width:{{ $answeredInquiries > 0 ? min(100, ($seenAnswers / $answeredInquiries) * 100) : 0 }}%"></em></i></div>
                    <div class="visibility-bar"><span>Not opened</span><b data-metric="unseen_answers">{{ number_format($unseenAnswers) }}</b><i><em data-visibility-unopened style="width:{{ $answeredInquiries > 0 ? min(100, ($unseenAnswers / $answeredInquiries) * 100) : 0 }}%"></em></i></div>
                </div>
            </div>
        </article>
    </section>

    <section class="analytics-panel">
        <div class="analytics-panel-head">
            <div><span class="analytics-eyebrow">Where is demand coming from?</span><h3>Which agencies receive the most requests?</h3><p>Request totals for {{ $periodLabel }}. A higher number means more demand, not better or worse agency performance.</p></div>
            <span class="analytics-info" tabindex="0" role="img" aria-label="This list ranks agencies by the number of support requests linked to them during the selected period. It measures demand, not agency performance." data-tooltip="This list ranks agencies by the number of support requests linked to them during the selected period. It measures demand, not agency performance."><i class="ph-light ph-info" aria-hidden="true"></i></span>
        </div>
        <div class="analytics-ranking-bars" data-support-agencies>
            @forelse($topSupportAgencies as $item)
                <div class="analytics-ranking-bar" data-tooltip="{{ number_format($item->request_count) }} support requests linked to {{ $item->agency?->agency_name ?? 'Unassigned agency' }}.">
                    <div class="rank-label"><span>{{ $loop->iteration }}</span><strong>{{ $item->agency?->agency_name ?? 'Unassigned agency' }}</strong><b>{{ number_format($item->request_count) }}</b></div>
                    <i><em style="width:{{ $topSupportAgencies->max('request_count') ? ($item->request_count / $topSupportAgencies->max('request_count')) * 100 : 0 }}%"></em></i>
                </div>
            @empty
                <div class="analytics-empty">No agency-linked support requests have been recorded yet.</div>
            @endforelse
        </div>
    </section>

    <section class="analytics-section-heading standalone-heading">
        <div><span class="analytics-eyebrow">Chatbot & FAQ health</span><h2>Is the chatbot finding the right answers?</h2><p>These all-time totals show how often the chatbot finds an existing FAQ and where the FAQ information may need improvement.</p></div>
    </section>

    <section class="analytics-kpi-grid analytics-kpi-grid-3">
        <article class="analytics-kpi" data-tooltip="The total number of chatbot conversations recorded across the system. Outcome and FAQ matching measures below are all-time totals."><div class="analytics-kpi-icon"><i class="ph-light ph-chats-circle"></i></div><div><span>Chatbot interactions</span><strong data-metric="chatbot_interactions">{{ number_format($totalChatbotInteractions) }}</strong><small>Total conversations recorded</small></div></article>
        <article class="analytics-kpi is-good" data-tooltip="The share of FAQ lookups that returned an answer from a linked FAQ. Clarification, agency-directory, and out-of-scope outcomes are excluded."><div class="analytics-kpi-icon"><i class="ph-light ph-sparkle"></i></div><div><span>FAQ answer coverage</span><strong data-metric="faq_answer_rate">{{ $faqAnswerRate }}%</strong><small data-metric-note="faq_answer_rate">{{ number_format($faqAnswered) }} FAQ answers from {{ number_format($knowledgeQuestions) }} FAQ lookups</small></div></article>
        <article class="analytics-kpi is-warm" data-tooltip="The share of FAQ lookups that did not produce a verified answer. This includes no-match fallback, retrieval errors, and historical wrong-agency outcomes."><div class="analytics-kpi-icon"><i class="ph-light ph-warning-circle"></i></div><div><span>FAQ lookups without a verified answer</span><strong data-metric="fallback_rate">{{ $fallbackRate }}%</strong><small data-metric-note="fallback_rate">{{ number_format($faqMisses) }} of {{ number_format($knowledgeQuestions) }} FAQ lookups</small></div></article>
        <article class="analytics-kpi" data-tooltip="Questions that asked the chatbot to clarify the topic or choose among possible agency-directory results. Both clarification workflows are included."><div class="analytics-kpi-icon"><i class="ph-light ph-chat-centered-dots"></i></div><div><span>Clarification requests</span><strong data-metric="clarification_questions">{{ number_format($clarificationQuestions) }}</strong><small>More detail or a directory choice requested</small></div></article>
        <article class="analytics-kpi is-warm" data-tooltip="Questions rejected because they were too broad or outside KNOWURLOCAL's supported public-service topics."><div class="analytics-kpi-icon"><i class="ph-light ph-prohibit"></i></div><div><span>Too broad or out of scope</span><strong data-metric="scope_rejected_questions">{{ number_format($scopeRejectedQuestions) }}</strong><small>Scope guard outcomes</small></div></article>
        <article class="analytics-kpi is-warm" data-tooltip="Chatbot conversations logged with an error while retrieving or preparing an answer."><div class="analytics-kpi-icon"><i class="ph-light ph-warning-octagon"></i></div><div><span>Chatbot errors</span><strong data-metric="chatbot_errors">{{ number_format($chatbotErrors) }}</strong><small>Logged service failures</small></div></article>
    </section>

    <section class="analytics-grid analytics-grid-2">
        <article class="analytics-panel">
            <div class="analytics-panel-head compact"><div><span class="analytics-eyebrow">FAQ retrieval</span><h3>Which method matched the FAQ?</h3><p>AI semantic match, fallback match, and exact question match are shown separately. Older rule-based matches are identified as legacy.</p></div></div>
            <div class="analytics-method-chart" data-chatbot-method-chart></div>
            <div class="analytics-method-note">Direct agency-directory answers: <strong data-metric="agency_directory_answers">{{ number_format($agencyDirectoryAnswers) }}</strong>. They are reported separately because they do not come from FAQ retrieval.</div>
        </article>
        <article class="analytics-panel">
            <div class="analytics-panel-head compact"><div><span class="analytics-eyebrow">Citizen feedback</span><h3>How do citizens rate the answers?</h3><p>Helpful ratings show what is working; negative ratings point to answers that may need review.</p></div><a class="analytics-inline-link" href="{{ route('faqs.index', ['feedback' => 'needs_review']) }}">Review flagged FAQs <i class="ph-light ph-arrow-up-right"></i></a></div>
            <div class="analytics-feedback-layout">
                <div class="analytics-donut feedback" data-feedback-chart></div>
                <div class="analytics-donut-legend" data-feedback-legend>
                    <div class="analytics-legend-row" data-tooltip="Helpful ratings submitted by citizens."><span><i class="legend-dot helpful"></i>Helpful</span><strong data-metric="faq_feedback_helpful">{{ number_format($faqFeedbackHelpful) }}</strong></div>
                    <div class="analytics-legend-row" data-tooltip="Negative ratings submitted by citizens."><span><i class="legend-dot not-helpful"></i>Not helpful</span><strong data-metric="faq_feedback_not_helpful">{{ number_format($faqFeedbackNotHelpful) }}</strong></div>
                    <div class="analytics-feedback-summary"><strong data-metric="faq_feedback_total">{{ number_format($faqFeedbackTotal) }}</strong><span>total ratings</span></div>
                    <a class="analytics-review-badge" href="{{ route('faqs.index', ['feedback' => 'needs_review']) }}" data-tooltip="FAQs where the feedback threshold indicates that administrator review is warranted."><i class="ph-light ph-warning-circle"></i><span>Needs review</span><b data-metric="faq_feedback_needs_review">{{ number_format($faqFeedbackNeedsReview) }}</b></a>
                </div>
            </div>
        </article>
    </section>

    <section class="analytics-grid analytics-grid-2">
        <article class="analytics-panel">
            <div class="analytics-panel-head compact"><div><span class="analytics-eyebrow">Frequently used answers</span><h3>Which FAQs are used most often?</h3><p>All-time usage totals. Frequently used answers are good places to review wording and keywords.</p></div></div>
            <div class="analytics-ranking-list" data-popular-faqs>
                @forelse($popularFaqs as $item)
                    <div class="analytics-list-item" data-tooltip="Selected {{ number_format($item->usage_count) }} times as the source of an answered chatbot response."><span class="list-rank">{{ $loop->iteration }}</span><div><strong>{{ $item->faq?->question ?? 'FAQ no longer available' }}</strong><small>{{ $item->faq?->agency?->agency_name ?? 'No agency' }}</small></div><b>{{ number_format($item->usage_count) }}</b></div>
                @empty <div class="analytics-empty">No FAQ usage has been recorded yet.</div> @endforelse
            </div>
        </article>
        <article class="analytics-panel">
            <div class="analytics-panel-head compact"><div><span class="analytics-eyebrow">What are citizens asking about?</span><h3>Which agency topics come up most?</h3><p>All-time count of chatbot questions associated with each agency.</p></div></div>
            <div class="analytics-ranking-list" data-popular-agencies>
                @forelse($popularAgencies as $item)
                    <div class="analytics-list-item" data-tooltip="{{ number_format($item->interaction_count) }} chatbot questions were associated with this agency."><span class="list-rank">{{ $loop->iteration }}</span><div><strong>{{ $item->agency?->agency_name ?? 'Agency no longer available' }}</strong><small>Chatbot questions</small></div><b>{{ number_format($item->interaction_count) }}</b></div>
                @empty <div class="analytics-empty">No agency-related chatbot questions have been recorded yet.</div> @endforelse
            </div>
        </article>
    </section>

    <section class="analytics-panel analytics-health-panel">
        <div class="analytics-panel-head">
            <div><span class="analytics-eyebrow">Keeping information up to date</span><h3>What may need attention next?</h3><p>These are simple checks for keeping agency information, FAQs, and admin work up to date.</p></div>
        </div>
        <div class="analytics-health-grid">
            <article class="analytics-health-card" data-tooltip="The share of active agency profiles that have the information citizens need, such as location, services, and hours."><i class="ph-light ph-buildings"></i><div><span>Agency information</span><strong><span data-metric="complete_agencies">{{ number_format($completeAgencies) }}</span> / {{ number_format($totalAgencies) }}</strong><small>complete public information</small></div><b data-health="agencies">{{ $totalAgencies ? round(($completeAgencies / $totalAgencies) * 100) : 0 }}%</b></article>
            <article class="analytics-health-card" data-tooltip="The share of FAQs with the required English and Filipino information and a linked agency."><i class="ph-light ph-files"></i><div><span>FAQ information</span><strong><span data-metric="complete_faqs">{{ number_format($completeFaqs) }}</span> / {{ number_format($totalFaqs) }}</strong><small>complete English + Filipino information</small></div><b data-health="faqs">{{ $totalFaqs ? round(($completeFaqs / $totalFaqs) * 100) : 0 }}%</b></article>
            <article class="analytics-health-card" data-tooltip="Open pieces of work assigned between administrators. Overdue work is shown separately."><i class="ph-light ph-users-three"></i><div><span>Open team tasks</span><strong data-metric="collaboration_open">{{ number_format($collaborationOpen) }}</strong><small>work assigned between admins</small></div><b data-health="collaboration">{{ number_format($collaborationOverdue) }} overdue</b></article>
            <article class="analytics-health-card" data-tooltip="Team tasks that were completed during the selected period."><i class="ph-light ph-check-square"></i><div><span>Finished team tasks</span><strong data-metric="collaboration_completed">{{ number_format($collaborationCompleted) }}</strong><small>finished during selected period</small></div><b>Period</b></article>
        </div>
    </section>
</div>
@endsection

@push('scripts')
<script src="{{ asset('jsfiles/admin/analytics.b1767aeb0df4.js') }}?v={{ filemtime(public_path('jsfiles/admin/analytics.b1767aeb0df4.js')) }}"></script>
@endpush
