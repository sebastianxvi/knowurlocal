<?php

namespace App\Http\Controllers;

use App\Models\Agency;
use App\Models\AgencyEvaluation;
use App\Models\AgencyContact;
use App\Models\AgencyType;
use App\Models\Category;
use App\Models\CollaborationTask;
use App\Models\User;
use App\Models\ContactType;
use App\Models\Faq;
use App\Models\SupportRequest;
use App\Models\SupportRequestResponse;
use App\Models\UserNotification;
use App\Services\SupportRequestResponseService;
use App\Services\SupportRequestNotificationService;
use App\Services\FaqSimilarityService;
use App\Services\SupportResponseMetrics;
use Barryvdh\DomPDF\Facade\Pdf;
use App\Events\SupportRequestResponseCreated;
use App\Events\SupportRequestUpdated;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use App\Services\AuditLogService;
use App\Events\AgencyCatalogUpdated;
use Illuminate\Http\Request;
use Carbon\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Log;

class AgencyAdminController extends Controller
{
    private function agency(): Agency
    {
        $user = auth()->user();

        abort_unless(
            $user && $user->role === 'agency_admin' && $user->agency_id,
            403
        );

        return Agency::query()
            ->whereNull('deleted_at')
            ->findOrFail($user->agency_id);
    }

    public function dashboard()
    {
        $agency = $this->agency();

        $totalRequests = SupportRequest::query()->where('agency_id', $agency->id)->whereNull('deleted_at')->count();

        $counts = [
            'total' => $totalRequests,
            'pending' => SupportRequest::query()->where('agency_id', $agency->id)->whereNull('deleted_at')->where('status', 'pending')->count(),
            'follow_up' => SupportRequest::query()->where('agency_id', $agency->id)->whereNull('deleted_at')->where('status', 'needs_follow_up')->count(),
            'awaiting_confirmation' => SupportRequest::query()->where('agency_id', $agency->id)->whereNull('deleted_at')->where('status', 'awaiting_confirmation')->count(),
            'answered' => SupportRequest::query()->where('agency_id', $agency->id)->whereNull('deleted_at')->where('status', 'answered')->count(),
            'faqs' => Faq::query()->where('agency_id', $agency->id)->count(),
        ];

        // Keep the dashboard's evaluation snapshot consistent with the
        // published-only scope used by the Agency Evaluations workspace.
        $publishedEvaluationQuery = $agency->evaluations()->where('status', 'published');
        $evaluationStats = (clone $publishedEvaluationQuery)
            ->selectRaw('COUNT(*) AS total, COALESCE(AVG(rating), 0) AS average')
            ->first();
        $evaluationCounts = [
            'total' => (int) ($evaluationStats->total ?? 0),
            'average' => (float) ($evaluationStats->average ?? 0),
            'unanswered' => (clone $publishedEvaluationQuery)->whereDoesntHave('response')->count(),
        ];

        // Build FAQ opportunities only from this agency's non-deleted tickets.
        // Normalize punctuation/case so minor formatting differences are grouped;
        // require at least two occurrences to avoid noisy one-off suggestions.
        $questionRows = SupportRequest::query()
            ->where('agency_id', $agency->id)
            ->whereNull('deleted_at')
            ->whereNotNull('question')
            ->where('question', '<>', '')
            ->select('question')
            ->orderByDesc('created_at')
            ->limit(2000)
            ->pluck('question');
        $questionGroups = [];
        foreach ($questionRows as $questionText) {
            $normalized = mb_strtolower(trim(preg_replace('/[^\pL\pN]+/u', ' ', (string) $questionText)));
            $normalized = preg_replace('/\s+/u', ' ', $normalized);
            if (mb_strlen($normalized) < 8) continue;
            if (!isset($questionGroups[$normalized])) {
                $questionGroups[$normalized] = ['question' => trim((string) $questionText), 'count' => 0];
            }
            $questionGroups[$normalized]['count']++;
        }
        $popularQuestions = collect($questionGroups)
            ->filter(fn ($item) => $item['count'] >= 2)
            ->sortByDesc('count')->take(5)->values();
        $agencyFaqTexts = Faq::query()->where('agency_id', $agency->id)->pluck('question')->map(fn ($q) => mb_strtolower(trim((string) $q)))->all();
        $popularQuestions = $popularQuestions->map(function ($item) use ($agencyFaqTexts) {
            $item['faq_match'] = collect($agencyFaqTexts)->contains(fn ($faqQuestion) => $faqQuestion === mb_strtolower(trim($item['question'])));
            return $item;
        });

        $collaborationQuery = CollaborationTask::query()
            ->whereIn('status', ['open', 'in_progress'])
            ->where(function ($query) {
                $query->where('assigned_to_id', auth()->id())
                    ->orWhere('created_by_id', auth()->id());
            })
            ->with(['creator', 'assignee', 'target'])
            ->orderByRaw('CASE WHEN due_at IS NOT NULL AND due_at < ? THEN 0 ELSE 1 END', [now()])
            ->orderByRaw("CASE WHEN status = 'in_progress' THEN 0 ELSE 1 END")
            ->latest('created_at');

        $collaborationTasks = (clone $collaborationQuery)->limit(8)->get();
        $collaborationOpenCount = (clone $collaborationQuery)->count();
        $collaborationYourActionCount = CollaborationTask::query()
            ->where('assigned_to_id', auth()->id())
            ->whereIn('status', ['open', 'in_progress'])
            ->count();
        $collaborationOverdueCount = CollaborationTask::query()
            ->where('assigned_to_id', auth()->id())
            ->whereIn('status', ['open', 'in_progress'])
            ->whereNotNull('due_at')
            ->where('due_at', '<', now())
            ->count();

        $collaborationAdmins = User::query()
            ->whereIn('role', ['admin', 'superadmin'])
            ->where('status', 'active')
            ->where('id', '<>', auth()->id())
            ->orderBy('role')
            ->orderBy('first_name')
            ->orderBy('last_name')
            ->get();

        return view('agency-admin.dashboard', compact(
            'agency', 'counts', 'evaluationCounts', 'popularQuestions', 'collaborationTasks',
            'collaborationOpenCount', 'collaborationYourActionCount',
            'collaborationOverdueCount', 'collaborationAdmins'
        ));
    }

    public function exportDashboardPdf()
    {
        $data = $this->dashboard()->getData();
        $agency = $data['agency'];
        $firstResponse = SupportResponseMetrics::firstResponseSummary((int) $agency->id);

        $data = array_merge($data, [
            'reportTitle' => 'Agency Dashboard Summary',
            'reportScope' => 'AGENCY OPERATIONS',
            'reportMeta' => ($agency->agency_abbreviation ?: 'Agency') . ' | Generated ' . now()->format('F d, Y h:i A'),
            'reportFooterText' => 'Agency-scoped aggregates only. Citizen identities and individual ticket conversations are excluded.',
            'firstResponseTime' => SupportResponseMetrics::formatMinutes($firstResponse['average_minutes']),
            'firstResponseSampleSize' => $firstResponse['responded_requests'],
        ]);

        return $this->downloadAgencyReport(
            'agency-admin.reports.dashboard',
            $data,
            $agency,
            'Dashboard_Summary'
        );
    }


    /**
     * Agency-scoped support analytics. Never accepts an agency ID from the request.
     */
    /**
     * Agency-scoped analytics page and period data endpoint.
     * Agency identity always comes from the authenticated account.
     */
    public function analytics(Request $request)
    {
        $agency = $this->agency();
        $period = $request->query('period', '7d');
        if (!in_array($period, ['7d', '30d', '90d', '365d', 'all', 'month'], true)) {
            $period = '7d';
        }

        $selectedMonth = $request->query('month');
        $end = now()->endOfDay();
        if ($period === 'month') {
            try {
                $monthDate = $selectedMonth ? Carbon::createFromFormat('!Y-m', $selectedMonth) : now()->startOfMonth();
                if (!$monthDate || ($selectedMonth && $monthDate->format('Y-m') !== $selectedMonth)) {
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
            $firstRequest = SupportRequest::where('agency_id', $agency->id)->min('created_at');
            $firstEvaluation = AgencyEvaluation::where('agency_id', $agency->id)->where('status', 'published')->min('created_at');
            $earliest = collect([$firstRequest, $firstEvaluation])->filter()->sort()->first();
            $start = $earliest ? Carbon::parse($earliest)->startOfMonth() : now()->startOfMonth();
            $evaluationTrendStart = $firstEvaluation ? Carbon::parse($firstEvaluation)->startOfMonth() : now()->startOfMonth();
            $periodLabel = 'All time';
        } else {
            $start = now()->startOfDay()->subDays(6);
            $periodLabel = '7 days';
        }
        if ($period !== 'month') {
            $selectedMonth = now()->format('Y-m');
        }

        $base = SupportRequest::query()
            ->where('agency_id', $agency->id)
            ->whereNull('deleted_at');

        // Agency-scoped citizen satisfaction for the selected reporting period.
        $evaluationPeriodQuery = AgencyEvaluation::query()
            ->where('agency_id', $agency->id)
            ->where('status', 'published');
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

        $total = (clone $base)->count();
        $statusCounts = (clone $base)->selectRaw('status, COUNT(*) as aggregate')
            ->groupBy('status')->pluck('aggregate', 'status')->map(fn ($value) => (int) $value);

        if ($period === 'all') {
            $submittedByDay = (clone $base)->where('created_at', '<=', $end)
                ->selectRaw("TO_CHAR(DATE_TRUNC('month', created_at), 'YYYY-MM') as day")
                ->selectRaw('COUNT(*) as aggregate')->groupBy('day')->pluck('aggregate', 'day');
            $answeredByDay = (clone $base)->where('status', 'answered')
                ->whereNotNull('answered_at')->where('answered_at', '<=', $end)
                ->selectRaw("TO_CHAR(DATE_TRUNC('month', answered_at), 'YYYY-MM') as day")
                ->selectRaw('COUNT(*) as aggregate')->groupBy('day')->pluck('aggregate', 'day');
            $months = max(1, (int) $start->copy()->startOfMonth()->diffInMonths($end->copy()->startOfMonth()) + 1);
            $trend = collect(range(0, $months - 1))->map(function (int $offset) use ($start, $submittedByDay, $answeredByDay) {
                $date = $start->copy()->startOfMonth()->addMonths($offset);
                $key = $date->format('Y-m');
                return ['date' => $key, 'label' => $date->format('M Y'),
                    'submitted' => (int) ($submittedByDay[$key] ?? 0),
                    'answered' => (int) ($answeredByDay[$key] ?? 0)];
            })->values()->all();
        } else {
            $submittedByDay = (clone $base)->whereBetween('created_at', [$start, $end])
                ->selectRaw('DATE(created_at) as day')->selectRaw('COUNT(*) as aggregate')
                ->groupBy('day')->pluck('aggregate', 'day');
            $answeredByDay = (clone $base)->where('status', 'answered')
                ->whereNotNull('answered_at')->whereBetween('answered_at', [$start, $end])
                ->selectRaw('DATE(answered_at) as day')->selectRaw('COUNT(*) as aggregate')
                ->groupBy('day')->pluck('aggregate', 'day');
            $trend = collect(range(0, $start->diffInDays($end)))->map(function (int $offset) use ($start, $submittedByDay, $answeredByDay) {
                $date = $start->copy()->addDays($offset);
                $key = $date->format('Y-m-d');
                return ['date' => $key, 'label' => $date->format('M j'),
                    'submitted' => (int) ($submittedByDay[$key] ?? 0),
                    'answered' => (int) ($answeredByDay[$key] ?? 0)];
            })->values()->all();
        }

        $faqCount = Faq::query()->where('agency_id', $agency->id)->count();
        $answered = (int) ($statusCounts['answered'] ?? 0);
        $responseRate = $total > 0 ? round(($answered / $total) * 100) : 0;
        $openCount = (int) ($statusCounts['pending'] ?? 0) + (int) ($statusCounts['needs_follow_up'] ?? 0);
        $firstResponse = SupportResponseMetrics::firstResponseSummary((int) $agency->id, $start, $end);
        $periodRequestCount = (int) collect($trend)->sum('submitted');
        $firstResponseTime = SupportResponseMetrics::formatMinutes($firstResponse['average_minutes']);
        $firstResponseSampleSize = (int) $firstResponse['responded_requests'];
        $firstResponseCoverage = $periodRequestCount > 0
            ? (int) round(($firstResponseSampleSize / $periodRequestCount) * 100)
            : 0;

        // Recurring questions are intentionally agency-scoped and limited to 90 days.
        $topQuestions = (clone $base)->whereNotNull('question')->where('question', '<>', '')
            ->where('created_at', '>=', now()->subDays(89))
            ->orderByDesc('created_at')->limit(2500)->pluck('question');
        $groups = [];
        foreach ($topQuestions as $questionText) {
            $normalized = mb_strtolower(trim(preg_replace('/[^\pL\pN]+/u', ' ', (string) $questionText)));
            $normalized = preg_replace('/\s+/u', ' ', $normalized);
            if (mb_strlen($normalized) < 8) continue;
            if (!isset($groups[$normalized])) $groups[$normalized] = ['question' => trim((string) $questionText), 'count' => 0];
            $groups[$normalized]['count']++;
        }
        $popularQuestions = collect($groups)->filter(fn ($item) => $item['count'] >= 2)
            ->sortByDesc('count')->take(8)->values();

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'period' => $period,
                'selected_month' => $selectedMonth,
                'period_label' => $periodLabel,
                'trend' => $trend,
                'metrics' => [
                    'total' => $total,
                    'needs_attention' => $openCount,
                    'response_rate' => $responseRate,
                    'answered_requests' => (int) ($statusCounts['answered'] ?? 0),
                    'period_submitted' => collect($trend)->sum('submitted'),
                    'period_answered' => collect($trend)->sum('answered'),
                    'evaluation_period_total' => $evaluationPeriodTotal,
                    'evaluation_period_average' => $evaluationPeriodAverage === null ? null : round((float) $evaluationPeriodAverage, 2),
                    'evaluation_period_responded' => $evaluationPeriodResponded,
                    'evaluation_period_awaiting_response' => $evaluationPeriodAwaitingResponse,
                    'evaluation_period_response_rate' => $evaluationPeriodResponseRate,
                    'average_response_time' => $firstResponseTime,
                    'first_response_sample_size' => $firstResponseSampleSize,
                    'first_response_coverage' => $firstResponseCoverage,
                    'period_request_count' => $periodRequestCount,
                ],
                'status_counts' => $statusCounts->all(),
                'popular_questions' => $popularQuestions->values()->all(),
                'evaluation_rating_distribution' => $evaluationRatingDistribution,
                'evaluation_trend' => $evaluationTrend,
                'updated_at' => now()->toIso8601String(),
            ]);
        }

        return view('agency-admin.analytics', compact(
            'agency', 'total', 'statusCounts', 'trend', 'faqCount',
            'responseRate', 'openCount', 'popularQuestions', 'period',
            'selectedMonth', 'periodLabel', 'evaluationPeriodTotal',
            'evaluationPeriodAverage', 'evaluationPeriodResponded',
            'evaluationPeriodAwaitingResponse', 'evaluationPeriodResponseRate',
            'evaluationRatingDistribution', 'evaluationTrend', 'start', 'end',
            'firstResponseTime', 'firstResponseSampleSize', 'firstResponseCoverage',
            'periodRequestCount'
        ));
    }

    public function exportAnalyticsPdf(Request $request)
    {
        // Reuse the page's agency-scoped analytics calculation so this export
        // follows the same date validation and selected period as the UI.
        $analyticsView = $this->analytics($request);
        abort_unless($analyticsView instanceof \Illuminate\View\View, 406, 'The selected analytics report could not be prepared.');

        $data = $analyticsView->getData();
        $agency = $data['agency'];
        $data['reportTrend'] = $this->aggregateAgencyReportTrend($data['trend'], $data['period']);
        $data['periodRequestCount'] = (int) collect($data['trend'])->sum('submitted');
        $data['periodResolutionCount'] = (int) collect($data['trend'])->sum('answered');
        $data['reportTitle'] = 'Agency Analytics Report';
        $data['reportScope'] = 'AGENCY OPERATIONS';
        $data['reportMeta'] = ($agency->agency_abbreviation ?: 'Agency') . ' | Period: ' . $data['periodLabel'] . ' | Generated ' . now()->format('F d, Y h:i A');
        $data['reportFooterText'] = 'Agency-scoped aggregates only. Citizen identities and individual ticket conversations are excluded.';

        return $this->downloadAgencyReport(
            'agency-admin.reports.analytics',
            $data,
            $agency,
            'Analytics_' . Str::slug($data['periodLabel'], '_')
        );
    }

    private function aggregateAgencyReportTrend(array $trend, string $period): array
    {
        $rows = collect($trend);

        if ($period === '365d' || $period === 'all') {
            return $rows->groupBy(fn ($row) => Carbon::parse($row['date'])->startOfMonth()->format('Y-m'))
                ->map(function ($items, $month) {
                    return [
                        'date' => $month . '-01',
                        'label' => Carbon::createFromFormat('!Y-m', $month)->format('M Y'),
                        'submitted' => (int) $items->sum('submitted'),
                        'answered' => (int) $items->sum('answered'),
                    ];
                })->values()->all();
        }

        if ($period === '90d') {
            return $rows->groupBy(fn ($row) => Carbon::parse($row['date'])->startOfWeek()->format('Y-m-d'))
                ->map(function ($items, $weekStart) {
                    $first = Carbon::parse($items->first()['date']);
                    $last = Carbon::parse($items->last()['date']);
                    return [
                        'date' => $weekStart,
                        'label' => $first->format('M j') . ' - ' . $last->format('M j'),
                        'submitted' => (int) $items->sum('submitted'),
                        'answered' => (int) $items->sum('answered'),
                    ];
                })->values()->all();
        }

        return $rows->all();
    }

    private function downloadAgencyReport(string $view, array $data, Agency $agency, string $reportName)
    {
        $pdf = Pdf::loadView($view, $data)->setPaper('a4', 'portrait');
        $dompdf = $pdf->getDomPDF();
        $font = $dompdf->getFontMetrics()->getFont('DejaVu Sans', 'normal');
        $dompdf->render();
        $canvas = $dompdf->getCanvas();
        $canvas->page_text(32, 815, 'KNOWURLOCAL | Agency report', $font, 6.5, [0.48, 0.54, 0.63]);
        $canvas->page_text(500, 815, 'Page {PAGE_NUM} of {PAGE_COUNT}', $font, 6.5, [0.48, 0.54, 0.63]);

        $agencySlug = Str::slug($agency->agency_abbreviation ?: $agency->agency_name, '_');
        $filename = 'KNOWURLOCAL_' . $agencySlug . '_' . $reportName . '_' . now()->format('Y-m-d') . '.pdf';

        return $pdf->download($filename);
    }

    public function tickets(Request $request)
    {
        $agency = $this->agency();
        $search = trim((string) $request->query('search', ''));

        // Load only tickets belonging to the authenticated administrator's agency.
        // Grouping happens after the agency scope is applied, never from client-supplied agency IDs.
        // Keep trashed tickets in the same inbox so their position and history
        // remain visible. Destructive actions are separately scoped below.
        $query = SupportRequest::withTrashed()
            ->with(['user', 'latestResponse.components', 'responses.admin', 'responses.components'])
            ->where('agency_id', $agency->id)
            ->orderByDesc('updated_at');

        if ($search !== '') {
            $searchTerm = mb_strtolower($search, 'UTF-8');
            $like = '%' . $searchTerm . '%';
            $query->where(function ($q) use ($searchTerm, $like) {
                $q->whereRaw('LOWER(COALESCE(question, \'\')) LIKE ?', [$like])
                    ->orWhere('id', ctype_digit($searchTerm) ? (int) $searchTerm : -1)
                    ->orWhereHas('user', function ($uq) use ($like) {
                        $uq->whereRaw('LOWER(COALESCE(first_name, \'\')) LIKE ?', [$like])
                            ->orWhereRaw('LOWER(COALESCE(last_name, \'\')) LIKE ?', [$like])
                            ->orWhereRaw('LOWER(COALESCE(email, \'\')) LIKE ?', [$like]);
                    });
            });
        }

        $tickets = $query->get();
        $conversations = $tickets
            ->groupBy('user_id')
            ->map(function ($userTickets) {
                return $userTickets->sortByDesc('updated_at')->values();
            })
            ->sortByDesc(fn ($userTickets) => $userTickets->first()?->updated_at)
            ->values();

        $requestedTicketId = (int) $request->query('ticket', 0);
        $requestedUserId = (int) $request->query('user', 0);

        // A selected ticket determines the selected citizen, but only if it is in this agency's scoped result set.
        $ticketFromList = $requestedTicketId ? $tickets->firstWhere('id', $requestedTicketId) : null;
        $selectedUserId = $ticketFromList?->user_id ?? $requestedUserId;
        // Selecting a citizen opens only their ticket list. The actual conversation
        // is opened only when a valid ticket ID is explicitly selected.
        $selectedConversation = $selectedUserId
            ? $conversations->first(function ($userTickets) use ($selectedUserId) {
                return (int) $userTickets->first()?->user_id === $selectedUserId;
            })
            : null;

        $selectedUser = $selectedConversation?->first()?->user;
        $selectedTickets = $selectedConversation ?? collect();
        $selectedTicket = $ticketFromList && $selectedTickets->contains('id', $ticketFromList->id)
            ? $ticketFromList
            : null;

        if ($selectedTicket) {
            // Viewing a ticket acknowledges its latest user activity. Update only
            // the read marker so this action does not reorder the inbox.
            DB::table('support_requests')
                ->where('id', $selectedTicket->id)
                ->where('agency_id', $agency->id)
                ->update(['agency_seen_at' => now()]);
            $selectedTicket->agency_seen_at = now();
            $selectedTicket->load(['responses.admin', 'responses.components']);
        }

        return view('agency-admin.tickets', compact(
            'agency', 'tickets', 'conversations', 'selectedUser', 'selectedUserId',
            'selectedTickets', 'selectedTicket', 'search'
        ));
    }

    /** Move one of this agency's active tickets to trash with a required reason. */
    public function trashTicket(Request $request, int $ticketId, AuditLogService $auditLog)
    {
        $agency = $this->agency();
        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:3', 'max:1000'],
        ]);

        $ticket = SupportRequest::query()
            ->where('agency_id', $agency->id)
            ->whereNull('deleted_at')
            ->findOrFail($ticketId);
        $oldValues = [
            'status' => $ticket->status,
            'question' => $ticket->question,
            'deleted_at' => null,
        ];
        $originalUpdatedAt = $ticket->updated_at;
        $reason = trim($validated['reason']);
        abort_if(mb_strlen($reason) < 3, 422, 'Please provide a reason of at least 3 characters.');

        DB::transaction(function () use ($ticket, $reason, $originalUpdatedAt) {
            $ticket->trash_reason = $reason;
            $ticket->trash_seen_at = null;
            $ticket->save();
            $ticket->delete();

            // SoftDeletes normally touches updated_at. Restore its previous value
            // so trashing a ticket does not reorder it in the agency inbox.
            DB::table('support_requests')->where('id', $ticket->id)->update([
                'updated_at' => $originalUpdatedAt,
            ]);
            $ticket->updated_at = $originalUpdatedAt;
        });

        try {
            $auditLog->record(
                action: 'agency_trash_support_request',
                page: 'agency_support_inbox',
                targetType: 'support_request',
                targetId: (int) $ticket->id,
                targetUserId: (int) $ticket->user_id,
                agencyId: (int) $agency->id,
                supportRequestId: (int) $ticket->id,
                oldValues: $oldValues,
                newValues: ['deleted_at' => $ticket->deleted_at?->toDateTimeString(), 'trash_reason' => $reason],
                description: 'Agency moved Support Request #' . $ticket->id . ' to trash. Reason: ' . $reason,
            );
        } catch (\Throwable $e) {
            \Log::warning('Agency ticket trash audit log failed.', ['ticket_id' => $ticket->id, 'error' => $e->getMessage()]);
        }

        app(SupportRequestNotificationService::class)->ticketTrashed(
            $ticket->fresh() ?? $ticket,
            'agency_admin'
        );
        $this->broadcastTicketLifecycle($ticket, 'trashed');

        return redirect()->route('agency-admin.tickets', [
            'user' => $ticket->user_id,
            'ticket' => $ticket->id,
            'search' => $request->input('search'),
        ])->with('success', 'Ticket moved to trash. The citizen can see the reason you provided.');
    }

    /** Restore only a ticket trashed by/for this agency. */
    public function restoreTicket(int $ticketId, AuditLogService $auditLog)
    {
        abort(403, 'Only a Superadmin may restore deleted tickets.');
        $agency = $this->agency();
        $ticket = SupportRequest::onlyTrashed()
            ->where('agency_id', $agency->id)
            ->findOrFail($ticketId);
        $userId = (int) $ticket->user_id;
        $oldValues = ['deleted_at' => $ticket->deleted_at?->toDateTimeString(), 'trash_reason' => $ticket->trash_reason];
        $ticket->restore();

        try {
            $auditLog->record(
                action: 'agency_restore_support_request',
                page: 'agency_support_inbox',
                targetType: 'support_request',
                targetId: (int) $ticket->id,
                targetUserId: $userId,
                agencyId: (int) $agency->id,
                supportRequestId: (int) $ticket->id,
                oldValues: $oldValues,
                newValues: ['deleted_at' => null],
                description: 'Agency restored Support Request #' . $ticket->id,
            );
        } catch (\Throwable $e) {
            \Log::warning('Agency ticket restore audit log failed.', ['ticket_id' => $ticket->id, 'error' => $e->getMessage()]);
        }

        $this->broadcastTicketLifecycle($ticket, 'restored');

        return redirect()->route('agency-admin.tickets', ['user' => $userId, 'ticket' => $ticket->id])
            ->with('success', 'Ticket restored successfully.');
    }

    /** Permanently delete a ticket that is already in this agency's trash. */
    public function permanentlyDeleteTicket(int $ticketId, AuditLogService $auditLog)
    {
        abort(403, 'Only a Superadmin may permanently delete tickets.');
        $agency = $this->agency();
        $ticket = SupportRequest::onlyTrashed()
            ->where('agency_id', $agency->id)
            ->with(['responses.components'])
            ->findOrFail($ticketId);

        $ticketId = (int) $ticket->id;
        $userId = (int) $ticket->user_id;
        $oldValues = [
            'question' => $ticket->question,
            'status' => $ticket->status,
            'agency_id' => (int) $ticket->agency_id,
            'trash_reason' => $ticket->trash_reason,
            'created_at' => $ticket->created_at?->toDateTimeString(),
            'deleted_at' => $ticket->deleted_at?->toDateTimeString(),
        ];
        $privateFiles = $ticket->responses
            ->flatMap(fn ($response) => $response->components
                ->filter(fn ($component) => in_array($component->type, ['image', 'file'], true) && filled($component->content))
                ->pluck('content'))
            ->unique()->values()->all();
        $answerImage = $ticket->answer_image;

        try {
            DB::transaction(function () use ($ticket) {
                $ticket->responses->each(function ($response) {
                    $response->components()->delete();
                    $response->delete();
                });
                $ticket->forceDelete();
            });
        } catch (\Throwable $e) {
            \Log::error('Agency ticket permanent deletion failed.', ['ticket_id' => $ticketId, 'agency_id' => $agency->id, 'error' => $e->getMessage()]);
            return redirect()->route('agency-admin.tickets', ['user' => $userId])
                ->with('error', 'The ticket could not be permanently deleted. No data was removed.');
        }

        foreach ($privateFiles as $path) {
            try {
                if (Storage::disk('private')->exists($path)) {
                    Storage::disk('private')->delete($path);
                }
            } catch (\Throwable $e) {
                \Log::warning('Agency ticket attachment cleanup failed after permanent deletion.', ['ticket_id' => $ticketId, 'path' => $path, 'error' => $e->getMessage()]);
            }
        }
        if ($answerImage) {
            try {
                if (Storage::disk('public')->exists($answerImage)) {
                    Storage::disk('public')->delete($answerImage);
                }
            } catch (\Throwable $e) {
                \Log::warning('Agency legacy answer image cleanup failed after permanent deletion.', ['ticket_id' => $ticketId, 'path' => $answerImage, 'error' => $e->getMessage()]);
            }
        }

        try {
            $auditLog->record(
                action: 'agency_force_delete_support_request',
                page: 'agency_support_inbox',
                targetType: 'support_request',
                targetId: $ticketId,
                targetUserId: $userId,
                agencyId: (int) $agency->id,
                supportRequestId: null,
                oldValues: $oldValues,
                newValues: null,
                description: 'Agency permanently deleted Support Request #' . $ticketId,
            );
        } catch (\Throwable $e) {
            \Log::warning('Agency ticket permanent deletion audit log failed.', ['ticket_id' => $ticketId, 'error' => $e->getMessage()]);
        }

        try {
            broadcast(new SupportRequestUpdated($ticketId, 'force_deleted', null, $userId, (int) $agency->id));
        } catch (\Throwable $e) {
            \Log::warning('Agency ticket permanent deletion broadcast failed.', ['ticket_id' => $ticketId, 'error' => $e->getMessage()]);
        }

        return redirect()->route('agency-admin.tickets', ['user' => $userId])
            ->with('success', 'Ticket permanently deleted.');
    }

    private function broadcastTicketLifecycle(SupportRequest $ticket, string $action): void
    {
        try {
            broadcast(new SupportRequestUpdated(
                id: (int) $ticket->id,
                action: $action,
                userId: (int) $ticket->user_id,
            ));
        } catch (\Throwable $e) {
            \Log::warning('Agency ticket lifecycle broadcast failed.', ['ticket_id' => $ticket->id, 'action' => $action, 'error' => $e->getMessage()]);
        }
    }

    /** Create an official response only for a ticket assigned to this agency. */
    public function respondToTicket(Request $request, SupportRequestResponseService $responseService)
    {
        $agency = $this->agency();
        $validated = $request->validate([
            'request_id' => ['required', 'integer'],
            'components' => ['required', 'array', 'min:1', 'max:10'],
            'components.*.type' => ['required', 'in:text,image,file,link,qr_code'],
            'components.*.content' => ['nullable', 'string', 'max:5000'],
            'components.*.label' => ['nullable', 'string', 'max:255'],
            'components.*.file' => ['nullable', 'file', 'max:5120', 'mimes:jpg,jpeg,png,webp,pdf,doc,docx,xls,xlsx'],
        ]);

        $ticket = SupportRequest::query()->where('agency_id', $agency->id)
            ->whereNull('deleted_at')->findOrFail($validated['request_id']);
        abort_unless(!in_array($ticket->status, ['awaiting_confirmation', 'answered'], true), 409,
            'This ticket is awaiting the citizen’s confirmation or has already been resolved.');

        $components = [];
        foreach ($validated['components'] as $component) {
            $type = $component['type'];
            if ($type === 'text' && trim((string) ($component['content'] ?? '')) === '') {
                return response()->json(['message' => 'Text responses cannot be empty.'], 422);
            }
            if (in_array($type, ['link', 'qr_code'], true)) {
                $url = (string) ($component['content'] ?? '');
                if (!filter_var($url, FILTER_VALIDATE_URL) || !in_array(strtolower(parse_url($url, PHP_URL_SCHEME) ?? ''), ['http', 'https'], true)) {
                    return response()->json(['message' => 'Links and QR codes must use a valid HTTP or HTTPS URL.'], 422);
                }
            }
            if (in_array($type, ['image', 'file'], true) && empty($component['file'])) {
                return response()->json(['message' => ucfirst($type) . ' components require a file.'], 422);
            }
            $components[] = ['type' => $type, 'content' => $component['content'] ?? null,
                'label' => $component['label'] ?? null, 'file' => $component['file'] ?? null];
        }

        $response = $responseService->createAndForward($ticket, (int) auth()->id(), (int) $agency->id, $components);
        app(SupportRequestNotificationService::class)->responseCreated($ticket->fresh(), (int) $response->id, 'agency_admin');
        try {
            broadcast(new SupportRequestResponseCreated((int) $ticket->user_id, (int) $ticket->id, (int) $response->id, 'awaiting_confirmation'));
        } catch (\Throwable $e) {
            \Log::warning('Agency ticket response realtime broadcast failed.', ['ticket_id' => $ticket->id, 'error' => $e->getMessage()]);
        }

        // Notify every authorized browser viewing this agency's inbox. The
        // citizen-specific response event above is not a substitute for the
        // agency inbox event, which has its own private channel authorization.
        try {
            broadcast(new SupportRequestUpdated(
                id: (int) $ticket->id,
                action: 'response_created',
                responseId: (int) $response->id,
                userId: (int) $ticket->user_id,
            ));
        } catch (\Throwable $e) {
            \Log::warning('Agency ticket inbox realtime broadcast failed.', [
                'ticket_id' => $ticket->id,
                'error' => $e->getMessage(),
            ]);
        }

        return response()->json(['success' => true, 'message' => 'Official response sent to the citizen.', 'redirect' => route('agency-admin.tickets', ['ticket' => $ticket->id])]);
    }

    /** Securely stream a response attachment for a ticket owned by this agency. */
    public function responseAttachment(int $ticketId, int $responseId, int $componentId)
    {
        $agency = $this->agency();
        $component = \App\Models\SupportResponseComponent::query()
            ->where('id', $componentId)->where('support_request_response_id', $responseId)
            ->whereHas('response.supportRequest', function ($q) use ($ticketId, $agency) {
                $q->withTrashed()->where('id', $ticketId)->where('agency_id', $agency->id);
            })->firstOrFail();
        abort_unless(in_array($component->type, ['image', 'file'], true), 404);
        abort_unless($component->content && Storage::disk('private')->exists($component->content), 404);
        return Storage::disk('private')->response($component->content, basename($component->content), [
            'Content-Disposition' => 'inline; filename="' . addslashes(basename($component->content)) . '"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** Check only this agency's FAQs before preparing a ticket as a new FAQ. */
    public function similarFaqsForTicket(int $ticketId, FaqSimilarityService $similarityService)
    {
        $agency = $this->agency();
        $ticket = SupportRequest::query()
            ->where('agency_id', $agency->id)
            ->where('status', 'answered')
            ->findOrFail($ticketId);

        $matches = $similarityService->findSimilar($ticket->question, $agency->id, 5, true);

        return response()->json([
            'success' => true,
            'matches' => $matches,
        ]);
    }

    public function faqs(Request $request)
    {
        $agency = $this->agency();
        $query = Faq::query()
            ->with('agency')
            ->where('agency_id', $agency->id)
            ->withCount([
                'currentFeedback as feedback_likes_count' => fn ($q) => $q->where('rating', 'helpful'),
                'currentFeedback as feedback_dislikes_count' => fn ($q) => $q->where('rating', 'not_helpful'),
            ]);

        $search = trim((string) $request->query('search', ''));
        if ($search !== '') {
            $like = '%' . mb_strtolower($search, 'UTF-8') . '%';
            $query->where(function ($q) use ($like) {
                $q->whereRaw('LOWER(COALESCE(question, \'\')) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(COALESCE(answer, \'\')) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(COALESCE(keywords, \'\')) LIKE ?', [$like]);
            });
        }

        if ($request->filled('date')) {
            $request->validate(['date' => ['date_format:Y-m-d']]);
            $query->whereDate('updated_at', $request->query('date'));
        }

        if ($request->query('feedback') === 'needs_review') {
            $minimumRatings = (int) config('faq_feedback.minimum_ratings_for_review', 5);
            $needsReviewIds = \App\Models\FaqFeedback::query()
                ->select('faq_id')
                ->whereColumn('faq_version_id', 'faqs.current_version_id')
                ->whereNotNull('faq_id')
                ->groupBy('faq_id')
                ->havingRaw('COUNT(*) >= ?', [$minimumRatings])
                ->havingRaw("SUM(CASE WHEN rating = 'not_helpful' THEN 1 ELSE 0 END) > SUM(CASE WHEN rating = 'helpful' THEN 1 ELSE 0 END)");
            $query->whereIn('faqs.id', $needsReviewIds);
        }

        $sortDirection = $request->query('sort') === 'oldest' ? 'asc' : 'desc';
        $faqs = $query->orderBy('updated_at', $sortDirection)
            ->paginate(10)
            ->withQueryString();

        $agencies = collect([$agency]);
        $availableDates = Faq::query()
            ->where('agency_id', $agency->id)
            ->selectRaw('DATE(updated_at) as date')
            ->distinct()->orderByDesc('date')->limit(15)->pluck('date');
        $conversionSupport = null;
        if ($request->filled('convert_support')) {
            $supportId = (int) $request->query('convert_support');
            $responseId = (int) $request->query('response_id', 0);

            // Scope the source ticket to this authenticated agency before exposing conversion data.
            $sourceTicket = SupportRequest::query()
                ->where('agency_id', $agency->id)
                ->where('status', 'answered')
                ->findOrFail($supportId);

            if ($responseId > 0) {
                $sourceResponse = SupportRequestResponse::query()
                    ->where('support_request_id', $sourceTicket->id)
                    ->where('status', 'accepted')
                    ->findOrFail($responseId);
            } else {
                // Legacy tickets may have a saved answer but no response history.
                abort_unless(
                    $responseId === 0
                    && !$sourceTicket->responses()->exists()
                    && (filled($sourceTicket->answer) || filled($sourceTicket->answer_image)),
                    422,
                    'Select a completed official response before preparing this FAQ.'
                );
            }

            $conversionSupport = [
                'id' => $sourceTicket->id,
                'agency_id' => $agency->id,
                'response_id' => $responseId,
            ];
        }
        $status = 'active';
        $activeCount = Faq::query()->where('agency_id', $agency->id)->count();
        $trashedCount = 0;

        return view('agency-admin.faqs', compact(
            'agency', 'faqs', 'agencies', 'availableDates', 'conversionSupport',
            'status', 'activeCount', 'trashedCount'
        ));
    }

    /** Create a FAQ for this agency using the shared system-admin FAQ workflow. */
    public function storeFaq(Request $request, FaqController $faqController)
    {
        $agency = $this->agency();
        // Never trust agency_id supplied by the browser.
        $request->merge(['agency_id' => $agency->id]);

        return $faqController->store($request);
    }

    /** Update only a FAQ owned by this authenticated agency. */
    public function updateFaq(Request $request, int $faq, FaqController $faqController)
    {
        $agency = $this->agency();
        Faq::query()->where('agency_id', $agency->id)->findOrFail($faq);
        $request->merge(['agency_id' => $agency->id]);

        return $faqController->update($request, $faq);
    }

    /** Verify an agency admin's password before a FAQ lifecycle action. */
    public function verifyFaqLifecyclePassword(Request $request)
    {
        $this->agency();

        $validated = $request->validate([
            'password' => ['required', 'string', 'max:255'],
        ]);

        if (!Hash::check((string) $validated['password'], (string) $request->user()->password)) {
            return response()->json([
                'message' => 'The administrator password is incorrect.',
            ], 422);
        }

        return response()->json(['verified' => true]);
    }

    /** Soft-delete only a FAQ owned by this authenticated agency. */
    public function destroyFaq(Request $request, int $faq, FaqController $faqController)
    {
        $agency = $this->agency();
        Faq::query()->where('agency_id', $agency->id)->findOrFail($faq);

        return $faqController->destroy($request, $faq);
    }

    /** Feedback is visible only to the agency that owns the FAQ. */
    public function faqFeedback(Request $request, int $faq, FaqFeedbackController $feedbackController)
    {
        $agency = $this->agency();
        $record = Faq::query()->where('agency_id', $agency->id)->findOrFail($faq);

        return $feedbackController->forFaq($request, $record);
    }

    /** Serve private response attachments only for FAQs owned by this agency. */
    public function faqResponseAttachment(int $faqId, int $componentIndex, FaqController $faqController)
    {
        $agency = $this->agency();
        Faq::query()->where('agency_id', $agency->id)->findOrFail($faqId);

        return $faqController->responseAttachment($faqId, $componentIndex);
    }

    public function openAgencyNotification(Request $request, int $notificationId)
    {
        $notification = UserNotification::query()
            ->where('user_id', (int) $request->user()->id)
            ->whereIn('type', ['agency_profile_admin_intervention', 'faq_admin_intervention'])
            ->findOrFail($notificationId);

        $data = is_array($notification->data) ? $notification->data : [];
        abort_unless((int) ($data['agency_id'] ?? 0) === (int) $request->user()->agency_id, 404);

        if ($notification->read_at === null) {
            $notification->forceFill(['read_at' => now()])->save();
        }

        if ($notification->type === 'faq_admin_intervention') {
            return redirect()
                ->route('agency-admin.faqs')
                ->with('faq_intervention_notice', [
                    'title' => (string) $notification->title,
                    'message' => (string) $notification->message,
                    'reason' => (string) ($data['reason'] ?? ''),
                    'actor_name' => (string) ($data['actor_name'] ?? 'System Administrator'),
                    'operation' => (string) ($data['operation'] ?? ''),
                    'faq_id' => (int) ($data['faq_id'] ?? 0),
                    'faq_question' => (string) ($data['faq_question'] ?? ''),
                    'changed_fields' => array_values((array) ($data['changed_fields'] ?? [])),
                    'created_at' => $notification->created_at?->toIso8601String(),
                ]);
        }

        return redirect()
            ->route('agency-admin.agency')
            ->with('agency_intervention_notice', [
                'title' => (string) $notification->title,
                'message' => (string) $notification->message,
                'reason' => (string) ($data['reason'] ?? ''),
                'actor_name' => (string) ($data['actor_name'] ?? 'System Administrator'),
                'changed_fields' => array_values((array) ($data['changed_fields'] ?? [])),
                'old_values' => (array) ($data['old_values'] ?? []),
                'new_values' => (array) ($data['new_values'] ?? []),
                'created_at' => $notification->created_at?->toIso8601String(),
            ]);
    }

    public function agencyProfileRevision()
    {
        $agency = $this->agency();

        return response()->json([
            'agency_id' => (int) $agency->id,
            'profile_revision' => (int) $agency->profile_revision,
            'updated_at' => $agency->updated_at?->toIso8601String(),
        ])->header('Cache-Control', 'no-store, private');
    }

    public function editAgency()
    {
        $agency = $this->agency()->load(['type', 'category', 'contacts.contactType']);
        $types = AgencyType::query()->orderBy('name')->get();
        $categories = Category::query()->orderBy('category_name')->get();
        $contactTypes = ContactType::query()->where('is_active', true)->orderBy('sort_order')->get();
        $agencyImageUrl = $agency->agency_image
            ? (Storage::disk('agency_local')->exists($agency->agency_image)
                ? Storage::disk('agency_local')->url($agency->agency_image)
                : Storage::disk('public')->url($agency->agency_image))
            : '';

        // Prepare the JSON payload in PHP instead of embedding a nested array
        // and arrow function inside Blade's @json directive (which breaks
        // Blade's directive argument parser on this view).
        $agencyProfileData = [
            'id' => $agency->id,
            'profile_revision' => old('expected_profile_revision', $agency->profile_revision),
            'name' => old('agency_name', $agency->agency_name),
            'abbreviation' => old('agency_abbreviation', $agency->agency_abbreviation),
            'type_id' => old('agency_type_id', $agency->agency_type_id),
            'category_id' => old('category_id', $agency->category_id),
            'description' => old('agency_description', $agency->agency_description),
            'office_head_name' => old('office_head_name', $agency->office_head_name),
            'office_head_position' => old('office_head_position', $agency->office_head_position),
            'services_offered' => old('services_offered', $agency->services_offered),
            'location' => old('agency_location', $agency->agency_location),
            'office' => old('office_hours', $agency->office_hours),
            'lat' => old('lat', $agency->lat),
            'lng' => old('lng', $agency->lng),
            'image' => $agency->agency_image,
            'imageUrl' => $agencyImageUrl,
            'contacts' => old('contacts', $agency->contacts->map(function ($contact) {
                return [
                    'id' => $contact->id,
                    'contact_type_id' => $contact->contact_type_id,
                    'label' => $contact->label,
                    'value' => $contact->value,
                    'is_primary' => (bool) $contact->is_primary,
                    'sort_order' => $contact->sort_order,
                ];
            })->values()->all()),
        ];

        return view('agency-admin.agency', compact(
            'agency',
            'types',
            'categories',
            'contactTypes',
            'agencyImageUrl',
            'agencyProfileData'
        ));
    }

    public function updateAgency(Request $request, AuditLogService $auditLog)
    {
        $agency = $this->agency();

        $validated = $request->validate([
            'expected_profile_revision' => ['required', 'integer', 'min:1'],
            'agency_name' => ['required', 'string', 'max:255', Rule::unique('agencies', 'agency_name')->ignore($agency->id)],
            'agency_abbreviation' => ['required', 'string', 'max:255', Rule::unique('agencies', 'agency_abbreviation')->ignore($agency->id)],
            'agency_type_id' => ['required', 'integer', 'exists:agency_types,id'],
            'category_id' => ['required', 'integer', 'exists:categories,id'],
            'agency_description' => ['nullable', 'string', 'max:5000'],
            'agency_location' => ['required', 'string', 'max:255'],
            'services_offered' => ['nullable', 'string', 'max:5000'],
            'office_hours' => ['required', 'string', 'max:1000'],
            'office_head_name' => ['nullable', 'string', 'max:255'],
            'office_head_position' => ['nullable', 'string', 'max:255'],
            'lat' => ['nullable', 'numeric', 'between:-90,90'],
            'lng' => ['nullable', 'numeric', 'between:-180,180'],
            'agency_image' => ['nullable', 'image', 'mimes:jpeg,png,webp', 'max:5120'],
            'contacts' => ['required', 'array', 'min:2'],
            'contacts.*.contact_type_id' => ['required', 'integer', 'exists:contact_types,id'],
            'contacts.*.label' => ['nullable', 'string', 'max:255'],
            'contacts.*.value' => ['required', 'string', 'max:500'],
            'contacts.*.is_primary' => ['nullable', 'boolean'],
            'contacts.*.sort_order' => ['nullable', 'integer', 'min:0'],
        ]);

        $contactTypeIds = collect($validated['contacts'])->pluck('contact_type_id')->unique();
        $contactTypes = ContactType::query()->where('is_active', true)->whereIn('id', $contactTypeIds)->get()->keyBy('id');
        if ($contactTypes->count() !== $contactTypeIds->count()) {
            return back()->withErrors(['contacts' => 'One or more selected contact types are invalid or inactive.'])->withInput();
        }

        $hasHotline = false;
        $hasEmail = false;
        foreach ($validated['contacts'] as $index => $contact) {
            $type = $contactTypes[$contact['contact_type_id']];
            $slug = strtolower((string) $type->slug);
            if ($slug === 'email') {
                $request->validate(["contacts.$index.value" => ['required', 'email', 'max:500']]);
                $hasEmail = true;
            }
            if (in_array($slug, ['website', 'facebook'], true)) {
                $request->validate(["contacts.$index.value" => ['required', 'url', 'max:500']]);
            }
            if ($slug === 'hotline') {
                $hasHotline = true;
            }
        }
        /*
     * Enforce one primary contact per contact type on the server. The UI
     * also keeps this state synchronized, but requests must remain valid
     * even when submitted outside the browser interface.
     */
    $duplicatePrimaryContactType = collect($validated['contacts'])
        ->filter(fn ($contact) => !empty($contact['is_primary']))
        ->groupBy('contact_type_id')
        ->first(fn ($contacts) => $contacts->count() > 1);

    if ($duplicatePrimaryContactType) {
        return back()
            ->withErrors(['contacts' => 'Only one contact per contact type can be marked as primary.'])
            ->withInput();
    }

    if (!$hasHotline || !$hasEmail) {
            $missing = array_filter(['Hotline' => !$hasHotline, 'Email' => !$hasEmail], fn ($required) => $required);
            return back()->withErrors(['contacts' => 'The following contact information is required: ' . implode(' and ', array_keys($missing)) . '.'])->withInput();
        }

        $agencyFields = collect($validated)->except(['contacts', 'expected_profile_revision'])->toArray();
        $oldImage = $agency->agency_image;
        $newImage = null;
        if ($request->hasFile('agency_image')) {
            $newImage = $request->file('agency_image')->store('agencies', 'agency_local');
            $agencyFields['agency_image'] = $newImage;
        }

        $before = $agency->only(array_keys($agencyFields));
        $oldContacts = $agency->contacts()->with('contactType')->get()->map(fn ($contact) => [
            'type' => $contact->contactType?->name,
            'type_slug' => $contact->contactType?->slug,
            'label' => $contact->label,
            'value' => $contact->value,
            'is_primary' => (bool) $contact->is_primary,
            'sort_order' => (int) $contact->sort_order,
        ])->values()->all();
        $newContacts = collect($validated['contacts'])->map(function ($contact, $index) use ($contactTypes) {
            $type = $contactTypes[$contact['contact_type_id']];
            return [
                'type' => $type->name,
                'type_slug' => $type->slug,
                'label' => $contact['label'] ?? null,
                'value' => $contact['value'],
                'is_primary' => !empty($contact['is_primary']),
                'sort_order' => (int) ($contact['sort_order'] ?? $index),
            ];
        })->values()->all();

        try {
            DB::transaction(function () use ($agency, $agencyFields, $validated) {
                /*
                 * The agency admin can only save against the profile revision
                 * they loaded. A row lock makes this check atomic with writes.
                 */
                $lockedAgency = Agency::query()
                    ->whereKey($agency->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if ((int) $lockedAgency->profile_revision !== (int) $validated['expected_profile_revision']) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'agency_version' => 'This agency profile changed while you were editing it. Your changes were not saved. Reload the latest profile and try again.',
                    ]);
                }

                $lockedAgency->fill($agencyFields);
                $lockedAgency->profile_revision = ((int) $lockedAgency->profile_revision) + 1;
                $lockedAgency->save();

                $lockedAgency->contacts()->delete();
                foreach ($validated['contacts'] as $index => $contact) {
                    AgencyContact::query()->create([
                        'agency_id' => $lockedAgency->id,
                        'contact_type_id' => $contact['contact_type_id'],
                        'label' => $contact['label'] ?? null,
                        'value' => $contact['value'],
                        'is_primary' => !empty($contact['is_primary']),
                        'sort_order' => (int) ($contact['sort_order'] ?? $index),
                    ]);
                }
            });
        } catch (\Throwable $exception) {
            if ($newImage) {
                Storage::disk('agency_local')->delete($newImage);
            }
            throw $exception;
        }

        $agency->refresh();
        $after = $agency->only(array_keys($agencyFields));
        $changedOld = [];
        $changedNew = [];
        foreach ($before as $field => $oldValue) {
            if ((string) $oldValue !== (string) ($after[$field] ?? null)) {
                $changedOld[$field] = $oldValue;
                $changedNew[$field] = $after[$field] ?? null;
            }
        }
        $normalizeContacts = fn ($items) => collect($items)->sortBy(fn ($item) => implode('|', [
            $item['sort_order'] ?? 0, $item['type_slug'] ?? '', $item['label'] ?? '', $item['value'] ?? '', !empty($item['is_primary']) ? '1' : '0',
        ]))->values()->all();
        if ($normalizeContacts($oldContacts) !== $normalizeContacts($newContacts)) {
            $changedOld['contacts'] = $oldContacts;
            $changedNew['contacts'] = $newContacts;
        }

        if ($oldImage && $newImage && $oldImage !== $newImage) {
            if (Storage::disk('agency_local')->exists($oldImage)) {
                Storage::disk('agency_local')->delete($oldImage);
            } else {
                Storage::disk('public')->delete($oldImage);
            }
        }

        if ($changedOld) {
            $auditLog->record(
                action: 'update_agency_profile',
                page: 'agency_admin_profile',
                targetType: 'agency',
                targetId: (int) $agency->id,
                agencyId: (int) $agency->id,
                oldValues: $changedOld,
                newValues: $changedNew,
                description: 'Updated profile details for ' . $agency->agency_name,
            );

            try {
                broadcast(new AgencyCatalogUpdated(
                    agencyId: (int) $agency->id,
                    agencyName: (string) $agency->agency_name,
                    action: 'updated',
                ));
            } catch (\Throwable $exception) {
                Log::warning('Agency catalog realtime broadcast failed.', [
                    'agency_id' => (int) $agency->id,
                    'action' => 'updated',
                    'error' => $exception->getMessage(),
                ]);
            }
        }

        return redirect()->route('agency-admin.agency')->with('success', 'Agency profile updated successfully.');
    }

}
