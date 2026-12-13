<?php

use App\Http\Controllers\AdminInviteController;
use App\Http\Controllers\AdminManagementController;
use App\Http\Controllers\AgencyController;
use App\Http\Controllers\AgencyEvaluationController;
use App\Http\Controllers\AgencyEvaluationManagementController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\ChatbotController;
use App\Http\Controllers\ChatbotLogController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\CollaborationController;
use App\Http\Controllers\FaqController;
use App\Http\Controllers\FaqFeedbackController;
use App\Http\Controllers\PageController;
use App\Http\Controllers\PublicUserProfileController;
use App\Http\Controllers\SupportRequestController;
use App\Http\Controllers\UserActivityController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\UserNotificationController;
use App\Http\Controllers\UserLogController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| PUBLIC USER ROUTES (KNOWURLOCAL)
|--------------------------------------------------------------------------
*/

// Public PWA metadata fallback. Static public files are served directly when present;
// these routes also cover deployments where the document root is mapped differently.
Route::get('/manifest.webmanifest', function () {
    return response()->json([
        'id' => '/',
        'name' => 'KNOWURLOCAL',
        'short_name' => 'KNOWURLOCAL',
        'description' => 'Discover local agencies, services, office locations, and community information in San Jose, Occidental Mindoro.',
        'start_url' => '/',
        'scope' => '/',
        'display' => 'standalone',
        'orientation' => 'any',
        'background_color' => '#f6f7fa',
        'theme_color' => '#f8faf8',
        'icons' => [
            ['src' => '/images/pwa-icon-192.png', 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
            ['src' => '/images/pwa-icon-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
        ],
    ])->header('Content-Type', 'application/manifest+json');
})->name('pwa.manifest');

// Direct Android APK distribution is enabled only after a verified APK is deployed.
// Keep the release artifact at public/downloads/knowurlocal.apk.
Route::get('/app/android/download/status', function () {
    $apkPath = public_path('downloads/knowurlocal.apk');

    return response()->json([
        'available' => is_file($apkPath) && is_readable($apkPath),
    ])->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
})->name('android.app.download-status');

Route::match(['GET', 'HEAD'], '/app/android/download', function () {
    $apkPath = public_path('downloads/knowurlocal.apk');
    abort_unless(is_file($apkPath) && is_readable($apkPath), 404);

    return response()->download($apkPath, 'KNOWURLOCAL.apk', [
        'Content-Type' => 'application/vnd.android.package-archive',
        'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
        'X-Content-Type-Options' => 'nosniff',
    ]);
})->name('android.app.download');

// Public landing page
Route::view('/', 'public_user.landing')
    ->name('landing');

/*
|--------------------------------------------------------------------------
| AUTH (PUBLIC USERS)
|--------------------------------------------------------------------------
*/

Route::get('/login-page', function (Request $request) {
    // Keep an authenticated user from landing on a stale login screen through
    // browser/Android Back navigation. This does not invalidate their session.
    if (auth()->check()) {
        $user = auth()->user();

        if ($user->role === 'agency_admin') {
            return redirect()->route('agency-admin.dashboard');
        }

        if (in_array($user->role, ['admin', 'superadmin'], true)) {
            return redirect('/admin/dashboard');
        }

        return redirect()->route('map');
    }

    return response()
        ->view('public_user.login-page')
        ->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0')
        ->header('Pragma', 'no-cache');
})->name('public.login');

Route::post('/login', [AuthController::class, 'login'])
    ->middleware('throttle:login')
    ->name('login.submit');

Route::post('/logout', [AuthController::class, 'logout'])
    ->name('logout');

// Register (OTP-based)
Route::get('/register', function () {
    return view('public_user.login-page');
})->name('public.register');

Route::post('/register', [AuthController::class, 'register'])
    ->middleware('throttle:registration')
    ->name('public.register.submit');

    /*
|--------------------------------------------------------------------------
| PASSWORD RESET
|--------------------------------------------------------------------------
*/

Route::get('/forgot-password', [AuthController::class, 'showForgotPassword'])
    ->name('password.request');

Route::post('/forgot-password', [AuthController::class, 'sendPasswordResetOtp'])
    ->middleware('throttle:5,1')
    ->name('password.email');

    Route::get('/forgot-password/otp', [AuthController::class, 'showPasswordResetOtp'])
    ->name('password.otp');

Route::post('/forgot-password/otp', [AuthController::class, 'verifyPasswordResetOtp'])
    ->middleware('throttle:10,1')
    ->name('password.otp.verify');

Route::post('/forgot-password/resend', [AuthController::class, 'resendPasswordResetOtp'])
    ->middleware('throttle:3,1')
    ->name('password.otp.resend');


    /*
|--------------------------------------------------------------------------
| Password Reset — New Password
|--------------------------------------------------------------------------
*/

Route::get('/reset-password', [AuthController::class, 'showResetPassword'])
    ->name('password.reset');

Route::post('/reset-password', [AuthController::class, 'resetPassword'])
    ->name('password.update');

/*
|--------------------------------------------------------------------------
| OTP VERIFICATION
|--------------------------------------------------------------------------
*/

Route::get('/otp', function (Request $request) {
    $email = strtolower(trim((string) $request->query('email', '')));

    $availableAt = $request->session()->get('otp_resend_available_at');
    $resendRemaining = $availableAt
        ? max(0, $availableAt - now()->timestamp)
        : 0;

    // Keep the canonical email from the registration redirect available to
    // the OTP form. Do not infer the recipient from client-side state.
    return view('otp', compact('resendRemaining', 'email'));
})->name('otp.page');

// Keep the anonymous OTP session alive while the verification page is open.
// The OTP itself still expires independently in the EmailVerification record.
Route::get('/otp/session', function (Request $request) {
    return response()
        ->json([
            'csrf_token' => $request->session()->token(),
        ])
        ->header('Cache-Control', 'no-store, private');
})->middleware('throttle:60,1')->name('otp.session');

Route::post('/verify-otp', [AuthController::class, 'verifyOtp'])
    ->middleware('throttle:10,1')
    ->name('otp.verify');

Route::post('/resend-otp', [AuthController::class, 'resendOtp'])
    ->middleware('throttle:3,1')
    ->name('otp.resend');

/*
|--------------------------------------------------------------------------
| STATIC + PUBLIC PAGES
|--------------------------------------------------------------------------
*/
Route::view('/privacy', 'privacy');
Route::view('/terms', 'terms');

// Public, read-only destination page so shared agency navigation links work
// for recipients who are not signed in. Protected map/account actions remain
// inside the authenticated route group below.
Route::get('/navigate/{agency}', [AgencyController::class, 'navigate'])
    ->middleware('throttle:60,1')
    ->name('navigate');

Route::middleware(['auth', 'no.cache'])->group(function () {

    Route::get('/notifications', [UserNotificationController::class, 'index'])
        ->name('user.notifications.index');
    Route::get('/notifications/{notificationId}/open', [UserNotificationController::class, 'open'])
        ->whereNumber('notificationId')
        ->name('user.notifications.open');
    Route::post('/notifications/read-all', [UserNotificationController::class, 'markAllRead'])
        ->name('user.notifications.read-all');

    Route::get('/map', [PageController::class, 'map'])->name('map');
    Route::middleware('auth')->group(function () {
        Route::get('/profile', [PublicUserProfileController::class, 'index'])
            ->name('user.profile');
        Route::put('/profile/details', [PublicUserProfileController::class, 'updateDetails'])
            ->middleware('throttle:10,1')
            ->name('user.profile.details.update');
        Route::post('/profile/picture', [PublicUserProfileController::class, 'updatePhoto'])
            ->middleware('throttle:5,1')
            ->name('user.profile.picture.update');
        Route::post('/profile/password/otp', [PublicUserProfileController::class, 'requestPasswordOtp'])
            ->middleware('throttle:3,1')
            ->name('user.profile.password.otp');
        Route::post('/profile/password/otp/verify', [PublicUserProfileController::class, 'verifyPasswordOtp'])
            ->middleware('throttle:10,1')
            ->name('user.profile.password.otp.verify');
        Route::put('/profile/password', [PublicUserProfileController::class, 'changePasswordWithOtp'])
            ->middleware('throttle:5,1')
            ->name('user.profile.password.update');
    });


    Route::post(
        '/user/activity/agency',
        [UserActivityController::class, 'agencyAction']
    )->middleware('throttle:60,1');

    Route::post(
        '/user/activity/category',
        [UserActivityController::class, 'categoryAction']
    )->middleware('throttle:60,1');

    Route::middleware('auth')
    ->post(
        '/my-inquiries/{id}/seen',
        [SupportRequestController::class, 'markAnswerSeen']
    )
    ->middleware('throttle:60,1')
    ->name('user.inquiries.seen');

    Route::get(
        '/my-inquiries/{supportRequestId}/responses/{responseId}/components/{componentId}/attachment',
        [SupportRequestController::class, 'viewCitizenResponseAttachment']
    )
    ->middleware('throttle:60,1')
    ->name('user.inquiries.response-attachment');

    Route::post(
        '/my-inquiries/{id}/confirm',
        [SupportRequestController::class, 'confirmResponse']
    )
    ->middleware('throttle:30,1')
    ->name('user.inquiries.confirm');

    Route::post(
        '/my-inquiries/{id}/follow-up',
        [SupportRequestController::class, 'requestFollowUp']
    )
    ->middleware('throttle:30,1')
    ->name('user.inquiries.follow-up');

    Route::post(
        '/my-inquiries/{id}/reopen',
        [SupportRequestController::class, 'reopenSatisfiedTicket']
    )
    ->middleware('throttle:20,1')
    ->name('user.inquiries.reopen');

Route::delete(
        '/my-inquiries/{id}',
        [SupportRequestController::class, 'deleteOwnInquiry']
    )
    ->middleware('throttle:120,1')
    ->name('user.inquiries.delete');

    Route::get(
        '/my-inquiries/notification-count',
        [SupportRequestController::class, 'notificationCount']
    )
    ->middleware('throttle:120,1')
    ->name('user.inquiries.notification-count');

    Route::post(
        '/my-inquiries/{id}/trash-seen',
        [SupportRequestController::class, 'markTrashSeen']
    )
    ->middleware('throttle:60,1')
    ->name('user.inquiries.trash-seen');

    Route::get(
        '/my-inquiries/{id}',
        [SupportRequestController::class, 'userInquiry']
    )
    ->middleware('throttle:60,1')
    ->name('user.inquiries.show');

    Route::patch(
        '/my-inquiries/{id}/question',
        [SupportRequestController::class, 'updatePendingQuestion']
    )
    ->middleware('throttle:10,1')
    ->name('user.inquiries.question.update');



    Route::get('/chat', fn () => view('public_user.chatbot'))->name('chat');
    Route::get('/chat/suggestions', [ChatbotController::class, 'suggestions'])
        ->name('chatbot.suggestions');

    Route::get('/agencies', [PageController::class, 'agencies'])->name('agencies');
    Route::get('/about', fn() => view('public_user.about'))->name('about');

    Route::get('/agency/{id}', [AgencyController::class, 'show'])->name('agency.show');

    // API
    Route::get('/api/agencies', [AgencyController::class, 'getAll']);
    Route::get('/api/agencies/{agency}/evaluations', [AgencyEvaluationController::class, 'index'])
        ->whereNumber('agency')
        ->middleware('throttle:60,1')
        ->name('agency.evaluations.index');
    Route::post('/api/agencies/{agency}/evaluations', [AgencyEvaluationController::class, 'store'])
        ->whereNumber('agency')
        ->middleware('throttle:10,1')
        ->name('agency.evaluations.store');
    Route::delete('/api/agencies/{agency}/evaluations', [AgencyEvaluationController::class, 'destroy'])
        ->whereNumber('agency')
        ->middleware('throttle:10,1')
        ->name('agency.evaluations.destroy');
    Route::post('/api/agencies/{agency}/evaluations/{evaluation}/helpful', [AgencyEvaluationController::class, 'toggleHelpful'])
        ->whereNumber(['agency', 'evaluation'])
        ->middleware('throttle:30,1')
        ->name('agency.evaluations.helpful');
    Route::post('/api/agencies/{agency}/evaluations/{evaluation}/report', [AgencyEvaluationManagementController::class, 'publicReport'])
        ->whereNumber(['agency', 'evaluation'])
        ->middleware('throttle:5,1')
        ->name('agency.evaluations.report');

    // Chatbot
    Route::post('/chat', [ChatbotController::class, 'ask'])
        ->middleware('throttle:chatbot')
        ->name('chatbot.ask');

    Route::post('/chat/feedback', [FaqFeedbackController::class, 'store'])
        ->middleware('throttle:30,1')
        ->name('chatbot.feedback.store');

    Route::get('/chat/faqs/{faqId}/versions/{versionId}/attachments/{componentIndex}', [ChatbotController::class, 'faqVersionAttachment'])
        ->whereNumber(['faqId', 'versionId', 'componentIndex'])
        ->name('chatbot.faq-version-attachment');

    Route::get('/chat/faqs/{faqId}/attachments/{componentIndex}', [ChatbotController::class, 'faqAttachment'])
        ->whereNumber(['faqId', 'componentIndex'])
        ->name('chatbot.faq-attachment');
        
    Route::post(
        '/chat/support',
        [ChatbotController::class, 'submitSupportRequest']
    )
        ->middleware('throttle:support-request')
        ->name('chatbot.support');


    // 🔥 YOUR NEW FEATURE
    Route::get('/my-inquiries', [SupportRequestController::class, 'userIndex'])
        ->name('user.inquiries');

});
/*
|--------------------------------------------------------------------------
| ADMIN ROUTES (UNIFIED AUTH + INVITE SYSTEM)
|--------------------------------------------------------------------------
*/

// Shortcut
Route::redirect('/admin-login', '/login-page');

Route::prefix('admin')->group(function () {

    /*
    |--------------------------------------------------------------------------
    | PUBLIC ADMIN ACCESS
    |--------------------------------------------------------------------------
    */

    /*
    |--------------------------------------------------------------------------
    | ADMIN REGISTRATION (TOKEN-BASED)
    |--------------------------------------------------------------------------
    */

    // 🔐 MUST have token
    Route::get('/register', [AdminInviteController::class, 'validateInvite'])
        ->name('admin.register.page');

    // 🔐 Still uses AuthController but will validate token later
    Route::post('/register', [AuthController::class, 'register'])
        ->middleware('throttle:registration')
        ->name('admin.register');


    /*
|--------------------------------------------------------------------------
| PROTECTED ADMIN ROUTES (SECURED)
|--------------------------------------------------------------------------
*/

// ================= ADMIN + SUPERADMIN =================
Route::middleware(['auth', 'admin.only', 'no.cache'])->group(function () {

    // DASHBOARD
    Route::get('/dashboard', [DashboardController::class, 'index'])
        ->name('admin.dashboard');

    Route::get('/analytics', [DashboardController::class, 'analytics'])
        ->name('admin.analytics');

    Route::get('/analytics/data', [DashboardController::class, 'analyticsDataJson'])
        ->name('admin.analytics.data');

    Route::post('/dashboard/collaboration', [CollaborationController::class, 'store'])
        ->name('admin.dashboard.collaboration.store');

    Route::patch('/dashboard/collaboration/{task}/status', [CollaborationController::class, 'updateStatus'])
        ->name('admin.dashboard.collaboration.status');

    Route::get('/dashboard/collaboration/targets', [CollaborationController::class, 'targets'])
        ->name('admin.dashboard.collaboration.targets');

    Route::get(
        '/dashboard/export',
        [DashboardController::class, 'exportDashboardPdf']
    )->name('admin.dashboard.export');

    Route::get(
        '/analytics/export',
        [DashboardController::class, 'exportAnalyticsPdf']
    )->name('admin.analytics.export');

    Route::get(
        '/reports/full/export',
        [DashboardController::class, 'exportFullPdf']
    )->name('admin.report.full');

    // LOGS (we will restrict data later)
    Route::get('/logs', [UserLogController::class, 'index'])
        ->name('admin.logs');

    // NGA MANAGEMENT
    Route::get('/nga-management', [AgencyController::class, 'index'])
        ->name('admin.nga');

    Route::post('/agencies', [AgencyController::class, 'store'])
        ->name('agencies.store');

    Route::post('/agencies/verify-intervention-password', [AgencyController::class, 'verifyInterventionPassword'])
        ->middleware('throttle:8,1')
        ->name('admin.agencies.verify-intervention-password');

    Route::put('/agencies/{agency}', [AgencyController::class, 'update'])
        ->name('admin.agencies.update');

    Route::delete('/agencies/{agency}', [AgencyController::class, 'destroy'])
        ->name('admin.agencies.destroy');

    // Agency Admin onboarding is available to central System Admins and Superadmins.
    Route::get('/agency-admins', [AdminInviteController::class, 'agencyAdmins'])
        ->name('admin.agency-admins');
    Route::post('/agency-admins/invite', [AdminInviteController::class, 'sendAgencyInvite'])
        ->middleware('throttle:admin-invite')
        ->name('admin.agency-admins.invite');

    Route::post('/agency-admins/verify-lifecycle-password', [AdminInviteController::class, 'verifyAgencyAdminLifecyclePassword'])
        ->middleware('throttle:8,1')
        ->name('admin.agency-admins.verify-lifecycle-password');
    // Accept PATCH (canonical) and POST (browser form fallback) for lifecycle actions.
    // The client submits native forms after password verification; this also
    // prevents a method-override failure from blocking the protected action.
    Route::match(['patch', 'post'], '/agency-admins/{id}/deactivate', [AdminInviteController::class, 'deactivateAgencyAdmin'])
        ->whereNumber('id')->name('admin.agency-admins.deactivate');
    Route::match(['patch', 'post'], '/agency-admins/{id}/reactivate', [AdminInviteController::class, 'reactivateAgencyAdmin'])
        ->whereNumber('id')->name('admin.agency-admins.reactivate');
    Route::delete('/agency-admins/{id}/permanently-delete', [AdminInviteController::class, 'permanentlyDeleteAgencyAdmin'])
        ->whereNumber('id')->name('admin.agency-admins.permanently-delete');


    // ================= CATEGORY MANAGEMENT =================
    Route::get('/categories', [CategoryController::class, 'index'])
        ->name('admin.categories');

    Route::post('/categories/verify-lifecycle-password', [CategoryController::class, 'verifyLifecyclePassword'])
        ->middleware('throttle:8,1')
        ->name('admin.categories.verify-lifecycle-password');

    Route::post('/categories', [CategoryController::class, 'store'])
        ->name('admin.categories.store');

    Route::put('/categories/{category}', [CategoryController::class, 'update'])
        ->name('admin.categories.update');

    Route::delete('/categories/{category}', [CategoryController::class, 'destroy'])
        ->name('admin.categories.destroy');

    // ================= FAQ MANAGEMENT =================
    Route::get('/faqs/{faq}/feedback', [FaqFeedbackController::class, 'forFaq'])
        ->whereNumber('faq')
        ->name('admin.faqs.feedback');

    Route::post('/faqs/verify-intervention-password', [FaqController::class, 'verifyInterventionPassword'])
        ->middleware('throttle:8,1')
        ->name('faqs.verify-intervention-password');

    Route::resource('faqs', FaqController::class)
        ->only(['index', 'store', 'update', 'destroy']);

    Route::post('/faqs/translate', [FaqController::class, 'translate'])
        ->middleware('throttle:8,1')
        ->name('faqs.translate');

    Route::get(
        '/faqs/{faqId}/response-attachments/{componentIndex}',
        [FaqController::class, 'responseAttachment']
    )->name('admin.faqs.response-attachment');
    Route::get('/users', [UserController::class, 'index'])
        ->name('admin.users');

    // ================= SUPPORT REQUESTS =================

    Route::get('/support-requests', [SupportRequestController::class, 'index'])
        ->name('admin.support.requests');

    Route::get('/support-requests/{id}/conversation-sync', [SupportRequestController::class, 'conversationSync'])
        ->whereNumber('id')->middleware('throttle:120,1')->name('admin.support.conversation-sync');

    Route::post('/support-requests/reply', [SupportRequestController::class, 'reply'])
        ->name('admin.support.reply');

    Route::post('/support-requests/inbox-reply', [SupportRequestController::class, 'inboxReply'])
        ->middleware('throttle:30,1')->name('admin.support.inbox-reply');

    Route::post('/support-requests/verify-lifecycle-password', [SupportRequestController::class, 'verifyLifecyclePassword'])
        ->middleware('throttle:8,1')->name('admin.support.verify-lifecycle-password');

    Route::post(
        '/support-requests/forward-response',
        [SupportRequestController::class, 'forwardResponse']
    )->name('admin.support.forward-response');

    Route::get(
        '/support-requests/{id}/latest-response',
        [SupportRequestController::class, 'latestResponse']
    )->name('admin.support.latest-response');

    Route::get(
        '/support-requests/{id}/responses',
        [SupportRequestController::class, 'responseHistory']
    )->name('admin.support.responses');

    Route::put('/support-requests/{id}', [SupportRequestController::class, 'update'])
        ->name('admin.support.update');

    Route::get(
        '/support-requests/{supportRequestId}/responses/{responseId}/components/{componentId}/attachment',
        [SupportRequestController::class, 'viewResponseAttachment']
    )->name('admin.support.response-attachment');





    Route::get('/users/{id}/inquiries', [UserController::class, 'inquiries']);

    // CHATBOT LOGS
    Route::get('/chatbot-logs', [ChatbotLogController::class, 'index'])
        ->name('admin.chatbot.logs');



    // FAQ preparation from answered support tickets is available to both System Admins and Superadmins.
    Route::post(
        '/support-requests/{id}/similar-faqs',
        [SupportRequestController::class, 'findSimilarFaqs']
    )->name('admin.support.similarFaqs');

    Route::get(
        '/support-requests/{id}/to-faq',
        [SupportRequestController::class, 'toFaq']
    )->name('admin.support.toFaq');

    Route::post(
        '/faqs/prepare-from-support/{id}',
        [FaqController::class, 'prepareFromSupport']
    )->middleware('throttle:8,1')
      ->name('admin.faqs.prepareFromSupport');

    Route::get('/evaluations', [AgencyEvaluationManagementController::class, 'adminOverview'])
        ->name('admin.evaluations.overview');
    Route::get('/evaluations/{agency}', [AgencyEvaluationManagementController::class, 'adminAgency'])
        ->whereNumber('agency')->name('admin.evaluations.agency');
    Route::post('/evaluations/{agency}/{evaluation}/response', [AgencyEvaluationManagementController::class, 'respond'])
        ->whereNumber(['agency', 'evaluation'])->middleware('throttle:20,1')->name('admin.evaluations.respond');
    Route::delete('/evaluations/{agency}/responses/{response}', [AgencyEvaluationManagementController::class, 'deleteResponse'])
        ->whereNumber(['agency', 'response'])->middleware('throttle:20,1')->name('admin.evaluations.responses.delete');

    Route::get('/evaluation-moderation', [AgencyEvaluationManagementController::class, 'reports'])
        ->name('admin.evaluations.moderation');
    Route::get('/evaluation-moderation/evaluations/{evaluation}/reports', [AgencyEvaluationManagementController::class, 'reportsForEvaluation'])
        ->whereNumber('evaluation')->middleware('throttle:60,1')
        ->name('admin.evaluations.moderation.reports');
    Route::post('/evaluation-moderation/evaluations/{evaluation}', [AgencyEvaluationManagementController::class, 'moderate'])
        ->whereNumber('evaluation')->middleware('throttle:8,1')->name('admin.evaluations.moderate');

});


// ================= SUPERADMIN ONLY =================
Route::middleware(['auth', 'superadmin.only', 'no.cache'])->group(function () {

Route::patch(
    '/agencies/{id}/restore',
    [AgencyController::class, 'restore']
)->name('admin.agencies.restore');

Route::delete(
    '/agencies/{id}/force-delete',
    [AgencyController::class, 'forceDestroy']
)->name('admin.agencies.force-delete');


// ================= FAQ DATA RECOVERY =================

Route::patch(
    '/faqs/{id}/restore',
    [FaqController::class, 'restore']
)->name('admin.faqs.restore');

Route::delete(
    '/faqs/{id}/force-delete',
    [FaqController::class, 'forceDestroy']
)->name('admin.faqs.force-delete');


// ================= CATEGORY DATA RECOVERY =================

Route::patch(
    '/categories/{id}/restore',
    [CategoryController::class, 'restore']
)->name('admin.categories.restore');

Route::delete(
    '/categories/{id}/force-delete',
    [CategoryController::class, 'forceDestroy']
)->name('admin.categories.force-delete');


    // ADMIN MANAGEMENT PAGE
    Route::get('/admins', [AdminManagementController::class, 'admins'])
        ->name('admin.admins');

    // Verify the acting Superadmin before any Admin Management mutation.
    Route::post(
        '/admins/verify-lifecycle-password',
        [AdminManagementController::class, 'verifyLifecyclePassword']
    )->middleware('throttle:8,1')->name('admin.admins.verify-lifecycle-password');
    Route::patch('/admins/{id}/evaluation-moderation', [AdminManagementController::class, 'toggleEvaluationModeration'])
        ->whereNumber('id')->name('admin.admins.evaluation-moderation');

    // APPROVAL
    Route::post('/admins/approve/{id}', [AdminManagementController::class, 'approve'])
        ->name('admin.approve');

    // (future actions)
    Route::post('/admins/promote/{id}', [AdminManagementController::class, 'promote'])
        ->name('admin.promote');

    Route::post('/admins/demote/{id}', [AdminManagementController::class, 'demote'])
        ->name('admin.demote');

        // DEACTIVATE ADMIN

/*
 * Deactivate an administrator account without deleting it.
 *
 * This route is protected by the superadmin.only middleware
 * because changing another administrator's account access
 * is a privileged operation.
 */
Route::post(
    '/admins/deactivate/{id}',
    [AdminManagementController::class, 'deactivate']
)->name('admin.deactivate');


// REACTIVATE ADMIN

/*
 * Restore a previously deactivated administrator account.
 *
 * This is also Super Admin-only because it changes the
 * account's ability to access the administrative system.
 */
Route::post(
    '/admins/reactivate/{id}',
    [AdminManagementController::class, 'reactivate']
)->name('admin.reactivate');

    Route::delete('/admins/delete/{id}', [AdminManagementController::class, 'delete'])
        ->name('admin.delete');


        // ================= SUPERADMIN SUPPORT REQUESTS =================

    Route::delete('/support-requests/{id}', [SupportRequestController::class, 'destroy'])
        ->name('admin.support.delete');

    Route::patch(
        '/support-requests/{id}/restore',
        [SupportRequestController::class, 'restore']
    )->name('admin.support.restore');


    Route::delete(
        '/support-requests/{id}/force-delete',
        [SupportRequestController::class, 'forceDestroy']
    )->name('admin.support.forceDelete');


    // INVITE SYSTEM
    Route::post('/invite', [AdminInviteController::class, 'sendInvite'])
        ->middleware('throttle:admin-invite')
        ->name('admin.invite');

    /*
|--------------------------------------------------------------------------
| PUBLIC USER ACCOUNT MANAGEMENT
|--------------------------------------------------------------------------
*/

/*
 * Verify the acting administrator's password before continuing a user
 * lifecycle action. Rate-limited to mitigate password-guessing attempts.
 */
Route::post(
    '/admin/users/verify-lifecycle-password',
    [UserController::class, 'verifyLifecyclePassword']
)->middleware('throttle:8,1')->name('admin.users.verify-lifecycle-password');


/*
 * Deactivate a public-user account.
 *
 * This keeps the account in the database while preventing
 * it from remaining in the active-user list.
 */
Route::post(
    '/admin/users/{id}/deactivate',
    [UserController::class, 'deactivate']
)->name('admin.users.deactivate');


/*
 * Reactivate a previously deactivated public-user account.
 */
Route::post(
    '/admin/users/{id}/reactivate',
    [UserController::class, 'reactivate']
)->name('admin.users.reactivate');


/*
 * Permanently delete a public-user account.
 *
 * This remains DELETE because it is an irreversible
 * destructive operation.
 */
Route::delete(
    '/admin/users/{id}',
    [UserController::class, 'destroy']
)->name('admin.users.delete');

});
});

/*
|--------------------------------------------------------------------------
| AGENCY ADMIN WORKSPACE
|--------------------------------------------------------------------------
|
| Agency Admins have a separate route namespace and cannot enter the
| general administrator routes. Every page derives its agency from the
| authenticated account; no agency ID is accepted from the URL.
*/
Route::prefix('agency-admin')
    ->middleware(['auth', 'agency-admin.only', 'no.cache'])
    ->name('agency-admin.')
    ->group(function () {
        Route::get('/', [\App\Http\Controllers\AgencyAdminController::class, 'dashboard'])
            ->name('dashboard');
        Route::get('/dashboard/export', [\App\Http\Controllers\AgencyAdminController::class, 'exportDashboardPdf'])
            ->name('dashboard.export');
        Route::post('/collaboration', [CollaborationController::class, 'store'])
            ->middleware('throttle:30,1')->name('collaboration.store');
        Route::patch('/collaboration/{task}/status', [CollaborationController::class, 'updateStatus'])
            ->whereNumber('task')->middleware('throttle:30,1')->name('collaboration.status');
        Route::get('/collaboration/targets', [CollaborationController::class, 'targets'])
            ->name('collaboration.targets');
        Route::get('/analytics', [\App\Http\Controllers\AgencyAdminController::class, 'analytics'])
            ->name('analytics');
        Route::get('/analytics/export', [\App\Http\Controllers\AgencyAdminController::class, 'exportAnalyticsPdf'])
            ->name('analytics.export');
        Route::get('/analytics/data', [\App\Http\Controllers\AgencyAdminController::class, 'analytics'])
            ->name('analytics.data');
        Route::get('/evaluations', [AgencyEvaluationManagementController::class, 'agencyIndex'])
            ->name('evaluations');
        Route::post('/evaluations/{evaluation}/response', [AgencyEvaluationManagementController::class, 'agencyAdminRespond'])
            ->whereNumber('evaluation')->middleware('throttle:20,1')->name('evaluations.respond');
        Route::delete('/evaluations/responses/{response}', function (Request $request, \App\Models\AgencyEvaluationResponse $response) {
            $agency = $request->user()->agency;
            abort_unless($agency, 403);
            return app(AgencyEvaluationManagementController::class)->deleteResponse($request, $agency, $response);
        })->whereNumber('response')->name('evaluations.responses.delete');
        Route::get('/tickets', [\App\Http\Controllers\AgencyAdminController::class, 'tickets'])
            ->name('tickets');
        Route::get('/tickets/{ticketId}/conversation-sync', [SupportRequestController::class, 'conversationSync'])
            ->whereNumber('ticketId')->middleware('throttle:120,1')->name('tickets.conversation-sync');
        Route::post('/tickets/{ticketId}/trash', [\App\Http\Controllers\AgencyAdminController::class, 'trashTicket'])
            ->whereNumber('ticketId')->middleware('throttle:20,1')->name('tickets.trash');
        Route::post('/tickets/respond', [\App\Http\Controllers\AgencyAdminController::class, 'respondToTicket'])
            ->middleware('throttle:30,1')->name('tickets.respond');
        Route::get('/tickets/{ticketId}/similar-faqs', [\App\Http\Controllers\AgencyAdminController::class, 'similarFaqsForTicket'])
            ->whereNumber('ticketId')->middleware('throttle:20,1')->name('tickets.similar-faqs');
        Route::post('/faqs/prepare-from-support/{id}', [FaqController::class, 'prepareFromSupport'])
            ->whereNumber('id')->middleware('throttle:8,1')->name('faqs.prepareFromSupport');
        Route::get('/tickets/{ticketId}/responses/{responseId}/components/{componentId}/attachment', [\App\Http\Controllers\AgencyAdminController::class, 'responseAttachment'])
            ->whereNumber(['ticketId', 'responseId', 'componentId'])->name('tickets.response-attachment');
        // FAQ management mirrors the system-admin editor, but every operation
        // is scoped to the authenticated agency by AgencyAdminController.
        Route::get('/faqs', [\App\Http\Controllers\AgencyAdminController::class, 'faqs'])
            ->name('faqs');
        Route::post('/faqs/verify-lifecycle-password', [\App\Http\Controllers\AgencyAdminController::class, 'verifyFaqLifecyclePassword'])
            ->middleware('throttle:8,1')->name('faqs.verify-lifecycle-password');
        Route::post('/faqs', [\App\Http\Controllers\AgencyAdminController::class, 'storeFaq'])
            ->middleware('throttle:30,1')->name('faqs.store');
        Route::put('/faqs/{faq}', [\App\Http\Controllers\AgencyAdminController::class, 'updateFaq'])
            ->whereNumber('faq')->middleware('throttle:30,1')->name('faqs.update');
        Route::delete('/faqs/{faq}', [\App\Http\Controllers\AgencyAdminController::class, 'destroyFaq'])
            ->whereNumber('faq')->middleware('throttle:30,1')->name('faqs.destroy');
        Route::post('/faqs/translate', [FaqController::class, 'translate'])
            ->middleware('throttle:8,1')->name('faqs.translate');
        Route::get('/faqs/{faq}/feedback', [\App\Http\Controllers\AgencyAdminController::class, 'faqFeedback'])
            ->whereNumber('faq')->name('faqs.feedback');
        Route::get('/faqs/{faqId}/response-attachments/{componentIndex}', [\App\Http\Controllers\AgencyAdminController::class, 'faqResponseAttachment'])
            ->whereNumber(['faqId', 'componentIndex'])->name('faqs.response-attachment');
        Route::get('/notifications/{notificationId}/open', [\App\Http\Controllers\AgencyAdminController::class, 'openAgencyNotification'])
            ->whereNumber('notificationId')
            ->name('notifications.open');
        Route::get('/agency/revision', [\App\Http\Controllers\AgencyAdminController::class, 'agencyProfileRevision'])
            ->name('agency.revision');
        Route::get('/agency', [\App\Http\Controllers\AgencyAdminController::class, 'editAgency'])
            ->name('agency');
        Route::put('/agency', [\App\Http\Controllers\AgencyAdminController::class, 'updateAgency'])
            ->middleware('throttle:30,1')
            ->name('agency.update');
    });
