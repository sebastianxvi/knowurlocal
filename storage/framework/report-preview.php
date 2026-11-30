<?php

require dirname(__DIR__, 2) . '/vendor/autoload.php';

$app = require dirname(__DIR__, 2) . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

function renderPreview(string $view, array $data, string $filename, string $footerLabel): void
{
    $pdf = Barryvdh\DomPDF\Facade\Pdf::loadView($view, $data)->setPaper('a4', 'portrait');
    $dompdf = $pdf->getDomPDF();
    $font = $dompdf->getFontMetrics()->getFont('DejaVu Sans', 'normal');
    $dompdf->render();
    $dompdf->getCanvas()->page_text(32, 815, 'KNOWURLOCAL | ' . $footerLabel, $font, 6.5, [0.48, 0.54, 0.63]);
    $dompdf->getCanvas()->page_text(500, 815, 'Page {PAGE_NUM} of {PAGE_COUNT}', $font, 6.5, [0.48, 0.54, 0.63]);
    $bytes = $pdf->output();
    file_put_contents(__DIR__ . '/report-preview-' . $filename . '.pdf', $bytes);
    echo $filename . ': ' . strlen($bytes) . " bytes\n";
}

$agency = (object) ['agency_name' => 'Sample Department of Public Service', 'agency_abbreviation' => 'SDPS'];
$topSupportAgencies = collect([
    (object) ['request_count' => 12, 'agency' => (object) ['agency_name' => 'Sample Department of Public Service']],
    (object) ['request_count' => 8, 'agency' => (object) ['agency_name' => 'Sample City Services Office']],
]);
$agencyComparison = collect([
    ['name' => 'Sample Department of Public Service', 'type' => 'National Government', 'evaluation_count' => 8, 'average_rating' => 3.8, 'response_rate' => 75],
    ['name' => 'Sample City Services Office', 'type' => 'Local Government', 'evaluation_count' => 16, 'average_rating' => 4.2, 'response_rate' => 88],
]);
$popularFaqs = collect([
    (object) ['usage_count' => 27, 'faq' => (object) ['question' => 'How do I request a service?', 'agency' => $agency]],
]);
$popularAgencies = collect([
    (object) ['interaction_count' => 32, 'agency' => $agency],
]);
$trend = [
    ['date' => '2026-11-24', 'label' => 'Nov 24', 'submitted' => 3, 'answered' => 2],
    ['date' => '2026-11-25', 'label' => 'Nov 25', 'submitted' => 4, 'answered' => 3],
    ['date' => '2026-11-26', 'label' => 'Nov 26', 'submitted' => 2, 'answered' => 1],
];

$system = [
    'periodLabel' => 'Last 30 days', 'trendSubmitted' => 9, 'trendAnswered' => 6,
    'firstResponseCoverage' => 67, 'firstResponseSampleSize' => 6, 'openInquiries' => 14,
    'totalInquiries' => 180, 'answeredInquiries' => 54, 'averageResponseTime' => '4 hr 30 min',
    'responseRate' => 30, 'seenAnswers' => 43, 'unseenAnswers' => 11,
    'pendingInquiries' => 6, 'awaitingConfirmation' => 4, 'needsFollowUp' => 4,
    'inquiryTrend' => $trend, 'topSupportAgencies' => $topSupportAgencies,
    'evaluationPeriodTotal' => 24, 'evaluationPeriodAverage' => 4.2,
    'evaluationPeriodResponseRate' => 83, 'evaluationPeriodResponded' => 20,
    'evaluationPeriodAwaitingResponse' => 4, 'evaluationRatingDistribution' => [1 => 1, 2 => 2, 3 => 4, 4 => 7, 5 => 10],
    'agencyComparison' => $agencyComparison, 'totalChatbotInteractions' => 720,
    'faqAnswerRate' => 76, 'faqAnswered' => 421, 'fallbackRate' => 14,
    'fallbackQuestions' => 79, 'clarificationQuestions' => 55,
    'semanticMatches' => 180, 'similarityMatches' => 142, 'ruleMatches' => 99,
    'popularFaqs' => $popularFaqs, 'popularAgencies' => $popularAgencies,
    'faqFeedbackNeedsReview' => 4, 'faqFeedbackHelpful' => 232,
    'faqFeedbackNotHelpful' => 38, 'faqFeedbackTotal' => 270,
    'completeAgencies' => 20, 'totalAgencies' => 24, 'completeFaqs' => 112,
    'totalFaqs' => 130, 'collaborationOpen' => 8, 'collaborationOverdue' => 2,
    'collaborationCompleted' => 14,
];
renderPreview('admin.reports.analytics', $system, 'system-analytics', 'Analytics report');

$agencyDashboard = [
    'reportTitle' => 'Agency Dashboard Summary', 'reportScope' => 'AGENCY OPERATIONS',
    'reportMeta' => 'SDPS | Generated November 30, 2026', 'reportFooterText' => 'Sample agency-scoped aggregates.',
    'agency' => $agency,
    'counts' => ['total' => 32, 'pending' => 6, 'follow_up' => 3, 'awaiting_confirmation' => 5, 'answered' => 18],
    'evaluationCounts' => ['total' => 24, 'average' => 4.2, 'unanswered' => 4],
    'firstResponseTime' => '4 hr 30 min', 'firstResponseSampleSize' => 25,
    'popularQuestions' => collect([
        ['question' => 'How can I request a copy of my certificate?', 'count' => 5, 'faq_match' => false],
        ['question' => 'What documents are needed for an application?', 'count' => 3, 'faq_match' => true],
    ]),
    'collaborationOpenCount' => 8, 'collaborationYourActionCount' => 3,
    'collaborationOverdueCount' => 1, 'collaborationTasks' => collect([]),
];
renderPreview('agency-admin.reports.dashboard', $agencyDashboard, 'agency-dashboard', 'Agency report');

$agencyAnalytics = [
    'reportTitle' => 'Agency Analytics Report', 'reportScope' => 'AGENCY OPERATIONS',
    'reportMeta' => 'SDPS | Period: Last 30 days | Generated November 30, 2026',
    'reportFooterText' => 'Sample agency-scoped aggregates.', 'agency' => $agency,
    'periodLabel' => 'Last 30 days', 'total' => 32,
    'statusCounts' => collect(['pending' => 6, 'needs_follow_up' => 3, 'awaiting_confirmation' => 5, 'answered' => 18]),
    'periodRequestCount' => 9, 'periodResolutionCount' => 6,
    'firstResponseCoverage' => 67, 'firstResponseSampleSize' => 6,
    'firstResponseTime' => '4 hr 30 min', 'reportTrend' => $trend,
    'evaluationPeriodTotal' => 8, 'evaluationPeriodAverage' => 4.3,
    'evaluationPeriodResponseRate' => 75, 'evaluationPeriodResponded' => 6,
    'evaluationPeriodAwaitingResponse' => 2,
    'evaluationRatingDistribution' => [1 => 0, 2 => 1, 3 => 1, 4 => 3, 5 => 3],
    'popularQuestions' => collect([
        ['question' => 'How can I request a copy of my certificate?', 'count' => 5],
        ['question' => 'What documents are needed for an application?', 'count' => 3],
    ]),
    'faqCount' => 12, 'openCount' => 9,
];
renderPreview('agency-admin.reports.analytics', $agencyAnalytics, 'agency-analytics', 'Agency report');
