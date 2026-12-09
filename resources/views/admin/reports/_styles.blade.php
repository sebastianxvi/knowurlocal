<style>
@page { margin: 34px 38px 42px; }
* { box-sizing: border-box; }
body {
    margin: 0;
    color: #17243a;
    background: #fff;
    font-family: DejaVu Sans, Arial, sans-serif;
    font-size: 9px;
    line-height: 1.5;
}
.report-shell { width: 100%; }
.report-header {
    margin: 0 0 14px;
    padding: 0 0 12px;
    border-bottom: 3px solid #2859a8;
}
.report-header-table { width: 100%; border-collapse: collapse; }
.report-brand-cell { width: 50%; vertical-align: middle; }
.report-meta-cell { width: 50%; vertical-align: middle; text-align: right; }
.brand {
    margin: 0;
    color: #142d4f;
    font-size: 20px;
    line-height: 1.1;
    font-weight: 700;
    letter-spacing: .2px;
}
.brand-subtitle {
    margin-top: 5px;
    color: #728198;
    font-size: 7px;
    line-height: 1.2;
    font-weight: 700;
    letter-spacing: 1.15px;
}
.report-type {
    display: inline-block;
    padding: 5px 9px;
    border: 1px solid #cbdcf9;
    border-radius: 999px;
    background: #eff5ff;
    color: #2859a8;
    font-size: 8px;
    font-weight: 700;
}
.report-meta {
    margin-top: 5px;
    color: #64748b;
    font-size: 7.5px;
    line-height: 1.4;
}
.report-intro {
    margin: 0 0 14px;
    padding: 10px 12px;
    border-left: 3px solid #2859a8;
    background: #f2f6fc;
    color: #4e6079;
    font-size: 8.7px;
    line-height: 1.5;
    page-break-inside: avoid;
}
.section {
    margin: 0 0 13px;
    padding: 11px 12px 12px;
    border: 1px solid #dce4ef;
    border-radius: 9px;
    background: #fff;
}
.section-title {
    margin: 0 0 4px;
    padding: 0;
    color: #172b48;
    font-size: 12px;
    line-height: 1.25;
    font-weight: 700;
}
.section-kicker {
    margin: 0 0 4px;
    color: #55709b;
    font-size: 7px;
    line-height: 1.2;
    font-weight: 700;
    letter-spacing: .9px;
    text-transform: uppercase;
}
.section-subtitle {
    margin: 0 0 8px;
    color: #6c7b90;
    font-size: 8px;
    line-height: 1.45;
}
.metric-table {
    width: 100%;
    margin: -2px -4px -3px;
    border-collapse: separate;
    border-spacing: 4px;
}
.metric-cell {
    width: 25%;
    padding: 9px 9px 8px;
    border: 1px solid #e0e7f0;
    border-radius: 7px;
    background: #f8fafc;
    vertical-align: top;
}
.metric-label {
    color: #64748b;
    font-size: 7px;
    font-weight: 700;
    letter-spacing: .25px;
    text-transform: uppercase;
}
.metric-value {
    margin-top: 4px;
    color: #17243a;
    font-size: 18px;
    line-height: 1.12;
    font-weight: 700;
}
.metric-note {
    margin-top: 4px;
    color: #66758a;
    font-size: 7.6px;
    line-height: 1.35;
}
.metric-cell-blue { border-color: #d6e3fa; background: #f4f8ff; }
.metric-cell-green { border-color: #d4eadc; background: #f3faf5; }
.metric-cell-amber { border-color: #efdfbc; background: #fffaf0; }
.metric-cell-purple { border-color: #e2dcf6; background: #f8f6ff; }
.blue { color: #2859a8; }
.green { color: #16754a; }
.amber { color: #9a6500; }
.purple { color: #6252b6; }
.slate { color: #52627a; }
.report-table {
    width: 100%;
    margin-top: 7px;
    border-collapse: collapse;
    table-layout: fixed;
}
.report-table th {
    padding: 6px 7px;
    border-top: 1px solid #dce4ef;
    border-bottom: 1px solid #d5deea;
    background: #f3f6fa;
    color: #53647d;
    font-size: 7.2px;
    font-weight: 700;
    text-align: left;
    text-transform: uppercase;
    letter-spacing: .25px;
}
.report-table td {
    padding: 6px 7px;
    border-bottom: 1px solid #e8edf3;
    color: #334155;
    font-size: 8.3px;
    vertical-align: top;
    overflow-wrap: break-word;
}
.report-table tbody tr:nth-child(even) td { background: #fafbfd; }
.report-table tr:last-child td { border-bottom: none; }
.report-table tr { page-break-inside: avoid; }
.number { text-align: right; font-weight: 700; }
.status-row { width: 100%; margin-top: 5px; border-collapse: collapse; }
.status-row td {
    padding: 6px 7px;
    border-bottom: 1px solid #e8edf3;
    color: #334155;
    font-size: 8.3px;
}
.status-row tr:last-child td { border-bottom: none; }
.status-row td:last-child { text-align: right; font-weight: 700; }
.two-column { width: 100%; margin: 0 -6px; border-collapse: separate; border-spacing: 6px 0; table-layout: fixed; }
.two-column-cell { width: 50%; vertical-align: top; }
.two-column-single { table-layout: auto; }
.two-column-single .two-column-cell { width: 100%; }
.empty {
    margin-top: 7px;
    padding: 10px;
    border: 1px dashed #d4deeb;
    border-radius: 7px;
    background: #fafbfd;
    color: #69788d;
    font-size: 8.3px;
    text-align: center;
}
.callout {
    margin-top: 8px;
    padding: 8px 9px;
    border: 1px solid #d8e3f2;
    border-radius: 7px;
    background: #f4f8fd;
    color: #4b5e78;
    font-size: 8.1px;
    line-height: 1.45;
}
.callout strong { color: #203a60; }
.progress-track { width: 100%; height: 6px; margin-top: 6px; border-radius: 6px; background: #e6edf6; }
.progress-fill { height: 6px; border-radius: 6px; background: #5d7ddd; }
.progress-fill.green-fill { background: #43a86e; }
.progress-fill.amber-fill { background: #d39a36; }
.progress-label { margin-top: 4px; color: #66758a; font-size: 7.5px; }
.bar-table { width: 100%; margin-top: 4px; border-collapse: collapse; }
.bar-table td { padding: 5px 0; color: #334155; font-size: 8px; vertical-align: middle; }
.bar-name { width: 36%; padding-right: 8px !important; }
.bar-value { width: 9%; padding-left: 8px !important; text-align: right; font-weight: 700; }
.bar-track { width: 100%; height: 7px; border-radius: 7px; background: #e6edf6; }
.bar-fill { height: 7px; border-radius: 7px; background: #6a84dc; }
.bar-fill-green { background: #43a86e; }
.bar-fill-purple { background: #8170d7; }
.bar-fill-amber { background: #d39a36; }
.badge { display: inline-block; padding: 2px 5px; border-radius: 6px; background: #eef2f7; color: #526078; font-size: 7px; }
.badge-amber { background: #fff5df; color: #9a6500; }
.badge-green { background: #ecfdf3; color: #16754a; }
.badge-blue { background: #edf4ff; color: #2859a8; }
.badge-purple { background: #f3efff; color: #6252b6; }
.task-title { font-weight: 700; }
.task-meta { margin-top: 2px; color: #718096; font-size: 7.5px; }
.muted { color: #718096; }
.report-divider { height: 1px; margin: 0 0 10px; background: #e8edf3; }
.page-break { page-break-before: always; }
.keep-together { page-break-inside: avoid; }
.report-footer {
    margin-top: 14px;
    padding-top: 8px;
    border-top: 1px solid #dce4ef;
    color: #718096;
    font-size: 7.4px;
    line-height: 1.45;
    text-align: center;
}
</style>
