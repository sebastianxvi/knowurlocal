@extends('layouts.admin')
@section('title', 'KNOWURLOCAL | Agency Dashboard')
@section('page-title', 'Agency Dashboard')
@section('page-subtitle', 'Support performance, common citizen questions, and shared work')
@push('styles')
<link rel="stylesheet" href="{{ asset('cssfiles/admin/dashboard.b7cfd0a0d301.css') }}?v={{ filemtime(public_path('cssfiles/admin/dashboard.b7cfd0a0d301.css')) }}">
<style>

.aw-stat,.aw-card{position:relative;overflow:visible;transition:border-color .16s,box-shadow .16s}
.aw-stat:hover,.aw-card:hover{border-color:#c5d5ee;box-shadow:0 5px 18px rgba(24,49,88,.05)}
.aw-stat [data-tip],.aw-card [data-tip]{position:relative;cursor:help;border-bottom:1px dotted #9aa9bd}
.aw-stat:focus-within,.aw-stat:hover,.aw-card:focus-within,.aw-card:hover{z-index:20}.aw-stat [data-tip]:focus,.aw-stat [data-tip]:hover,.aw-card [data-tip]:focus,.aw-card [data-tip]:hover{z-index:41}.aw-stat [data-tip]:focus::after,.aw-stat [data-tip]:hover::after,.aw-card [data-tip]:focus::after,.aw-card [data-tip]:hover::after{content:attr(data-tip);position:absolute;z-index:30;left:0;top:calc(100% + 7px);width:max-content;width:min(280px,calc(100vw - 32px));max-width:calc(100vw - 32px);white-space:normal;overflow-wrap:anywhere;background:#17243a;color:#fff;padding:9px 11px;border-radius:8px;font-size:11px;line-height:1.45;font-weight:500;box-shadow:0 8px 24px rgba(15,23,42,.18)}
.agency-workspace{display:grid;gap:20px;min-width:0;color:var(--text-primary,#172033)}
.aw-welcome{display:flex;align-items:flex-start;justify-content:space-between;gap:18px;padding:24px;border:1px solid var(--border-color,#e5e9f0);border-radius:18px;background:var(--surface,#fff)}
.aw-eyebrow{font-size:11px;letter-spacing:.1em;font-weight:750;color:#2859a8;text-transform:uppercase}.aw-welcome h2{font-size:23px;line-height:1.25;margin:7px 0 8px}.aw-welcome p{margin:0;line-height:1.55;color:var(--text-secondary,#64748b)}
.aw-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:14px}.aw-stat{padding:18px;border:1px solid var(--border-color,#e5e9f0);border-radius:15px;background:var(--surface,#fff);min-width:0}.aw-stat-link{display:block;text-decoration:none;color:inherit;transition:border-color .15s,transform .15s}.aw-stat-link:hover{border-color:#9bb8e8;transform:translateY(-1px)}.aw-stat small{display:block;margin-top:5px;color:var(--text-secondary,#64748b);font-size:11px}.aw-stat span{display:block;color:var(--text-secondary,#64748b);font-size:12px}.aw-stat strong{display:block;font-size:27px;margin-top:10px;letter-spacing:-.04em}.aw-card{padding:21px;border:1px solid var(--border-color,#e5e9f0);border-radius:16px;background:var(--surface,#fff);min-width:0}.aw-card-head{display:flex;align-items:center;justify-content:space-between;gap:12px;margin-bottom:14px}.aw-card h3{margin:0;font-size:16px}.aw-link{color:#2859a8;font-size:13px;font-weight:650;text-decoration:none}.aw-table-wrap{overflow-x:auto}.aw-table{width:100%;border-collapse:collapse;min-width:560px}.aw-table th,.aw-table td{text-align:left;padding:12px;border-bottom:1px solid var(--border-color,#edf0f5);font-size:13px}.aw-table th{font-size:11px;text-transform:uppercase;letter-spacing:.05em;color:var(--text-secondary,#64748b)}.aw-table tr:last-child td{border-bottom:0}.aw-status{display:inline-flex;border-radius:99px;padding:5px 8px;font-size:11px;font-weight:700;background:#eff6ff;color:#1d4ed8}.aw-empty{padding:24px;text-align:center;color:var(--text-secondary,#64748b);font-size:13px}
.aw-filter{display:flex;gap:10px;flex-wrap:wrap;margin-bottom:16px}.aw-filter input,.aw-filter select,.aw-form input,.aw-form textarea{width:100%;border:1px solid var(--border-color,#dce2eb);border-radius:10px;padding:11px 12px;background:var(--surface,#fff);color:inherit;font:inherit}.aw-filter .field{flex:1;min-width:180px}.aw-btn{display:inline-flex;justify-content:center;align-items:center;min-height:42px;border:0;border-radius:10px;padding:10px 15px;background:#2859a8;color:#fff;font-weight:650;cursor:pointer;text-decoration:none}.aw-form{display:grid;gap:15px;max-width:850px}.aw-form label{display:grid;gap:7px;font-size:12px;font-weight:700;color:var(--text-secondary,#64748b)}.aw-form textarea{min-height:115px;resize:vertical}.aw-muted{font-size:13px;color:var(--text-secondary,#64748b);line-height:1.55}.aw-alert{padding:12px 14px;border-radius:10px;background:#ecfdf5;border:1px solid #bbf7d0;color:#166534;font-size:13px}

.aw-collab{display:grid;gap:14px}.aw-collab-summary{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:10px;margin-bottom:16px}.aw-collab-stat{padding:14px;border:1px solid var(--border-color,#e5e9f0);border-radius:12px;background:var(--surface,#fff)}.aw-collab-stat strong{display:block;font-size:22px;letter-spacing:-.03em}.aw-collab-stat span{font-size:12px;color:var(--text-secondary,#64748b)}.aw-collab-item{display:grid;grid-template-columns:auto minmax(0,1fr) auto;gap:13px;align-items:center;padding:15px 0;border-bottom:1px solid var(--border-color,#edf0f5)}.aw-collab-item:last-child{border-bottom:0}.aw-collab-icon{width:38px;height:38px;display:grid;place-items:center;border-radius:12px;background:#eef4ff;color:#2859a8;font-size:18px}.aw-collab-copy{min-width:0}.aw-collab-copy strong{display:block;font-size:14px;overflow-wrap:anywhere}.aw-collab-copy small{display:block;margin-top:5px;color:var(--text-secondary,#64748b);line-height:1.45}.aw-collab-meta{display:flex;align-items:center;gap:8px;flex-wrap:wrap;justify-content:flex-end}.aw-collab-due{font-size:11px;font-weight:700;color:#b45309}.aw-collab-status{max-width:145px;border:1px solid var(--border-color,#dce2eb);border-radius:9px;padding:8px;background:var(--surface,#fff);color:inherit;font:inherit;font-size:12px}.aw-collab-empty{padding:22px 12px;text-align:center;color:var(--text-secondary,#64748b);font-size:13px}.aw-collab-empty strong{display:block;color:var(--text-primary,#172033);margin-bottom:5px}.aw-collab-modal[hidden]{display:none}.aw-collab-modal{position:fixed;inset:0;z-index:10000;display:grid;place-items:center;padding:18px}.aw-collab-backdrop{position:absolute;inset:0;background:rgba(15,23,42,.58);backdrop-filter:blur(3px)}.aw-collab-dialog{position:relative;width:min(620px,100%);max-height:min(90vh,850px);overflow:auto;border:1px solid var(--border-color,#e5e9f0);border-radius:18px;background:var(--surface,#fff);padding:24px;box-shadow:0 24px 80px rgba(15,23,42,.24)}.aw-collab-dialog-head{display:flex;align-items:flex-start;justify-content:space-between;gap:16px;margin-bottom:20px}.aw-collab-dialog-head h3{margin:4px 0;font-size:20px}.aw-collab-close{border:1px solid var(--border-color,#e5e9f0);border-radius:10px;background:transparent;color:inherit;width:38px;height:38px;cursor:pointer}.aw-collab-form{display:grid;gap:14px}.aw-collab-form label{display:grid;gap:7px;font-size:12px;font-weight:700;color:var(--text-secondary,#64748b)}.aw-collab-form input,.aw-collab-form textarea,.aw-collab-form select{width:100%;min-width:0;border:1px solid var(--border-color,#dce2eb);border-radius:10px;padding:11px 12px;background:var(--surface,#fff);color:inherit;font:inherit}.aw-collab-form textarea{resize:vertical;min-height:90px}.aw-collab-form-grid,.aw-collab-targets{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px}.aw-collab-form-error{padding:10px 12px;border-radius:9px;background:#fef2f2;color:#b91c1c;font-size:13px}.aw-collab-actions{display:flex;justify-content:flex-end;gap:10px;flex-wrap:wrap;margin-top:4px}.aw-collab-secondary{border:1px solid var(--border-color,#dce2eb);border-radius:10px;padding:10px 14px;background:transparent;color:inherit;font-weight:650;cursor:pointer}
@media(max-width:560px){.aw-collab-summary{grid-template-columns:repeat(3,minmax(0,1fr));gap:7px}.aw-collab-stat{padding:11px}.aw-collab-stat strong{font-size:19px}.aw-collab-item{grid-template-columns:auto minmax(0,1fr);align-items:start}.aw-collab-meta{grid-column:2;justify-content:flex-start}.aw-collab-status{max-width:100%}.aw-collab-form-grid,.aw-collab-targets{grid-template-columns:1fr}.aw-collab-dialog{padding:18px}}
@media(max-width:900px){.aw-grid{grid-template-columns:repeat(2,minmax(0,1fr))}}@media(max-width:560px){.aw-welcome{padding:18px}.aw-grid{gap:10px}.aw-stat{padding:14px}.aw-stat strong{font-size:23px}.aw-card{padding:15px}.aw-card-head{align-items:flex-start;flex-direction:column}}
@media print {
    @page { size: A4 portrait; margin: 12mm; }
    body { background: #fff !important; }
    .agency-workspace { gap: 12px !important; color: #172033 !important; }
    .admin-export-menu, button, .aw-collab-modal, .aw-collab-form, .aw-link[href*="tickets"] { display:none !important; }
    .aw-welcome, .aw-card, .aw-stat, .aw-collab-stat { break-inside: avoid; box-shadow:none !important; }
    .aw-grid { grid-template-columns: repeat(2,minmax(0,1fr)) !important; }
    .aw-table-wrap { overflow:visible !important; }
    .aw-table { min-width:0 !important; }
    a { color:#172033 !important; text-decoration:none !important; }
}

/* Collaboration UI parity with the System Admin dashboard. Keep the Agency
   Admin-specific content and authorization, but share the same visual rhythm. */
.aw-collab { gap: 12px; }
.aw-collab .aw-card-head { align-items: center; flex-direction: row; }
.aw-collab-heading { margin: 5px 0 0; font-size: 16px; line-height: 1.35; font-weight: 700; color: var(--text-primary, #172033); }
.aw-collab-subtitle { margin: 6px 0 0 !important; line-height: 1.45; }
.aw-collab-add { display: inline-flex; align-items: center; justify-content: center; gap: 7px; white-space: nowrap; }
.aw-collab-add i { margin: 0 !important; }
.aw-collab-summary { grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 8px; margin: 0; }
.aw-collab-stat { padding: 10px 12px; border-radius: 10px; }
.aw-collab-stat strong { font-size: 16px; line-height: 1.35; }
.aw-collab-stat span { font-size: 11px; }
.aw-collab-item { grid-template-columns: 38px minmax(0, 1fr) auto; gap: 12px; align-items: center; padding: 12px; border: 1px solid var(--border-color, #e1e7f0); border-radius: 12px; background: var(--surface, #fff); }
.aw-collab-item + .aw-collab-item { margin-top: 8px; }
.aw-collab-item:last-child { border-bottom: 1px solid var(--border-color, #e1e7f0); }
.aw-collab-icon { width: 34px; height: 34px; border-radius: 10px; }
.aw-collab-copy strong { font-size: 12px; line-height: 1.45; }
.aw-collab-copy small { font-size: 11px; margin-top: 3px; }
.aw-collab-meta { gap: 7px; }
.aw-collab-status { min-width: 110px; max-width: 140px; padding: 8px 10px; border-radius: 8px; }
.aw-collab-modal { padding: 16px; }
.aw-collab-dialog { width: min(500px, 100%); max-height: min(88vh, 760px); padding: 20px; border-radius: 14px; }
.aw-collab-dialog-head { margin-bottom: 16px; }
.aw-collab-dialog-head h3 { font-size: 16px; line-height: 1.35; }
.aw-collab-dialog-head p { margin: 6px 0 0; font-size: 12px; line-height: 1.5; }
.aw-collab-close { width: 32px; height: 32px; border-radius: 8px; flex: 0 0 auto; }
.aw-collab-form { gap: 11px; }
.aw-collab-form label { gap: 6px; font-size: 11px; }
.aw-collab-form input, .aw-collab-form textarea, .aw-collab-form select { padding: 9px 10px; border-radius: 8px; font-size: 13px; }
.aw-collab-form textarea { min-height: 82px; }
.aw-collab-form-grid, .aw-collab-targets { gap: 9px; }
.aw-collab-actions { margin-top: 2px; }
.aw-collab-secondary { padding: 9px 13px; border-radius: 8px; font-size: 12px; }
@media (max-width: 700px) {
  .aw-collab .aw-card-head { align-items: flex-start; flex-direction: column; }
  .aw-collab-add { align-self: flex-start; }
  .aw-collab-item { grid-template-columns: 34px minmax(0, 1fr); align-items: start; }
  .aw-collab-meta { grid-column: 2; justify-content: flex-start; }
  .aw-collab-summary { grid-template-columns: repeat(3, minmax(0, 1fr)); }
}
@media (max-width: 560px) {
  .aw-collab-summary { grid-template-columns: 1fr; }
  .aw-collab-dialog { padding: 16px; }
  .aw-collab-form-grid, .aw-collab-targets { grid-template-columns: 1fr; }
}

</style>
<link rel="stylesheet" href="{{ asset('cssfiles/agency-admin/dashboard.2cb329521de4.css') }}?v={{ filemtime(public_path('cssfiles/agency-admin/dashboard.2cb329521de4.css')) }}">
@endpush
@section('content')
<div class="dashboard-content agency-workspace" data-live-dashboard="true" data-dashboard-scope="agency" data-dashboard-agency-id="{{ $agency->id }}" data-collaboration-realtime="true" data-admin-id="{{ auth()->id() }}">
    <section class="dashboard-hero" aria-label="Agency dashboard actions">
        <details class="admin-export-menu">
            <summary class="dashboard-export-button" aria-label="Export agency dashboard report">
                <i class="ph-light ph-export" aria-hidden="true"></i>
                <span>Export</span>
                <i class="ph-light ph-caret-down export-caret" aria-hidden="true"></i>
            </summary>
            <div class="admin-export-dropdown">
                <a href="{{ route('agency-admin.dashboard.export') }}" target="_blank" rel="noopener">
                    <i class="ph-light ph-file-pdf" aria-hidden="true"></i>
                    <span><strong>Dashboard summary</strong><small>Save this agency snapshot as PDF</small></span>
                </a>
            </div>
        </details>
    </section>

    <section class="dashboard-kpi-grid agency-dashboard-kpis" aria-label="Agency support overview">
        <a class="dashboard-kpi" href="{{ route('agency-admin.tickets') }}" title="All active, non-deleted citizen support requests assigned to your agency.">
            <span class="dashboard-kpi-icon"><i class="ph-light ph-chat-circle-text" aria-hidden="true"></i></span>
            <span class="dashboard-kpi-copy"><span class="dashboard-kpi-label">Total requests</span><strong>{{ number_format($counts['total']) }}</strong><small>All recorded requests</small></span>
            <span class="dashboard-kpi-action"><i class="ph-light ph-arrow-up-right" aria-hidden="true"></i></span>
        </a>
        <a class="dashboard-kpi dashboard-kpi-support {{ $counts['pending'] > 0 ? 'is-attention' : '' }}" href="{{ route('agency-admin.tickets') }}" title="Citizen requests waiting for your agency's initial response.">
            <span class="dashboard-kpi-icon"><i class="ph-light ph-hourglass-medium" aria-hidden="true"></i></span>
            <span class="dashboard-kpi-copy"><span class="dashboard-kpi-label">Pending inquiries</span><strong>{{ number_format($counts['pending']) }}</strong><small>Needs a response</small></span>
            <span class="dashboard-kpi-action"><i class="ph-light ph-arrow-up-right" aria-hidden="true"></i></span>
        </a>
        <a class="dashboard-kpi" href="{{ route('agency-admin.tickets') }}" title="Requests that require another action or update from your agency.">
            <span class="dashboard-kpi-icon is-violet"><i class="ph-light ph-arrow-counter-clockwise" aria-hidden="true"></i></span>
            <span class="dashboard-kpi-copy"><span class="dashboard-kpi-label">Needs follow-up</span><strong>{{ number_format($counts['follow_up']) }}</strong><small>Requires agency action</small></span>
            <span class="dashboard-kpi-action"><i class="ph-light ph-arrow-up-right" aria-hidden="true"></i></span>
        </a>
        <a class="dashboard-kpi" href="{{ route('agency-admin.tickets') }}" title="Your agency has replied and is waiting for the citizen to confirm the outcome.">
            <span class="dashboard-kpi-icon is-teal"><i class="ph-light ph-user-circle" aria-hidden="true"></i></span>
            <span class="dashboard-kpi-copy"><span class="dashboard-kpi-label">Awaiting citizen</span><strong>{{ number_format($counts['awaiting_confirmation']) }}</strong><small>Response sent</small></span>
            <span class="dashboard-kpi-action"><i class="ph-light ph-arrow-up-right" aria-hidden="true"></i></span>
        </a>
        <a class="dashboard-kpi" href="{{ route('agency-admin.tickets') }}" title="Requests the citizen has confirmed as resolved.">
            <span class="dashboard-kpi-icon is-teal"><i class="ph-light ph-check-circle" aria-hidden="true"></i></span>
            <span class="dashboard-kpi-copy"><span class="dashboard-kpi-label">Confirmed resolved</span><strong>{{ number_format($counts['answered']) }}</strong><small>Citizen-confirmed outcomes</small></span>
            <span class="dashboard-kpi-action"><i class="ph-light ph-arrow-up-right" aria-hidden="true"></i></span>
        </a>
        <a class="dashboard-kpi" href="{{ route('agency-admin.faqs') }}" title="Active FAQ answers currently available for the public and the chatbot.">
            <span class="dashboard-kpi-icon is-violet"><i class="ph-light ph-book-open-text" aria-hidden="true"></i></span>
            <span class="dashboard-kpi-copy"><span class="dashboard-kpi-label">Published FAQs</span><strong>{{ number_format($counts['faqs']) }}</strong><small>Public answers available</small></span>
            <span class="dashboard-kpi-action"><i class="ph-light ph-arrow-up-right" aria-hidden="true"></i></span>
        </a>
    </section>

    <section class="dashboard-section agency-evaluation-overview" aria-labelledby="agency-evaluation-overview-title">
        <div class="dashboard-section-heading">
            <div>
                <span class="eyebrow">PUBLIC FEEDBACK</span>
                <h2 id="agency-evaluation-overview-title">Service evaluations</h2>
                <p title="A summary of published ratings and the responses your agency has or has not provided.">Understand how citizens rate your agency and which evaluations still need an official response.</p>
            </div>
            <a class="dashboard-section-action" href="{{ route('agency-admin.evaluations') }}" title="Open service evaluations to read feedback and publish or manage official responses.">
                View evaluations <i class="ph-light ph-arrow-up-right" aria-hidden="true"></i>
            </a>
        </div>
        <div class="dashboard-kpi-grid agency-evaluation-kpis">
            <a class="dashboard-kpi" href="{{ route('agency-admin.evaluations', ['filter' => 'all']) }}" title="The number of published public evaluations for your agency.">
                <span class="dashboard-kpi-icon is-blue"><i class="ph-light ph-chat-circle-text" aria-hidden="true"></i></span>
                <span class="dashboard-kpi-copy"><span class="dashboard-kpi-label">Published evaluations</span><strong>{{ number_format($evaluationCounts['total']) }}</strong><small>Public feedback received</small></span>
                <span class="dashboard-kpi-action"><i class="ph-light ph-arrow-up-right" aria-hidden="true"></i></span>
            </a>
            <a class="dashboard-kpi" href="{{ route('agency-admin.evaluations', ['filter' => 'all']) }}" title="The average star rating across published evaluations. This is not a percentage.">
                <span class="dashboard-kpi-icon is-violet"><i class="ph-light ph-star" aria-hidden="true"></i></span>
                <span class="dashboard-kpi-copy"><span class="dashboard-kpi-label">Average satisfaction</span><strong>{{ $evaluationCounts['total'] > 0 ? number_format($evaluationCounts['average'], 1) . ' / 5' : '—' }}</strong><small>{{ $evaluationCounts['total'] > 0 ? 'Average public rating' : 'No published ratings yet' }}</small></span>
                <span class="dashboard-kpi-action"><i class="ph-light ph-arrow-up-right" aria-hidden="true"></i></span>
            </a>
            <a class="dashboard-kpi {{ $evaluationCounts['unanswered'] > 0 ? 'is-attention' : '' }}" href="{{ route('agency-admin.evaluations', ['filter' => 'unanswered']) }}" title="Published evaluations that do not yet have an official agency response.">
                <span class="dashboard-kpi-icon"><i class="ph-light ph-chat-centered-dots" aria-hidden="true"></i></span>
                <span class="dashboard-kpi-copy"><span class="dashboard-kpi-label">Awaiting response</span><strong>{{ number_format($evaluationCounts['unanswered']) }}</strong><small>Evaluations without a reply</small></span>
                <span class="dashboard-kpi-action"><i class="ph-light ph-arrow-up-right" aria-hidden="true"></i></span>
            </a>
        </div>
    </section>

    <section class="aw-card" id="popular-questions">
        <div class="aw-card-head"><div><h3>Most-asked citizen questions <span tabindex="0" data-tip="Repeated ticket wording can reveal answers citizens need often. Review suggestions before changing or publishing an FAQ.">ⓘ</span></h3><p class="aw-muted" style="margin:6px 0 0">Repeated questions are good candidates for clearer FAQs. Review the wording before publishing.</p></div><a class="aw-link" href="{{ route('agency-admin.faqs') }}">Manage FAQs ↗</a></div>
        @if($popularQuestions->isEmpty())
            <div class="aw-empty">Not enough repeated questions yet. As similar tickets arrive, useful patterns will appear here.</div>
        @else
            <div class="aw-table-wrap"><table class="aw-table"><thead><tr><th>Question pattern</th><th>Tickets</th><th>Suggested action</th></tr></thead><tbody>
            @foreach($popularQuestions as $question)
                <tr><td>{{ $question['question'] }}</td><td><span class="aw-status">{{ $question['count'] }} {{ \Illuminate\Support\Str::plural('ticket', $question['count']) }}</span></td><td>{{ $question['faq_match'] ? 'Related FAQ exists — review it' : 'Potential FAQ candidate' }}</td></tr>
            @endforeach
            </tbody></table></div>
        @endif
    </section>
    <section class="dashboard-section" id="team-collaboration">
        <div class="dashboard-section-heading">
            <div>
                <span class="eyebrow">TEAM WORK</span>
                <h2>What your team is working on</h2>
                <p>Handoffs, reviews, and assistance requests with System Admins.</p>
            </div>
            <button type="button" class="dashboard-collaboration-add" id="open-collaboration-modal" title="Create a shared task">
                <i class="ph-light ph-plus" aria-hidden="true"></i><span>New task</span>
            </button>
        </div>
        <div class="dashboard-collaboration-summary">
            <div class="dashboard-collaboration-stat"><strong>{{ number_format($collaborationOpenCount) }}</strong><span>open tasks</span></div>
            <div class="dashboard-collaboration-stat is-primary"><strong>{{ number_format($collaborationYourActionCount) }}</strong><span>assigned to you</span></div>
            <div class="dashboard-collaboration-stat"><strong>{{ number_format($collaborationOverdueCount) }}</strong><span>overdue for you</span></div>
            <div class="dashboard-collaboration-stat"><strong>{{ number_format($collaborationTasks->count()) }}</strong><span>shared tasks</span></div>
        </div>
        <div class="dashboard-collaboration-card">
            @forelse($collaborationTasks as $task)
                @php
                    $creatorName = trim(($task->creator?->first_name ?? 'Admin') . ' ' . ($task->creator?->last_name ?? ''));
                    $assigneeName = trim(($task->assignee?->first_name ?? 'Admin') . ' ' . ($task->assignee?->last_name ?? ''));
                    $isAssignedToMe = (int) $task->assigned_to_id === (int) auth()->id();
                    $isOverdue = $task->due_at && $task->due_at->isPast();
                @endphp
                <article class="dashboard-collaboration-item {{ $isOverdue ? 'is-overdue' : '' }}" id="collaboration-task-{{ $task->id }}" data-collaboration-task data-task-id="{{ $task->id }}">
                    <div class="dashboard-collaboration-item-icon"><i class="ph-light {{ $task->task_type === 'task' ? 'ph-list-checks' : ($task->task_type === 'review' ? 'ph-check-square' : ($task->task_type === 'assist' ? 'ph-handshake' : 'ph-arrow-bend-up-right')) }}" aria-hidden="true"></i></div>
                    <div class="dashboard-collaboration-item-copy">
                        <strong>{{ $task->title }}</strong>
                        <small>{{ $task->task_type_label }} · {{ $creatorName }} → {{ $assigneeName }}@if($task->target_label_snapshot) · {{ $task->target_module_label }}: {{ $task->target_label }}@endif</small>
                        @include('partials.collaboration-task-details', ['task' => $task])
                    </div>
                    <div class="dashboard-collaboration-item-meta">
                        @if($task->due_at)<span class="dashboard-collaboration-due {{ $isOverdue ? 'is-overdue' : '' }}">{{ $isOverdue ? 'Overdue' : $task->due_at->format('M j') }}</span>@endif
                        <select class="dashboard-collaboration-status" data-collaboration-status data-task-id="{{ $task->id }}" aria-label="Update collaboration task status" {{ $isAssignedToMe || $task->created_by_id === auth()->id() ? '' : 'disabled' }}>
                            @if($isAssignedToMe)
                                @if($task->created_by_id === auth()->id())<option value="cancelled" {{ $task->status === 'cancelled' ? 'selected' : '' }}>Cancel task</option>@endif
                                <option value="open" {{ $task->status === 'open' ? 'selected' : '' }}>Open</option>
                                <option value="in_progress" {{ $task->status === 'in_progress' ? 'selected' : '' }}>In progress</option>
                                <option value="completed" {{ $task->status === 'completed' ? 'selected' : '' }}>Completed</option>
                            @else
                                <option value="{{ $task->status }}" selected>{{ $task->status_label }}</option>
                                @if($task->created_by_id === auth()->id())<option value="cancelled">Cancel task</option>@endif
                            @endif
                        </select>
                    </div>
                </article>
            @empty
                <div class="dashboard-collaboration-empty"><i class="ph-light ph-users-three" aria-hidden="true"></i><div><strong>No shared work is waiting.</strong><span>Use collaboration to request assistance, reviews, or follow-ups with the system team.</span></div></div>
            @endforelse
        </div>
    </section>

    <div class="dashboard-collaboration-modal" id="collaboration-modal" hidden aria-hidden="true">
        <div class="dashboard-collaboration-modal-backdrop"></div>
        <section class="dashboard-collaboration-modal-card" role="dialog" aria-modal="true" aria-labelledby="agency-collaboration-title">
            <div class="dashboard-collaboration-modal-header">
                <div><span class="eyebrow">Team collaboration</span><h3 id="agency-collaboration-title">Create shared work</h3></div>
                <button type="button" class="dashboard-icon-button" data-close-collaboration-modal aria-label="Close"><i class="ph-light ph-x" aria-hidden="true"></i></button>
            </div>
            <form id="collaboration-form" class="dashboard-collaboration-form" data-recipient-limit="1"
                data-store-url="{{ route('agency-admin.collaboration.store') }}"
                data-targets-url="{{ route('agency-admin.collaboration.targets') }}"
                data-status-base-url="{{ url('/agency-admin/collaboration') }}">
                @csrf
                <input type="hidden" name="bulk_assign_agency_admins" value="0" data-bulk-agency-flag>
                <div class="dashboard-form-grid">
                    <label><span>Work type</span><select name="task_type" required><option value="task">General task</option><option value="assist">Ask for assistance</option><option value="review">Request a review</option><option value="handoff">Follow-up / handoff</option></select></label>
                    <div class="dashboard-recipient-field">
                        <label class="dashboard-field-label" for="collaboration-recipient-search">Assign to</label>
                        <div class="dashboard-recipient-picker" data-recipient-picker>
                            <input type="search" id="collaboration-recipient-search" class="dashboard-recipient-search-input" data-recipient-search
                                placeholder="Search system administrators" autocomplete="off" role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="collaboration-recipient-options">
                            <div class="dashboard-recipient-dropdown" data-recipient-dropdown hidden>
                                <div class="dashboard-recipient-list" id="collaboration-recipient-options" data-recipient-list role="listbox" aria-label="System administrators">
                                    @foreach($collaborationAdmins as $admin)
                                        @php $recipientName = trim($admin->first_name . ' ' . $admin->last_name) ?: $admin->email; @endphp
                                        <button type="button" class="dashboard-recipient-option" data-recipient-option data-recipient-id="{{ $admin->id }}" data-role="{{ $admin->role }}"
                                            data-search="{{ \Illuminate\Support\Str::lower($recipientName . ' ' . $admin->role) }}" role="option">
                                            <strong>{{ $recipientName }}</strong><small>{{ ucfirst($admin->role) }}</small>
                                        </button>
                                    @endforeach
                                </div>
                            </div>
                            <div data-recipient-values></div>
                        </div>
                    </div>
                </div>
                <p class="dashboard-collaboration-guidance" data-collaboration-guidance role="note">Assign general work without a record, or link an agency, FAQ, or support request when helpful.</p>
                <label>
                    <span>Related record <em>optional</em></span>
                    <div class="dashboard-target-row" data-target-picker>
                        <select name="target_type" id="collaboration-target-type">
                            <option value="">No linked record</option><option value="agency">Agency profile</option><option value="faq">FAQ</option><option value="support_request">Support request</option>
                        </select>
                        <div class="dashboard-target-search-wrap">
                            <input type="search" id="collaboration-target-search" data-target-search placeholder="Choose or search a record" autocomplete="off"
                                role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="collaboration-target-results" disabled>
                            <div class="dashboard-target-results" id="collaboration-target-results" data-target-results role="listbox" aria-label="Matching records" hidden></div>
                            <input type="hidden" name="target_id" id="collaboration-target-id">
                        </div>
                    </div>
                </label>
                <label><span>Title</span><input type="text" name="title" maxlength="140" placeholder="e.g. Review the updated office hours" required></label>
                <label><span>Instructions <em>required</em></span><textarea name="description" rows="3" maxlength="1000" required placeholder="Explain the specific request and expected outcome..."></textarea></label>
                <label><span>Due date <em>optional</em></span><input type="datetime-local" name="due_at"></label>
                <div class="dashboard-collaboration-form-error" id="collaboration-form-error" role="alert" hidden></div>
                <div class="dashboard-collaboration-modal-actions"><button type="button" class="dashboard-secondary-button" data-close-collaboration-modal>Cancel</button><button type="submit" class="dashboard-primary-button" id="collaboration-submit">Create</button></div>
            </form>
        </section>
    </div>

</div>
@push('scripts')
<script src="{{ asset('jsfiles/admin/dashboard.ff02fcccceab.js') }}?v={{ filemtime(public_path('jsfiles/admin/dashboard.ff02fcccceab.js')) }}"></script>
@endpush
@endsection
