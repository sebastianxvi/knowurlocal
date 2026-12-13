(() => {
    'use strict';

    const root = document.querySelector('[data-analytics-root]');
    if (!root) return;

    const endpoint = root.dataset.analyticsUrl;
    const numberFormat = new Intl.NumberFormat();

    const animateInitialMetrics = () => {
        if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
        root.querySelectorAll('[data-metric]').forEach(node => {
            const original = (node.textContent || '').trim();
            const match = original.match(/^([\d,]+)(.*)$/);
            if (!match) return;
            const target = Number(match[1].replace(/,/g, ''));
            if (!Number.isFinite(target) || target <= 0) return;
            const suffix = match[2];
            const started = performance.now();
            const duration = 650;
            node.textContent = `0${suffix}`;
            const tick = now => {
                const progress = Math.min(1, (now - started) / duration);
                const eased = 1 - Math.pow(1 - progress, 3);
                node.textContent = `${numberFormat.format(Math.round(target * eased))}${suffix}`;
                if (progress < 1) requestAnimationFrame(tick);
            };
            requestAnimationFrame(tick);
        });
    };

    let refreshInFlight = false;
    let refreshQueued = false;
    let currentPeriod = root.dataset.analyticsCurrentPeriod || '7d';
    let currentMonth = root.dataset.analyticsCurrentMonth || new Date().toISOString().slice(0, 7);
    let currentAgencyType = root.dataset.analyticsCurrentAgencyType || '';

    const parseJson = (value, fallback) => {
        try { return JSON.parse(value || ''); } catch { return fallback; }
    };

    let state = {
        trend: parseJson(root.dataset.analyticsInitialTrend, []),
        status: parseJson(root.dataset.analyticsInitialStatus, {}),
        methods: parseJson(root.dataset.analyticsInitialChatbotMethods, {}),
        feedback: parseJson(root.dataset.analyticsInitialFeedback, {}),
        evaluationRatings: parseJson(root.dataset.analyticsInitialEvaluationRatings, {}),
        evaluationTrend: parseJson(root.dataset.analyticsInitialEvaluationTrend, []),
    };

    const animateMetric = (node, value) => {
        if (!Number.isFinite(value) || window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            node.textContent = numberFormat.format(value);
            return;
        }
        const start = Number((node.textContent || '0').replace(/[^\d.-]/g, '')) || 0;
        const duration = 650;
        const began = performance.now();
        const tick = now => {
            const progress = Math.min(1, (now - began) / duration);
            const eased = 1 - Math.pow(1 - progress, 3);
            node.textContent = numberFormat.format(Math.round(start + (value - start) * eased));
            if (progress < 1) requestAnimationFrame(tick);
        };
        requestAnimationFrame(tick);
    };
    const setMetric = (name, value) => {
        root.querySelectorAll(`[data-metric="${name}"]`).forEach(node => {
            if (typeof value === 'number') animateMetric(node, value);
            else node.textContent = value ?? '—';
        });
    };

    const setNote = (name, value) => {
        const node = root.querySelector(`[data-metric-note="${name}"]`);
        if (node && value !== undefined && value !== null) node.textContent = value;
    };

    const ensureTooltip = (host) => {
        let tooltip = host.querySelector(':scope > .analytics-chart-tooltip');
        if (!tooltip) {
            tooltip = document.createElement('div');
            tooltip.className = 'analytics-chart-tooltip';
            tooltip.setAttribute('role', 'status');
            tooltip.setAttribute('aria-hidden', 'true');
            host.append(tooltip);
        }
        return tooltip;
    };

    const showTooltip = (host, html, x, y = 12) => {
        const tooltip = ensureTooltip(host);
        tooltip.innerHTML = html;
        const chartWidth = host.clientWidth;
        const halfTooltip = tooltip.offsetWidth / 2;
        const preferredCenter = (x / 100) * chartWidth;
        const center = chartWidth >= tooltip.offsetWidth + 16
            ? Math.max(halfTooltip + 8, Math.min(chartWidth - halfTooltip - 8, preferredCenter))
            : chartWidth / 2;
        tooltip.style.left = `${center}px`;
        tooltip.style.top = `${y}px`;
        tooltip.classList.add('is-visible');
        tooltip.setAttribute('aria-hidden', 'false');
    };

    const hideTooltip = (host) => {
        const tooltip = host.querySelector(':scope > .analytics-chart-tooltip');
        if (!tooltip) return;
        tooltip.classList.remove('is-visible');
        tooltip.setAttribute('aria-hidden', 'true');
    };

    const escapeHtml = (value) => String(value ?? '').replace(/[&<>"']/g, char => ({ '&':'&amp;', '<':'&lt;', '>':'&gt;', '"':'&quot;', "'":'&#039;' }[char]));

    const updateLastUpdated = (iso) => {
        const node = root.querySelector('[data-last-updated]');
        if (!node) return;
        const date = iso ? new Date(iso) : new Date();
        node.innerHTML = `<i class="ph-light ph-check-circle" aria-hidden="true"></i> Updated ${date.toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' })}`;
    };

    const trendGrain = period => period === 'all' || period === '365d' ? 'month' : period === '90d' ? 'week' : 'day';

    const chartTrendBuckets = (trend, period) => {
        if (period === '365d') {
            const byMonth = new Map();
            trend.forEach(item => {
                const key = String(item.date || '').slice(0, 7);
                if (!key) return;
                if (!byMonth.has(key)) {
                    const [year, month] = key.split('-').map(Number);
                    byMonth.set(key, { date:`${key}-01`, label:new Intl.DateTimeFormat(undefined, { month:'short', year:'numeric', timeZone:'UTC' }).format(new Date(Date.UTC(year, month - 1, 1))), submitted:0, answered:0 });
                }
                const bucket = byMonth.get(key);
                bucket.submitted += Number(item.submitted || 0);
                bucket.answered += Number(item.answered || 0);
            });
            return [...byMonth.values()];
        }

        if (period === '90d') {
            const dateLabel = new Intl.DateTimeFormat(undefined, { month:'short', day:'numeric' });
            const parseDate = value => {
                const [year, month, day] = String(value || '').slice(0, 10).split('-').map(Number);
                return new Date(year || 2000, (month || 1) - 1, day || 1);
            };
            const weekly = [];
            for (let start = 0; start < trend.length; start += 7) {
                const rows = trend.slice(start, start + 7);
                const firstDate = parseDate(rows[0]?.date);
                const lastDate = parseDate(rows[rows.length - 1]?.date);
                weekly.push({
                    date: rows[0]?.date,
                    label: `${dateLabel.format(firstDate)}–${dateLabel.format(lastDate)}`,
                    submitted: rows.reduce((sum, item) => sum + Number(item.submitted || 0), 0),
                    answered: rows.reduce((sum, item) => sum + Number(item.answered || 0), 0),
                });
            }
            return weekly;
        }

        return trend;
    };

    const buildTrendChart = (trend, period = currentPeriod) => {
        const host = root.querySelector('[data-trend-chart]');
        if (!host || !Array.isArray(trend)) return;
        host.replaceChildren();
        host.classList.remove('is-empty');
        if (!trend.length) {
            host.classList.add('is-empty');
            host.textContent = 'No request activity is available for this period.';
            return;
        }

        const buckets = chartTrendBuckets(trend, period);
        if (!buckets.some(item => Number(item.submitted || 0) > 0 || Number(item.answered || 0) > 0)) {
            host.classList.add('is-empty');
            host.textContent = 'No request activity is available for this period.';
            return;
        }

        const width = 1000, height = 310;
        const pad = { top:20, right:18, bottom:42, left:48 };
        const innerW = width - pad.left - pad.right, innerH = height - pad.top - pad.bottom;
        const maxValue = Math.max(1, ...buckets.flatMap(item => [Number(item.submitted || 0), Number(item.answered || 0)]));
        const tickStep = Math.max(1, Math.ceil(maxValue / 4));
        const axisMax = Math.ceil(maxValue / tickStep) * tickStep;
        const y = value => pad.top + innerH - (Number(value || 0) / axisMax) * innerH;
        const slotWidth = innerW / buckets.length;
        const groupWidth = Math.min(slotWidth * .74, 48);
        const barGap = Math.min(5, groupWidth * .12);
        const barWidth = Math.max(1, (groupWidth - barGap) / 2);
        const xCenter = index => pad.left + slotWidth * (index + .5);

        const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
        svg.setAttribute('viewBox', `0 0 ${width} ${height}`);
        svg.setAttribute('role', 'group');
        svg.setAttribute('aria-roledescription', 'chart');
        svg.setAttribute('aria-label', `Grouped column chart of requests submitted and citizen-confirmed resolutions by ${trendGrain(period)}`);
        svg.classList.add('analytics-demand-svg');

        for (let value = 0; value <= axisMax; value += tickStep) {
            const line = document.createElementNS('http://www.w3.org/2000/svg', 'line');
            const yy = y(value);
            line.setAttribute('x1', pad.left); line.setAttribute('x2', width - pad.right);
            line.setAttribute('y1', yy); line.setAttribute('y2', yy);
            line.classList.add('demand-grid-line');
            svg.append(line);
            const label = document.createElementNS('http://www.w3.org/2000/svg', 'text');
            label.setAttribute('x', pad.left - 10); label.setAttribute('y', yy + 4); label.setAttribute('text-anchor', 'end'); label.textContent = numberFormat.format(value);
            label.classList.add('demand-axis-label'); svg.append(label);
        }

        const labelEvery = Math.max(1, Math.ceil(buckets.length / 8));
        buckets.forEach((item, index) => {
            const submitted = Number(item.submitted || 0), answered = Number(item.answered || 0);
            const center = xCenter(index), startX = center - groupWidth / 2;
            const group = document.createElementNS('http://www.w3.org/2000/svg', 'g');
            const summary = `${item.label || item.date}. ${numberFormat.format(submitted)} requests submitted; ${numberFormat.format(answered)} citizen-confirmed resolutions.`;
            group.classList.add('demand-bucket'); group.setAttribute('tabindex', '0'); group.setAttribute('role', 'img'); group.setAttribute('aria-label', summary);
            const title = document.createElementNS('http://www.w3.org/2000/svg', 'title'); title.textContent = summary; group.append(title);

            [[submitted, 'submitted', startX], [answered, 'answered', startX + barWidth + barGap]].forEach(([value, series, xPos]) => {
                const rect = document.createElementNS('http://www.w3.org/2000/svg', 'rect');
                const barHeight = Math.max(0, y(0) - y(value));
                rect.setAttribute('x', xPos); rect.setAttribute('y', y(value)); rect.setAttribute('width', barWidth); rect.setAttribute('height', barHeight); rect.setAttribute('rx', Math.min(4, barWidth / 3));
                rect.classList.add('demand-bar', series); group.append(rect);
            });

            const tooltip = `<strong>${escapeHtml(item.label || item.date)}</strong><span>Submitted <b>${numberFormat.format(submitted)}</b></span><span>Resolved <b>${numberFormat.format(answered)}</b></span>`;
            const show = () => showTooltip(host, tooltip, (center / width) * 100, 12);
            group.addEventListener('mouseenter', show); group.addEventListener('focus', show);
            group.addEventListener('mouseleave', () => hideTooltip(host)); group.addEventListener('blur', () => hideTooltip(host));
            svg.append(group);

            if (index % labelEvery === 0 || index === buckets.length - 1) {
                const label = document.createElementNS('http://www.w3.org/2000/svg', 'text');
                label.setAttribute('x', center); label.setAttribute('y', height - 12); label.setAttribute('text-anchor', 'middle');
                label.textContent = item.label || ''; label.classList.add('demand-date-label'); svg.append(label);
            }
        });

        host.append(svg);
    };

    const polarPoint = (cx, cy, radius, angle) => [cx + radius * Math.cos(angle), cy + radius * Math.sin(angle)];
    const arcPath = (cx, cy, outer, inner, start, end) => {
        const [x1, y1] = polarPoint(cx, cy, outer, start);
        const [x2, y2] = polarPoint(cx, cy, outer, end);
        const [x3, y3] = polarPoint(cx, cy, inner, end);
        const [x4, y4] = polarPoint(cx, cy, inner, start);
        const large = end - start > Math.PI ? 1 : 0;
        return `M ${x1} ${y1} A ${outer} ${outer} 0 ${large} 1 ${x2} ${y2} L ${x3} ${y3} A ${inner} ${inner} 0 ${large} 0 ${x4} ${y4} Z`;
    };

    const buildDonut = (host, entries, centerLabel, centerValue) => {
        if (!host) return;
        host.replaceChildren();
        const total = entries.reduce((sum, item) => sum + Number(item.value || 0), 0);
        if (!total) {
            host.classList.add('is-empty');
            host.innerHTML = '<span>No data</span>';
            return;
        }
        host.classList.remove('is-empty');
        const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
        svg.setAttribute('viewBox', '0 0 200 200'); svg.classList.add('analytics-donut-svg');
        let angle = -Math.PI / 2;
        entries.forEach(entry => {
            const value = Number(entry.value || 0);
            if (!value) return;
            const end = angle + (value / total) * Math.PI * 2;
            const path = document.createElementNS('http://www.w3.org/2000/svg', 'path');
            path.setAttribute('d', arcPath(100, 100, 78, 55, angle, end));
            path.classList.add('donut-segment', entry.className);
            path.setAttribute('tabindex', '0');
            const share = Math.round((value / total) * 100);
            path.addEventListener('mouseenter', () => showTooltip(host, `<strong>${escapeHtml(entry.label)}</strong><span>${numberFormat.format(value)} requests</span><em>${share}% of total</em>`, 50, 0));
            path.addEventListener('focus', () => showTooltip(host, `<strong>${escapeHtml(entry.label)}</strong><span>${numberFormat.format(value)} requests</span><em>${share}% of total</em>`, 50, 0));
            path.addEventListener('mouseleave', () => hideTooltip(host));
            path.addEventListener('blur', () => hideTooltip(host));
            svg.append(path);
            angle = end;
        });
        const center = document.createElementNS('http://www.w3.org/2000/svg', 'g');
        const value = document.createElementNS('http://www.w3.org/2000/svg', 'text'); value.setAttribute('x','100'); value.setAttribute('y','96'); value.setAttribute('text-anchor','middle'); value.classList.add('donut-center-value'); value.textContent = centerValue;
        const label = document.createElementNS('http://www.w3.org/2000/svg', 'text'); label.setAttribute('x','100'); label.setAttribute('y','116'); label.setAttribute('text-anchor','middle'); label.classList.add('donut-center-label'); label.textContent = centerLabel;
        center.append(value, label); svg.append(center); host.append(svg);
    };

    const renderStatus = (status) => {
        const entries = [
            { key:'pending', label:'Pending', className:'pending' },
            { key:'awaiting_confirmation', label:'Waiting for confirmation', className:'confirmation' },
            { key:'needs_follow_up', label:'Needs follow-up', className:'followup' },
            { key:'answered', label:'Answered', className:'answered' },
        ].map(item => ({ ...item, value:Number(status[item.key] || 0) }));
        entries.forEach(item => setMetric(`status_${item.key}`, item.value));
        root.querySelectorAll('[data-status]').forEach(node => { node.textContent = numberFormat.format(Number(status[node.dataset.status] || 0)); });
        const total = entries.reduce((sum, item) => sum + item.value, 0);
        buildDonut(root.querySelector('[data-status-chart]'), entries, 'requests', numberFormat.format(total));
    };

    const renderVisibility = (metrics) => {
        const answered = Number(metrics.answered_inquiries || 0);
        const seen = Number(metrics.seen_answers || 0);
        const unseen = Number(metrics.unseen_answers || 0);
        const rate = answered ? Math.round((seen / answered) * 100) : 0;
        root.querySelector('[data-visibility-rate]')?.replaceChildren(document.createTextNode(`${rate}%`));
        root.querySelector('[data-visibility-note]')?.replaceChildren(document.createTextNode(`${numberFormat.format(seen)} opened · ${numberFormat.format(unseen)} still waiting`));
        const ring = root.querySelector('[data-visibility-ring]'); if (ring) ring.style.setProperty('--value', `${rate}%`);
        const opened = root.querySelector('[data-visibility-opened]'); if (opened) opened.style.width = `${answered ? Math.min(100, (seen / answered) * 100) : 0}%`;
        const unopened = root.querySelector('[data-visibility-unopened]'); if (unopened) unopened.style.width = `${answered ? Math.min(100, (unseen / answered) * 100) : 0}%`;
    };

    const renderMethods = (methods) => {
        const host = root.querySelector('[data-chatbot-method-chart]'); if (!host) return;
        host.replaceChildren();
        const methodGroups = {
            ai_semantic: {
                label:'AI semantic match',
                className:'semantic',
                description:'The AI selected an FAQ based on the meaning of the question. Cached results and older AI or semantic labels are included.'
            },
            fallback: {
                label:'Fallback match',
                className:'similarity',
                description:'Used when AI is unavailable, returns no safe FAQ, or fallback-only mode is enabled. It compares the question with saved FAQ questions and keywords, allowing similar phrasing and small typos. Older similarity and fallback labels are included.'
            },
            exact_match: {
                label:'Exact question match',
                className:'other',
                description:'The question matched an English or Filipino FAQ question after case, spacing, and punctuation normalization. This includes the older exact recovery and canonical question labels.'
            },
            legacy_rule: {
                label:'Rule-based match (legacy)',
                className:'other',
                description:'This FAQ was selected by an older rule-based matcher that is no longer used by the current FAQ service.'
            },
            not_recorded: {
                label:'Method not recorded',
                className:'other',
                description:'The conversation returned an FAQ answer, but its matching method was not saved.'
            },
            other_method: {
                label:'Other recorded labels',
                className:'other',
                description:'Saved method names that do not match the known AI, fallback, exact, or rule-based methods are combined here.'
            },
        };
        const aliases = {
            ai_semantic: ['ai-semantic', 'ai-semantic-cache', 'semantic', 'semantic-match', 'ai'],
            fallback: ['dynamic-local-fallback', 'dynamic-local-fallback-only', 'local-fallback', 'local-fallback-only', 'fallback', 'similarity', 'similarity-match'],
            exact_match: ['exact', 'exact-match', 'exact-recovery', 'canonical-question-match', 'canonical-match'],
            legacy_rule: ['rule', 'rule-based', 'rule-based-match'],
            not_recorded: ['', 'not-recorded', 'notrecorded'],
            other_method: ['other-method', 'other-legacy-methods'],
        };
        const grouped = Object.fromEntries(Object.keys(methodGroups).map(key => [key, 0]));
        Object.entries(methods || {}).forEach(([key, rawValue]) => {
            const value = Number(rawValue || 0);
            if (!Number.isFinite(value) || value <= 0) return;
            const normalized = String(key).trim().toLowerCase().replace(/[_\s]+/g, '-');
            const group = Object.keys(aliases).find(name => aliases[name].includes(normalized)) || 'other_method';
            grouped[group] += value;
        });
        const entries = Object.entries(methodGroups)
            .map(([key, details]) => ({ key, value:grouped[key], ...details }))
            .filter(entry => entry.value > 0);
        const total = entries.reduce((sum, item) => sum + item.value, 0);
        if (!total) { host.innerHTML = '<div class="analytics-empty">No FAQ matching data has been recorded yet.</div>'; return; }
        entries.forEach(entry => {
            const row = document.createElement('div'); row.className = 'analytics-method-row';
            const share = Math.round((entry.value / total) * 100);
            row.dataset.tooltip = `${entry.label}: ${entry.description} Used ${numberFormat.format(entry.value)} times (${share}% of recorded FAQ matches).`;
            row.setAttribute('aria-label', row.dataset.tooltip);
            const labelLine = document.createElement('div'); labelLine.className = 'method-label';
            const label = document.createElement('span');
            const dot = document.createElement('i'); dot.className = `legend-dot ${entry.className}`;
            label.append(dot, document.createTextNode(entry.label));
            const count = document.createElement('b'); count.textContent = numberFormat.format(entry.value);
            labelLine.append(label, count);
            const track = document.createElement('i'); track.className = 'method-track';
            const fill = document.createElement('em'); fill.className = entry.className; fill.style.width = `${(entry.value / total) * 100}%`;
            track.append(fill); row.append(labelLine, track);
            row.addEventListener('mouseenter', () => showTooltip(host, `<strong>${escapeHtml(entry.label)}</strong><span>${numberFormat.format(entry.value)} FAQ matches (${share}%)</span><em>${escapeHtml(entry.description)}</em>`, 70, 0));
            row.addEventListener('mouseleave', () => hideTooltip(host));
            row.addEventListener('focus', () => showTooltip(host, `<strong>${escapeHtml(entry.label)}</strong><span>${numberFormat.format(entry.value)} FAQ matches (${share}%)</span><em>${escapeHtml(entry.description)}</em>`, 70, 0));
            row.addEventListener('blur', () => hideTooltip(host));
            row.tabIndex = 0;
            host.append(row);
        });
    };

    const renderFeedback = (feedback) => {
        const helpful = Number(feedback.helpful || 0); const notHelpful = Number(feedback.not_helpful || 0); const total = helpful + notHelpful;
        buildDonut(root.querySelector('[data-feedback-chart]'), [
            { label:'Helpful', value:helpful, className:'helpful' },
            { label:'Not helpful', value:notHelpful, className:'not-helpful' },
        ], 'ratings', numberFormat.format(total));
    };

    const renderList = (selector, items, emptyText, subtitle) => {
        const list = root.querySelector(selector); if (!list) return;
        list.replaceChildren();
        if (!Array.isArray(items) || !items.length) { const empty = document.createElement('div'); empty.className = 'analytics-empty'; empty.textContent = emptyText; list.append(empty); return; }
        items.forEach((item, index) => {
            const row = document.createElement('div'); row.className = 'analytics-list-item';
            const name = item.name || item.question || 'Unavailable';
            const secondary = item.agency || subtitle;
            const count = Number(item.count || 0);
            row.dataset.tooltip = `${name}: ${numberFormat.format(count)} ${subtitle.toLowerCase()}.`;
            row.innerHTML = `<span class="list-rank">${index + 1}</span><div><strong></strong><small></small></div><b>${numberFormat.format(count)}</b>`;
            row.querySelector('strong').textContent = name; row.querySelector('small').textContent = secondary; list.append(row);
        });
    };

    const renderEvaluationRatings = distribution => {
        const host = root.querySelector('[data-evaluation-rating-chart]');
        if (!host) return;
        host.replaceChildren();
        const values = distribution || {};
        const total = Object.values(values).reduce((sum, value) => sum + Number(value || 0), 0);
        if (total === 0) {
            host.textContent = 'No published evaluations were received during this period.';
            return;
        }
        [5, 4, 3, 2, 1].forEach(rating => {
            const count = Number(values[rating] || 0);
            const row = document.createElement('div');
            row.className = 'analytics-rating-row';
            const label = document.createElement('span');
            label.textContent = `${rating} ★`;
            const track = document.createElement('i');
            track.className = 'analytics-rating-track';
            const fill = document.createElement('em');
            fill.style.width = `${total ? (count / total) * 100 : 0}%`;
            track.append(fill);
            const amount = document.createElement('b');
            amount.textContent = numberFormat.format(count);
            row.append(label, track, amount);
            row.title = `${count} published evaluations rated ${rating} out of 5`;
            host.append(row);
        });
    };

    const renderSupportAgencies = (items) => {
        const list = root.querySelector('[data-support-agencies]'); if (!list) return;
        list.replaceChildren();
        if (!Array.isArray(items) || !items.length) { list.innerHTML = '<div class="analytics-empty">No agency-linked support requests have been recorded yet.</div>'; return; }
        const max = Math.max(1, ...items.map(item => Number(item.count || 0)));
        items.forEach((item, index) => {
            const count = Number(item.count || 0); const row = document.createElement('div'); row.className = 'analytics-ranking-bar';
            row.dataset.tooltip = `${numberFormat.format(count)} support requests linked to ${item.name || 'Unassigned agency'}.`;
            row.innerHTML = `<div class="rank-label"><span>${index + 1}</span><strong></strong><b>${numberFormat.format(count)}</b></div><i><em style="width:${(count / max) * 100}%"></em></i>`;
            row.querySelector('strong').textContent = item.name || 'Unassigned agency'; list.append(row);
        });
    };

    const setPeriodControls = (period, month) => {
        currentPeriod = period || currentPeriod; currentMonth = month || currentMonth;
        root.querySelectorAll('[data-analytics-period]').forEach(button => {
            const active = button.dataset.analyticsPeriod === currentPeriod; button.classList.toggle('is-active', active); button.setAttribute('aria-selected', active ? 'true' : 'false');
        });
        const picker = root.querySelector('[data-analytics-month]');
        if (picker) { picker.value = currentMonth; picker.closest('.analytics-month-picker')?.classList.toggle('is-visible', currentPeriod === 'month'); }
    };

    const setTrendLabels = payload => {
        const label = payload.period_label || (currentPeriod === 'month' ? currentMonth : ({'30d':'30 days','90d':'90 days','365d':'12 months','all':'All time'}[currentPeriod] || '7 days'));
        const grain = trendGrain(currentPeriod);
        const description = root.querySelector('[data-trend-description]'); if (description) description.textContent = `Requests submitted and citizen-confirmed resolutions by ${grain} during ${label}.`;
        const hint = root.querySelector('[data-trend-hint]'); if (hint) hint.textContent = `Hover or focus a bar to compare ${grain} totals`;
    };

    const renderAgencyComparison = items => {
        const body = root.querySelector('[data-agency-comparison]');
        if (!body) return;
        body.replaceChildren();
        if (!Array.isArray(items) || !items.length) {
            const row = document.createElement('tr');
            const cell = document.createElement('td');
            cell.colSpan = 5;
            cell.className = 'analytics-empty';
            cell.textContent = 'No published evaluations were recorded for this period and agency type.';
            row.append(cell); body.append(row); return;
        }
        items.forEach(item => {
            const row = document.createElement('tr');
            [item.name || 'Agency', item.type || 'Unclassified',
                `${Number(item.average_rating || 0).toFixed(1)} / 5`,
                numberFormat.format(Number(item.evaluation_count || 0)),
                `${Number(item.response_rate || 0)}%`].forEach((value, index) => {
                const cell = document.createElement('td');
                cell.textContent = value;
                if (index === 3 && Number(item.evaluation_count || 0) < 10) {
                    const note = document.createElement('small');
                    note.className = 'analytics-small-sample';
                    note.textContent = 'Small sample';
                    cell.append(document.createTextNode(' '), note);
                }
                if (index === 2) { const strong = document.createElement('strong'); strong.textContent = value; cell.replaceChildren(strong); }
                row.append(cell);
            });
            body.append(row);
        });
    };

    const renderEvaluationTrend = items => {
        const host = root.querySelector('[data-evaluation-trend-chart]');
        if (!host) return;
        host.replaceChildren();
        if (!Array.isArray(items) || !items.some(item => item.average !== null && item.average !== undefined)) {
            const empty = document.createElement('div');
            empty.className = 'analytics-empty';
            empty.textContent = 'Not enough published evaluations to show a rating trend for this period.';
            host.append(empty);
            return;
        }
        const ns = 'http://www.w3.org/2000/svg';
        const width = 1000, height = 190;
        const pad = { top: 18, right: 24, bottom: 34, left: 42 };
        const innerW = width - pad.left - pad.right, innerH = height - pad.top - pad.bottom;
        const x = index => pad.left + (items.length <= 1 ? innerW / 2 : index / (items.length - 1) * innerW);
        const y = value => pad.top + ((5 - Number(value)) / 4) * innerH;
        const svg = document.createElementNS(ns, 'svg');
        svg.setAttribute('viewBox', `0 0 ${width} ${height}`);
        svg.setAttribute('role', 'img');
        svg.setAttribute('aria-label', 'Average published evaluation rating over the selected period');
        svg.classList.add('analytics-rating-trend-svg');
        [1, 3, 5].forEach(value => {
            const line = document.createElementNS(ns, 'line');
            line.setAttribute('x1', pad.left); line.setAttribute('x2', width - pad.right);
            line.setAttribute('y1', y(value)); line.setAttribute('y2', y(value));
            line.setAttribute('class', 'analytics-rating-gridline'); svg.append(line);
            const label = document.createElementNS(ns, 'text');
            label.setAttribute('x', 4); label.setAttribute('y', y(value) + 4);
            label.setAttribute('class', 'analytics-rating-axis-label'); label.textContent = `${value}★`; svg.append(label);
        });
        let segment = [];
        const flushSegment = () => {
            if (segment.length > 1) {
                const path = document.createElementNS(ns, 'path');
                path.setAttribute('d', segment.map((point, i) => `${i ? 'L' : 'M'} ${point.x} ${point.y}`).join(' '));
                path.setAttribute('class', 'analytics-rating-trend-line'); svg.append(path);
            }
            segment = [];
        };
        items.forEach((item, index) => {
            if (item.average === null || item.average === undefined) { flushSegment(); return; }
            const point = { x: x(index), y: y(item.average) };
            segment.push(point);
            const circle = document.createElementNS(ns, 'circle');
            circle.setAttribute('cx', point.x); circle.setAttribute('cy', point.y); circle.setAttribute('r', items.length > 90 ? 2.2 : 3.8);
            circle.setAttribute('class', 'analytics-rating-trend-point');
            circle.setAttribute('tabindex', '0');
            const pointDescription = `${item.label}: ${Number(item.average).toFixed(2)} / 5 (${numberFormat.format(Number(item.count || 0))} evaluations)`;
            circle.setAttribute('aria-label', pointDescription);
            const title = document.createElementNS(ns, 'title');
            title.textContent = pointDescription;
            circle.append(title); svg.append(circle);
        });
        flushSegment();
        [0, Math.floor((items.length - 1) / 2), items.length - 1].filter((v, i, a) => a.indexOf(v) === i).forEach(index => {
            if (!items[index]) return;
            const label = document.createElementNS(ns, 'text');
            label.setAttribute('x', x(index)); label.setAttribute('y', height - 8);
            label.setAttribute('text-anchor', index === 0 ? 'start' : index === items.length - 1 ? 'end' : 'middle');
            label.setAttribute('class', 'analytics-rating-axis-label'); label.textContent = items[index].label;
            svg.append(label);
        });
        host.append(svg);
    };

    const applyPayload = payload => {
        const m = payload.metrics || {};
        state.trend = payload.trend || [];
        state.status = payload.status_counts || {};
        state.methods = payload.chatbot_match_methods || {};
        state.feedback = payload.feedback_breakdown || {};
        state.evaluationRatings = payload.evaluation_rating_distribution || {};
        state.evaluationTrend = payload.evaluation_trend || [];
        currentAgencyType = payload.selected_agency_type == null ? '' : String(payload.selected_agency_type);
        setPeriodControls(payload.period || currentPeriod, payload.selected_month || currentMonth);
        setTrendLabels(payload);
        const ratingPeriodLabel = root.querySelector('[data-evaluation-trend-period-label]'); if (ratingPeriodLabel) ratingPeriodLabel.textContent = `${currentPeriod === 'all' ? 'Monthly' : 'Daily'} average · published evaluations only`;
        const typeFilter = root.querySelector('[data-agency-type-filter]'); if (typeFilter) typeFilter.value = currentAgencyType;
        renderAgencyComparison(payload.agency_comparison || []);
        const satisfactionDescription = root.querySelector('.analytics-satisfaction-panel .analytics-panel-head p');
        if (satisfactionDescription) satisfactionDescription.textContent = `Published evaluations received during ${payload.period_label || currentPeriod} across all registered agencies.`;
        Object.entries(m).forEach(([key, value]) => setMetric(key, value));
        setMetric('response_rate', `${m.response_rate ?? 0}%`);
        setMetric('faq_answer_rate', `${m.faq_answer_rate ?? 0}%`);
        setMetric('fallback_rate', `${m.fallback_rate ?? 0}%`);
        setMetric('evaluation_period_average', m.evaluation_period_average === null || m.evaluation_period_average === undefined ? '—' : `${Number(m.evaluation_period_average).toFixed(1)} / 5`);
        setMetric('evaluation_period_response_rate', `${m.evaluation_period_response_rate ?? 0}%`);
        setNote('response_rate', `${numberFormat.format(m.answered_inquiries || 0)} of ${numberFormat.format(m.total_inquiries || 0)} requests are answered`);
        setNote('faq_answer_rate', `${numberFormat.format(m.faq_answered || 0)} FAQ answers from ${numberFormat.format(m.knowledge_questions || 0)} FAQ lookups`);
        setNote('fallback_rate', `${numberFormat.format(m.fallback_questions || 0)} of ${numberFormat.format(m.knowledge_questions || 0)} FAQ lookups had no verified answer`);
        setNote('complete_agencies', `of ${numberFormat.format(m.total_agencies || 0)} active agencies`);
        setNote('incomplete_faqs', `${numberFormat.format(m.complete_faqs || 0)} complete of ${numberFormat.format(m.total_faqs || 0)}`);
        buildTrendChart(state.trend);
        renderEvaluationRatings(state.evaluationRatings);
        renderEvaluationTrend(state.evaluationTrend);
        renderStatus(state.status);
        renderVisibility(m);
        renderMethods(state.methods);
        renderFeedback(state.feedback);
        renderSupportAgencies(payload.support_agencies || []);
        renderList('[data-popular-faqs]', payload.popular_faqs, 'No FAQ usage has been recorded yet.', 'FAQ selections');
        renderList('[data-popular-agencies]', payload.popular_agencies, 'No agency-related chatbot questions have been recorded yet.', 'Chatbot questions');
        const agencyHealth = root.querySelector('[data-health="agencies"]'); if (agencyHealth) agencyHealth.textContent = `${m.total_agencies ? Math.round((m.complete_agencies / m.total_agencies) * 100) : 0}%`;
        const faqHealth = root.querySelector('[data-health="faqs"]'); if (faqHealth) faqHealth.textContent = `${m.total_faqs ? Math.round((m.complete_faqs / m.total_faqs) * 100) : 0}%`;
        const collab = root.querySelector('[data-health="collaboration"]'); if (collab) collab.textContent = `${numberFormat.format(m.collaboration_overdue || 0)} overdue`;
        updateLastUpdated(payload.updated_at);
    };

    const loadPeriod = async (background = false) => {
        if (!endpoint) return;
        if (refreshInFlight) { refreshQueued = true; return; }
        refreshInFlight = true;
        const requestedPeriod = currentPeriod;
        const requestedMonth = currentMonth;
        const requestedAgencyType = currentAgencyType;
        if (!background) root.classList.add('is-loading');
        try {
            const url = new URL(endpoint, window.location.origin); url.searchParams.set('period', requestedPeriod);
            if (requestedPeriod === 'month') url.searchParams.set('month', requestedMonth); else url.searchParams.delete('month');
            if (requestedAgencyType) url.searchParams.set('agency_type', requestedAgencyType); else url.searchParams.delete('agency_type');
            const response = await fetch(url.toString(), { headers: { Accept:'application/json', 'X-Requested-With':'XMLHttpRequest' }, credentials:'same-origin', cache:'no-store' });
            if (!response.ok) throw new Error(`Analytics period load failed: ${response.status}`);
            const payload = await response.json();
            // Ignore stale responses if the administrator changed the period
            // while this request was still in flight.
            if (requestedPeriod !== currentPeriod || (requestedPeriod === 'month' && requestedMonth !== currentMonth) || requestedAgencyType !== currentAgencyType) return;
            applyPayload(payload);
        } catch (error) {
            console.warn('Analytics period refresh is unavailable.', error);
        } finally {
            refreshInFlight = false;
            if (!background) root.classList.remove('is-loading');
            if (refreshQueued) { refreshQueued = false; loadPeriod(); }
        }
    };

    let realtimeSubscribed = false;
    const subscribeToSupportUpdates = () => {
        const channelName = root.dataset.analyticsChannel;
        if (realtimeSubscribed || !channelName || !window.Echo) return;
        try {
            window.Echo.private(channelName)
                .listen('.support.request.created', () => loadPeriod(true))
                .listen('.support.request.updated', () => loadPeriod(true));
            realtimeSubscribed = true;
        } catch (error) {
            console.warn('Analytics realtime updates are unavailable.', error);
        }
    };

    root.querySelectorAll('[data-analytics-period]').forEach(button => button.addEventListener('click', () => {
        const next = button.dataset.analyticsPeriod; if (!next || next === currentPeriod) return; currentPeriod = next; setPeriodControls(currentPeriod, currentMonth); loadPeriod();
    }));
    root.querySelector('[data-analytics-month]')?.addEventListener('change', event => { currentMonth = event.target.value; currentPeriod = 'month'; setPeriodControls(currentPeriod, currentMonth); loadPeriod(); });
    root.querySelector('[data-agency-type-filter]')?.addEventListener('change', event => { currentAgencyType = event.target.value || ''; loadPeriod(); });

    // Tooltips for every metric/list card use the same accessible interaction model.
    root.querySelectorAll('[data-tooltip]').forEach(node => {
        const tip = node.dataset.tooltip; if (!tip) return;
        node.addEventListener('mouseenter', () => node.setAttribute('aria-label', tip));
        node.addEventListener('focus', () => node.setAttribute('aria-label', tip));
    });

    animateInitialMetrics();
    setPeriodControls(currentPeriod, currentMonth);
    setTrendLabels({ period_label: root.dataset.analyticsPeriodLabel });
    buildTrendChart(state.trend);
    renderEvaluationRatings(state.evaluationRatings);
    renderEvaluationTrend(state.evaluationTrend);
    renderAgencyComparison(parseJson(root.dataset.analyticsInitialAgencyComparison, []));
    renderStatus(state.status);
    renderMethods(state.methods);
    renderFeedback(state.feedback);

    window.addEventListener('knowurlocal:echo-ready', subscribeToSupportUpdates, { once: true });
    subscribeToSupportUpdates();
    window.setInterval(() => {
        if (!document.hidden) loadPeriod(true);
    }, 30000);
    document.addEventListener('visibilitychange', () => {
        if (!document.hidden) loadPeriod(true);
    });
})();
