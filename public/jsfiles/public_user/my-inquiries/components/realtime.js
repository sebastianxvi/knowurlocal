/**
 * KNOWURLOCAL
 * My Inquiries — Realtime Updates
 *
 * Reverb tells us that an inquiry changed.
 * Laravel then provides the authoritative state.
 */

import { updateInquiryCard } from './inquiry-card.js?v=20261214-module-local-url-validation-1';

let realtimeInitialized = false;
let realtimeRetryTimer = null;
const inquiryFetchesInFlight = new Map();

const MAX_RETRIES = 40;
const RETRY_DELAY = 500;
const RECONCILIATION_INTERVAL = 15000;
const MAX_RECONCILED_TICKETS = 5;
const RESPONSE_SYNC_RETRY_DELAYS = [250, 500, 1000, 2000, 3000];
const responseSyncsInFlight = new Map();

function timestampValue(value) {
    const normalized = String(value || '').replace(
        /(\.\d{3})\d+(?=Z|[+-]\d{2}:?\d{2}$)/,
        '$1'
    );
    const timestamp = Date.parse(normalized);
    return Number.isFinite(timestamp) ? timestamp : null;
}

/**
 * Read the authenticated user's ID from the page.
 *
 * This value is only used to determine which private
 * Echo channel to subscribe to.
 */
function getCurrentUserId() {
    const meta = document.querySelector(
        'meta[name="user-id"]'
    );

    if (!meta) {
        return null;
    }

    const value = meta.content.trim();

    if (!/^\d+$/.test(value)) {
        return null;
    }

    return value;
}

/**
 * Validate the small payload received from Reverb.
 *
 * We intentionally do not trust this payload as the
 * source of the actual inquiry contents.
 */
function isValidRealtimePayload(payload) {
    if (
        !payload ||
        typeof payload !== 'object'
    ) {
        return false;
    }

    const supportRequestId =
        Number(payload.support_request_id);

    const responseId =
        Number(payload.response_id);

    const status =
        typeof payload.status === 'string'
            ? payload.status
            : '';

    if (
        !Number.isSafeInteger(supportRequestId) ||
        supportRequestId <= 0
    ) {
        return false;
    }

    if (
        !Number.isSafeInteger(responseId) ||
        responseId <= 0
    ) {
        return false;
    }

    /**
     * Only statuses that make sense for a newly
     * forwarded official response are accepted.
     */
    if (status !== 'awaiting_confirmation') {
        return false;
    }

    return true;
}

/**
 * Find the inquiry card belonging to the event.
 */
function findInquiryCard(supportRequestId) {
    if (
        !Number.isSafeInteger(
            Number(supportRequestId)
        )
    ) {
        return null;
    }

    const escapedId = CSS.escape(
        String(supportRequestId)
    );

    return document.querySelector(
        `.inquiry-card[data-id="${escapedId}"]`
    );
}

/**
 * Fetch the authoritative inquiry state from Laravel.
 */
async function fetchInquiry(supportRequestId) {
    const id = Number(supportRequestId);

    const existingRequest = inquiryFetchesInFlight.get(id);
    if (existingRequest) {
        return existingRequest.promise.then(async inquiry => {
            // A newer workflow event may arrive while an earlier read is
            // still loading. Reuse the read for duplicate events, but make
            // status transitions wait for one fresh follow-up read.
            if (!existingRequest.refreshRequested) {
                return inquiry;
            }

            if (!existingRequest.followUpPromise) {
                existingRequest.refreshRequested = false;
                existingRequest.followUpPromise = Promise.resolve().then(() => {
                    if (inquiryFetchesInFlight.get(id) === existingRequest) {
                        inquiryFetchesInFlight.delete(id);
                    }

                    return fetchInquiry(id);
                });
            }

            return existingRequest.followUpPromise;
        });
    }

    const requestState = {
        refreshRequested: false,
        followUpPromise: null,
        promise: null,
    };

    requestState.promise = (async () => {
        const response = await fetch(
            `/my-inquiries/${encodeURIComponent(id)}?realtime=1`,
            {
                method: 'GET',
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                credentials: 'same-origin',
                cache: 'no-store',
            }
        );

        if (!response.ok) {
            throw new Error(`Inquiry request failed with status ${response.status}.`);
        }

        const data = await response.json();
        if (!data || data.success !== true || !data.inquiry || typeof data.inquiry !== 'object') {
            throw new Error('Laravel returned an invalid inquiry response.');
        }

        return data.inquiry;
    })();

    inquiryFetchesInFlight.set(id, requestState);
    try {
        return await requestState.promise;
    } finally {
        if (inquiryFetchesInFlight.get(id) === requestState) {
            inquiryFetchesInFlight.delete(id);
        }
    }
}

function requestFreshInquiry(supportRequestId) {
    const id = Number(supportRequestId);
    const inFlight = inquiryFetchesInFlight.get(id);

    if (inFlight) {
        inFlight.refreshRequested = true;
    }

    return fetchInquiry(id);
}

/**
 * Wait for the exact response announced by realtime to become visible in
 * Laravel's authoritative inquiry snapshot. An in-flight or briefly stale
 * snapshot can otherwise make the event look like it had no effect.
 */
async function fetchInquiryForResponse(supportRequestId, responseId) {
    const id = Number(supportRequestId);
    const expectedResponseId = Number(responseId);
    const syncKey = `${id}:${expectedResponseId}`;
    const existingSync = responseSyncsInFlight.get(syncKey);

    if (existingSync) {
        return existingSync;
    }

    const sync = (async () => {
        let lastError = null;

        for (let attempt = 0; attempt <= RESPONSE_SYNC_RETRY_DELAYS.length; attempt++) {
            try {
                const inquiry = await requestFreshInquiry(id);
                const latestResponseId = Number(inquiry?.latest_response?.id);

                if (
                    Number.isSafeInteger(latestResponseId)
                    && latestResponseId >= expectedResponseId
                ) {
                    return inquiry;
                }
            } catch (error) {
                lastError = error;
            }

            if (attempt < RESPONSE_SYNC_RETRY_DELAYS.length) {
                await new Promise(resolve => {
                    window.setTimeout(resolve, RESPONSE_SYNC_RETRY_DELAYS[attempt]);
                });
            }
        }

        if (lastError) {
            throw lastError;
        }

        throw new Error(`Support response ${expectedResponseId} was not visible after refresh.`);
    })();

    responseSyncsInFlight.set(syncKey, sync);

    try {
        return await sync;
    } finally {
        if (responseSyncsInFlight.get(syncKey) === sync) {
            responseSyncsInFlight.delete(syncKey);
        }
    }
}

/**
 * Reconcile the tickets the citizen currently has open. Reverb remains the
 * fast path; this low-volume fallback repairs missed events after a transient
 * connection or card-insertion race without refreshing the whole page.
 */
async function reconcileOpenInquiries() {
    if (document.hidden) return;

    const ticketIds = Array.from(
        document.querySelectorAll('.messenger-ticket-thread.is-expanded[data-ticket-id]')
    )
        .map(ticket => Number(ticket.dataset.ticketId))
        .filter(id => Number.isSafeInteger(id) && id > 0)
        .slice(0, MAX_RECONCILED_TICKETS);

    await Promise.all(ticketIds.map(async supportRequestId => {
        const card = findInquiryCard(supportRequestId);
        if (!card) return;

        try {
            const inquiry = await fetchInquiry(supportRequestId);
            const serverUpdatedAt = timestampValue(inquiry.updated_at);
            const cardUpdatedAt = timestampValue(card.dataset.updatedAt);
            const serverLatestResponseId = Number(inquiry.latest_response?.id ?? 0);
            const cardLatestResponseId = Number(card.dataset.latestResponseId ?? 0);
            const hasNewResponse = Number.isSafeInteger(serverLatestResponseId)
                && serverLatestResponseId > cardLatestResponseId;
            const hasStatusChange = String(inquiry.deleted_at ? 'trashed' : inquiry.status)
                !== String(card.dataset.status || '');
            const hasNewerTimestamp = serverUpdatedAt !== null && cardUpdatedAt !== null
                ? serverUpdatedAt > cardUpdatedAt
                : String(inquiry.updated_at || '') !== String(card.dataset.updatedAt || '');

            if (
                Number(inquiry.id) !== supportRequestId
                || (!hasNewResponse && !hasStatusChange && !hasNewerTimestamp)
            ) {
                return;
            }

            updateInquiryCard(card, inquiry);
        } catch (error) {
            console.warn('KNOWURLOCAL inquiry reconciliation failed.', error);
        }
    }));
}

/**
 * Handle a new official response notification.
 */
async function handleRealtimeResponse(payload) {
    if (!isValidRealtimePayload(payload)) {
        return;
    }

    const supportRequestId =
        Number(payload.support_request_id);

    const card =
        findInquiryCard(supportRequestId);

    /**
     * The event may arrive for an inquiry that isn't
     * currently rendered on this page.
     *
     * There is nothing to update in that case.
     */
    if (!card) {
        return;
    }

    try {
        /**
         * Fetch fresh server state rather than trusting
         * the broadcast payload.
         */
        const inquiry = await fetchInquiryForResponse(
            supportRequestId,
            payload.response_id
        );

        /**
         * Make sure the returned inquiry still belongs
         * to the card we originally targeted.
         */
        if (
            Number(inquiry.id) !==
            supportRequestId
        ) {
            return;
        }

        updateInquiryCard(
            card,
            inquiry
        );
    } catch (error) {
        /**
         * Do not expose internal server details to users.
         *
         * Logging the technical error in the browser console
         * is useful during development.
         */
        console.error(
            'KNOWURLOCAL realtime inquiry update failed.',
            error
        );
    }
}

/**
 * Handle a direct/simple Support Request answer.
 *
 * This is separate from the official response-builder event because
 * the legacy answer workflow does not create a response row.
 */
async function handleRealtimeAnswer(payload) {
    if (
        !payload ||
        typeof payload !== 'object' ||
        payload.status !== 'answered'
    ) {
        return;
    }

    const supportRequestId =
        Number(payload.support_request_id);

    if (
        !Number.isSafeInteger(supportRequestId) ||
        supportRequestId <= 0
    ) {
        return;
    }

    const card =
        findInquiryCard(supportRequestId);

    if (!card) {
        return;
    }

    try {
        const inquiry = await requestFreshInquiry(supportRequestId);

        if (
            Number(inquiry.id) !==
            supportRequestId
        ) {
            return;
        }

        if (inquiry.deleted_at) {
            showTrashedNotification(inquiry);
            refreshInquiryTabUnreadCounts();
        }

        updateInquiryCard(
            card,
            inquiry
        );
    } catch (error) {
        console.error(
            'KNOWURLOCAL realtime inquiry answer update failed.',
            error
        );
    }
}

/**
 * Handle any authoritative Support Request mutation.
 *
 * Unlike the response-created event, this event is emitted for
 * every workflow transition that can change the citizen's tab:
 * awaiting_confirmation, needs_follow_up, answered, and pending.
 */
async function handleRealtimeStatusUpdate(payload) {
    if (
        !payload ||
        typeof payload !== 'object'
    ) {
        return;
    }

    const supportRequestId =
        Number(payload.id ?? payload.support_request_id);

    if (
        !Number.isSafeInteger(supportRequestId) ||
        supportRequestId <= 0
    ) {
        return;
    }

    const card =
        findInquiryCard(supportRequestId);

    if (!card) {
        return;
    }

    if (payload.deleted === true || payload.action === 'force_deleted' || payload.action === 'citizen_deleted') {
        card.remove();
        window.dispatchEvent(new CustomEvent('inquiry:notification-changed'));
        window.dispatchEvent(new CustomEvent('inquiry:updated', {
            detail: { card: null, status: 'deleted', id: supportRequestId },
        }));
        refreshInquiryTabUnreadCounts();
        return;
    }

    try {
        const responseId = Number(payload.response_id);
        const inquiry = payload.action === 'response_created'
            && Number.isSafeInteger(responseId)
            && responseId > 0
            ? await fetchInquiryForResponse(supportRequestId, responseId)
            : await requestFreshInquiry(supportRequestId);

        if (
            Number(inquiry.id) !==
            supportRequestId
        ) {
            return;
        }

        if (inquiry.deleted_at) {
            showTrashedNotification(inquiry);
            refreshInquiryTabUnreadCounts();
        }

        window.dispatchEvent(
            new CustomEvent('inquiry:notification-changed')
        );

        /*
         * updateInquiryCard dispatches inquiry:updated after the
         * authoritative status is written to the card. The filter
         * module then immediately recalculates visibility/counts.
         */
        updateInquiryCard(
            card,
            inquiry
        );
    } catch (error) {
        console.error(
            'KNOWURLOCAL realtime inquiry status update failed.',
            error
        );
    }
}

async function refreshInquiryTabUnreadCounts() {
    try {
        const response = await fetch(
            '/my-inquiries/notification-count',
            {
                method: 'GET',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                cache: 'no-store',
            }
        );

        if (!response.ok) {
            throw new Error(`Notification count request failed: ${response.status}`);
        }

        const data = await response.json();

        if (data?.success !== true) {
            throw new Error('Invalid notification count response.');
        }

        window.setTrashedInquiryUnreadCount?.(
            data.trashed_unread_count ?? 0
        );

        window.setNeedsAttentionUnreadCount?.(
            data.needs_attention_unread_count ?? 0
        );
    } catch (error) {
        console.warn(
            'KNOWURLOCAL: Unable to refresh inquiry tab unread counts.',
            error
        );
    }
}

window.addEventListener(
    'inquiry:notification-changed',
    () => {
        refreshInquiryTabUnreadCounts();
    }
);

// Local mutations (such as submitting a follow-up) use the same authoritative
// refresh path as Reverb events so the newly-saved message appears immediately.
window.addEventListener('inquiry:refresh-requested', (event) => {
    const id = Number(event.detail?.id);
    if (Number.isSafeInteger(id) && id > 0) {
        handleRealtimeStatusUpdate({
            id,
            action: event.detail?.action || 'updated',
        });
    }
});

function showTrashedNotification(inquiry) {
    const existing = document.querySelector('[data-inquiry-trash-toast]');
    existing?.remove();

    const toast = document.createElement('div');
    toast.className = 'inquiry-trash-toast';
    toast.dataset.inquiryTrashToast = '';
    toast.setAttribute('role', 'alert');
    toast.innerHTML = `
        <div class="inquiry-trash-toast-icon" aria-hidden="true">
            <i class="ph-light ph-trash"></i>
        </div>
        <div class="inquiry-trash-toast-content">
            <strong>Your inquiry was moved to the trash</strong>
            <p>${escapeHtml(inquiry.trash_reason || 'The administration moved this inquiry to the trash.')}</p>
        </div>
        <button type="button" class="inquiry-trash-toast-close" aria-label="Dismiss notification">
            <i class="ph-light ph-x"></i>
        </button>
    `;

    toast.querySelector('.inquiry-trash-toast-close')?.addEventListener('click', () => toast.remove());
    document.body.appendChild(toast);

    window.setTimeout(() => toast.remove(), 9000);
}

function escapeHtml(value) {
    const div = document.createElement('div');
    div.textContent = String(value ?? '');
    return div.innerHTML;
}

/**
 * Subscribe to the authenticated user's private channel.
 */
window.addEventListener(
    'inquiry:trashed',
    async (event) => {
        const supportRequestId = Number(event.detail?.id);

        if (
            !Number.isSafeInteger(supportRequestId) ||
            supportRequestId <= 0
        ) {
            return;
        }

        const card = findInquiryCard(supportRequestId);

        if (!card) {
            return;
        }

        try {
            const inquiry = await requestFreshInquiry(supportRequestId);

            if (Number(inquiry.id) !== supportRequestId) {
                return;
            }

            showTrashedNotification(inquiry);
            updateInquiryCard(card, inquiry);
            window.dispatchEvent(
                new CustomEvent('inquiry:notification-changed')
            );
        } catch (error) {
            console.error(
                'KNOWURLOCAL realtime trash update failed.',
                error
            );
        }
    }
);

function connectRealtime() {
    if (realtimeInitialized) {
        return;
    }

    const currentUserId =
        getCurrentUserId();

    /**
     * Echo may not be initialized yet when this module
     * first executes.
     */
    if (
        !currentUserId ||
        !window.Echo
    ) {
        return false;
    }

    const channelName =
        `App.Models.User.${currentUserId}`;

    window.Echo
        .private(channelName)
        .listen(
            '.support.request.response.created',
            handleRealtimeResponse
        )
        .listen(
            '.support.request.answer.created',
            handleRealtimeAnswer
        )
        .listen(
            '.support.request.updated',
            handleRealtimeStatusUpdate
        );

    realtimeInitialized = true;

    return true;
}

/**
 * Retry until Echo becomes available.
 *
 * This is bounded so a configuration problem cannot
 * create an infinite timer loop.
 */
function initializeRealtime() {
    window.setInterval(reconcileOpenInquiries, RECONCILIATION_INTERVAL);
    document.addEventListener('visibilitychange', () => {
        if (!document.hidden) reconcileOpenInquiries();
    });
    window.addEventListener('knowurlocal:echo-ready', reconcileOpenInquiries);

    if (connectRealtime()) {
        return;
    }

    let attempts = 0;

    const retry = () => {
        attempts++;

        if (connectRealtime()) {
            realtimeRetryTimer = null;

            return;
        }

        if (attempts >= MAX_RETRIES) {
            realtimeRetryTimer = null;

            console.warn(
                'KNOWURLOCAL realtime connection could not be initialized.'
            );

            return;
        }

        realtimeRetryTimer =
            window.setTimeout(
                retry,
                RETRY_DELAY
            );
    };

    retry();
}

/**
 * Public entry point used by index.js.
 */
export {
    initializeRealtime,
};
