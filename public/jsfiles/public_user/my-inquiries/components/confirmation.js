/**
 * KNOWURLOCAL
 * My Inquiries — Response Confirmation
 *
 * Handles citizen confirmation of an official response
 * and requests for additional follow-up.
 */

function initializeConfirmation() {
    "use strict";


    /*
    |--------------------------------------------------------------------------
    | CSRF TOKEN
    |--------------------------------------------------------------------------
    */

    const csrfToken = document
        .querySelector('meta[name="csrf-token"]')
        ?.getAttribute("content");


    /*
    |--------------------------------------------------------------------------
    | GET INQUIRY CARD
    |--------------------------------------------------------------------------
    */

    const getCard = (element) => {
        return element?.closest(".inquiry-card") ?? null;
    };


    /*
    |--------------------------------------------------------------------------
    | GET CONFIRMATION CONTAINER
    |--------------------------------------------------------------------------
    */

    const getConfirmationContainer = (card) => {
        return card?.querySelector(
            ".response-confirmation"
        ) ?? null;
    };


    /*
    |--------------------------------------------------------------------------
    | BUSY STATE
    |--------------------------------------------------------------------------
    */

    const setBusy = (container, busy, activeButton = null, loadingLabel = "Submitting...") => {
        if (!container) {
            return;
        }

        container.setAttribute("aria-busy", busy ? "true" : "false");
        container.setAttribute("data-submission-state", busy ? "processing" : "idle");

        container.querySelectorAll("button, textarea").forEach((element) => {
            if (busy && element === activeButton) {
                if (!element.querySelector(":scope > .confirmation-spinner")) {
                    element.classList.add("is-loading");
                    element.setAttribute("aria-label", loadingLabel);
                    element.setAttribute("aria-busy", "true");

                    // Keep the original label/icon in the layout so the button
                    // never collapses or changes width while the request runs.
                    Array.from(element.children).forEach((child) => {
                        child.dataset.loadingHidden = "true";
                        child.style.visibility = "hidden";
                    });

                    const spinner = document.createElement("span");
                    spinner.className = "confirmation-spinner";
                    spinner.setAttribute("aria-hidden", "true");
                    element.appendChild(spinner);
                }
            } else if (!busy && element.classList.contains("is-loading")) {
                element.querySelector(":scope > .confirmation-spinner")?.remove();
                element.querySelectorAll('[data-loading-hidden="true"]').forEach((child) => {
                    child.style.visibility = "";
                    delete child.dataset.loadingHidden;
                });
                element.classList.remove("is-loading");
                element.removeAttribute("aria-label");
                element.removeAttribute("aria-busy");
            }
            element.disabled = busy;
        });
    };


    /*
    |--------------------------------------------------------------------------
    | ERROR MESSAGE
    |--------------------------------------------------------------------------
    */

    const showError = (container, message) => {
        if (!container) {
            return;
        }

        let error = container.querySelector(
            ".confirmation-error"
        );

        if (!error) {
            error = document.createElement("p");

            error.className =
                "confirmation-error";

            error.setAttribute(
                "role",
                "alert"
            );

            container.appendChild(error);
        }

        error.textContent = message;
    };


    /*
    |--------------------------------------------------------------------------
    | CLEAR ERROR
    |--------------------------------------------------------------------------
    */

    const clearError = (container) => {
        container
            ?.querySelector(
                ".confirmation-error"
            )
            ?.remove();
    };


    /*
    |--------------------------------------------------------------------------
    | UPDATE STATUS LABEL
    |--------------------------------------------------------------------------
    */

    const updateStatusLabel = (card, status) => {
        const statusElement = card?.querySelector(
            ".inquiry-status-badge"
        );

        if (!statusElement) {
            return;
        }

        const statusConfig = {
            answered: {
                label: "Resolved",
                icon: "ph-check",
            },

            needs_follow_up: {
                label: "Follow-up needed",
                icon: "ph-arrow-counter-clockwise",
            },
        };

        const config = statusConfig[status];

        if (!config) {
            return;
        }

        /*
        | Rebuild the complete badge through DOM APIs.
        | This keeps the status label and icon synchronized
        | without injecting server-provided HTML.
        */
        statusElement.className =
            `inquiry-status-badge ${status}`;

        const icon = document.createElement("i");

        icon.className =
            `ph-light ${config.icon}`;

        icon.setAttribute(
            "aria-hidden",
            "true"
        );

        statusElement.replaceChildren(
            icon,
            document.createTextNode(config.label)
        );
    };


    /*
    |--------------------------------------------------------------------------
    | CONFIRM RESPONSE
    |--------------------------------------------------------------------------
    */

    const confirmResponse = async (button) => {
        const card = getCard(button);
        if (!card) return;

        const requestId = card.dataset.id;
        if (!requestId) return;

        const container = getConfirmationContainer(card);
        if (!container
            || container.getAttribute("aria-busy") === "true"
            || container.dataset.confirmationPromptOpen === "true") {
            return;
        }

        if (!csrfToken) {
            showError(
                container,
                "Your session token could not be found. Please refresh the page and try again."
            );
            return;
        }

        if (typeof window.showConfirmModal === "function") {
            container.dataset.confirmationPromptOpen = "true";
            let accepted = false;

            try {
                accepted = await window.showConfirmModal({
                    title: "Confirm this response",
                    text: "Mark this ticket as resolved? You can reopen it later if you need more help.",
                    variant: "info",
                    icon: "ph-light ph-check-circle",
                    confirmText: "Yes, resolved",
                    cancelText: "Not yet"
                });
            } finally {
                delete container.dataset.confirmationPromptOpen;
            }

            if (!accepted || !container.isConnected || !button.isConnected) return;
        }

        clearError(container);

        setBusy(
            container,
            true,
            button,
            button.hasAttribute("data-confirm-response")
                ? "Confirming…"
                : "Sending…"
        );

        let cooldownSeconds = 0;
        try {
            const response = await fetch(
                `/my-inquiries/${encodeURIComponent(requestId)}/confirm`,
                {
                    method: "POST",
                    credentials: "same-origin",
                    headers: {
                        "X-CSRF-TOKEN": csrfToken,
                        "Accept": "application/json",
                        "Content-Type": "application/json",
                    },
                    body: JSON.stringify({}),
                }
            );

            let data = null;

            try {
                data = await response.json();
            } catch {
                data = null;
            }

            if (response.status === 429) {
                const retryAfter = Number(response.headers.get("Retry-After"));
                cooldownSeconds = Number.isFinite(retryAfter) && retryAfter > 0
                    ? Math.ceil(retryAfter)
                    : 60;
                throw new Error(
                    `This action is temporarily limited. Please wait ${cooldownSeconds} seconds; the button will be available again then.`
                );
            }

            if (!response.ok || !data?.success) {
                throw new Error(
                    data?.message ||
                    `Request failed with status ${response.status}.`
                );
            }

            /*
            | Laravel is the authoritative source for the new status.
            */
            card.dataset.status =
                data.status || "answered";

            if (typeof data.updated_at === "string" && data.updated_at) {
                card.dataset.updatedAt = data.updated_at;
            }

            updateStatusLabel(
                card,
                card.dataset.status
            );

            /*
            | Tell the filter module that the inquiry moved
            | to a different workflow tab.
            */
            window.dispatchEvent(
                new CustomEvent("inquiry:updated", {
                    detail: {
                        card,
                        status: card.dataset.status,
                    },
                })
            );

            /*
            | The confirmation UI is no longer needed after
            | the citizen accepts the response.
            */
            container.remove();

            /*
            | Give the citizen immediate visual feedback.
            */
            const successMessage =
                document.createElement("p");

            successMessage.className =
                "confirmation-success";

            successMessage.setAttribute(
                "role",
                "status"
            );

            successMessage.textContent =
                data.message ||
                "Your inquiry has been marked as resolved.";

            const details =
                card.querySelector(
                    ".inquiry-details"
                );

            if (details) {
                details.appendChild(
                    successMessage
                );
            }

        } catch (error) {
            console.error(
                "KNOWURLOCAL: Unable to confirm response.",
                error
            );

            showError(
                container,
                error.message ||
                "We could not confirm this response. Please try again."
            );

        } finally {
            setBusy(
                container,
                false
            );

            if (cooldownSeconds > 0 && container.isConnected) {
                const retryAt = Date.now() + (cooldownSeconds * 1000);
                container.dataset.confirmationRetryAt = String(retryAt);
                const resolveButton = container.querySelector('[data-confirm-response]');
                if (resolveButton) {
                    resolveButton.disabled = true;
                    resolveButton.setAttribute('aria-disabled', 'true');
                }

                window.setTimeout(() => {
                    if (!container.isConnected
                        || Number(container.dataset.confirmationRetryAt) !== retryAt) {
                        return;
                    }

                    delete container.dataset.confirmationRetryAt;
                    const currentButton = container.querySelector('[data-confirm-response]');
                    if (currentButton && container.getAttribute('aria-busy') !== 'true') {
                        currentButton.disabled = false;
                        currentButton.removeAttribute('aria-disabled');
                    }
                    clearError(container);
                }, cooldownSeconds * 1000);
            }
        }
    };


    /*
    |--------------------------------------------------------------------------
    | SHOW FOLLOW-UP FORM
    |--------------------------------------------------------------------------
    */

    const showFollowUp = (button) => {
        const container =
            button.closest(
                ".response-confirmation"
            );

        if (!container) {
            return;
        }

        const actions =
            container.querySelector(
                ".confirmation-actions"
            );

        const form =
            container.querySelector(
                ".follow-up-form"
            );

        const textarea =
            form?.querySelector(
                'textarea[name="reason"]'
            );

        if (!form) {
            return;
        }

        clearError(
            container
        );

        /*
        | Hide the two initial choices and show
        | the follow-up form.
        */
        if (actions) {
            actions.hidden = true;
        }

        form.hidden = false;

        textarea?.focus();
    };


    /*
    |--------------------------------------------------------------------------
    | CANCEL FOLLOW-UP
    |--------------------------------------------------------------------------
    */

    const cancelFollowUp = (button) => {
        const container = button.closest(".response-confirmation");
        if (!container) return;
        clearError(container);
        const actions = container.querySelector(".confirmation-actions");
        const form = container.querySelector(".follow-up-form");
        if (form) {
            form.hidden = true;
            const textarea = form.querySelector('textarea[name="reason"]');
            if (textarea) textarea.value = "";
        }
        if (actions) actions.hidden = false;
    };


    /*
    |--------------------------------------------------------------------------
    | SUBMIT FOLLOW-UP
    |--------------------------------------------------------------------------
    */

    const submitFollowUp = async (form) => {
        const draftReason = form.querySelector('textarea[name="reason"]')?.value.trim() || "";
        if (typeof window.showConfirmModal === "function") {
            const accepted = await window.showConfirmModal({
                title: "Send follow-up question?",
                text: draftReason ? "Send this clarification to the agency?" : "Request further help from the agency without adding a clarification?",
                variant: "info", icon: "ph-light ph-paper-plane-tilt", confirmText: "Send follow-up", cancelText: "Review message"
            });
            if (!accepted) return;
        }
        const card =
            form.closest(
                ".inquiry-card"
            );

        if (!card) {
            return;
        }

        const requestId =
            card.dataset.id;

        if (!requestId) {
            return;
        }

        const container =
            getConfirmationContainer(
                card
            );

        if (!container) {
            return;
        }

        const textarea =
            form.querySelector(
                'textarea[name="reason"]'
            );

        const reason =
            textarea?.value.trim() || "";

        if (!csrfToken) {
            showError(
                container,
                "Your session token could not be found. Please refresh the page and try again."
            );

            return;
        }

        clearError(
            container
        );

        setBusy(
            container,
            true,
            form.querySelector('button[type="submit"]'),
            "Sending…"
        );

        try {
            const response =
                await fetch(
                    `/my-inquiries/${encodeURIComponent(requestId)}/follow-up`,
                    {
                        method: "POST",
                        credentials: "same-origin",
                        headers: {
                            "X-CSRF-TOKEN":
                                csrfToken,

                            "Accept":
                                "application/json",

                            "Content-Type":
                                "application/json",
                        },

                        body: JSON.stringify({
                            reason,
                        }),
                    }
                );

            let data = null;

            try {
                data = await response.json();
            } catch {
                data = null;
            }

            if (
                !response.ok ||
                !data?.success
            ) {
                throw new Error(
                    data?.message ||
                    `Request failed with status ${response.status}.`
                );
            }

            /*
            | Update the card's authoritative status.
            */
            card.dataset.status =
                data.status ||
                "needs_follow_up";

            // Reconcile this ticket from Laravel without reloading the page.
            // The realtime module fetches the authoritative response history,
            // updates the open conversation, and recalculates its tab state.
            updateStatusLabel(
                card,
                card.dataset.status
            );

            window.dispatchEvent(new CustomEvent('inquiry:refresh-requested', {
                detail: { id: requestId, action: 'follow_up_requested' },
            }));

            /*
            | Tell the filter module that the inquiry moved
            | from Needs Attention to Follow-up.
            */
            window.dispatchEvent(
                new CustomEvent("inquiry:updated", {
                    detail: {
                        card,
                        status: card.dataset.status,
                    },
                })
            );

            /*
            | Remove the confirmation controls because
            | the current response has now been reviewed.
            */
            container.remove();

            /*
            | Show a clear result to the citizen.
            */
            const submittedMessage =
                document.createElement("p");

            submittedMessage.className =
                "confirmation-success";

            submittedMessage.setAttribute(
                "role",
                "status"
            );

            submittedMessage.textContent =
                data.message ||
                "Your inquiry has been returned for follow-up.";

            const details =
                card.querySelector(
                    ".inquiry-details"
                );

            if (details) {
                details.appendChild(
                    submittedMessage
                );
            }

        } catch (error) {
            console.error(
                "KNOWURLOCAL: Unable to request follow-up.",
                error
            );

            showError(
                container,
                error.message ||
                "We could not submit your follow-up request. Please try again."
            );

        } finally {
            setBusy(
                container,
                false
            );
        }
    };


    /*
    |--------------------------------------------------------------------------
    | CLICK EVENTS
    |--------------------------------------------------------------------------
    */

    document.addEventListener(
        "click",
        (event) => {
            const confirmButton =
                event.target.closest(
                    "[data-confirm-response]"
                );

            if (confirmButton) {
                event.preventDefault();

                confirmResponse(
                    confirmButton
                );

                return;
            }


            const followUpButton =
                event.target.closest(
                    "[data-follow-up-response]"
                );

            if (followUpButton) {
                event.preventDefault();
                showFollowUp(followUpButton);
                return;
            }

            const cancelButton = event.target.closest("[data-cancel-follow-up]");
            if (cancelButton) {
                event.preventDefault();
                cancelFollowUp(cancelButton);
            }
        }
    );


    /*
    |--------------------------------------------------------------------------
    | FORM SUBMISSION
    |--------------------------------------------------------------------------
    */

    document.addEventListener(
        "submit",
        (event) => {
            const form =
                event.target.closest(
                    ".follow-up-form"
                );

            if (!form) {
                return;
            }

            event.preventDefault();

            submitFollowUp(
                form
            );
        }
    );
}


/*
|--------------------------------------------------------------------------
| ES MODULE EXPORT
|--------------------------------------------------------------------------
|
| index.js imports this exact function:
|
| import {
|     initializeConfirmation
| } from './components/confirmation.js';
|
*/

export {
    initializeConfirmation
};
