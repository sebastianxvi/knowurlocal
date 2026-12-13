<?php

namespace App\Http\Controllers;

use App\Models\Agency;
use App\Models\SupportRequest;
use App\Models\SupportRequestResponse;
use App\Models\UserNotification;
use App\Models\UserLog;
use App\Models\User;
use App\Services\FaqSimilarityService;
use App\Services\AuditLogService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Throwable;
use App\Services\SupportRequestResponseService;
use App\Services\SupportRequestNotificationService;
use App\Events\SupportRequestResponseCreated;
use App\Events\SupportRequestAnswerCreated;
use App\Events\SupportRequestUpdated;

class SupportRequestController extends Controller
{
    /**
     * =========================================================
     * 📋 DISPLAY SUPPORT REQUESTS
     * =========================================================
     *
     * Supports:
     *
     * - Active support requests
     * - Trashed support requests
     * - Status filtering
     * - Agency filtering
     * - Pagination
     *
     * Only Superadmins may access the recovery view.
     */
    /**
 * Return the current pending support-request count for the admin shell.
 *
 * The count is queried server-side so browser state can never grant
 * access or fabricate notification data.
 */
public function index(Request $request)
    {
        return $this->inbox($request);
    }

    /** Modern support inbox shared visually with the agency inbox, with an agency-selection stage. */
    private function inbox(Request $request)
    {
        $search = trim((string) $request->query('search', ''));
        $ticketsQuery = SupportRequest::withTrashed()->with(['user', 'agency', 'latestResponse.components', 'responses.admin', 'responses.components'])->orderByDesc('updated_at');
        if ($search !== '') {
            $searchTerm = mb_strtolower($search, 'UTF-8');
            $like = '%' . $searchTerm . '%';
            $ticketsQuery->where(function ($q) use ($searchTerm, $like) {
                $q->whereRaw('LOWER(COALESCE(question, \'\')) LIKE ?', [$like])
                    ->orWhere('id', ctype_digit($searchTerm) ? (int) $searchTerm : -1)
                    ->orWhereHas('user', function ($user) use ($like) {
                        $user->whereRaw('LOWER(COALESCE(first_name, \'\')) LIKE ?', [$like])
                            ->orWhereRaw('LOWER(COALESCE(last_name, \'\')) LIKE ?', [$like])
                            ->orWhereRaw('LOWER(COALESCE(email, \'\')) LIKE ?', [$like]);
                    })
                    ->orWhereHas('agency', function ($agency) use ($like) {
                        $agency->whereRaw('LOWER(COALESCE(agency_name, \'\')) LIKE ?', [$like])
                            ->orWhereRaw('LOWER(COALESCE(agency_abbreviation, \'\')) LIKE ?', [$like]);
                    });
            });
        }
        $tickets = $ticketsQuery->get();
        $conversations = $tickets->groupBy('user_id')->map(fn($items) => $items->sortByDesc('updated_at')->values())->sortByDesc(fn($items) => $items->first()?->updated_at)->values();
        $requestedTicketId = (int)$request->query('ticket', 0);
        $requestedUserId = (int)$request->query('user', 0);
        $ticketFromList = $requestedTicketId ? $tickets->firstWhere('id', $requestedTicketId) : null;
        $selectedUserId = $ticketFromList?->user_id ?? $requestedUserId;
        $selectedConversation = $selectedUserId ? $conversations->first(fn($items) => (int)$items->first()?->user_id === $selectedUserId) : null;
        $selectedUser = $selectedConversation?->first()?->user;
        $selectedAgencyId = (int)$request->query('agency', 0);
        if ($ticketFromList && $selectedUser && (int)$ticketFromList->user_id === (int)$selectedUser->id) $selectedAgencyId = (int)$ticketFromList->agency_id;
        $selectedAgencies = $selectedConversation ? $selectedConversation->filter(fn($t) => $t->agency)->groupBy('agency_id')->map(fn($items) => (object)['agency' => $items->first()->agency, 'tickets' => $items->sortByDesc('updated_at')->values()])->values() : collect();
        $selectedAgencyGroup = $selectedAgencies->first(fn($g) => (int)$g->agency->id === $selectedAgencyId);
        $selectedAgencyId = $selectedAgencyGroup ? (int)$selectedAgencyGroup->agency->id : 0;
        $selectedTickets = $selectedAgencyGroup?->tickets ?? collect();
        $selectedTicket = $ticketFromList && $selectedTickets->contains('id', $ticketFromList->id) ? $ticketFromList : null;
        $agency = $selectedAgencyGroup?->agency;
        $systemAdminReplyBlocked = $selectedTicket
            && in_array(auth()->user()?->role, ['admin', 'superadmin'], true)
            && $this->agencyHasActiveAdministrator((int) $selectedTicket->agency_id);

        // Resolve the selected agency's profile image using the same storage
        // precedence as the agency profile and public map: agency-local first,
        // then the public disk for legacy uploads.
        $agencyImageUrl = null;
        if ($agency?->agency_image) {
            $agencyImageUrl = Storage::disk('agency_local')->exists($agency->agency_image)
                ? Storage::disk('agency_local')->url($agency->agency_image)
                : Storage::disk('public')->url($agency->agency_image);
        }

        if ($selectedTicket && $agency && !$selectedTicket->trashed()) {
            // Viewing a specific ticket acknowledges the unread citizen activity
            // for that ticket only; other tickets/agencies remain unread.
            $viewedAt = now();
            DB::table('support_requests')
                ->where('id', $selectedTicket->id)
                ->where('user_id', $selectedUser->id)
                ->where('agency_id', $agency->id)
                ->whereNull('deleted_at')
                ->update(['agency_seen_at' => $viewedAt]);
            $selectedTicket->agency_seen_at = $viewedAt;
        }

        $selectedTicket?->load(['responses.admin','responses.components']);
        $agencies = Agency::orderBy('agency_name')->get();
        return view('admin.support-requests.inbox', compact('tickets','conversations','selectedUser','selectedUserId','selectedTickets','selectedTicket','selectedAgencies','selectedAgencyId','agency','agencyImageUrl','search','systemAdminReplyBlocked'));
    }

    /** Admin/superadmin official response using the same component-based response lifecycle as the agency inbox. */
    public function inboxReply(Request $request, SupportRequestResponseService $responseService)
    {
        $validated = $request->validate(['request_id'=>['required','integer'], 'components'=>['required','array','min:1','max:10'], 'components.*.type'=>['required','in:text,image,file,link,qr_code'], 'components.*.content'=>['nullable','string','max:5000'], 'components.*.label'=>['nullable','string','max:255'], 'components.*.file'=>['nullable','file','max:5120','mimes:jpg,jpeg,png,webp,pdf,doc,docx,xls,xlsx']]);
        $ticket = SupportRequest::query()->whereNull('deleted_at')->findOrFail($validated['request_id']);
        abort_unless(in_array(auth()->user()->role, ['admin','superadmin'], true), 403);
        $this->ensureSystemAdminMayRespond($ticket);
        abort_unless(!in_array($ticket->status, ['awaiting_confirmation','answered'], true), 409, 'This ticket is awaiting the citizen’s confirmation or has already been resolved.');
        $components=[]; foreach($validated['components'] as $c) { $type=$c['type']; if($type==='text' && trim((string)($c['content']??''))==='') return response()->json(['message'=>'Text responses cannot be empty.'],422); if(in_array($type,['link','qr_code'],true)) { $url=(string)($c['content']??''); if(!filter_var($url,FILTER_VALIDATE_URL)||!in_array(strtolower(parse_url($url,PHP_URL_SCHEME)??''),['http','https'],true)) return response()->json(['message'=>'Links and QR codes must use a valid HTTP or HTTPS URL.'],422); } if(in_array($type,['image','file'],true)&&empty($c['file'])) return response()->json(['message'=>ucfirst($type).' components require a file.'],422); $components[]=['type'=>$type,'content'=>$c['content']??null,'label'=>$c['label']??null,'file'=>$c['file']??null]; }
        $oldData = $this->buildAuditSnapshot($ticket);
        $response=$responseService->createAndForward($ticket,(int)auth()->id(),(int)$ticket->agency_id,$components);
        $this->logAction(
            'forward_support_response',
            (int) $ticket->id,
            (int) $ticket->agency_id,
            $oldData,
            $this->buildAuditSnapshot($ticket->fresh(), $response),
            'Forwarded official response for Support Request #' . $ticket->id
        );
        app(SupportRequestNotificationService::class)->responseCreated($ticket->fresh(), (int) $response->id, (string) (auth()->user()->role ?? 'admin'));
        try { broadcast(new SupportRequestResponseCreated((int)$ticket->user_id,(int)$ticket->id,(int)$response->id,'awaiting_confirmation')); broadcast(new SupportRequestUpdated(id:(int)$ticket->id,action:'response_created',responseId:(int)$response->id,userId:(int)$ticket->user_id)); } catch (\Throwable $e) { \Log::warning('Admin support inbox broadcast failed',['ticket_id'=>$ticket->id,'error'=>$e->getMessage()]); }
        return response()->json(['success'=>true,'message'=>'Official response sent to the citizen.','redirect'=>route('admin.support.requests',['user'=>$ticket->user_id,'agency'=>$ticket->agency_id,'ticket'=>$ticket->id])]);
    }

    public function reply(Request $request)
    {
        /*
         * Validate all browser-supplied values.
         */
        $validated = $request->validate([
    'request_id' =>
        'required|exists:support_requests,id',

    'agency_id' =>
        'required|exists:agencies,id',

    'reply' =>
        'required|string|max:1000',

    'answer_image' => [
        'nullable',
        'image',
        'mimes:jpg,jpeg,png,webp',
        'max:5120',
    ],
]);


        /*
         * Retrieve the authoritative record.
         *
         * Normal findOrFail() intentionally excludes trashed
         * requests because administrators should not reply to
         * requests currently in the recovery area.
         */
        $support =
            SupportRequest::findOrFail(
                $validated['request_id']
            );

        abort_unless(
            auth()->check() && in_array(auth()->user()->role, ['admin', 'superadmin'], true),
            403
        );
        $this->ensureSystemAdminMayRespond($support, (int) $validated['agency_id']);

            $imagePath = null;

if ($request->hasFile('answer_image')) {
    $imagePath = $request
        ->file('answer_image')
        ->store('support-answers', 'public');
}


        /*
         * Update the answer lifecycle.
         */
        $support->update([
    'answer' =>
        $validated['reply'],

    'agency_id' =>
        $validated['agency_id'],

    'answer_image' =>
        $imagePath,

    'status' =>
        'answered',

    'answered_at' =>
        now(),

    'answer_seen_at' =>
        null,
]);

        app(SupportRequestNotificationService::class)->responseCreated($support->fresh(), null, (string) (auth()->user()->role ?? 'admin'));

        $this->broadcastSupportRequestUpdated(
            $support->fresh(),
            'answer_updated'
        );

        try {
            broadcast(new SupportRequestAnswerCreated(
                userId: (int) $support->user_id,
                supportRequestId: (int) $support->id,
                status: 'answered',
            ));
        } catch (\Throwable $e) {
            \Log::warning('Citizen support answer realtime broadcast failed.', [
                'support_request_id' => $support->id,
                'error' => $e->getMessage(),
            ]);
        }

        $newData = $this->buildAuditSnapshot($support->fresh());

        $this->logAction(
            'answer_support_request',
            (int) $support->id,
            (int) $support->agency_id,
            null,
            $newData,
            'Answered Support Request #' . $support->id
        );


        return back()->with(
            'success',
            'Reply sent successfully.'
        );
    }


    /**
 * Create and forward an official response to a citizen.
 */
public function forwardResponse(
    Request $request,
    SupportRequestResponseService $responseService
) {
    $validated = $request->validate([
        'request_id' => [
            'required',
            'integer',
            'exists:support_requests,id',
        ],

        'agency_id' => [
            'required',
            'integer',
            'exists:agencies,id',
        ],

        'components' => [
            'required',
            'array',
            'min:1',
            'max:10',
        ],

        'components.*.type' => [
            'required',
            'string',
            'in:text,image,file,link,qr_code',
        ],

        'components.*.content' => [
            'nullable',
            'string',
            'max:5000',
        ],

        'components.*.label' => [
            'nullable',
            'string',
            'max:255',
        ],

        'components.*.file' => [
            'nullable',
            'file',
            'max:5120',
            'mimes:jpg,jpeg,png,webp,pdf,doc,docx,xls,xlsx',
        ],
    ]);

    /*
     * Retrieve the ticket without including soft-deleted
     * records. This prevents a deleted ticket from receiving
     * a new official response.
     */
    $supportRequest = SupportRequest::findOrFail(
        $validated['request_id']
    );

    $this->ensureSystemAdminMayRespond(
        $supportRequest,
        (int) $validated['agency_id']
    );

    /*
 * Prevent a new official response from being created while
 * the previous response is awaiting citizen confirmation
 * or has already been accepted.
 *
 * This is a server-side authorization/workflow check.
 * The frontend disabled button is not considered a security
 * boundary because browser controls can be modified.
 */
if (
    in_array(
        $supportRequest->status,
        [
            'awaiting_confirmation',
            'answered',
        ],
        true
    )
) {
    return response()->json([
        'success' => false,
        'message' =>
            'This ticket is not currently available for a new official response.',
    ], 409);
}

    /*
     * Build a clean component array for the service.
     *
     * We do not pass the entire Request object into the
     * service. This keeps the service independent from HTTP.
     */
    $components = [];

    foreach ($validated['components'] as $index => $component) {
        $type = $component['type'];

        /*
         * Text components require actual text.
         */
        if ($type === 'text') {
            if (
                !isset($component['content'])
                || trim($component['content']) === ''
            ) {
                return response()->json([
                    'success' => false,
                    'message' => 'Text responses cannot be empty.',
                ], 422);
            }
        }

        /*
         * Links and QR codes must contain valid HTTP/HTTPS URLs.
         */
        if (in_array($type, ['link', 'qr_code'], true)) {
            if (
                empty($component['content'])
                || !filter_var(
                    $component['content'],
                    FILTER_VALIDATE_URL
                )
                || !in_array(
                    strtolower(
                        parse_url(
                            $component['content'],
                            PHP_URL_SCHEME
                        ) ?? ''
                    ),
                    ['http', 'https'],
                    true
                )
            ) {
                return response()->json([
                    'success' => false,
                    'message' => 'Links and QR codes must use a valid HTTP or HTTPS URL.',
                ], 422);
            }
        }

        /*
         * Uploaded components must actually contain an upload.
         */
        if (in_array($type, ['image', 'file'], true)) {
            if (!isset($component['file'])) {
                return response()->json([
                    'success' => false,
                    'message' => ucfirst($type) . ' components require a file.',
                ], 422);
            }
        }

        $components[] = [
            'type' => $type,
            'content' => $component['content'] ?? null,
            'label' => $component['label'] ?? null,
            'file' => $component['file'] ?? null,
        ];
    }

    /*
     * Create the official response and move the ticket
     * into the citizen-confirmation stage.
     */
    /*
     * Capture the authoritative state BEFORE creating the new response.
     * This is important because the official answer now lives in
     * support_request_responses/support_response_components rather than
     * in SupportRequest.answer.
     */
    $oldData = $this->buildAuditSnapshot($supportRequest);

    $response = $responseService->createAndForward(
        $supportRequest,
        auth()->id(),
        $validated['agency_id'],
        $components
    );

    app(SupportRequestNotificationService::class)->responseCreated($supportRequest->fresh(), (int) $response->id, (string) (auth()->user()->role ?? 'admin'));

    /*
    * The response service has successfully completed its
    * database transaction at this point.
    *
    * The support request now has an official response
    * waiting for citizen confirmation.
    *
    * Only now do we notify the citizen through Reverb.
    */
    try {
        broadcast(new SupportRequestResponseCreated(
            userId: (int) $supportRequest->user_id,
            supportRequestId: (int) $supportRequest->id,
            responseId: (int) $response->id,
            status: 'awaiting_confirmation',
        ));
    } catch (\Throwable $e) {
        \Log::warning('Citizen support response realtime broadcast failed.', [
            'support_request_id' => $supportRequest->id,
            'response_id' => $response->id,
            'error' => $e->getMessage(),
        ]);
    }

    $this->broadcastSupportRequestUpdated(
        $supportRequest->fresh(),
        'response_created',
        (int) $response->id
    );

    $newData = $this->buildAuditSnapshot($supportRequest->fresh(), $response);

    $this->logAction(
        'forward_support_response',
        (int) $supportRequest->id,
        (int) $validated['agency_id'],
        $oldData,
        $newData,
        'Forwarded official response for Support Request #' . $supportRequest->id
    );

    return response()->json([
        'success' => true,
        'message' => 'Official response forwarded successfully.',
        'response_id' => $response->id,
    ]);
}

/**
 * Return paginated official response history for one support request.
 *
 * Historical responses are read-only records. They are never returned
 * as editable response-builder data.
 */
/**
 * Return an authoritative, role-scoped conversation snapshot for admin inboxes.
 * Broadcast payloads are invalidation signals; message data always comes from here.
 */
public function conversationSync(Request $request, int $id)
{
    $user = $request->user();
    abort_unless($user && in_array($user->role, ['admin', 'superadmin', 'agency_admin'], true), 403);

    $query = SupportRequest::query()->withTrashed()->whereKey($id);
    if ($user->role === 'agency_admin') {
        $agencyId = (int) ($user->agency_id ?? $user->agency?->id ?? 0);
        abort_unless($agencyId > 0, 403);
        $query->where('agency_id', $agencyId);
    }
    $ticket = $query->firstOrFail();

    $responses = $ticket->responses()
        ->where('status', '!=', 'draft')
        ->with(['admin:id,first_name,last_name', 'components' => fn ($q) => $q->orderBy('sort_order')])
        ->orderBy('id')->get();

    $agencyRoute = $user->role === 'agency_admin';
    $messages = $responses->map(function ($response) use ($ticket, $agencyRoute) {
        return [
            'id' => (int) $response->id,
            'status' => $response->status,
            'responded_at' => $response->responded_at?->toISOString(),
            'follow_up_reason' => $response->follow_up_reason,
            'admin' => $response->admin ? trim($response->admin->first_name . ' ' . $response->admin->last_name) : null,
            'components' => $response->components->map(function ($component) use ($ticket, $response, $agencyRoute) {
                $attachmentUrl = null;
                if (in_array($component->type, ['image', 'file'], true)) {
                    $attachmentUrl = $agencyRoute
                        ? route('agency-admin.tickets.response-attachment', ['ticketId' => $ticket->id, 'responseId' => $response->id, 'componentId' => $component->id])
                        : route('admin.support.response-attachment', ['supportRequestId' => $ticket->id, 'responseId' => $response->id, 'componentId' => $component->id]);
                }
                return ['id' => (int) $component->id, 'type' => $component->type, 'content' => $component->content, 'label' => $component->label, 'attachment_url' => $attachmentUrl];
            })->values(),
        ];
    })->values();

    return response()->json([
        'success' => true,
        'ticket_id' => (int) $ticket->id,
        'status' => $ticket->status,
        'is_trashed' => $ticket->trashed(),
        'can_respond' => !$ticket->trashed()
            && !in_array($ticket->status, ['awaiting_confirmation', 'answered'], true)
            && ($user->role === 'agency_admin' || !$this->agencyHasActiveAdministrator((int) $ticket->agency_id)),
        'updated_at' => $ticket->updated_at?->toISOString(),
        'messages' => $messages,
    ])->header('Cache-Control', 'no-store, private');
}

public function responseHistory(Request $request, int $id)
{
    $supportRequest = SupportRequest::query()
        ->findOrFail($id);

    $perPage = 5;

    $responses = $supportRequest->responses()
        ->where('status', '!=', 'draft')
        ->with([
            'admin:id,first_name,last_name',
            'components' => function ($query) {
                $query->orderBy('sort_order');
            },
        ])
        ->latest('id')
        ->paginate($perPage);

    $responses->getCollection()->transform(
        function ($response) use ($supportRequest) {

            $response->components->each(
                function ($component) use ($supportRequest, $response) {

                    if (
                        in_array(
                            $component->type,
                            ['image', 'file'],
                            true
                        )
                    ) {
                        $component->attachment_url = route(
                            'admin.support.response-attachment',
                            [
                                'supportRequestId' => $supportRequest->id,
                                'responseId' => $response->id,
                                'componentId' => $component->id,
                            ]
                        );
                    } else {
                        $component->attachment_url = null;
                    }
                }
            );

            return [
                'id' => $response->id,
                'status' => $response->status,
                'forwarded_at' => $response->forwarded_at,
                'responded_at' => $response->responded_at,
                'follow_up_reason' => $response->follow_up_reason,
                'admin' => $response->admin
                    ? [
                        'first_name' => $response->admin->first_name,
                        'last_name' => $response->admin->last_name,
                    ]
                    : null,
                'components' => $response->components,
            ];
        }
    );

    return response()->json([
        'success' => true,
        'responses' => $responses->items(),
        'pagination' => [
            'current_page' => $responses->currentPage(),
            'last_page' => $responses->lastPage(),
            'per_page' => $responses->perPage(),
            'total' => $responses->total(),
        ],
    ]);
}

/**
 * =========================================================
 * 📄 GET LATEST OFFICIAL RESPONSE
 * =========================================================
 *
 * Returns the latest response for a Support Request.
 *
 * This endpoint is read-only.
 * It does not modify the ticket or response.
 */
public function latestResponse($id)
{

abort_unless(
    auth()->check() &&
    in_array(
        auth()->user()->role,
        ['admin', 'superadmin'],
        true
    ),
    403
);
    /*
     * Retrieve only active Support Requests.
     *
     * Soft-deleted tickets must not be exposed through
     * the normal Manage modal.
     */
    $supportRequest = SupportRequest::findOrFail($id);

    /*
     * Load the latest official response together with
     * its ordered components.
     *
     * The relationship already defines the component
     * ordering through sort_order.
     */
    $response = $supportRequest
        ->latestResponse()
        ->with('components')
        ->first();

    /*
     * A pending ticket may legitimately have no response yet.
     *
     * Returning null instead of a 404 allows the frontend
     * to distinguish "no response yet" from "ticket missing".
     */
    return response()->json([
        'success' => true,

        'support_request_id' =>
            $supportRequest->id,

        'status' =>
            $supportRequest->status,

        'response' =>
            $response
                ? [
                    'id' => $response->id,

                    'status' =>
                        $response->status,

                    'forwarded_at' =>
                        $response->forwarded_at?->toISOString(),

                    'responded_at' =>
                        $response->responded_at?->toISOString(),

                    'follow_up_reason' =>
                        $response->follow_up_reason,

                     'components' =>
                        $response->components->map(
                            function ($component) use (
                                $supportRequest,
                                $response
                            ) {
                                return [
                                    'id' =>
                                        $component->id,

                                    'type' =>
                                        $component->type,

                                    'content' =>
                                        $component->content,

                                    'label' =>
                                        $component->label,

                                    'sort_order' =>
                                        $component->sort_order,

                                    /*
                                    * Never expose the private storage path.
                                    *
                                    * The frontend receives an authenticated Laravel
                                    * endpoint instead.
                                    */
                                    'attachment_url' =>
                                        in_array(
                                            $component->type,
                                            ['image', 'file'],
                                            true
                                        )
                                            ? route(
                                                'user.inquiries.response-attachment',
                                                [
                                                    'supportRequestId' =>
                                                        $supportRequest->id,

                                                    'responseId' =>
                                                        $response->id,

                                                    'componentId' =>
                                                        $component->id,
                                                ]
                                            )
                                            : null,
                                ];
                            }
                        )->values(),
                ]
                : null,
    ]);
}

/**
 * =========================================================
 * 🔐 VIEW SUPPORT RESPONSE ATTACHMENT
 * =========================================================
 *
 * Serves an image or document from the private disk.
 *
 * The file is never exposed through /storage.
 * Access is restricted to authenticated administrators.
 */
public function viewResponseAttachment(
    $supportRequestId,
    $responseId,
    $componentId
) {
    /*
     * Defense-in-depth authorization.
     *
     * Even if the route is already protected by admin middleware,
     * the controller independently verifies the user's role.
     */
    abort_unless(
        auth()->check() &&
        in_array(
            auth()->user()->role,
            ['admin', 'superadmin'],
            true
        ),
        403
    );

    /*
     * Locate the component while simultaneously verifying
     * the entire ownership chain:
     *
     * component
     *     ↓
     * response
     *     ↓
     * support request
     *
     * This prevents an administrator from changing IDs in the
     * URL to access an attachment belonging to another ticket.
     */
    $component = \App\Models\SupportResponseComponent::query()
        ->where('id', $componentId)
        ->where(
            'support_request_response_id',
            $responseId
        )
        ->whereHas(
            'response.supportRequest',
            function ($query) use ($supportRequestId) {
                $query->where(
                    'id',
                    $supportRequestId
                );
            }
        )
        ->firstOrFail();

    /*
     * Only image and file components are allowed to use
     * this endpoint.
     *
     * Text, links, and QR destination URLs must never be
     * interpreted as storage paths.
     */
    abort_unless(
        in_array(
            $component->type,
            ['image', 'file'],
            true
        ),
        404
    );

    /*
     * The database contains the private storage path.
     */
    $path = $component->content;

    /*
     * Confirm that a path exists and that the file actually
     * exists on the private filesystem.
     */
    abort_unless(
        $path &&
        Storage::disk('private')->exists($path),
        404
    );

    /*
     * Stream the private file through Laravel.
     *
     * The actual storage location remains hidden from the browser.
     */
    return Storage::disk('private')->response(
        $path,
        basename($path),
        [
            /*
             * "inline" allows browsers to display supported
             * content such as images directly.
             *
             * Unsupported documents may still be downloaded
             * by the browser.
             */
            'Content-Disposition' =>
                'inline; filename="' .
                addslashes(basename($path)) .
                '"',

            /*
             * Prevent MIME-sniffing.
             */
            'X-Content-Type-Options' =>
                'nosniff',
        ]
    );
}

/**
 * =========================================================
 * 👤 VIEW CITIZEN SUPPORT RESPONSE ATTACHMENT
 * =========================================================
 *
 * Serves an image or document belonging to the
 * authenticated citizen's own Support Request.
 *
 * Files remain on the private filesystem and are never
 * exposed through /storage.
 */
public function viewCitizenResponseAttachment(
    $supportRequestId,
    $responseId,
    $componentId
) {
    /*
     * The route is already protected by authentication,
     * but we still verify the authenticated user here.
     *
     * This is defense in depth.
     */
    abort_unless(
        auth()->check(),
        403
    );

    /*
     * Locate the component while verifying the complete
     * ownership chain:
     *
     * component
     *     ↓
     * response
     *     ↓
     * support request
     *     ↓
     * authenticated citizen
     *
     * This prevents a user from changing IDs in the URL
     * to access another citizen's attachment.
     */
    $component = \App\Models\SupportResponseComponent::query()
        ->where('id', $componentId)
        ->where(
            'support_request_response_id',
            $responseId
        )
        ->whereHas(
            'response.supportRequest',
            function ($query) use ($supportRequestId) {
                $query
                    ->where('id', $supportRequestId)
                    ->where(
                        'user_id',
                        auth()->id()
                    )
                    ->whereNull('user_deleted_at');
            }
        )
        ->firstOrFail();

    /*
     * Only image and file components are allowed through
     * this endpoint.
     *
     * Text, links, and QR destinations are not storage files.
     */
    abort_unless(
        in_array(
            $component->type,
            ['image', 'file'],
            true
        ),
        404
    );

    /*
     * The database contains the private storage path.
     */
    $path = $component->content;

    /*
     * Verify that a path exists and that the corresponding
     * private file actually exists.
     */
    abort_unless(
        $path &&
        Storage::disk('private')->exists($path),
        404
    );

    /*
     * Stream the private file through Laravel.
     *
     * The actual storage location is never exposed
     * to the browser.
     */
    return Storage::disk('private')->response(
        $path,
        basename($path),
        [
            /*
             * Allow supported files such as images to be
             * displayed directly in the browser.
             */
            'Content-Disposition' =>
                'inline; filename="' .
                addslashes(basename($path)) .
                '"',

            /*
             * Prevent browsers from MIME-sniffing the file.
             */
            'X-Content-Type-Options' =>
                'nosniff',
        ]
    );
}


/**
 * Return one authenticated citizen inquiry with its
 * latest official response.
 *
 * Realtime notifications use this endpoint to retrieve
 * authoritative database state after Reverb reports
 * that something changed.
 */
public function userInquiry(Request $request, $id)
{
    $realtime = $request->boolean('realtime');
    $responseRelations = [
        'agency',
        'latestResponse.components',
        'responses' => function ($query) use ($realtime) {
            $query->where('status', '!=', 'draft')->orderBy('id');

            if ($realtime) {
                // The live renderer only needs follow-up messages from the
                // history. Attachments and response text are already loaded
                // once through latestResponse.components.
                $query->select([
                    'id',
                    'support_request_id',
                    'status',
                    'responded_at',
                    'follow_up_reason',
                    'created_at',
                    'updated_at',
                ]);
            }
        },
    ];

    if (!$realtime) {
        $responseRelations[] = 'responses.components';
    }

    $supportRequest = SupportRequest::withTrashed()
        ->where('id', $id)
        ->where('user_id', auth()->id())
        ->whereNull('user_deleted_at')
        ->with($responseRelations)
        ->firstOrFail();

    /*
     * Build secure attachment URLs.
     *
     * Private storage paths are never returned directly
     * to the browser.
     */
    $attachCitizenUrls = function ($response) use ($supportRequest) {
        if (!$response) {
            return;
        }

        $response->components->each(function ($component) use ($supportRequest, $response) {
            $component->attachment_url = in_array($component->type, ['image', 'file'], true)
                ? route('user.inquiries.response-attachment', [
                    'supportRequestId' => $supportRequest->id,
                    'responseId' => $response->id,
                    'componentId' => $component->id,
                ], false)
                : null;
        });
    };

    $supportRequest->answer_image_url = $supportRequest->answer_image
        ? Storage::disk('public')->url($supportRequest->answer_image)
        : null;

    if (!$realtime) {
        $supportRequest->responses->each($attachCitizenUrls);
    }
    // The realtime renderer consumes latest_response directly, so it also
    // needs the same authorized attachment URLs as the history collection.
    $attachCitizenUrls($supportRequest->latestResponse);

    $payload = [
        'success' => true,
        'inquiry' => $supportRequest,
    ];

    if (!$realtime) {
        // Ticket creation and deep-link flows use the canonical Blade card.
        // Realtime refreshes update an existing card and need only the JSON.
        $payload['card_html'] = view('public_user.my-inquiries.components.inquiry-card', [
            'req' => $supportRequest,
        ])->render();
    }

    return response()->json($payload);
}

    /**
     * Allow a citizen to edit their original question only while the
     * ticket is pending and no official response has been recorded.
     */
    public function updatePendingQuestion(Request $request, $id)
    {
        $validated = $request->validate([
            'question' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        $supportRequestId = DB::transaction(function () use ($request, $id, $validated) {
            $supportRequest = SupportRequest::query()
                ->where('id', $id)
                ->where('user_id', $request->user()->id)
                ->lockForUpdate()
                ->firstOrFail();

            $hasResponse = $supportRequest->responses()->exists()
                || filled($supportRequest->answer)
                || !is_null($supportRequest->answered_at)
                || $supportRequest->status !== 'pending';

            if ($hasResponse) {
                return null;
            }

            $oldQuestion = (string) $supportRequest->question;
            $newQuestion = trim($validated['question']);
            $supportRequest->question = $newQuestion;
            $supportRequest->citizen_activity_at = now();
            $supportRequest->save();

            app(AuditLogService::class)->record(
                action: 'citizen_update_support_question',
                page: 'user_inquiries',
                targetType: 'support_request',
                targetId: (int) $supportRequest->id,
                supportRequestId: (int) $supportRequest->id,
                agencyId: $supportRequest->agency_id ? (int) $supportRequest->agency_id : null,
                oldValues: ['question' => $oldQuestion],
                newValues: ['question' => $newQuestion],
                description: 'Citizen updated Support Request #' . $supportRequest->id,
            );

            return (int) $supportRequest->id;
        });

        if ($supportRequestId === null) {
            return response()->json([
                'success' => false,
                'message' => 'This ticket can no longer be edited because the agency has responded or started processing it.',
            ], 409);
        }

        try {
            event(new SupportRequestUpdated($supportRequestId, 'question_updated', null, (int) $request->user()->id));
        } catch (Throwable $exception) {
            report($exception);
        }

        return response()->json([
            'success' => true,
            'message' => 'Your question was updated.',
            'support_request_id' => $supportRequestId,
        ]);
    }

    /**
     * =========================================================
     * 🔔 CITIZEN NOTIFICATION COUNT
     * =========================================================
     *
     * Returns the current authoritative count used by the
     * public navigation notification badge.
     */
    public function notificationCount()
    {
        // Only unread official responses contribute to the public notification
        // dot. Tickets moved to trash are still visible in the inquiry history,
        // but must not leave a persistent unread-response notification.
        $count = SupportRequest::where('user_id', auth()->id())
            ->whereNull('deleted_at')
            ->whereIn('status', ['awaiting_confirmation', 'answered'])
            ->whereNull('answer_seen_at')
            ->count();

        $trashedUnreadCount = SupportRequest::onlyTrashed()
            ->where('user_id', auth()->id())
            ->whereNull('trash_seen_at')
            ->count();

        $needsAttentionUnreadCount = SupportRequest::where('user_id', auth()->id())
            ->whereNull('deleted_at')
            ->where('status', 'awaiting_confirmation')
            ->whereNull('answer_seen_at')
            ->count();

        $notificationsCount = Schema::hasTable('user_notifications')
            ? UserNotification::query()
                ->where('user_id', auth()->id())
                ->whereNull('read_at')
                ->count()
            : 0;

        return response()->json([
            'success' => true,
            'count' => $count,
            'notifications_count' => $notificationsCount,
            'trashed_unread_count' => $trashedUnreadCount,
            'needs_attention_unread_count' => $needsAttentionUnreadCount,
        ]);
    }

    /**
     * =========================================================
     * 👤 USER VIEW
     * =========================================================
     *
     * Displays only the authenticated user's own inquiries.
     */
    public function userIndex()
    {
        /*
        * The user ID comes from the authenticated session,
        * never from browser input.
        */
        /*
         * A trashed inquiry remains visible to its owner so the citizen
         * can understand what happened and read the administration's reason.
         *
         * The trash tab is responsible for acknowledging new trashed records.
         * Do not clear that unread state merely because this page was opened;
         * otherwise the tab could never tell the user that something new was
         * waiting inside Trashed.
         */
        $unreadTrashCount = SupportRequest::onlyTrashed()
            ->where('user_id', auth()->id())
            ->whereNull('user_deleted_at')
            ->whereNull('trash_seen_at')
            ->count();

        $unreadNeedsAttentionCount = SupportRequest::where('user_id', auth()->id())
            ->whereNull('user_deleted_at')
            ->whereNull('deleted_at')
            ->where('status', 'awaiting_confirmation')
            ->whereNull('answer_seen_at')
            ->count();

        $requests = SupportRequest::withTrashed()
            ->where('user_id', auth()->id())
            ->whereNull('user_deleted_at')
            ->with([
                'agency',
                'latestResponse.components',
                'responses' => function ($query) {
                    $query->where('status', '!=', 'draft')->orderBy('id');
                },
                'responses.components',
            ])
            ->latest()
            ->get();

        /*
        * Build secure citizen-side attachment URLs.
        *
        * We never expose the private storage path itself.
        */
        $requests->each(function ($supportRequest) {
            // Legacy direct replies store their image on support_requests.answer_image.
            // Expose only the public-disk URL; never expose a filesystem path.
            $supportRequest->answer_image_url = $supportRequest->answer_image
                ? Storage::disk('public')->url($supportRequest->answer_image)
                : null;

            $supportRequest->responses->each(function ($response) use ($supportRequest) {
                $response->components->each(function ($component) use ($supportRequest, $response) {
                    $component->attachment_url = in_array($component->type, ['image', 'file'], true)
                        ? route('user.inquiries.response-attachment', [
                            'supportRequestId' => $supportRequest->id,
                            'responseId' => $response->id,
                            'componentId' => $component->id,
                        ], false)
                        : null;
                });
            });
        });

        $agencies = Agency::query()
            ->select('id', 'agency_name', 'agency_abbreviation')
            ->orderBy('agency_name')
            ->get();

        return view(
            'public_user.my-inquiries.index',
            compact('requests', 'unreadTrashCount', 'unreadNeedsAttentionCount', 'agencies')
        );
    }
    


    /**
     * Soft-delete a ticket at the citizen's request.
     * The record and audit history remain recoverable for administration,
     * but it is hidden from the citizen's own inquiry list.
     */
    public function deleteOwnInquiry($id)
    {
        $userId = (int) auth()->id();

        [$supportId, $agencyId] = DB::transaction(function () use ($id, $userId) {
            $supportRequest = SupportRequest::query()
                ->where('id', $id)
                ->where('user_id', $userId)
                ->whereNull('user_deleted_at')
                ->lockForUpdate()
                ->firstOrFail();

            $oldData = $this->buildAuditSnapshot($supportRequest);
            $supportId = (int) $supportRequest->id;
            $agencyId = $supportRequest->agency_id ? (int) $supportRequest->agency_id : null;
            $deletedAt = now();

            $supportRequest->user_deleted_at = $deletedAt;
            $supportRequest->save();
            $supportRequest->delete();

            app(AuditLogService::class)->record(
                action: 'citizen_delete_support_request',
                page: 'user_inquiries',
                targetType: 'support_request',
                targetId: $supportId,
                supportRequestId: $supportId,
                agencyId: $agencyId,
                oldValues: $oldData,
                newValues: ['deleted_by' => 'citizen', 'user_deleted_at' => $deletedAt->toISOString()],
                description: 'Citizen deleted Support Request #' . $supportId,
            );

            return [$supportId, $agencyId];
        });

        try {
            broadcast(new SupportRequestUpdated(
                id: $supportId,
                action: 'citizen_deleted',
                responseId: null,
                userId: $userId,
            ));
        } catch (Throwable $exception) {
            report($exception);
        }

        return response()->json([
            'success' => true,
            'message' => 'Your ticket has been deleted.',
            'support_request_id' => $supportId,
        ]);
    }

    /**
     * Reopen a citizen-confirmed ticket without erasing the accepted response.
     * The ticket returns to the agency follow-up queue; response history remains intact.
     */
    public function reopenSatisfiedTicket(Request $request, $id)
    {
        $validated = $request->validate([
            'message' => ['required', 'string', 'min:3', 'max:2000'],
        ]);
        $message = trim($validated['message']);
        abort_if(mb_strlen($message) < 3, 422, 'Please explain what you still need help with.');

        /*
         * Lock and validate the ticket inside the same transaction as the
         * status mutation. Previously the row lock was acquired before the
         * transaction began, so concurrent reopen requests were not actually
         * serialized by that lock.
         */
        [$fresh, $response] = DB::transaction(function () use ($id, $message) {
            $supportRequest = SupportRequest::query()
                ->where('id', $id)
                ->where('user_id', auth()->id())
                ->lockForUpdate()
                ->firstOrFail();

            abort_unless(
                $supportRequest->status === 'answered',
                409,
                'Only resolved tickets can be reopened.'
            );

            // Legacy resolved tickets may store their answer directly on the
            // request instead of a response row, so response history is optional.
            $response = $supportRequest->latestResponse()->first();
            $oldData = $this->buildAuditSnapshot($supportRequest, $response);

            $supportRequest->status = 'needs_follow_up';
            $supportRequest->answered_at = null;
            $supportRequest->answer_seen_at = now();
            $supportRequest->reopen_message = $message;
            $supportRequest->reopen_message_at = now();
            $supportRequest->citizen_activity_at = now();
            $supportRequest->save();

            $fresh = $supportRequest->fresh();
            $newData = $this->buildAuditSnapshot($fresh, $response?->fresh());

            // Keep the workflow mutation and its audit record atomic. A failed
            // audit insert must not leave a reopened ticket behind a 500 response.
            app(AuditLogService::class)->record(
                action: 'citizen_reopen_support_request',
                page: 'user_inquiries',
                targetType: 'support_request',
                targetId: (int) $fresh->id,
                supportRequestId: (int) $fresh->id,
                agencyId: $fresh->agency_id ? (int) $fresh->agency_id : null,
                oldValues: $oldData,
                newValues: $newData,
                description: 'Citizen reopened resolved Support Request #' . $fresh->id,
            );

            return [$fresh, $response];
        });

        $this->broadcastSupportRequestUpdated($fresh, 'reopened', $response ? (int) $response->id : null);

        return response()->json([
            'success' => true,
            'status' => 'needs_follow_up',
            'message' => 'Your ticket has been reopened. The agency can now follow up.',
        ]);
    }

    /**
     * =========================================================
     * 🗑️ MARK ONE TRASHED INQUIRY AS SEEN
     * =========================================================
     *
     * A trashed inquiry is acknowledged only when the citizen
     * actually expands that specific inquiry. Opening the Trashed
     * tab alone must not clear unseen indicators for records the
     * citizen has not viewed.
     */
    public function markTrashSeen($id)
    {
        $support = SupportRequest::onlyTrashed()
            ->where('id', $id)
            ->where('user_id', auth()->id())
            ->firstOrFail();

        if (is_null($support->trash_seen_at)) {
            $support->update([
                'trash_seen_at' => now(),
            ]);

            app(AuditLogService::class)->record(
                action: 'view_trashed_inquiry',
                page: 'user_inquiries',
                targetType: 'support_request',
                targetId: (int) $support->id,
                supportRequestId: (int) $support->id,
                agencyId: $support->agency_id ? (int) $support->agency_id : null,
                newValues: ['state' => 'trashed_inquiry_viewed'],
                description: 'Viewed trashed Support Request #' . $support->id,
            );
        }

        $remainingUnread = SupportRequest::onlyTrashed()
            ->where('user_id', auth()->id())
            ->whereNull('trash_seen_at')
            ->count();

        return response()->json([
            'success' => true,
            'trashed_unread_count' => $remainingUnread,
        ]);
    }


    /**
     * =========================================================
     * 👁️ MARK ANSWER AS SEEN
     * =========================================================
     */
    public function markAnswerSeen($id)
    {
        /*
         * Retrieve only a request with a response available to the
         * currently authenticated user.
         *
         * This prevents IDOR-style access where one user could
         * modify another user's inquiry.
         */
        $support =
            SupportRequest::where('id', $id)
            ->where(
                'user_id',
                auth()->id()
            )
            ->whereIn(
                'status',
                [
                    'awaiting_confirmation',
                    'answered',
                ]
            )
            ->firstOrFail();


        /*
         * Avoid unnecessary database writes if the answer
         * has already been seen.
         */
        if (
            is_null(
                $support->answer_seen_at
            )
        ) {

            $support->update([
                'answer_seen_at' =>
                    now(),
            ]);

            app(AuditLogService::class)->record(
                action: 'view_support_response',
                page: 'user_inquiries',
                targetType: 'support_request',
                targetId: (int) $support->id,
                supportRequestId: (int) $support->id,
                agencyId: $support->agency_id ? (int) $support->agency_id : null,
                newValues: ['state' => 'response_viewed'],
                description: 'Viewed response for Support Request #' . $support->id,
            );
        }


        return response()->json([
            'success' => true,
        ]);
    }


    /**
 * =========================================================
 * ✅ CONFIRM OFFICIAL RESPONSE
 * =========================================================
 *
 * Allows the authenticated citizen to confirm that the
 * latest official response resolved their concern.
 */
public function confirmResponse($id)
{
    $confirmation = DB::transaction(function () use ($id) {
        // Serialize concurrent clicks for this ticket. Without the row lock,
        // overlapping confirmations could update the response and ticket in
        // different orders and leave the two workflow records inconsistent.
        $supportRequest = SupportRequest::query()
            ->where('id', $id)
            ->where('user_id', auth()->id())
            ->lockForUpdate()
            ->firstOrFail();

        $response = SupportRequestResponse::query()
            ->where('support_request_id', $supportRequest->id)
            ->orderByDesc('id')
            ->lockForUpdate()
            ->first();

        // Repeated submissions after success remain idempotent.
        if ($supportRequest->status === 'answered' && $response?->status === 'accepted') {
            return [
                'already_confirmed' => true,
                'support_request' => $supportRequest,
                'response_id' => (int) $response->id,
            ];
        }

        abort_unless($supportRequest->status === 'awaiting_confirmation', 409);
        abort_if(!$response, 404);
        abort_unless($response->status === 'forwarded', 409);

        $oldData = $this->buildAuditSnapshot($supportRequest, $response);
        $respondedAt = now();

        $response->update([
            'status' => 'accepted',
            'responded_at' => $respondedAt,
        ]);

        $supportRequest->update([
            'status' => 'answered',
            'answered_at' => $respondedAt,
            'answer_seen_at' => $respondedAt,
            'citizen_activity_at' => $respondedAt,
        ]);

        $freshSupportRequest = $supportRequest->fresh();
        $freshResponse = $response->fresh();
        $newData = $this->buildAuditSnapshot($freshSupportRequest, $freshResponse);

        app(AuditLogService::class)->record(
            action: 'confirm_support_response',
            page: 'user_inquiries',
            targetType: 'support_request',
            targetId: (int) $supportRequest->id,
            supportRequestId: (int) $supportRequest->id,
            agencyId: $supportRequest->agency_id ? (int) $supportRequest->agency_id : null,
            oldValues: $oldData,
            newValues: $newData,
            description: 'Confirmed response for Support Request #' . $supportRequest->id,
        );

        return [
            'already_confirmed' => false,
            'support_request' => $freshSupportRequest,
            'response_id' => (int) $response->id,
        ];
    });

    $supportRequest = $confirmation['support_request'];

    if (!$confirmation['already_confirmed']) {
        $this->broadcastSupportRequestUpdated(
            $supportRequest,
            'confirmed',
            $confirmation['response_id']
        );
    }

    return response()->json([
        'success' => true,
        'status' => 'answered',
        'message' => $confirmation['already_confirmed']
            ? 'Your inquiry has already been marked as resolved.'
            : 'Your inquiry has been marked as resolved.',
        'updated_at' => $supportRequest->updated_at?->toISOString(),
    ]);
}

/**
 * =========================================================
 * 🔄 REQUEST FOLLOW-UP
 * =========================================================
 *
 * Allows the authenticated citizen to indicate that the
 * latest official response did not resolve their concern.
 */
public function requestFollowUp(Request $request, $id)
{
    /*
     * Validate the optional explanation.
     *
     * The explanation is useful to the administrator when
     * preparing the next official response.
     */
    $validated = $request->validate([
        'reason' => [
            'nullable',
            'string',
            'max:2000',
        ],
    ]);

    /*
     * Retrieve only a Support Request belonging to the
     * authenticated citizen.
     */
    $supportRequest = SupportRequest::query()
        ->where('id', $id)
        ->where('user_id', auth()->id())
        ->firstOrFail();

    /*
     * Follow-up is only valid while the ticket is waiting
     * for the citizen's confirmation.
     */
    abort_unless(
        $supportRequest->status === 'awaiting_confirmation',
        409
    );

    /*
     * Retrieve the latest official response.
     */
    $response = $supportRequest
        ->latestResponse()
        ->firstOrFail();

    /*
     * The response must still be awaiting the citizen's
     * decision.
     */
    abort_unless(
        $response->status === 'forwarded',
        409
    );

    /*
     * Record that the citizen did not accept this response.
     *
     * The reason is stored on the response attempt itself,
     * preserving the history of what happened.
     */
    $oldData = $this->buildAuditSnapshot($supportRequest->fresh(), $response);

    $response->update([
        'status' => 'needs_follow_up',
        'responded_at' => now(),
        'follow_up_reason' => $validated['reason'] ?? null,
    ]);

    /*
     * Move the ticket back into the administrator's
     * follow-up queue.
     */
    $supportRequest->update([
        'status' => 'needs_follow_up',
        'citizen_activity_at' => now(),
    ]);

    $newData = $this->buildAuditSnapshot($supportRequest->fresh(), $response->fresh());

    app(AuditLogService::class)->record(
        action: 'request_support_follow_up',
        page: 'user_inquiries',
        targetType: 'support_request',
        targetId: (int) $supportRequest->id,
        supportRequestId: (int) $supportRequest->id,
        agencyId: $supportRequest->agency_id ? (int) $supportRequest->agency_id : null,
        oldValues: $oldData,
        newValues: $newData,
        description: 'Requested follow-up for Support Request #' . $supportRequest->id,
    );

    $this->broadcastSupportRequestUpdated(
        $supportRequest->fresh(),
        'follow_up_requested',
        (int) $response->id
    );

    return response()->json([
        'success' => true,
        'status' => 'needs_follow_up',
        'message' => 'Your inquiry has been returned for follow-up.',
    ]);
}


    /**
 * =========================================================
 * 📝 UPDATE ANSWER
 * =========================================================
 */
public function update(
    Request $request,
    $id
) {
    /*
     * Validate all submitted values.
     */
    $validated = $request->validate([
        'reply' => [
            'required',
            'string',
            'max:1000',
        ],

        'answer_image' => [
            'nullable',
            'image',
            'mimes:jpg,jpeg,png,webp',
            'max:5120',
        ],

        /*
         * This field is sent as "1" when the administrator
         * clicks the X button.
         */
        'remove_answer_image' => [
            'nullable',
            'boolean',
        ],
    ]);

    /*
     * Retrieve only an active Support Request.
     */
    $support = SupportRequest::findOrFail($id);

    $this->ensureSystemAdminMayRespond($support);

    /*
     * Preserve the existing image path before changing
     * the Support Request.
     */
    $oldImagePath = $support->answer_image;

    /*
     * Start with the existing image.
     *
     * This means the old image is preserved unless the
     * administrator removes it or uploads a replacement.
     */
    $newImagePath = $oldImagePath;

    /*
     * =====================================================
     * REMOVE EXISTING IMAGE
     * =====================================================
     *
     * This runs when the hidden input contains "1".
     */
    if ($request->boolean('remove_answer_image')) {
        $newImagePath = null;
    }

    /*
     * =====================================================
     * UPLOAD NEW IMAGE
     * =====================================================
     *
     * A newly uploaded image takes priority over the
     * removal flag.
     */
    if ($request->hasFile('answer_image')) {
        $newImagePath = $request
            ->file('answer_image')
            ->store('support-answers', 'public');
    }

    /*
     * Preserve the complete previous answer state for the audit trail.
     */
    $oldData = $this->buildAuditSnapshot($support);

    /*
     * Update the Support Request record.
     */
    $support->update([
        'answer' => $validated['reply'],

        'answer_image' => $newImagePath,

        'status' => 'answered',

        /*
         * Preserve the original answer timestamp when possible.
         */
        'answered_at' => $support->answered_at ?? now(),

        /*
         * Notify the user that the answer was changed.
         */
        'answer_seen_at' => null,
    ]);

    app(SupportRequestNotificationService::class)->responseCreated($support->fresh(), null, (string) (auth()->user()->role ?? 'admin'));

    $this->broadcastSupportRequestUpdated(
        $support->fresh(),
        'answer_updated'
    );

    try {
        broadcast(new SupportRequestAnswerCreated(
            userId: (int) $support->user_id,
            supportRequestId: (int) $support->id,
            status: 'answered',
        ));
    } catch (\Throwable $e) {
        \Log::warning('Citizen support answer update realtime broadcast failed.', [
            'support_request_id' => $support->id,
            'error' => $e->getMessage(),
        ]);
    }

    /*
     * =====================================================
     * DELETE THE OLD IMAGE FILE
     * =====================================================
     *
     * Delete the old physical file only when:
     *
     * - An old image exists; and
     * - The image was removed or replaced.
     *
     * The old file is not deleted when the administrator
     * simply edits the answer text.
     */
    $imageWasRemoved =
        $request->boolean('remove_answer_image');

    $imageWasReplaced =
        $request->hasFile('answer_image');

    if (
        $oldImagePath &&
        ($imageWasRemoved || $imageWasReplaced) &&
        Storage::disk('public')->exists($oldImagePath)
    ) {
        Storage::disk('public')->delete($oldImagePath);
    }

    $this->logAction(
        'update_support_answer',
        (int) $support->id,
        $support->agency_id ? (int) $support->agency_id : null,
        $oldData,
        $this->buildAuditSnapshot($support->fresh()),
        'Updated answer for Support Request #' . $support->id
    );

    return back()->with(
        'success',
        'Answer updated successfully.'
    );
}


    /**
     * =========================================================
     * 🗑️ MOVE SUPPORT REQUEST TO TRASH
     * =========================================================
     *
     * This is a SOFT DELETE.
     *
     * System Admins and Superadmins may move active tickets to trash.
     * Only a Superadmin may restore or permanently delete a trashed ticket.
     */
    public function verifyLifecyclePassword(Request $request)
    {
        abort_unless(
            auth()->check()
                && in_array((string) $request->user()->role, ['admin', 'superadmin'], true),
            403
        );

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

    public function destroy(Request $request, $id)
    {
        /*
         * Defense-in-depth authorization.
         *
         * Even if the route is protected by middleware,
         * destructive operations should verify authorization
         * inside the controller as well.
         */
        abort_unless(
            auth()->check() &&
            in_array(auth()->user()->role, ['admin', 'superadmin'], true),
            403
        );

        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:3', 'max:1000'],
            'current_password' => ['required', 'string', 'max:255'],
        ]);
        $reason = trim($validated['reason']);

        if (!$this->lifecyclePasswordIsValid($request)) {
            return back()->with('error', 'Administrator password is incorrect. No changes were made.');
        }


        /*
         * Retrieve only an active Support Request.
         *
         * A request already in the trash cannot be "deleted"
         * again through this endpoint.
         */
        $support =
            SupportRequest::findOrFail($id);


        /*
         * Capture the historical state BEFORE deletion.
         */
        $oldData =
            $this->buildAuditSnapshot(
                $support
            );


        /*
         * Preserve the agency ID for the audit record.
         */
        $agencyId =
            $support->agency_id;


        /*
         * Preserve the Support Request ID.
         */
        $supportId =
            $support->id;


        /*
         * Preserve a short description for the audit log.
         */
        $description =
            'Moved Support Request #' .
            $supportId .
            ' to Trash';


        /*
         * Persist the reason on the support request before the soft delete.
         * The record remains recoverable and the citizen can still see the
         * reason even though normal admin queries exclude trashed rows.
         */
        $support->trash_reason = $reason;
        $support->trash_seen_at = null;
        $support->save();

        /*
         * Perform the soft delete.
         */
        $support->delete();

        app(SupportRequestNotificationService::class)->ticketTrashed(
            $support->fresh() ?? $support,
            (string) (auth()->user()->role ?? 'superadmin')
        );

        /*
         * Record the lifecycle event AFTER the database
         * operation succeeds.
         */
        $this->logAction(
            'delete_support_request',
            $supportId,
            $agencyId,
            $oldData,
            ['trash_reason' => $reason],
            $description . ' | Reason: ' . $reason
        );

        /*
         * Notify both administrator and citizen realtime listeners.
         * The helper catches broadcast failures so a realtime outage
         * can never turn a successful database mutation into a 500 error.
         */
        // Soft-deleted models are excluded from fresh(); pass the in-memory
        // record so the helper can safely broadcast its ID and user ownership.
        $this->broadcastSupportRequestUpdated(
            $support,
            'trashed'
        );

        return back()->with(
            'success',
            'Support Request moved to trash successfully.'
        );
    }


    /**
     * =========================================================
     * ♻️ RESTORE SUPPORT REQUEST
     * =========================================================
     *
     * Only Superadmins may restore a Support Request.
     */
    public function restore(Request $request, $id)
    {
        /*
         * Defense-in-depth authorization.
         */
        abort_unless(
            auth()->check() &&
            auth()->user()->role === 'superadmin',
            403
        );

        $request->validate([
            'current_password' => ['required', 'string', 'max:255'],
        ]);
        if (!$this->lifecyclePasswordIsValid($request)) {
            return back()->with('error', 'Administrator password is incorrect. No changes were made.');
        }


        /*
         * onlyTrashed() guarantees that we are restoring
         * an actually deleted record.
         */
        $support =
            SupportRequest::onlyTrashed()
            ->findOrFail($id);


        /*
         * Capture the state while the record is still in trash.
         */
        $oldData =
            $this->buildAuditSnapshot(
                $support
            );


        /*
         * Preserve important identifiers.
         */
        $supportId =
            $support->id;

        $agencyId =
            $support->agency_id;

        $trashedAt = $support->deleted_at?->toDateTimeString();

        /*
         * Restore the Support Request.
         */
        $support->restore();

        app(SupportRequestNotificationService::class)->ticketRestored(
            $support,
            (string) (auth()->user()->role ?? 'superadmin'),
            $trashedAt
        );


        /*
         * The restored state is represented by the same
         * database information, but the deletion timestamp
         * has been removed.
         */
        $newData =
            $this->buildAuditSnapshot(
                $support->fresh()
            );


        /*
         * Record the restoration.
         */
        $this->logAction(
            'restore_support_request',
            $supportId,
            $agencyId,
            $oldData,
            $newData,
            'Restored Support Request #' .
                $supportId
        );


        return back()->with(
            'success',
            'Support Request restored successfully.'
        );
    }


    /**
     * =========================================================
     * 🔥 PERMANENTLY DELETE SUPPORT REQUEST
     * =========================================================
     *
     * This is irreversible.
     *
     * Only Superadmins may perform this operation.
     */
    public function forceDestroy(Request $request, $id)
    {
        /*
         * Defense-in-depth authorization.
         */
        abort_unless(
            auth()->check() &&
            auth()->user()->role === 'superadmin',
            403
        );

        $request->validate([
            'current_password' => ['required', 'string', 'max:255'],
        ]);
        if (!$this->lifecyclePasswordIsValid($request)) {
            return back()->with('error', 'Administrator password is incorrect. No changes were made.');
        }


        /*
         * Only records already in the trash may be permanently
         * deleted.
         */
        $support =
            SupportRequest::onlyTrashed()
            ->findOrFail($id);


        /*
         * Capture ALL important information BEFORE the
         * database row disappears.
         */
        $oldData =
            $this->buildAuditSnapshot(
                $support
            );


        /*
         * Preserve identifiers independently because the model
         * will no longer exist after forceDelete().
         */
        $supportId =
            $support->id;

        $agencyId =
            $support->agency_id;

            $imagePath =
    $support->answer_image;


        /*
         * Permanently remove the record.
         *
         * A Support Request can have structured response records
         * attached to it. Although the normal schema uses cascading
         * foreign keys, explicitly removing those children here makes
         * the destructive operation reliable against an existing
         * Supabase/PostgreSQL schema that may have been migrated from
         * an earlier constraint definition.
         */
        try {
            DB::transaction(function () use ($support) {
                $support->responses()
                    ->with('components')
                    ->get()
                    ->each(function ($response) {
                        $response->components()->delete();
                    });

                $support->responses()->delete();

                $support->forceDelete();
            });
        } catch (Throwable $e) {
            \Log::error(
                'Support Request permanent deletion failed.',
                [
                    'support_request_id' => $supportId,
                    'error' => $e->getMessage(),
                ]
            );

            return back()->with(
                'error',
                'The support request could not be permanently deleted. No data was removed.'
            );
        }

        /*
         * The ticket is now permanently gone. Keep its notification
         * history independent of the ticket row so the citizen can still
         * learn what happened from their Notifications page.
         */
        app(SupportRequestNotificationService::class)->ticketPermanentlyDeleted(
            $support,
            (string) (auth()->user()->role ?? 'superadmin')
        );

        /*
         * Database deletion succeeded. Remove the optional answer
         * attachment separately; a storage failure must not roll back
         * an already-completed database deletion.
         */
        if (
            $imagePath &&
            Storage::disk('public')->exists($imagePath)
        ) {
            try {
                Storage::disk('public')->delete($imagePath);
            } catch (Throwable $e) {
                \Log::warning(
                    'Support Request answer image could not be removed after permanent deletion.',
                    [
                        'support_request_id' => $supportId,
                        'path' => $imagePath,
                        'error' => $e->getMessage(),
                    ]
                );
            }
        }

        /*
         * The audit record is created AFTER successful
         * permanent deletion.
         *
         * old_values therefore becomes the historical source
         * of truth.
         */
        $this->logAction(
            'force_delete_support_request',
            $supportId,
            $agencyId,
            $oldData,
            null,
            'Permanently Deleted Support Request #' .
                $supportId
        );


        return back()->with(
            'success',
            'Support Request permanently deleted.'
        );
    }


    /**
     * =========================================================
     * 🔎 FIND SIMILAR FAQs
     * =========================================================
     *
     * Read-only similarity checking.
     */
    public function findSimilarFaqs(
        Request $request,
        $id,
        FaqSimilarityService $similarityService
    ) {
        /*
         * Only Superadmins may use this administrative
         * operation.
         */
        abort_unless(
            auth()->check() &&
            in_array(auth()->user()->role, ['admin', 'superadmin'], true),
            403
        );


        /*
         * Retrieve an active Support Request.
         */
        $support =
            SupportRequest::findOrFail($id);


        /*
         * Similarity checking requires an answer.
         */
        if ($support->status !== 'answered') {

            return response()->json([
                'success' => false,

                'message' =>
                    'Only completed/answered support requests can be used for FAQ conversion.',
            ], 422);
        }


        /*
         * Similarity checking requires an agency.
         */
        if (!$support->agency_id) {

            return response()->json([
                'success' => false,

                'message' =>
                    'This support request does not have an agency assigned.',
            ], 422);
        }


        /*
         * Ask the dedicated similarity service to locate
         * potentially related FAQs.
         */
        $matches =
            $similarityService->findSimilar(
                $support->question,
                $support->agency_id,
                5
            );


        return response()->json([
            'success' => true,

            'support_request_id' =>
                $support->id,

            'matches' =>
                $matches,
        ]);
    }


    /**
     * =========================================================
     * 📝 PREPARE SUPPORT REQUEST FOR FAQ CONVERSION
     * =========================================================
     *
     * This does NOT create the FAQ.
     *
     * It simply prepares the FAQ management page.
     */
    public function toFaq($id)
    {
        /*
         * Only Superadmins may convert Support Requests into FAQs.
         */
        abort_unless(
            auth()->check() &&
            in_array(auth()->user()->role, ['admin', 'superadmin'], true),
            403
        );


        /*
         * Only active Support Requests may be converted.
         */
        $support =
            SupportRequest::findOrFail($id);


        /*
         * An unanswered request cannot become an FAQ.
         */
        if ($support->status !== 'answered') {

            return back()->with(
                'error',
                'Only completed/answered support requests can be added to FAQs.'
            );
        }


        /*
         * An FAQ must have an agency association.
         */
        if (!$support->agency_id) {

            return back()->with(
                'error',
                'Cannot create an FAQ without an agency.'
            );
        }

        app(AuditLogService::class)->record(
            action: 'convert_support_to_faq',
            page: 'admin_support_requests',
            targetType: 'support_request',
            targetId: (int) $support->id,
            supportRequestId: (int) $support->id,
            agencyId: (int) $support->agency_id,
            newValues: ['conversion_started' => true],
            description: 'Prepared Support Request #' . $support->id . ' for FAQ conversion',
        );


        /*
         * Pass only the Support Request ID and agency ID.
         *
         * The FAQ page can retrieve authoritative information
         * directly from the database.
         */
        return redirect()
            ->route('faqs.index')
            ->with(
                'conversionSupport',
                [
                    'id' =>
                        $support->id,

                    'agency_id' =>
                        $support->agency_id,
                ]
            );
    }


    /**
     * =========================================================
     * 🧾 BUILD AUDIT SNAPSHOT
     * =========================================================
     *
     * Creates a complete historical representation of a
     * Support Request.
     *
     * This is particularly important because a Support Request
     * can later be permanently deleted.
     */
    /**
     * Broadcast an authoritative Support Request update to administrator
     * browsers after the database mutation has succeeded.
     */
    private function broadcastSupportRequestUpdated(
        SupportRequest $supportRequest,
        string $action = 'updated',
        ?int $responseId = null
    ): void {
        try {
            broadcast(new SupportRequestUpdated(
                id: (int) $supportRequest->id,
                action: $action,
                responseId: $responseId,
                userId: (int) $supportRequest->user_id,
            ));
        } catch (\Throwable $e) {
            // Realtime delivery must never roll back a successful database operation.
            \Log::warning('Support Request realtime broadcast failed.', [
                'support_request_id' => $supportRequest->id,
                'action' => $action,
                'error' => $e->getMessage(),
            ]);
        }
    }

    private function buildAuditSnapshot(
        SupportRequest $support,
        $response = null
    ): array {
        /*
         * The current support workflow stores official responses in
         * dedicated response/component tables. The old snapshot only
         * read SupportRequest.answer, which is why Forwarded Official
         * Response logs displayed "No value" for the actual answer.
         *
         * Always resolve the latest response when one is not explicitly
         * supplied so destructive/history logs retain the full response
         * lifecycle even after the ticket itself is deleted.
         */
        if ($response === null) {
            $response = $support->latestResponse()
                ->with('components')
                ->first();
        } elseif (!$response->relationLoaded('components')) {
            $response->load('components');
        }

        $responseSnapshot = null;

        if ($response) {
            $responseSnapshot = [
                'id' => (int) $response->id,
                'status' => $response->status,
                'forwarded_at' => $response->forwarded_at?->toDateTimeString(),
                'responded_at' => $response->responded_at?->toDateTimeString(),
                'follow_up_reason' => $response->follow_up_reason,
                'components' => $response->components
                    ->map(function ($component) {
                        $type = (string) $component->type;
                        $hasAttachment = in_array($type, ['image', 'file'], true);

                        return [
                            'type' => $type,
                            'label' => $component->label,
                            'content' => $hasAttachment
                                ? null
                                : $component->content,
                            'attachment' => $hasAttachment,
                            'sort_order' => (int) $component->sort_order,
                        ];
                    })
                    ->values()
                    ->all(),
            ];
        }

        return [
            'support_request_id' => $support->id,
            'user_id' => $support->user_id,
            'agency_id' => $support->agency_id,
            'question' => $support->question,
            'answer' => $support->answer,
            'answer_image' => $support->answer_image,
            'status' => $support->status,
            'answered_at' => $support->answered_at?->toDateTimeString(),
            'answer_seen_at' => $support->answer_seen_at?->toDateTimeString(),
            'trash_reason' => $support->trash_reason,
            'trash_seen_at' => $support->trash_seen_at?->toDateTimeString(),
            'created_at' => $support->created_at?->toDateTimeString(),
            'updated_at' => $support->updated_at?->toDateTimeString(),
            'official_response' => $responseSnapshot,
        ];
    }

    /**
     * A central administrator may respond only while the ticket's agency
     * has no active Agency Admin. Agency Admin accounts that are deactivated
     * do not reserve response ownership.
     */
    private function agencyHasActiveAdministrator(?int $agencyId): bool
    {
        if (!$agencyId) {
            return false;
        }

        return User::query()
            ->where('agency_id', $agencyId)
            ->where('role', 'agency_admin')
            ->where('status', 'active')
            ->exists();
    }

    /** Enforce response ownership on every central-admin reply endpoint. */
    private function ensureSystemAdminMayRespond(
        SupportRequest $ticket,
        ?int $targetAgencyId = null
    ): void {
        $user = auth()->user();
        abort_unless($user && in_array($user->role, ['admin', 'superadmin'], true), 403);

        $hasAssignedAgencyAdmin = $this->agencyHasActiveAdministrator(
            $ticket->agency_id ? (int) $ticket->agency_id : null
        ) || $this->agencyHasActiveAdministrator($targetAgencyId);

        abort_unless(
            !$hasAssignedAgencyAdmin,
            403,
            'This agency has an active Agency Admin. Respond to this ticket from the Agency Admin module.'
        );
    }

    /** Recheck the administrator password on the actual lifecycle mutation. */
    private function lifecyclePasswordIsValid(Request $request): bool
    {
        $actor = $request->user();

        return $actor
            && in_array((string) $actor->role, ['admin', 'superadmin'], true)
            && $request->filled('current_password')
            && Hash::check(
                (string) $request->input('current_password'),
                (string) $actor->password
            );
    }



    /**
     * =========================================================
     * 📝 CREATE AUDIT LOG
     * =========================================================
     */
    private function logAction(
        string $action,
        int $supportRequestId,
        ?int $agencyId,
        ?array $oldValues,
        ?array $newValues,
        string $description
    ): void {
        try {

            UserLog::create([

                /*
                 * Administrator performing the operation.
                 */
                'user_id' =>
                    auth()->id(),

                /*
                 * Support Requests are not user-management
                 * actions, so no target user is required.
                 */
                'target_user_id' =>
                    null,

                /*
                 * Preserve the related agency when available.
                 *
                 * The dedicated Support Request foreign key is stored alongside
                 * the historical snapshot so the log can be resolved even
                 * after the ticket is moved to trash.
                 */
                'agency_id' =>
                    $agencyId,

                /*
                 * Not an FAQ action.
                 */
                'faq_id' =>
                    null,

                /*
                 * Categories are unrelated.
                 */
                'category_id' =>
                    null,

                'support_request_id' =>
                    $supportRequestId,

                'target_type' => 'support_request',
                'target_id' => $supportRequestId,

                /*
                 * Stable machine-readable action.
                 */
                'action' =>
                    $action,

                /*
                 * Page where the action occurred.
                 */
                'page' =>
                    'admin_support_requests',

                /*
                 * Preserve the actor's role.
                 */
                'role' =>
                    auth()->user()->role ?? 'admin',

                /*
                 * Security metadata.
                 */
                'ip_address' =>
                    request()->ip(),

                'device' =>
                    substr(
                        request()->userAgent() ?? 'Unknown',
                        0,
                        255
                    ),

                /*
                 * Historical before/after snapshots.
                 */
                'old_values' =>
                    $oldValues,

                'new_values' =>
                    $newValues,

                /*
                 * Human-readable audit description.
                 */
                'description' =>
                    $description,
            ]);

        } catch (\Throwable $e) {

            /*
             * Audit failure must not cause the already-completed
             * Support Request operation to fail.
             *
             * The technical error is still recorded in Laravel's
             * application log for investigation.
             */
            \Log::error(
                'Support Request audit logging failed.',
                [
                    'action' =>
                        $action,

                    'support_request_id' =>
                        $supportRequestId,

                    'error' =>
                        $e->getMessage(),
                ]
            );
        }
    }
}
