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

    let period = root.dataset.analyticsCurrentPeriod || '7d';
    let month = root.dataset.analyticsCurrentMonth || new Date().toISOString().slice(0, 7);
    let trend = JSON.parse(root.dataset.analyticsInitialTrend || '[]');
    let metrics = JSON.parse(root.dataset.analyticsInitialMetrics || '{}');
    let evaluationRatings = JSON.parse(root.dataset.analyticsInitialEvaluationRatings || '{}');
    let evaluationTrend = JSON.parse(root.dataset.analyticsInitialEvaluationTrend || '[]');
    let loading = false;
    let refreshQueued = false;
    let realtimeSubscribed = false;

    const setPeriodControls = () => {
        root.querySelectorAll('[data-analytics-period]').forEach(button => {
            const active = button.dataset.analyticsPeriod === period;
            button.classList.toggle('is-active', active);
            button.setAttribute('aria-selected', active ? 'true' : 'false');
        });
        const picker = root.querySelector('[data-analytics-month]');
        if (picker) {
            picker.value = month;
            picker.closest('.analytics-month-picker')?.classList.toggle('is-visible', period === 'month');
        }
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
    const setMetric = (key, value) => {
        root.querySelectorAll(`[data-metric="${key}"]`).forEach(node => {
            if (typeof value === 'number') animateMetric(node, value);
            else node.textContent = String(value ?? '—');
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
        const width = 1000, height = 190, pad = { top: 18, right: 24, bottom: 34, left: 42 };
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
        const flush = () => {
            if (segment.length > 1) {
                const path = document.createElementNS(ns, 'path');
                path.setAttribute('d', segment.map((point, i) => `${i ? 'L' : 'M'} ${point.x} ${point.y}`).join(' '));
                path.setAttribute('class', 'analytics-rating-trend-line'); svg.append(path);
            }
            segment = [];
        };
        items.forEach((item, index) => {
            if (item.average === null || item.average === undefined) { flush(); return; }
            const point = { x: x(index), y: y(item.average) }; segment.push(point);
            const circle = document.createElementNS(ns, 'circle');
            circle.setAttribute('cx', point.x); circle.setAttribute('cy', point.y);
            circle.setAttribute('r', items.length > 90 ? 2.2 : 3.8);
            circle.setAttribute('class', 'analytics-rating-trend-point');
            circle.setAttribute('tabindex', '0');
            const pointDescription = `${item.label}: ${Number(item.average).toFixed(2)} / 5 (${numberFormat.format(Number(item.count || 0))} evaluations)`;
            circle.setAttribute('aria-label', pointDescription);
            const title = document.createElementNS(ns, 'title');
            title.textContent = pointDescription;
            circle.append(title); svg.append(circle);
        });
        flush();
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

    const renderStatusCounts = counts => {
        const values = counts || {};
        const total = Number(metrics.total || 0);
        root.querySelectorAll('[data-agency-status-row]').forEach(row => {
            const key = row.dataset.agencyStatusRow;
            const amount = Number(values[key] || 0);
            const percentage = total > 0 ? Math.round((amount / total) * 100) : 0;
            const countNode = row.querySelector('[data-agency-status-count]');
            const fillNode = row.querySelector('[data-agency-status-fill]');
            const percentageNode = row.querySelector('[data-agency-status-percent]');
            if (countNode) countNode.textContent = numberFormat.format(amount);
            if (fillNode) fillNode.style.width = `${total > 0 ? Math.min(100, (amount / total) * 100) : 0}%`;
            if (percentageNode) percentageNode.textContent = `${percentage}%`;
        });
    };

    const renderFaqOpportunities = items => {
        const host = root.querySelector('[data-faq-opportunities]');
        if (!host) return;
        host.replaceChildren();
        if (!Array.isArray(items) || items.length === 0) {
            const empty = document.createElement('div');
            empty.className = 'analytics-empty';
            empty.textContent = 'No repeated question patterns yet.';
            host.append(empty);
            return;
        }
        items.forEach(item => {
            const opportunity = document.createElement('div');
            opportunity.className = 'agency-faq-opportunity';
            const copy = document.createElement('div');
            const question = document.createElement('strong');
            question.textContent = String(item.question || 'Question pattern');
            const count = Number(item.count || 0);
            const note = document.createElement('small');
            note.textContent = `${numberFormat.format(count)} related requests`;
            const badge = document.createElement('span');
            badge.textContent = count >= 3 ? 'High repeat' : 'Review';
            copy.append(question, note);
            opportunity.append(copy, badge);
            host.append(opportunity);
        });
    };

    const trendGrain = selectedPeriod => selectedPeriod === 'all' || selectedPeriod === '365d' ? 'month' : selectedPeriod === '90d' ? 'week' : 'day';

    const chartTrendBuckets = (items, selectedPeriod) => {
        if (selectedPeriod === '365d') {
            const byMonth = new Map();
            items.forEach(item => {
                const key = String(item.date || '').slice(0, 7);
                if (!key) return;
                if (!byMonth.has(key)) {
                    const [year, monthNumber] = key.split('-').map(Number);
                    const date = new Date(Date.UTC(year, monthNumber - 1, 1));
                    byMonth.set(key, {
                        date: `${key}-01`,
                        label: new Intl.DateTimeFormat(undefined, { month: 'short', year: 'numeric', timeZone: 'UTC' }).format(date),
                        submitted: 0,
                        answered: 0,
                    });
                }
                const bucket = byMonth.get(key);
                bucket.submitted += Number(item.submitted || 0);
                bucket.answered += Number(item.answered || 0);
            });
            return [...byMonth.values()];
        }

        if (selectedPeriod === '90d') {
            const dateLabel = new Intl.DateTimeFormat(undefined, { month: 'short', day: 'numeric' });
            const parseDate = value => {
                const [year, monthNumber, day] = String(value || '').slice(0, 10).split('-').map(Number);
                return new Date(year || 2000, (monthNumber || 1) - 1, day || 1);
            };
            const weekly = [];
            for (let start = 0; start < items.length; start += 7) {
                const rows = items.slice(start, start + 7);
                weekly.push({
                    date: rows[0]?.date,
                    label: `${dateLabel.format(parseDate(rows[0]?.date))} - ${dateLabel.format(parseDate(rows[rows.length - 1]?.date))}`,
                    submitted: rows.reduce((sum, item) => sum + Number(item.submitted || 0), 0),
                    answered: rows.reduce((sum, item) => sum + Number(item.answered || 0), 0),
                });
            }
            return weekly;
        }

        return items;
    };

    const ensureTrendTooltip = host => {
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

    const showTrendTooltip = (host, bucket, submitted, answered, x) => {
        const tooltip = ensureTrendTooltip(host);
        tooltip.replaceChildren();
        const title = document.createElement('strong');
        title.textContent = bucket.label || bucket.date || 'Selected period';
        tooltip.append(title);
        [['Submitted', submitted], ['Resolved', answered]].forEach(([label, value]) => {
            const row = document.createElement('span');
            const amount = document.createElement('b');
            row.append(document.createTextNode(label), amount);
            amount.textContent = numberFormat.format(value);
            tooltip.append(row);
        });
        const chartWidth = host.clientWidth;
        const halfTooltip = tooltip.offsetWidth / 2;
        const preferredCenter = (x / 100) * chartWidth;
        const center = chartWidth >= tooltip.offsetWidth + 16
            ? Math.max(halfTooltip + 8, Math.min(chartWidth - halfTooltip - 8, preferredCenter))
            : chartWidth / 2;
        tooltip.style.left = `${center}px`;
        tooltip.style.top = '12px';
        tooltip.classList.add('is-visible');
        tooltip.setAttribute('aria-hidden', 'false');
    };

    const hideTrendTooltip = host => {
        const tooltip = host.querySelector(':scope > .analytics-chart-tooltip');
        if (!tooltip) return;
        tooltip.classList.remove('is-visible');
        tooltip.setAttribute('aria-hidden', 'true');
    };

    const renderTrend = () => {
        const host = root.querySelector('[data-trend-chart]');
        if (!host) return;
        host.replaceChildren();
        host.classList.remove('is-empty');
        if (!Array.isArray(trend) || trend.length === 0) {
            host.classList.add('is-empty');
            host.textContent = 'No request activity is available for this period.';
            return;
        }

        const buckets = chartTrendBuckets(trend, period);
        if (!buckets.length || !buckets.some(item => Number(item.submitted || 0) > 0 || Number(item.answered || 0) > 0)) {
            host.classList.add('is-empty');
            host.textContent = 'No request activity is available for this period.';
            return;
        }

        const width = 1000, height = 310;
        const pad = { top: 20, right: 18, bottom: 42, left: 48 };
        const innerW = width - pad.left - pad.right, innerH = height - pad.top - pad.bottom;
        const maxValue = Math.max(1, ...buckets.flatMap(item => [Number(item.submitted || 0), Number(item.answered || 0)]));
        const tickStep = Math.max(1, Math.ceil(maxValue / 4));
        const axisMax = Math.ceil(maxValue / tickStep) * tickStep;
        const y = value => pad.top + innerH - Number(value || 0) / axisMax * innerH;
        const slotWidth = innerW / buckets.length;
        const groupWidth = Math.min(slotWidth * .74, 48);
        const barGap = Math.min(5, groupWidth * .12);
        const barWidth = Math.max(1, (groupWidth - barGap) / 2);
        const xCenter = index => pad.left + slotWidth * (index + .5);
        const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
        svg.setAttribute('viewBox', `0 0 ${width} ${height}`);
        svg.setAttribute('role', 'group');
        svg.setAttribute('aria-roledescription', 'chart');
        svg.setAttribute('aria-label', `Grouped column chart of agency requests submitted and citizen-confirmed resolutions by ${trendGrain(period)}`);
        svg.classList.add('analytics-demand-svg');

        for (let value = 0; value <= axisMax; value += tickStep) {
            const yy = y(value);
            const line = document.createElementNS(svg.namespaceURI, 'line');
            line.setAttribute('x1', pad.left); line.setAttribute('x2', width - pad.right);
            line.setAttribute('y1', yy); line.setAttribute('y2', yy);
            line.setAttribute('class', 'demand-grid-line'); svg.append(line);
            const label = document.createElementNS(svg.namespaceURI, 'text');
            label.setAttribute('x', pad.left - 10); label.setAttribute('y', yy + 4);
            label.setAttribute('text-anchor', 'end'); label.setAttribute('class', 'demand-axis-label');
            label.textContent = numberFormat.format(value); svg.append(label);
        }

        const labelEvery = Math.max(1, Math.ceil(buckets.length / 8));
        buckets.forEach((item, index) => {
            const submitted = Number(item.submitted || 0), answered = Number(item.answered || 0);
            const center = xCenter(index), startX = center - groupWidth / 2;
            const group = document.createElementNS(svg.namespaceURI, 'g');
            const summary = `${item.label || item.date}: ${numberFormat.format(submitted)} submitted, ${numberFormat.format(answered)} resolved`;
            group.setAttribute('class', 'demand-bucket');
            group.setAttribute('tabindex', '0');
            group.setAttribute('role', 'img');
            group.setAttribute('aria-label', summary);
            const title = document.createElementNS(svg.namespaceURI, 'title');
            title.textContent = summary;
            group.append(title);

            [[submitted, 'submitted', startX], [answered, 'answered', startX + barWidth + barGap]].forEach(([value, series, xPos]) => {
                const rect = document.createElementNS(svg.namespaceURI, 'rect');
                rect.setAttribute('x', xPos);
                rect.setAttribute('y', y(value));
                rect.setAttribute('width', barWidth);
                rect.setAttribute('height', Math.max(0, y(0) - y(value)));
                rect.setAttribute('rx', Math.min(4, barWidth / 3));
                rect.setAttribute('class', `demand-bar ${series}`);
                group.append(rect);
            });

            group.addEventListener('mouseenter', () => showTrendTooltip(host, item, submitted, answered, center / width * 100));
            group.addEventListener('focus', () => showTrendTooltip(host, item, submitted, answered, center / width * 100));
            group.addEventListener('mouseleave', () => hideTrendTooltip(host));
            group.addEventListener('blur', () => hideTrendTooltip(host));
            svg.append(group);

            if (index % labelEvery !== 0 && index !== buckets.length - 1) return;
            const label = document.createElementNS(svg.namespaceURI, 'text');
            label.setAttribute('x', center); label.setAttribute('y', height - 12);
            label.setAttribute('text-anchor', 'middle'); label.setAttribute('class', 'demand-date-label');
            label.textContent = item.label || ''; svg.append(label);
        });
        host.append(svg);
    };

    const updateDescription = (label) => {
        const node = root.querySelector('[data-trend-description]');
        const grain = trendGrain(period);
        if (node) node.textContent = `Requests submitted and citizen-confirmed resolutions by ${grain} during ${label}.`;
        const hint = root.querySelector('[data-trend-hint]'); if (hint) hint.textContent = `Hover or focus a bar to compare ${grain} totals`;
    };

    const loadPeriod = async (background = false) => {
        if (!endpoint) return;
        if (loading) { refreshQueued = true; return; }
        loading = true;
        const requestedPeriod = period;
        const requestedMonth = month;
        if (!background) root.classList.add('is-loading');
        try {
            const url = new URL(endpoint, window.location.origin);
            url.searchParams.set('period', requestedPeriod);
            if (requestedPeriod === 'month') url.searchParams.set('month', requestedMonth);
            else url.searchParams.delete('month');
            const response = await fetch(url.toString(), {
                credentials: 'same-origin', cache: 'no-store',
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
            });
            if (!response.ok) throw new Error(`Analytics request failed: ${response.status}`);
            const payload = await response.json();
            // Ignore stale responses if the administrator changed the period
            // while this request was still in flight.
            if (requestedPeriod !== period || (requestedPeriod === 'month' && requestedMonth !== month)) return;
            trend = payload.trend || [];
            metrics = payload.metrics || {};
            evaluationRatings = payload.evaluation_rating_distribution || {};
            evaluationTrend = payload.evaluation_trend || [];
            setMetric('total', Number(metrics.total || 0));
            setMetric('needs_attention', Number(metrics.needs_attention || 0));
            setMetric('response_rate', `${metrics.response_rate ?? 0}%`);
            setMetric('average_response_time', metrics.average_response_time ?? '—');
            const resolvedNote = root.querySelector('[data-metric-note="resolved"]');
            if (resolvedNote) resolvedNote.textContent = `${numberFormat.format(Number(metrics.answered_requests || 0))} of ${numberFormat.format(Number(metrics.total || 0))} requests`;
            setPeriodControls();
            renderTrend();
            updateDescription(payload.period_label || (period === 'month' ? month : ({'30d':'30 days','90d':'90 days','365d':'12 months','all':'All time'}[period] || '7 days')));
            const ratingPeriodLabel = root.querySelector('[data-evaluation-trend-period-label]'); if (ratingPeriodLabel) ratingPeriodLabel.textContent = `${period === 'all' ? 'Monthly' : 'Daily'} average · published evaluations only`;
            setMetric('period_answered', Number(payload.metrics?.period_answered || 0));
            setMetric('evaluation_period_total', Number(metrics.evaluation_period_total || 0));
            setMetric('evaluation_period_responded', Number(metrics.evaluation_period_responded || 0));
            setMetric('evaluation_period_awaiting_response', Number(metrics.evaluation_period_awaiting_response || 0));
            setMetric('evaluation_period_average', metrics.evaluation_period_average === null || metrics.evaluation_period_average === undefined ? '—' : `${Number(metrics.evaluation_period_average).toFixed(1)} / 5`);
            setMetric('evaluation_period_response_rate', `${metrics.evaluation_period_response_rate ?? 0}%`);
            setMetric('average_response_time', metrics.average_response_time ?? '—');
            const firstResponseNote = root.querySelector('[data-metric-note="first_response"]');
            if (firstResponseNote) {
                firstResponseNote.textContent = `${numberFormat.format(Number(metrics.first_response_sample_size || 0))} of ${numberFormat.format(Number(metrics.period_request_count || 0))} requests received a reply (${Number(metrics.first_response_coverage || 0)}%)`;
            }
            renderEvaluationRatings(evaluationRatings);
            renderEvaluationTrend(evaluationTrend);
            renderStatusCounts(payload.status_counts || {});
            renderFaqOpportunities(payload.popular_questions || []);
            const satisfactionDescription = root.querySelector('.analytics-satisfaction-panel .analytics-panel-head p');
            if (satisfactionDescription) satisfactionDescription.textContent = `Published evaluations received during ${payload.period_label || period}. Only evaluations for your agency are included.`;
            const updated = root.querySelector('[data-last-updated]');
            if (updated) updated.textContent = `Updated ${new Date(payload.updated_at || Date.now()).toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' })}`;
            root.dataset.analyticsCurrentPeriod = period;
            root.dataset.analyticsCurrentMonth = month;
        } catch (error) {
            console.warn('Agency analytics period could not be refreshed.', error);
        } finally {
            loading = false;
            if (!background) root.classList.remove('is-loading');
            if (refreshQueued) { refreshQueued = false; loadPeriod(); }
        }
    };

    const subscribeToSupportUpdates = () => {
        const channelName = root.dataset.analyticsChannel;
        if (realtimeSubscribed || !channelName || !window.Echo) return;
        try {
            window.Echo.private(channelName)
                .listen('.support.request.created', () => loadPeriod(true))
                .listen('.support.request.updated', () => loadPeriod(true));
            realtimeSubscribed = true;
        } catch (error) {
            console.warn('Agency analytics realtime updates are unavailable.', error);
        }
    };

    root.querySelectorAll('[data-analytics-period]').forEach(button => button.addEventListener('click', () => {
        if (button.dataset.analyticsPeriod === period) return;
        period = button.dataset.analyticsPeriod;
        setPeriodControls();
        loadPeriod();
    }));
    root.querySelector('[data-analytics-month]')?.addEventListener('change', event => {
        month = event.target.value;
        period = 'month';
        setPeriodControls();
        loadPeriod();
    });

    animateInitialMetrics();
    setPeriodControls();
    updateDescription(root.dataset.analyticsPeriodLabel || (period === 'month' ? month : ({ '30d': '30 days', '90d': '90 days', '365d': '12 months', all: 'All time' }[period] || '7 days')));
    renderTrend();
    renderEvaluationRatings(evaluationRatings);
    renderEvaluationTrend(evaluationTrend);
    root.querySelectorAll('[data-tooltip]').forEach(node => {
        node.addEventListener('focus', () => node.setAttribute('aria-label', node.dataset.tooltip));
        node.addEventListener('mouseenter', () => node.setAttribute('aria-label', node.dataset.tooltip));
    });
    window.addEventListener('knowurlocal:echo-ready', subscribeToSupportUpdates, { once: true });
    subscribeToSupportUpdates();
    window.setInterval(() => {
        if (!document.hidden) loadPeriod(true);
    }, 30000);
    document.addEventListener('visibilitychange', () => {
        if (!document.hidden) loadPeriod(true);
    });
})();
