(() => {
    let dashboardRefreshInFlight = false;
    let dashboardRefreshQueued = false;
    let dashboardRefreshDeferred = false;
    let dashboardRefreshTimer = null;

    const flushDeferredDashboardRefresh = () => {
        if (!dashboardRefreshDeferred) return;
        dashboardRefreshDeferred = false;
        scheduleDashboardRefresh();
    };

    const initCollaborationDocumentEvents = () => {
        if (window.__knowurlocalCollaborationDocumentEventsReady) return;
        window.__knowurlocalCollaborationDocumentEventsReady = true;

        document.addEventListener('click', (event) => {
            const recipientPicker = document.querySelector('[data-recipient-picker]');
            if (recipientPicker && !recipientPicker.contains(event.target)) {
                const dropdown = document.querySelector('[data-recipient-dropdown]');
                const search = document.querySelector('[data-recipient-search]');
                if (dropdown) dropdown.hidden = true;
                search?.setAttribute('aria-expanded', 'false');
            }

            const targetPicker = document.querySelector('[data-target-picker]');
            if (targetPicker && !targetPicker.contains(event.target)) {
                const results = document.querySelector('[data-target-results]');
                const search = document.querySelector('[data-target-search]');
                if (results) results.hidden = true;
                search?.setAttribute('aria-expanded', 'false');
            }
        });

        document.addEventListener('keydown', (event) => {
            if (event.key !== 'Escape') return;
            const modal = document.getElementById('collaboration-modal');
            if (!modal || modal.hidden) return;
            modal.hidden = true;
            modal.setAttribute('aria-hidden', 'true');
            document.body.classList.remove('dashboard-collaboration-modal-open');
            const recipientDropdown = modal.querySelector('[data-recipient-dropdown]');
            const recipientSearch = modal.querySelector('[data-recipient-search]');
            const targetResults = modal.querySelector('[data-target-results]');
            const targetSearch = modal.querySelector('[data-target-search]');
            if (recipientDropdown) recipientDropdown.hidden = true;
            if (targetResults) targetResults.hidden = true;
            recipientSearch?.setAttribute('aria-expanded', 'false');
            targetSearch?.setAttribute('aria-expanded', 'false');
            const error = modal.querySelector('#collaboration-form-error');
            if (error) { error.textContent = ''; error.hidden = true; }
            flushDeferredDashboardRefresh();
        });

        document.addEventListener('toggle', (event) => {
            if (event.target?.matches?.('details') && !event.target.open) {
                flushDeferredDashboardRefresh();
            }
        }, true);

        document.addEventListener('focusout', () => {
            if (!dashboardRefreshDeferred) return;
            window.setTimeout(() => {
                const root = document.querySelector('[data-live-dashboard="true"]');
                const activeElement = document.activeElement;
                const activeDashboardElement = root?.contains(activeElement)
                    && activeElement !== root
                    && !activeElement.closest('[hidden]');
                const shouldStillDefer = root?.querySelector('.dashboard-collaboration-modal:not([hidden])')
                    || root?.querySelector('details[open]')
                    || activeDashboardElement;
                if (!shouldStillDefer) flushDeferredDashboardRefresh();
            }, 0);
        });
    };

    const initCollaboration = () => {
        const modal = document.getElementById('collaboration-modal');
        const openButton = document.getElementById('open-collaboration-modal');
        const form = document.getElementById('collaboration-form');
        if (!modal || !openButton || !form || form.dataset.collaborationReady === 'true') return;
        form.dataset.collaborationReady = 'true';

        const typeSelect = form.querySelector('#collaboration-target-type');
        const targetId = form.querySelector('#collaboration-target-id');
        const targetSearch = form.querySelector('[data-target-search]');
        const targetResults = form.querySelector('[data-target-results]');
        const targetSelected = form.querySelector('[data-target-selected]');
        const targetPicker = form.querySelector('[data-target-picker]');
        const recipientPicker = form.querySelector('[data-recipient-picker]');
        const recipientSearch = form.querySelector('[data-recipient-search]');
        const recipientDropdown = form.querySelector('[data-recipient-dropdown]');
        const recipientValues = form.querySelector('[data-recipient-values]');
        const bulkAgencyFlag = form.querySelector('[data-bulk-agency-flag]');
        const recipientOptions = Array.from(form.querySelectorAll('[data-recipient-option][data-recipient-id]'));
        const selectAllOption = form.querySelector('[data-select-all-option]');
        const errorEl = form.querySelector('#collaboration-form-error');
        const submitButton = form.querySelector('#collaboration-submit');
        const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
        const storeUrl = form.dataset.storeUrl || '';
        const targetsUrl = form.dataset.targetsUrl || '';
        const statusBaseUrl = form.dataset.statusBaseUrl || '';
        const recipientLimit = Number(form.dataset.recipientLimit || 0);
        let selectedRecipientIds = [];
        let selectedRecipientRole = '';
        let selectedRecipientLabel = '';
        let selectedAllAgencyAdmins = false;
        let targetRequest = 0;
        let targetTimer = null;

        const setError = (message = '') => {
            if (!errorEl) return;
            errorEl.textContent = message;
            errorEl.hidden = !message;
        };
        const setRecipientValues = (ids) => {
            selectedRecipientIds = ids.map(String);
            if (recipientValues) {
                recipientValues.replaceChildren();
                selectedRecipientIds.forEach((id) => {
                    const input = document.createElement('input');
                    input.type = 'hidden';
                    input.name = 'assigned_to_ids[]';
                    input.value = id;
                    recipientValues.append(input);
                });
            }
        };
        const closeRecipientDropdown = () => {
            if (recipientDropdown) recipientDropdown.hidden = true;
            recipientSearch?.setAttribute('aria-expanded', 'false');
        };
        const openRecipientDropdown = () => {
            if (!recipientDropdown) return;
            recipientDropdown.hidden = false;
            recipientSearch?.setAttribute('aria-expanded', 'true');
            filterRecipients();
        };
        const filterRecipients = () => {
            const query = (recipientSearch?.value || '').trim().toLocaleLowerCase();
            recipientOptions.forEach((option) => {
                option.hidden = Boolean(query) && !(option.dataset.search || '').toLocaleLowerCase().includes(query);
            });
            if (selectAllOption) {
                const hasAgencyAdmins = recipientOptions.some((option) => option.dataset.role === 'agency_admin' && !option.hidden);
                selectAllOption.hidden = recipientLimit === 1 || (Boolean(query) && !hasAgencyAdmins);
            }
        };
        const clearTarget = () => {
            if (targetId) targetId.value = '';
            if (targetSelected) targetSelected.textContent = 'No record selected';
        };
        const closeTargetDropdown = () => {
            if (targetResults) targetResults.hidden = true;
            targetSearch?.setAttribute('aria-expanded', 'false');
        };
        const updateTargetOptions = (bulkAgency = false) => {
            if (!typeSelect || !targetSearch) return;
            const agencyRecipient = selectedRecipientRole === 'agency_admin';
            Array.from(typeSelect.options).forEach((option) => {
                if (!option.value) return;
                const allowedForAgency = ['agency', 'faq', 'support_request'].includes(option.value);
                const allowedForBulk = option.value === 'agency';
                option.hidden = bulkAgency ? !allowedForBulk : (agencyRecipient && !allowedForAgency);
                option.disabled = bulkAgency ? !allowedForBulk : (agencyRecipient && !allowedForAgency);
            });
            if (bulkAgency) {
                typeSelect.value = 'agency';
                targetSearch.disabled = true;
                targetSearch.value = 'Each recipient agency profile will be linked automatically';
                clearTarget();
                closeTargetDropdown();
                targetPicker?.classList.add('is-auto-target');
                const note = form.querySelector('[data-collaboration-guidance]');
                if (note) note.textContent = 'A separate task will be created for every active Agency Admin and linked to that recipient’s own agency profile.';
                return;
            }
            targetPicker?.classList.remove('is-auto-target');
            if (!selectedRecipientIds.length || (agencyRecipient && !['agency', 'faq', 'support_request'].includes(typeSelect.value))) {
                typeSelect.value = '';
            }
            targetSearch.disabled = !typeSelect.value;
            if (targetSearch.disabled) targetSearch.value = '';
            const note = form.querySelector('[data-collaboration-guidance]');
            if (note) note.textContent = agencyRecipient
                ? 'Agency Admin assignments can be general tasks or link records in the recipient agency.'
                : 'Link a record when it helps, or leave it empty for general work.';
        };
        const selectRecipient = (option) => {
            const id = String(option.dataset.recipientId || '');
            const role = option.dataset.role || '';
            const label = option.querySelector('strong')?.textContent?.trim() || 'Administrator';
            if (!id) return;
            setRecipientValues([id]);
            selectedAllAgencyAdmins = false;
            if (bulkAgencyFlag) bulkAgencyFlag.value = '0';
            selectedRecipientRole = role;
            selectedRecipientLabel = label;
            if (recipientSearch) recipientSearch.value = label;
            closeRecipientDropdown();
            clearTarget();
            if (targetSearch) targetSearch.value = '';
            updateTargetOptions(false);
            setError('');
        };
        const selectAllAgencyAdmins = () => {
            const agencyOptions = recipientOptions.filter((option) => option.dataset.role === 'agency_admin');
            if (!agencyOptions.length) {
                setError('There are no active Agency Admins available for bulk assignment.');
                return;
            }
            setRecipientValues(agencyOptions.map((option) => option.dataset.recipientId));
            selectedAllAgencyAdmins = true;
            if (bulkAgencyFlag) bulkAgencyFlag.value = '1';
            selectedRecipientRole = 'agency_admin';
            selectedRecipientLabel = `All Agency Admins (${agencyOptions.length})`;
            if (recipientSearch) recipientSearch.value = selectedRecipientLabel;
            closeRecipientDropdown();
            clearTarget();
            updateTargetOptions(true);
            setError('');
        };
        const renderTargetMessage = (message, isError = false) => {
            if (!targetResults) return;
            targetResults.replaceChildren();
            const item = document.createElement('div');
            item.className = `dashboard-target-empty${isError ? ' is-error' : ''}`;
            item.textContent = message;
            targetResults.append(item);
            targetResults.hidden = false;
        };
        const loadTargets = async () => {
            if (!typeSelect || !targetSearch || !targetResults || targetSearch.disabled) return;
            const type = typeSelect.value;
            if (!type) { targetResults.hidden = true; return; }
            const search = targetSearch.value.trim();
            const requestId = ++targetRequest;
            targetResults.replaceChildren();
            renderTargetMessage('Loading records…');
            if (!targetsUrl) { renderTargetMessage('The record service is unavailable.', true); return; }
            try {
                const url = new URL(targetsUrl, window.location.origin);
                url.searchParams.set('type', type);
                if (search) url.searchParams.set('search', search);
                if (selectedRecipientIds.length === 1) url.searchParams.set('assigned_to_id', selectedRecipientIds[0]);
                const response = await fetch(url.toString(), {
                    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    credentials: 'same-origin',
                });
                const payload = await response.json().catch(() => ({}));
                if (!response.ok) throw new Error(payload.message || 'Unable to load records.');
                if (requestId !== targetRequest) return;
                const items = Array.isArray(payload.data) ? payload.data : [];
                targetResults.replaceChildren();
                if (!items.length) {
                    renderTargetMessage(search ? 'No matching records found.' : 'No records are available for this type.');
                    return;
                }
                items.forEach((item) => {
                    const option = document.createElement('button');
                    option.type = 'button';
                    option.className = 'dashboard-target-option';
                    option.setAttribute('role', 'option');
                    option.textContent = String(item.label ?? 'Record');
                    option.addEventListener('click', () => {
                        if (targetId) targetId.value = String(item.id);
                        if (targetSearch) targetSearch.value = String(item.label ?? 'Record');
                        if (targetSelected) targetSelected.textContent = `Selected: ${String(item.label ?? 'Record')}`;
                        closeTargetDropdown();
                    });
                    targetResults.append(option);
                });
                targetResults.hidden = false;
            } catch (error) {
                if (requestId !== targetRequest) return;
                renderTargetMessage(error.message || 'Unable to load records.', true);
            }
        };
        const scheduleTargetSearch = () => {
            clearTimeout(targetTimer);
            clearTarget();
            targetTimer = setTimeout(loadTargets, 180);
        };

        const openModal = () => {
            modal.hidden = false;
            modal.setAttribute('aria-hidden', 'false');
            document.body.classList.add('dashboard-collaboration-modal-open');
            closeRecipientDropdown();
            closeTargetDropdown();
            form.querySelector('[name="title"]')?.focus();
        };
        const closeModal = (flushPendingRefresh = true) => {
            modal.hidden = true;
            modal.setAttribute('aria-hidden', 'true');
            document.body.classList.remove('dashboard-collaboration-modal-open');
            closeRecipientDropdown();
            closeTargetDropdown();
            setError('');
            if (flushPendingRefresh) flushDeferredDashboardRefresh();
        };
        openButton.addEventListener('click', (event) => { event.preventDefault(); openModal(); });
        modal.querySelectorAll('[data-close-collaboration-modal]').forEach((element) => {
            element.addEventListener('click', (event) => { event.preventDefault(); closeModal(); });
        });
        recipientSearch?.addEventListener('focus', () => {
            if (selectedRecipientIds.length) recipientSearch.select();
            openRecipientDropdown();
        });
        recipientSearch?.addEventListener('click', openRecipientDropdown);
        recipientSearch?.addEventListener('input', () => {
            if (selectedRecipientIds.length) {
                setRecipientValues([]);
                selectedAllAgencyAdmins = false;
                if (bulkAgencyFlag) bulkAgencyFlag.value = '0';
                selectedRecipientRole = '';
                selectedRecipientLabel = '';
                clearTarget();
                if (targetSearch) targetSearch.value = '';
                updateTargetOptions(false);
            }
            openRecipientDropdown();
            filterRecipients();
        });
        recipientOptions.forEach((option) => option.addEventListener('click', () => selectRecipient(option)));
        selectAllOption?.addEventListener('click', selectAllAgencyAdmins);
        typeSelect?.addEventListener('change', () => {
            clearTarget();
            if (targetSearch) targetSearch.value = '';
            if (targetSearch) targetSearch.disabled = !typeSelect.value;
            if (typeSelect.value) {
                targetSearch?.focus();
                loadTargets();
            } else closeTargetDropdown();
        });
        targetSearch?.addEventListener('focus', () => {
            if (targetId?.value) targetSearch.select();
            if (!targetSearch.disabled && typeSelect?.value && targetResults?.hidden) loadTargets();
        });
        targetSearch?.addEventListener('click', () => { if (!targetSearch.disabled && typeSelect?.value && targetResults?.hidden) loadTargets(); });
        targetSearch?.addEventListener('input', scheduleTargetSearch);
        form.addEventListener('submit', async (event) => {
            event.preventDefault();
            setError('');
            if (!selectedRecipientIds.length) { setError('Search for and select an administrator.'); recipientSearch?.focus(); return; }
            if (!storeUrl) { setError('The collaboration service endpoint is unavailable. Please refresh the page and try again.'); return; }
            if (!csrf) { setError('Your session token is unavailable. Please refresh the page and try again.'); return; }
            const bulkAgency = selectedAllAgencyAdmins || (selectedRecipientIds.length > 1 && selectedRecipientRole === 'agency_admin');
            if (!bulkAgency && typeSelect?.value && !targetId?.value) { setError('Choose a record from the suggestions, or select No linked record.'); targetSearch?.focus(); return; }
            submitButton?.setAttribute('disabled', 'disabled');
            const originalText = submitButton?.textContent?.trim() || 'Create task';
            if (submitButton) submitButton.textContent = bulkAgency ? `Creating ${selectedRecipientIds.length} tasks…` : 'Creating…';
            try {
                const response = await fetch(storeUrl, {
                    method: 'POST',
                    headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' },
                    credentials: 'same-origin',
                    body: new FormData(form),
                });
                const payload = await response.json().catch(() => ({}));
                if (!response.ok) {
                    const validation = payload.errors ? Object.values(payload.errors).flat()[0] : null;
                    throw new Error(validation || payload.message || `Unable to create the collaboration task (HTTP ${response.status}).`);
                }
                if (submitButton) {
                    submitButton.removeAttribute('disabled');
                    submitButton.textContent = originalText;
                }
                form.reset();
                setRecipientValues([]);
                selectedRecipientRole = '';
                selectedRecipientLabel = '';
                selectedAllAgencyAdmins = false;
                clearTarget();
                if (bulkAgencyFlag) bulkAgencyFlag.value = '0';
                closeRecipientDropdown();
                closeTargetDropdown();
                closeModal(false);
                updateTargetOptions(false);
                void refreshDashboard(true);
            } catch (error) {
                setError(error.message || 'Unable to create the collaboration task.');
                if (submitButton) { submitButton.removeAttribute('disabled'); submitButton.textContent = originalText; }
            }
        });

        document.querySelectorAll('[data-collaboration-status]').forEach((select) => {
            select.addEventListener('change', async () => {
                const taskId = select.dataset.taskId;
                const nextStatus = select.value;
                if (!taskId || !statusBaseUrl || !csrf) return;
                select.disabled = true;
                try {
                    const response = await fetch(`${statusBaseUrl}/${encodeURIComponent(taskId)}/status`, {
                        method: 'PATCH',
                        headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' },
                        credentials: 'same-origin',
                        body: JSON.stringify({ status: nextStatus }),
                    });
                    const payload = await response.json().catch(() => ({}));
                    if (!response.ok) throw new Error(payload.message || `Unable to update the task (HTTP ${response.status}).`);
                    select.disabled = false;
                    void refreshDashboard(true);
                } catch (error) {
                    window.notifyUser(error.message || 'Unable to update the task. Your change was not confirmed; please try again.', { title: 'Task was not updated', variant: 'danger', icon: 'fa-solid fa-circle-exclamation' });
                    select.disabled = false;
                }
            });
        });
    };
    const initCollaborationRealtime = () => {
        if (window.__knowurlocalCollaborationSubscribed) return;
        const realtimeRoot = document.querySelector('[data-collaboration-realtime="true"]');
        const echo = window.Echo;
        const adminId = realtimeRoot?.dataset.adminId;

        if (!realtimeRoot || !adminId) {
            return;
        }

        if (!echo) {
            return;
        }

        try {
            window.__knowurlocalCollaborationSubscribed = true;
            echo.private(`admin.${adminId}`)
                .listen('.collaboration.task.updated', (event) => {
                    /*
                     * The server remains authoritative. Refresh the rendered
                     * snapshot so counters, ordering, permissions, and task
                     * state stay synchronized without a full page navigation.
                     */
                    if (event?.task?.id) {
                        window.dispatchEvent(new CustomEvent('collaboration:updated', {
                            detail: event,
                        }));

                        scheduleDashboardRefresh();
                    }
                });
        } catch (error) {
            console.warn('Realtime collaboration is unavailable.', error);
        }
    };

    const initDashboardMetricMotion = () => {
        if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
        const formatter = new Intl.NumberFormat();
        document.querySelectorAll('.dashboard-kpi-copy strong:not([data-no-count-animation]), .dashboard-kpi strong:not([data-no-count-animation])').forEach(node => {
            const raw = (node.textContent || '').trim();
            const target = Number(raw.replace(/[^\d.-]/g, ''));
            if (!raw || !Number.isFinite(target) || target <= 0) return;
            const duration = 650;
            const startAt = performance.now();
            const tick = now => {
                const progress = Math.min(1, (now - startAt) / duration);
                const eased = 1 - Math.pow(1 - progress, 3);
                node.textContent = formatter.format(Math.round(target * eased));
                if (progress < 1) requestAnimationFrame(tick);
            };
            node.textContent = '0';
            requestAnimationFrame(tick);
        });
    };

    const refreshDashboard = async (force = false) => {
        const currentRoot = document.querySelector('[data-live-dashboard="true"]');
        if (!currentRoot || document.hidden) return;
        if (dashboardRefreshInFlight) { dashboardRefreshQueued = true; return; }

        const activeElement = document.activeElement;
        const activeDashboardElement = currentRoot.contains(activeElement)
            && activeElement !== currentRoot
            && !activeElement.closest('[hidden]');
        const shouldDefer = currentRoot.querySelector('.dashboard-collaboration-modal:not([hidden])')
            || currentRoot.querySelector('details[open]')
            || activeDashboardElement;
        if (!force && shouldDefer) {
            dashboardRefreshDeferred = true;
            return;
        }
        dashboardRefreshDeferred = false;

        dashboardRefreshInFlight = true;
        try {
            const response = await fetch(window.location.href, {
                credentials: 'same-origin',
                cache: 'no-store',
                headers: { Accept: 'text/html', 'X-Requested-With': 'XMLHttpRequest' },
            });
            if (!response.ok) throw new Error(`Dashboard refresh failed: ${response.status}`);
            const html = await response.text();
            const refreshedDocument = new DOMParser().parseFromString(html, 'text/html');
            const refreshedRoot = refreshedDocument.querySelector('[data-live-dashboard="true"]');
            if (!refreshedRoot || !currentRoot.isConnected) return;

            currentRoot.replaceWith(refreshedRoot);
            initCollaboration();
        } catch (error) {
            console.warn('Dashboard snapshot could not be refreshed.', error);
        } finally {
            dashboardRefreshInFlight = false;
            if (dashboardRefreshQueued) {
                dashboardRefreshQueued = false;
                window.setTimeout(() => refreshDashboard(), 250);
            }
        }
    };

    const scheduleDashboardRefresh = () => {
        window.clearTimeout(dashboardRefreshTimer);
        dashboardRefreshTimer = window.setTimeout(() => refreshDashboard(), 250);
    };

    const initDashboardRealtime = () => {
        if (window.__knowurlocalDashboardDataSubscribed || !window.Echo) return;
        const root = document.querySelector('[data-live-dashboard="true"]');
        if (!root) return;

        const channelName = root.dataset.dashboardScope === 'agency'
            ? `agency.${root.dataset.dashboardAgencyId}.support-requests`
            : 'admin.support-requests';
        if (!channelName || channelName.endsWith('.undefined')) return;

        try {
            window.__knowurlocalDashboardDataSubscribed = true;
            window.Echo.private(channelName)
                .listen('.support.request.created', scheduleDashboardRefresh)
                .listen('.support.request.updated', scheduleDashboardRefresh);
        } catch (error) {
            console.warn('Dashboard realtime updates are unavailable.', error);
        }
    };

    const initDashboard = () => {
        initCollaborationDocumentEvents();
        initCollaboration();
        initCollaborationRealtime();
        initDashboardRealtime();
        initDashboardMetricMotion();
        window.setInterval(() => refreshDashboard(), 30000);
        document.addEventListener('visibilitychange', () => {
            if (!document.hidden) refreshDashboard();
        });
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initDashboard, { once: true });
    } else {
        initDashboard();
    }

    /*
     * Vite loads Echo as a deferred module while this legacy page script can
     * execute earlier. Listen for Echo's readiness so realtime subscription
     * is not lost because of script execution order.
     */
    window.addEventListener('knowurlocal:echo-ready', () => {
        initCollaborationRealtime();
        initDashboardRealtime();
    }, { once: true });
})();
