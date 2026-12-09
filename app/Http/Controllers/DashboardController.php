<?php

namespace App\Http\Controllers;

use App\Models\Agency;
use App\Models\AgencyEvaluation;
use App\Models\AgencyType;
use App\Models\AgencyEvaluationReport;
use App\Models\AdminInvite;
use App\Models\ChatbotLog;
use App\Models\CollaborationTask;
use App\Models\Faq;
use App\Models\FaqFeedback;
use App\Models\SupportRequest;
use App\Models\User;
use App\Models\UserLog;
use App\Services\SupportResponseMetrics;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class DashboardController extends Controller
{
    /**
     * Render the operational dashboard.
     *
     * The dashboard intentionally receives only summary/workflow data.
     * Heavy analytics are loaded only on the dedicated Analytics page.
     */
    public function index()
    {
        return view('admin.dashboard', $this->dashboardData());
    }

    /**
     * Render the dedicated analytics workspace.
     */
    public function analytics()
    {
        return view('admin.analytics', $this->analyticsData(request()->query('period', '7d'), request()->query('month'), request()->query('agency_type')));
    }

    /**
     * Export the brief dashboard summary.
     */
    public function exportDashboardPdf()
    {
        $pdf = $this->prepareReportPdf(
            Pdf::loadView('admin.reports.dashboard', $this->dashboardData())
        );

        return $pdf->download(
            'KNOWURLOCAL_Dashboard_Summary_' . now()->format('Y-m-d') . '.pdf'
        );
    }

    /**
     * Export analytics for the exact period currently selected by the admin.
     */
    public function exportAnalyticsPdf()
    {
        $period = request()->query('period', '7d');
        $month = request()->query('month');
        $data = $this->analyticsData($period, $month, request()->query('agency_type'));

        $pdf = $this->prepareReportPdf(
            Pdf::loadView('admin.reports.analytics', $data)
        );

        return $pdf->download(
            'KNOWURLOCAL_Analytics_' . ($data['period'] === 'month' ? $data['selectedMonth'] : $data['period']) . '_' . now()->format('Y-m-d') . '.pdf'
        );
    }

    /**
     * Export the full report, combining the concise dashboard summary with
     * the selected analytics period.
     */
    public function exportFullPdf()
    {
        $analytics = $this->analyticsData(
            request()->query('period', '7d'),
            request()->query('month'),
            request()->query('agency_type')
        );

        $data = array_merge($this->dashboardData(), $analytics);
        $pdf = $this->prepareReportPdf(
            Pdf::loadView('admin.reports.full', $data)
        );

        return $pdf->download(
            'KNOWURLOCAL_Full_Report_' . now()->format('Y-m-d') . '.pdf'
        );
    }

    /**
     * Apply consistent print settings and a lightweight page footer to every
     * administrative PDF. Keeping this in one place prevents the dashboard,
     * analytics, and full reports from drifting visually.
     */
    private function prepareReportPdf($pdf)
    {
        $pdf->setPaper('a4', 'portrait');

        $dompdf = $pdf->getDomPDF();
        $font = $dompdf->getFontMetrics()->getFont('DejaVu Sans', 'normal');

        $dompdf->render();

        $canvas = $dompdf->getCanvas();
        $canvas->page_text(
            32,
            815,
            'KNOWURLOCAL  ·  Administrative report',
            $font,
            6.5,
            [0.48, 0.54, 0.63]
        );
        $canvas->page_text(
            500,
            815,
            'Page {PAGE_NUM} of {PAGE_COUNT}',
            $font,
            6.5,
            [0.48, 0.54, 0.63]
        );

        return $pdf;
    }

    /**
     * Backwards-compatible alias for older links/bookmarks.
     */
    public function exportPdf()
    {
        return $this->exportDashboardPdf();
    }

    /**
     * Build lightweight dashboard data.
     *
     * Important performance rule:
     * dashboard summary cards use COUNT/EXISTS queries instead of
     * loading full tables into PHP.
     */
    private function dashboardData(bool $includeReportActivity = false): array
    {
        $totalAgencies = Agency::count();

        $agencyTypeCounts = Agency::query()
            ->join('agency_types', 'agency_types.id', '=', 'agencies.agency_type_id')
            ->select('agency_types.name')
            ->selectRaw('COUNT(*) AS total')
            ->groupBy('agency_types.name')
            ->pluck('total', 'name');

        $totalNGA = (int) ($agencyTypeCounts['NGA'] ?? 0);
        $totalNGO = (int) ($agencyTypeCounts['NGO'] ?? 0);

        $totalFaqs = Faq::count();

        $faqFeedbackSummary = $this->faqFeedbackSummary();
        $faqFeedbackHelpful = $faqFeedbackSummary['helpful'];
        $faqFeedbackNotHelpful = $faqFeedbackSummary['not_helpful'];
        $faqFeedbackNeedsReview = $faqFeedbackSummary['needs_review'];
        $faqFeedbackReviewedOpen = $faqFeedbackSummary['reviewed_open'];
        $faqFeedbackOutstanding = $faqFeedbackNeedsReview + $faqFeedbackReviewedOpen;
        $faqFeedbackResolved = $faqFeedbackSummary['resolved'];
        $faqFeedbackTotal = $faqFeedbackSummary['total'];

        /*
         * Contributor ranking is report-only data. Avoid the extra grouped
         * queries on the normal dashboard request.
         */
        $topFaqCount = 0;
        $topFaqContributorTieCount = 0;
        $topFaqContributors = collect();

        if ($includeReportActivity) {
            $faqCountsByAgency = Faq::query()
                ->whereNotNull('agency_id')
                ->whereHas('agency')
                ->select('agency_id')
                ->selectRaw('COUNT(*) AS faq_count')
                ->groupBy('agency_id')
                ->orderByDesc('faq_count')
                ->get();

            $topFaqCount = (int) ($faqCountsByAgency->first()?->faq_count ?? 0);

            $topFaqAgencyIds = $topFaqCount > 0
                ? $faqCountsByAgency
                    ->where('faq_count', $topFaqCount)
                    ->pluck('agency_id')
                : collect();

            $topFaqContributorTieCount = $topFaqAgencyIds->count();

            $topFaqContributors = $topFaqContributorTieCount > 0
                ? Agency::query()
                    ->whereIn('id', $topFaqAgencyIds)
                    ->orderBy('agency_abbreviation')
                    ->pluck('agency_abbreviation')
                : collect();
        }

        $currentAdmin = auth()->user();
        $canModerateEvaluations = $currentAdmin
            && ($currentAdmin->role === 'superadmin'
                || ($currentAdmin->role === 'admin' && (bool) $currentAdmin->can_moderate_evaluations));

        $evaluationPendingReports = 0;
        $reportedEvaluationCount = 0;
        $evaluationResolvedReports = 0;
        $hiddenReportedEvaluations = 0;

        if ($canModerateEvaluations) {
            $evaluationPendingReports = AgencyEvaluationReport::where(function ($query) {
                $query->where('status', 'pending')
                    ->orWhereHas('evaluation', fn ($evaluation) => $evaluation->withTrashed()->where('status', 'hidden'));
            })->count();

            $evaluationResolvedReports = AgencyEvaluationReport::whereIn('status', ['dismissed', 'actioned'])
                ->whereHas('evaluation', fn ($query) => $query->withTrashed()->where('status', '!=', 'hidden'))
                ->count();

            $reportedEvaluationCount = AgencyEvaluation::withTrashed()->whereHas('reports')->count();
            $hiddenReportedEvaluations = AgencyEvaluation::where('status', 'hidden')->whereHas('reports')->count();
        }

        $totalUsers = User::where('role', 'user')->count();

        $totalInquiries = SupportRequest::count();

        $pendingInquiries = SupportRequest::where(
            'status',
            'pending'
        )->count();

        $answeredInquiries = SupportRequest::where(
            'status',
            'answered'
        )->count();

        $incompleteAgencies = Agency::query()
            ->where(function ($query) {
                $query
                    ->whereNull('agency_location')
                    ->orWhere('agency_location', '')
                    ->orWhereNull('agency_description')
                    ->orWhere('agency_description', '')
                    ->orWhereNull('services_offered')
                    ->orWhere('services_offered', '')
                    ->orWhereNull('office_hours')
                    ->orWhere('office_hours', '')
                    ->orWhereNull('lat')
                    ->orWhereNull('lng')
                    ->orWhereNull('agency_type_id')
                    ->orWhereNull('category_id');
            })
            ->count();

        $completeAgencies = max(
            0,
            $totalAgencies - $incompleteAgencies
        );

        $incompleteFaqs = Faq::query()
            ->where(function ($query) {
                $query
                    ->whereNull('agency_id')
                    ->orWhereNull('question')
                    ->orWhere('question', '')
                    ->orWhereNull('answer')
                    ->orWhere('answer', '')
                    ->orWhereNull('question_fil')
                    ->orWhere('question_fil', '')
                    ->orWhereNull('answer_fil')
                    ->orWhere('answer_fil', '');
            })
            ->count();

        $completeFaqs = max(
            0,
            $totalFaqs - $incompleteFaqs
        );

        /*
         * Superadmin-only account lifecycle alerts. These are intentionally
         * queried only for Superadmins so ordinary System Admins do not
         * receive counts or visibility into central administrator approvals.
         */
        $canManageAdministratorAccounts = $currentAdmin
            && (string) $currentAdmin->role === 'superadmin';

        $pendingAdminApprovals = 0;
        $pendingAgencyAdminInvitations = 0;

        if ($canManageAdministratorAccounts) {
            $pendingAdminApprovals = User::query()
                ->whereIn('role', ['admin', 'superadmin'])
                ->where('status', 'pending')
                ->count();

            $pendingAgencyAdminInvitations = AdminInvite::query()
                ->where('role', 'agency_admin')
                ->where('used', false)
                ->where('expires_at', '>', now())
                ->count();
        }

        /*
         * This is an attention-flag total, not a distinct-record total.
         * A single FAQ or other record can legitimately appear in more
         * than one category (for example, incomplete content and feedback).
         */
        $totalNeedsAttention =
            $pendingInquiries +
            $incompleteAgencies +
            $incompleteFaqs +
            $faqFeedbackOutstanding +
            $evaluationPendingReports +
            $pendingAdminApprovals +
            $pendingAgencyAdminInvitations;

        /*
         * Collaboration is based on explicit work handoffs/review requests,
         * not audit-log volume. A task only appears here when one administrator
         * has actually asked another administrator to do something.
         */
        $collaborationQuery = CollaborationTask::query()
            ->whereIn('status', ['open', 'in_progress'])
            ->with(['creator', 'assignee', 'target'])
            ->orderByRaw("CASE WHEN due_at IS NOT NULL AND due_at < ? THEN 0 ELSE 1 END", [now()])
            ->orderByRaw("CASE WHEN status = 'in_progress' THEN 0 ELSE 1 END")
            ->latest('created_at');

        if (auth()->user()->role === 'admin') {
            $collaborationQuery->where(function ($query) {
                $query
                    ->where('assigned_to_id', auth()->id())
                    ->orWhere('created_by_id', auth()->id());
            });
        }

        $collaborationOpenCount = (clone $collaborationQuery)->count();

        $collaborationYourActionCount = CollaborationTask::query()
            ->where('assigned_to_id', auth()->id())
            ->whereIn('status', ['open', 'in_progress'])
            ->count();

        $collaborationReviewCount = CollaborationTask::query()
            ->where('assigned_to_id', auth()->id())
            ->where('task_type', 'review')
            ->whereIn('status', ['open', 'in_progress'])
            ->count();

        $collaborationHandoffCount = (clone $collaborationQuery)
            ->where('task_type', 'handoff')
            ->count();

        $collaborationTasks = (clone $collaborationQuery)
            ->limit(6)
            ->get();

        /*
         * The full activity feed is useful in the PDF report but is not
         * rendered on the operational dashboard.
         */
        $recentActivity = $includeReportActivity
            ? $this->authorizedActivityQuery()
                ->latest()
                ->limit(8)
                ->get()
            : collect();

        return compact(
            'totalAgencies',
            'totalNGA',
            'totalNGO',
            'totalFaqs',
            'faqFeedbackHelpful',
            'faqFeedbackNotHelpful',
            'faqFeedbackNeedsReview',
            'faqFeedbackReviewedOpen',
            'faqFeedbackOutstanding',
            'faqFeedbackResolved',
            'faqFeedbackTotal',
            'topFaqCount',
            'topFaqContributorTieCount',
            'topFaqContributors',
            'canModerateEvaluations',
            'evaluationPendingReports',
            'reportedEvaluationCount',
            'evaluationResolvedReports',
            'hiddenReportedEvaluations',
            'totalUsers',
            'totalInquiries',
            'pendingInquiries',
            'answeredInquiries',
            'incompleteAgencies',
            'completeAgencies',
            'incompleteFaqs',
            'completeFaqs',
            'totalNeedsAttention',
            'canManageAdministratorAccounts',
            'pendingAdminApprovals',
            'pendingAgencyAdminInvitations',
            'collaborationOpenCount',
            'collaborationYourActionCount',
            'collaborationReviewCount',
            'collaborationHandoffCount',
            'collaborationTasks',
            'recentActivity'
        );
    }

    /**
     * Build only the data required by the analytics page/report.
     *
     * Trend counts are aggregated by the database rather than loading
     * every request/log row into application memory.
     */
    private function analyticsData(?string $requestedPeriod = null, ?string $requestedMonth = null, ?string $requestedAgencyType = null): array
    {
        $totalInquiries = SupportRequest::count();

        $statusCounts = SupportRequest::query()
            ->select('status')
            ->selectRaw('COUNT(*) AS total')
            ->groupBy('status')
            ->pluck('total', 'status')
            ->map(fn ($value) => (int) $value);

        $queueStatusCounts = [
            'pending' => (int) ($statusCounts['pending'] ?? 0),
            'awaiting_confirmation' => (int) ($statusCounts['awaiting_confirmation'] ?? 0),
            'needs_follow_up' => (int) ($statusCounts['needs_follow_up'] ?? 0),
            'answered' => (int) ($statusCounts['answered'] ?? 0),
        ];

        $pendingInquiries = (int) ($statusCounts['pending'] ?? 0);
        $awaitingConfirmation = (int) ($statusCounts['awaiting_confirmation'] ?? 0);
        $needsFollowUp = (int) ($statusCounts['needs_follow_up'] ?? 0);
        $answeredInquiries = (int) ($statusCounts['answered'] ?? 0);
        $openInquiries = $pendingInquiries + $awaitingConfirmation + $needsFollowUp;

        $responseRate = $totalInquiries > 0
            ? round(($answeredInquiries / $totalInquiries) * 100)
            : 0;

        $hasAnswerSeenAt = Schema::hasColumn('support_requests', 'answer_seen_at');

        $seenAnswers = $hasAnswerSeenAt
            ? SupportRequest::query()
                ->where('status', 'answered')
                ->whereNotNull('answer_seen_at')
                ->count()
            : 0;

        $unseenAnswers = $hasAnswerSeenAt
            ? SupportRequest::query()
                ->where('status', 'answered')
                ->whereNull('answer_seen_at')
                ->count()
            : $answeredInquiries;

        // The trend is user-selectable: a rolling 7-day window, a rolling
        // 30-day window, or a calendar month such as July 2026.
        $period = $requestedPeriod ?? request()->query('period', '7d');
        if (! in_array($period, ['7d', '30d', '90d', '365d', 'all', 'month'], true)) {
            $period = '7d';
        }

        $selectedMonth = $requestedMonth ?? request()->query('month');
        $periodLabel = '7 days';
        $end = now()->endOfDay();

        if ($period === 'month') {
            try {
                $monthDate = $selectedMonth
                    ? Carbon::createFromFormat('!Y-m', $selectedMonth)
                    : now()->startOfMonth();
                if (! $monthDate || ($selectedMonth && $monthDate->format('Y-m') !== $selectedMonth)) {
                    $monthDate = now()->startOfMonth();
                }
            } catch (\Throwable $e) {
                $monthDate = now()->startOfMonth();
            }
            $start = $monthDate->copy()->startOfMonth();
            $end = $monthDate->copy()->endOfMonth();
            $selectedMonth = $start->format('Y-m');
            $periodLabel = $start->format('F Y');
        } elseif ($period === '30d') {
            $start = now()->startOfDay()->subDays(29);
            $periodLabel = '30 days';
        } elseif ($period === '90d') {
            $start = now()->startOfDay()->subDays(89);
            $periodLabel = '90 days';
        } elseif ($period === '365d') {
            $start = now()->startOfDay()->subDays(364);
            $periodLabel = '12 months';
        } elseif ($period === 'all') {
            $firstRequest = SupportRequest::min('created_at');
            $firstEvaluation = AgencyEvaluation::where('status', 'published')->min('created_at');
            $earliest = collect([$firstRequest, $firstEvaluation])->filter()->sort()->first();
            $start = $earliest ? Carbon::parse($earliest)->startOfMonth() : now()->startOfMonth();
            $evaluationTrendStart = $firstEvaluation ? Carbon::parse($firstEvaluation)->startOfMonth() : now()->startOfMonth();
            $periodLabel = 'All time';
        } else {
            $start = now()->startOfDay()->subDays(6);
        }
        if ($period !== 'month') {
            $selectedMonth = now()->format('Y-m');
        }

        $firstResponseSummary = SupportResponseMetrics::firstResponseSummary(null, $start, $end);
        $averageResponseTime = SupportResponseMetrics::formatMinutes($firstResponseSummary['average_minutes']);
        $firstResponseSampleSize = $firstResponseSummary['responded_requests'];

        // Citizen satisfaction is a core service-quality signal. Keep this
        // period-scoped and use published, non-deleted evaluations only.
        $evaluationPeriodQuery = AgencyEvaluation::query()
            ->where('status', 'published')
            ->whereHas('agency');
        if ($period !== 'all') {
            $evaluationPeriodQuery->whereBetween('created_at', [$start, $end]);
        }
        $evaluationPeriodTotal = (clone $evaluationPeriodQuery)->count();
        $evaluationPeriodAverage = (clone $evaluationPeriodQuery)->avg('rating');
        $evaluationPeriodResponded = (clone $evaluationPeriodQuery)->whereHas('response')->count();
        $evaluationPeriodAwaitingResponse = max(0, $evaluationPeriodTotal - $evaluationPeriodResponded);
        $evaluationPeriodResponseRate = $evaluationPeriodTotal > 0
            ? (int) round(($evaluationPeriodResponded / $evaluationPeriodTotal) * 100)
            : 0;
        $evaluationRatingDistribution = (clone $evaluationPeriodQuery)
            ->select('rating')
            ->selectRaw('COUNT(*) AS total')
            ->groupBy('rating')
            ->pluck('total', 'rating')
            ->map(fn ($value) => (int) $value)
            ->all();
        $evaluationRatingDistribution = collect(range(1, 5))
            ->mapWithKeys(fn ($rating) => [$rating => (int) ($evaluationRatingDistribution[$rating] ?? 0)])
            ->all();

        $evaluationTrendBuckets = (clone $evaluationPeriodQuery)
            ->selectRaw($period === 'all'
                ? "TO_CHAR(DATE_TRUNC('month', created_at), 'YYYY-MM') AS bucket"
                : "TO_CHAR(created_at, 'YYYY-MM-DD') AS bucket")
            ->selectRaw('COUNT(*) AS total')
            ->selectRaw('AVG(rating) AS average_rating')
            ->groupBy('bucket')
            ->get()
            ->keyBy('bucket');
        if ($period === 'all') {
            $evaluationTrendCount = max(1, (int) $evaluationTrendStart->copy()->startOfMonth()->diffInMonths($end->copy()->startOfMonth()) + 1);
            $evaluationTrend = collect(range(0, $evaluationTrendCount - 1))->map(function (int $offset) use ($evaluationTrendStart, $evaluationTrendBuckets) {
                $date = $evaluationTrendStart->copy()->startOfMonth()->addMonths($offset);
                $bucket = $date->format('Y-m');
                $item = $evaluationTrendBuckets->get($bucket);
                return ['date' => $bucket, 'label' => $date->format('M Y'),
                    'average' => $item ? round((float) $item->average_rating, 2) : null,
                    'count' => (int) ($item->total ?? 0)];
            })->all();
        } else {
            $evaluationTrendDays = $start->diffInDays($end) + 1;
            $evaluationTrend = collect(range(0, $evaluationTrendDays - 1))->map(function (int $offset) use ($start, $evaluationTrendBuckets) {
                $date = $start->copy()->addDays($offset);
                $bucket = $date->format('Y-m-d');
                $item = $evaluationTrendBuckets->get($bucket);
                return ['date' => $bucket, 'label' => $date->format('M j'),
                    'average' => $item ? round((float) $item->average_rating, 2) : null,
                    'count' => (int) ($item->total ?? 0)];
            })->all();
        }

        $agencyTypes = AgencyType::query()->orderBy('name')->get(['id', 'name']);
        $selectedAgencyType = $requestedAgencyType ?? request()->query('agency_type');
        $selectedAgencyType = is_numeric($selectedAgencyType) && $agencyTypes->contains('id', (int) $selectedAgencyType)
            ? (int) $selectedAgencyType
            : null;

        $agencyComparisonQuery = AgencyEvaluation::query()
            ->join('agencies as analytics_agencies', 'analytics_agencies.id', '=', 'agency_evaluations.agency_id')
            ->leftJoin('agency_evaluation_responses as analytics_responses', 'analytics_responses.agency_evaluation_id', '=', 'agency_evaluations.id')
            ->where('agency_evaluations.status', 'published')
            ->whereNull('analytics_agencies.deleted_at')
            ->when($selectedAgencyType, fn ($query) => $query->where('analytics_agencies.agency_type_id', $selectedAgencyType))
            ->select('agency_evaluations.agency_id')
            ->selectRaw('COUNT(agency_evaluations.id) AS evaluation_count')
            ->selectRaw('AVG(agency_evaluations.rating) AS average_rating')
            ->selectRaw('COUNT(analytics_responses.id) AS responded_count')
            ->groupBy('agency_evaluations.agency_id');
        if ($period !== 'all') {
            $agencyComparisonQuery->whereBetween('agency_evaluations.created_at', [$start, $end]);
        }
        $agencyComparison = $agencyComparisonQuery
            ->orderBy('average_rating')
            ->orderByDesc('evaluation_count')
            ->with(['agency.type'])
            ->limit(15)
            ->get()
            ->map(fn ($item) => [
                'agency_id' => (int) $item->agency_id,
                'name' => $item->agency?->agency_name ?? 'Agency',
                'type' => $item->agency?->type?->name ?? 'Unclassified',
                'evaluation_count' => (int) $item->evaluation_count,
                'average_rating' => round((float) $item->average_rating, 2),
                'response_rate' => $item->evaluation_count > 0
                    ? (int) round(((int) $item->responded_count / (int) $item->evaluation_count) * 100)
                    : 0,
            ])->values();

        if ($period === 'all') {
            $submittedByDay = SupportRequest::query()
                ->where('created_at', '<=', $end)
                ->selectRaw("TO_CHAR(DATE_TRUNC('month', created_at), 'YYYY-MM') AS date")
                ->selectRaw('COUNT(*) AS total')->groupBy('date')->pluck('total', 'date');
            $answeredByDay = SupportRequest::query()
                ->where('status', 'answered')->whereNotNull('answered_at')
                ->where('answered_at', '<=', $end)
                ->selectRaw("TO_CHAR(DATE_TRUNC('month', answered_at), 'YYYY-MM') AS date")
                ->selectRaw('COUNT(*) AS total')->groupBy('date')->pluck('total', 'date');
            $months = max(1, (int) $start->copy()->startOfMonth()->diffInMonths($end->copy()->startOfMonth()) + 1);
            $inquiryTrend = collect(range(0, $months - 1))->map(function (int $offset) use ($start, $submittedByDay, $answeredByDay) {
                $date = $start->copy()->startOfMonth()->addMonths($offset);
                $key = $date->format('Y-m');
                return ['date' => $key, 'label' => $date->format('M Y'),
                    'submitted' => (int) ($submittedByDay[$key] ?? 0),
                    'answered' => (int) ($answeredByDay[$key] ?? 0)];
            })->all();
        } else {
            $submittedByDay = SupportRequest::query()
                ->whereBetween('created_at', [$start, $end])
                ->selectRaw('DATE(created_at) AS date')->selectRaw('COUNT(*) AS total')
                ->groupBy('date')->pluck('total', 'date');
            $answeredByDay = SupportRequest::query()
                ->where('status', 'answered')->whereNotNull('answered_at')
                ->whereBetween('answered_at', [$start, $end])
                ->selectRaw('DATE(answered_at) AS date')->selectRaw('COUNT(*) AS total')
                ->groupBy('date')->pluck('total', 'date');
            $days = $start->diffInDays($end) + 1;
            $inquiryTrend = collect(range(0, $days - 1))->map(function (int $day) use ($start, $submittedByDay, $answeredByDay) {
                $date = $start->copy()->addDays($day);
                $key = $date->format('Y-m-d');
                return ['date' => $key, 'label' => $date->format('M j'),
                    'submitted' => (int) ($submittedByDay[$key] ?? 0),
                    'answered' => (int) ($answeredByDay[$key] ?? 0)];
            })->all();
        }

        $trendSubmitted = collect($inquiryTrend)->sum('submitted');
        $trendAnswered = collect($inquiryTrend)->sum('answered');
        $firstResponseCoverage = $trendSubmitted > 0
            ? (int) round(($firstResponseSampleSize / $trendSubmitted) * 100)
            : 0;
        // Do not present answered/submitted as a percentage: answers can legitimately
        // exceed submissions in a period because administrators may clear a backlog.
        // The UI therefore reports the actual number answered in the selected period.
        $trendResponseRate = null;

        // Data-management health: useful for administrators maintaining the
        // public knowledge base, not just support operations.
        $totalAgencies = Agency::count();
        $incompleteAgencies = Agency::query()
            ->where(function ($query) {
                $query
                    ->whereNull('agency_location')->orWhere('agency_location', '')
                    ->orWhereNull('agency_description')->orWhere('agency_description', '')
                    ->orWhereNull('services_offered')->orWhere('services_offered', '')
                    ->orWhereNull('office_hours')->orWhere('office_hours', '')
                    ->orWhereNull('lat')->orWhereNull('lng')
                    ->orWhereNull('agency_type_id')->orWhereNull('category_id');
            })
            ->count();
        $completeAgencies = max(0, $totalAgencies - $incompleteAgencies);

        $totalFaqs = Faq::count();
        $faqFeedbackSummary = $this->faqFeedbackSummary();
        $faqFeedbackHelpful = $faqFeedbackSummary['helpful'];
        $faqFeedbackNotHelpful = $faqFeedbackSummary['not_helpful'];
        $faqFeedbackNeedsReview = $faqFeedbackSummary['needs_review'];
        $faqFeedbackReviewedOpen = $faqFeedbackSummary['reviewed_open'];
        $faqFeedbackOutstanding = $faqFeedbackNeedsReview + $faqFeedbackReviewedOpen;
        $faqFeedbackResolved = $faqFeedbackSummary['resolved'];
        $faqFeedbackTotal = $faqFeedbackSummary['total'];

        $incompleteFaqs = Faq::query()
            ->where(function ($query) {
                $query
                    ->whereNull('agency_id')
                    ->orWhereNull('question')->orWhere('question', '')
                    ->orWhereNull('answer')->orWhere('answer', '')
                    ->orWhereNull('question_fil')->orWhere('question_fil', '')
                    ->orWhereNull('answer_fil')->orWhere('answer_fil', '');
            })
            ->count();
        $completeFaqs = max(0, $totalFaqs - $incompleteFaqs);

        // Which agencies receive the most support requests? This is more
        // actionable than showing only chatbot agency popularity.
        $topSupportAgencies = SupportRequest::query()
            ->whereNotNull('agency_id')
            ->whereBetween('created_at', [$start, $end])
            ->select('agency_id')
            ->selectRaw('COUNT(*) AS request_count')
            ->groupBy('agency_id')
            ->orderByDesc('request_count')
            ->limit(5)
            ->with('agency')
            ->get();

        /*
         * Chatbot / knowledge-base analytics. The feature remains compatible
         * with installations that have not yet applied the analytics columns.
         */
        $totalChatbotInteractions = ChatbotLog::count();
        $hasOutcome = Schema::hasColumn('chatbot_logs', 'outcome');
        $hasFaqId = Schema::hasColumn('chatbot_logs', 'faq_id');
        $hasMatchMethod = Schema::hasColumn('chatbot_logs', 'match_method');

        $knowledgeQuestions = 0;
        $faqAnswered = 0;
        $fallbackQuestions = 0;
        $faqMisses = 0;
        $clarificationQuestions = 0;
        $scopeRejectedQuestions = 0;
        $chatbotErrors = 0;
        $agencyDirectoryAnswers = 0;
        $popularFaqs = collect();
        $popularAgencies = collect();
        $chatbotMatchMethods = [];

        if ($hasOutcome) {
            $fallbackQuestions = ChatbotLog::where('outcome', 'fallback')->count();
            $legacyWrongAgencyQuestions = ChatbotLog::where('outcome', 'wrong_agency')->count();
            $clarificationQuestions = ChatbotLog::whereIn('outcome', [
                'clarification',
                'agency_clarification',
            ])->count();
            $scopeRejectedQuestions = ChatbotLog::whereIn('outcome', [
                'too_general',
                'out_of_scope',
            ])->count();
            $chatbotErrors = ChatbotLog::where('outcome', 'error')->count();
            $faqMisses = $fallbackQuestions + $legacyWrongAgencyQuestions + $chatbotErrors;

            if ($hasFaqId) {
                $faqAnswered = ChatbotLog::query()
                    ->where('outcome', 'answered')
                    ->whereNotNull('faq_id')
                    ->count();

                // FAQ coverage measures requests that reached FAQ retrieval.
                // Directory answers and clarification prompts are separate flows.
                $knowledgeQuestions = $faqAnswered + $faqMisses;

                $popularFaqs = ChatbotLog::query()
                    ->where('outcome', 'answered')
                    ->whereNotNull('faq_id')
                    ->select('faq_id')
                    ->selectRaw('COUNT(*) AS usage_count')
                    ->groupBy('faq_id')
                    ->orderByDesc('usage_count')
                    ->with('faq.agency')
                    ->limit(5)
                    ->get();

                if ($hasMatchMethod) {
                    $agencyDirectoryAnswers = ChatbotLog::query()
                        ->where('outcome', 'answered')
                        ->whereNull('faq_id')
                        ->where('match_method', 'agency_database')
                        ->count();
                }
            }

            if ($hasMatchMethod && $hasFaqId) {
                // Keep the actual strategies distinct. Cache/mode variants
                // and old aliases for the same strategy become one bar.
                $storedMatchMethods = ChatbotLog::query()
                    ->where('outcome', 'answered')
                    ->whereNotNull('faq_id')
                    ->selectRaw("COALESCE(NULLIF(TRIM(match_method), ''), 'not_recorded') AS method_label")
                    ->selectRaw('COUNT(*) AS total')
                    ->groupBy('method_label')
                    ->get();

                $chatbotMatchMethods = [
                    'ai_semantic' => 0,
                    'fallback' => 0,
                    'exact_match' => 0,
                    'legacy_rule' => 0,
                    'not_recorded' => 0,
                    'other_method' => 0,
                ];

                foreach ($storedMatchMethods as $storedMethod) {
                    $method = strtolower(trim((string) $storedMethod->method_label));
                    $method = str_replace(['_', ' '], '-', $method);

                    if (in_array($method, ['not-recorded', 'notrecorded'], true)) {
                        $group = 'not_recorded';
                    } elseif (in_array($method, ['ai-semantic', 'ai-semantic-cache', 'semantic', 'semantic-match', 'ai'], true)) {
                        $group = 'ai_semantic';
                    } elseif (in_array($method, ['exact', 'exact-match', 'exact-recovery', 'canonical-question-match', 'canonical-match'], true)) {
                        $group = 'exact_match';
                    } elseif (in_array($method, ['rule', 'rule-based', 'rule-based-match'], true)) {
                        $group = 'legacy_rule';
                    } elseif (in_array($method, [
                        'dynamic-local-fallback',
                        'dynamic-local-fallback-only',
                        'local-fallback',
                        'local-fallback-only',
                        'fallback',
                        'similarity',
                        'similarity-match',
                    ], true)) {
                        $group = 'fallback';
                    } else {
                        $group = 'other_method';
                    }

                    $chatbotMatchMethods[$group] += (int) $storedMethod->total;
                }

                $chatbotMatchMethods = array_filter($chatbotMatchMethods, fn ($count) => $count > 0);
            }
        }

        if (Schema::hasColumn('chatbot_logs', 'agency_id')) {
            $popularAgencies = ChatbotLog::query()
                ->whereNotNull('agency_id')
                ->select('agency_id')
                ->selectRaw('COUNT(*) AS interaction_count')
                ->groupBy('agency_id')
                ->orderByDesc('interaction_count')
                ->with('agency')
                ->limit(5)
                ->get();
        }

        $feedbackBreakdown = [
            'helpful' => $faqFeedbackHelpful,
            'not_helpful' => $faqFeedbackNotHelpful,
        ];

        $faqAnswerRate = $knowledgeQuestions > 0
            ? round(($faqAnswered / $knowledgeQuestions) * 100)
            : 0;

        $fallbackRate = $knowledgeQuestions > 0
            ? round(($faqMisses / $knowledgeQuestions) * 100)
            : 0;

        // Collaboration is operational workload, so include it as a separate
        // signal instead of mixing it into support-request counts.
        $collaborationOpen = CollaborationTask::whereIn('status', ['open', 'in_progress'])->count();
        $collaborationOverdue = CollaborationTask::whereIn('status', ['open', 'in_progress'])
            ->whereNotNull('due_at')
            ->where('due_at', '<', now())
            ->count();
        $collaborationCompleted = CollaborationTask::where('status', 'completed')
            ->whereBetween('completed_at', [$start, $end])
            ->count();

        return compact(
            'period',
            'selectedMonth',
            'periodLabel',
            'start',
            'end',
            'totalInquiries',
            'pendingInquiries',
            'awaitingConfirmation',
            'needsFollowUp',
            'openInquiries',
            'answeredInquiries',
            'responseRate',
            'firstResponseSampleSize',
            'firstResponseCoverage',
            'seenAnswers',
            'unseenAnswers',
            'averageResponseTime',
            'evaluationPeriodTotal',
            'evaluationPeriodAverage',
            'evaluationPeriodResponded',
            'evaluationPeriodAwaitingResponse',
            'evaluationPeriodResponseRate',
            'evaluationRatingDistribution',
            'evaluationTrend',
            'agencyTypes',
            'selectedAgencyType',
            'agencyComparison',
            'inquiryTrend',
            'trendSubmitted',
            'trendAnswered',
            'trendResponseRate',
            'queueStatusCounts',
            'chatbotMatchMethods',
            'feedbackBreakdown',
            'totalAgencies',
            'completeAgencies',
            'incompleteAgencies',
            'totalFaqs',
            'completeFaqs',
            'incompleteFaqs',
            'faqFeedbackHelpful',
            'faqFeedbackNotHelpful',
            'faqFeedbackNeedsReview',
            'faqFeedbackReviewedOpen',
            'faqFeedbackOutstanding',
            'faqFeedbackResolved',
            'faqFeedbackTotal',
            'topSupportAgencies',
            'totalChatbotInteractions',
            'knowledgeQuestions',
            'faqAnswered',
            'faqAnswerRate',
            'faqMisses',
            'fallbackRate',
            'clarificationQuestions',
            'scopeRejectedQuestions',
            'chatbotErrors',
            'agencyDirectoryAnswers',
            'popularFaqs',
            'popularAgencies',
            'collaborationOpen',
            'collaborationOverdue',
            'collaborationCompleted'
        );
    }

    /**
     * JSON snapshot used by the Analytics page for background refreshes.
     * The Blade page remains the initial render; this endpoint keeps the
     * visible metrics and lists synchronized without a full page reload.
     */
    public function analyticsDataJson()
    {
        $data = $this->analyticsData(
            request()->query('period', '7d'),
            request()->query('month'),
            request()->query('agency_type')
        );

        return response()->json([
            'period' => $data['period'],
            'selected_month' => $data['selectedMonth'],
            'period_label' => $data['periodLabel'],
            'updated_at' => now()->toIso8601String(),
            'metrics' => [
                'total_inquiries' => $data['totalInquiries'],
                'open_inquiries' => $data['openInquiries'],
                'answered_inquiries' => $data['answeredInquiries'],
                'response_rate' => $data['responseRate'],
                'average_response_time' => $data['averageResponseTime'],
                'seen_answers' => $data['seenAnswers'],
                'unseen_answers' => $data['unseenAnswers'],
                'pending' => $data['pendingInquiries'],
                'awaiting_confirmation' => $data['awaitingConfirmation'],
                'needs_follow_up' => $data['needsFollowUp'],
                'trend_submitted' => $data['trendSubmitted'],
                'trend_answered' => $data['trendAnswered'],
                'evaluation_period_total' => $data['evaluationPeriodTotal'],
                'evaluation_period_average' => $data['evaluationPeriodAverage'] === null ? null : round((float) $data['evaluationPeriodAverage'], 2),
                'evaluation_period_responded' => $data['evaluationPeriodResponded'],
                'evaluation_period_awaiting_response' => $data['evaluationPeriodAwaitingResponse'],
                'evaluation_period_response_rate' => $data['evaluationPeriodResponseRate'],
                'trend_response_rate' => $data['trendResponseRate'],
                'total_agencies' => $data['totalAgencies'],
                'complete_agencies' => $data['completeAgencies'],
                'incomplete_agencies' => $data['incompleteAgencies'],
                'total_faqs' => $data['totalFaqs'],
                'complete_faqs' => $data['completeFaqs'],
                'incomplete_faqs' => $data['incompleteFaqs'],
                'faq_feedback_helpful' => $data['faqFeedbackHelpful'],
                'faq_feedback_not_helpful' => $data['faqFeedbackNotHelpful'],
                'faq_feedback_needs_review' => $data['faqFeedbackNeedsReview'],
                'faq_feedback_reviewed_open' => $data['faqFeedbackReviewedOpen'],
                'faq_feedback_resolved' => $data['faqFeedbackResolved'],
                'faq_feedback_total' => $data['faqFeedbackTotal'],
                'chatbot_interactions'  => $data['totalChatbotInteractions'],
                'knowledge_questions' => $data['knowledgeQuestions'],
                'faq_answered' => $data['faqAnswered'],
                'faq_answer_rate' => $data['faqAnswerRate'],
                'fallback_questions' => $data['faqMisses'],
                'fallback_rate' => $data['fallbackRate'],
                'clarification_questions' => $data['clarificationQuestions'],
                'scope_rejected_questions' => $data['scopeRejectedQuestions'],
                'chatbot_errors' => $data['chatbotErrors'],
                'agency_directory_answers' => $data['agencyDirectoryAnswers'],
                'collaboration_open' => $data['collaborationOpen'],
                'collaboration_overdue' => $data['collaborationOverdue'],
                'collaboration_completed' => $data['collaborationCompleted'],
            ],
            'status_counts' => $data['queueStatusCounts'],
            'evaluation_rating_distribution' => $data['evaluationRatingDistribution'],
            'evaluation_trend' => $data['evaluationTrend'],
            'agency_comparison' => $data['agencyComparison'],
            'selected_agency_type' => $data['selectedAgencyType'],
            'chatbot_match_methods' => $data['chatbotMatchMethods'],
            'feedback_breakdown' => $data['feedbackBreakdown'],
            'trend' => $data['inquiryTrend'],
            'support_agencies' => $data['topSupportAgencies']->map(fn ($item) => [
                'name' => $item->agency?->agency_name ?? 'Unassigned agency',
                'count' => (int) $item->request_count,
            ])->values(),
            'popular_faqs' => $data['popularFaqs']->map(fn ($item) => [
                'question' => $item->faq?->question ?? 'FAQ no longer available',
                'agency' => $item->faq?->agency?->agency_name,
                'count' => (int) $item->usage_count,
            ])->values(),
            'popular_agencies' => $data['popularAgencies']->map(fn ($item) => [
                'name' => $item->agency?->agency_name ?? 'Agency no longer available',
                'count' => (int) $item->interaction_count,
            ])->values(),
        ]);
    }

    /**
     * Aggregate ratings globally while counting review work once per FAQ.
     * Individual dislike records are evidence, not separate admin tasks.
     */
    private function faqFeedbackSummary(): array
    {
        $summary = FaqFeedback::query()
            ->selectRaw("
                COUNT(*) AS total,
                SUM(CASE WHEN rating = 'helpful' THEN 1 ELSE 0 END) AS helpful,
                SUM(CASE WHEN rating = 'not_helpful' THEN 1 ELSE 0 END) AS not_helpful
            ")
            ->first();

        $minimumRatings = (int) config('faq_feedback.minimum_ratings_for_review', 5);
        $needsReview = FaqFeedback::query()
            ->join('faqs', 'faqs.id', '=', 'faq_feedback.faq_id')
            ->whereNull('faqs.deleted_at')
            ->whereColumn('faq_feedback.faq_version_id', 'faqs.current_version_id')
            ->whereNotNull('faq_feedback.faq_id')
            ->select('faq_feedback.faq_id')
            ->groupBy('faq_feedback.faq_id')
            ->havingRaw('COUNT(*) >= ?', [$minimumRatings])
            ->havingRaw("SUM(CASE WHEN faq_feedback.rating = 'not_helpful' THEN 1 ELSE 0 END) > SUM(CASE WHEN faq_feedback.rating = 'helpful' THEN 1 ELSE 0 END)")
            ->get()
            ->count();

        return [
            'total' => (int) ($summary->total ?? 0),
            'helpful' => (int) ($summary->helpful ?? 0),
            'not_helpful' => (int) ($summary->not_helpful ?? 0),
            'needs_review' => $needsReview,
            // Kept as zero-valued compatibility fields for existing report data bindings.
            'reviewed_open' => 0,
            'resolved' => 0,
        ];
    }

    /**
     * Apply the same activity visibility policy used by Activity Logs.
     *
     * Regular admins see:
     * - their own administrative activity;
     * - public-user activity.
     *
     * Superadmins see all activity.
     *
     * Administrative actions that represent meaningful data-management
     * work for the dashboard and audit system.
     */
    private function administrativeActions(): array
    {
        return config('activity_logs.admin_actions', []);
    }

    /**
     * Meaningful work events used by the dashboard collaboration summary.
     * Authentication events are intentionally excluded.
     */
    private function collaborationActions(): array
    {
        return array_values(array_diff(
            $this->administrativeActions(),
            ['admin_login', 'admin_logout']
        ));
    }

    private function authorizedActivityQuery()
    {


        $query = UserLog::with([
            'user',
            'agency',
            'category',
            'targetUser',
        ]);

        if (auth()->user()->role === 'admin') {
            $currentAdminId = auth()->id();

            $adminActions = $this->administrativeActions();

            $query->where(function ($query) use (
                $currentAdminId,
                $adminActions
            ) {
                $query
                    ->where('user_id', $currentAdminId)
                    ->orWhere(function ($subQuery) use ($adminActions) {
                        $subQuery
                            ->where('role', 'user')
                            ->whereNotIn('action', $adminActions);
                    });
            });
        }

        return $query;
    }
}
