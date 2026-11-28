<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Production Module Guide</title>
    <style>
        body{ font-family: DejaVu Sans, sans-serif; font-size: 11px; color:#222; line-height:1.5; }
        h1,h2,h3,h4{ margin:0 0 8px 0; color:#1d4ed8; }
        .muted{ color:#666; }
        .section{ margin-bottom:18px; }
        .box{ border:1px solid #d9dee7; border-radius:6px; padding:10px; margin-bottom:10px; background:#fafafa; }
        table{ width:100%; border-collapse:collapse; margin-top:8px; }
        th, td{ border:1px solid #d9dee7; padding:7px; vertical-align:top; }
        th{ background:#eef2ff; text-align:left; }
        ul, ol{ margin:6px 0 0 18px; padding:0; }
    </style>
</head>
<body>
    <div style="margin-bottom: 12px;">@include('partials.pdf.logo', ['company' => $company ?? []])</div>
    <div class="section">
        <h1>{{ $appName }} ERP</h1>
        <h2>Production Module Guide</h2>
        <div class="muted">BOM/Routing setup, Work Order lifecycle, labour costing, yield tracking and analytics</div>
    </div>

    <div class="section box">
        <h3>1. Module Purpose</h3>
        <p>Manages manufacturing: Bill of Materials, Routing/Work Centers, Work Order execution (release through completion), hourly-rate labour costing, good-vs-scrap yield tracking, and portfolio analytics.</p>
    </div>

    <div class="section">
        <h3>2. Core Components</h3>
        <table>
            <tr><th style="width:24%">Component</th><th>Purpose</th></tr>
            <tr><td>Bill of Materials (BOM)</td><td>Materials/quantities needed per unit of finished item; create→approve lifecycle.</td></tr>
            <tr><td>Routing / Work Centers</td><td>Production step sequence and the work center performing each, driving labour cost.</td></tr>
            <tr><td>Work Orders</td><td>A real production run - release, execute, pause/cancel, or complete.</td></tr>
            <tr><td>Work Order Materials / Steps</td><td>Actual materials consumed and steps executed for one run.</td></tr>
            <tr><td>BOM Deficits</td><td>Flags when required materials exceed available stock.</td></tr>
            <tr><td>Production Analytics</td><td>Portfolio dashboard across every Work Order.</td></tr>
        </table>
    </div>

    <div class="section">
        <h3>3. Standard Operating Procedure</h3>
        <div class="box">
            <h4>3.1 BOM/Routing</h4>
            <ol><li>Build and approve the BOM.</li><li>Build and approve the Routing.</li></ol>
        </div>
        <div class="box">
            <h4>3.2 Work Order Lifecycle</h4>
            <ol><li>Create against an approved BOM/Routing.</li><li>Release - resolve any material deficit first.</li><li>Execute; pause instead of leaving it half-done if interrupted.</li><li>Complete (good output + scrap) or cancel.</li></ol>
        </div>
        <div class="box">
            <h4>3.3 Labour Costing</h4>
            <ol><li>Work centers carry an hourly rate.</li><li>Time logged against a step accrues cost at that rate.</li></ol>
        </div>
        <div class="box">
            <h4>3.4 Yield Tracking</h4>
            <ol><li>Record good output separately from scrap/waste on completion.</li></ol>
        </div>
    </div>

    <div class="section">
        <h3>4. Permission Matrix</h3>
        <table>
            <tr><th style="width:32%">Area</th><th>Permission Keys</th></tr>
            <tr><td>BOM</td><td>production.boms.view/create/edit/delete/approve</td></tr>
            <tr><td>BOM Items</td><td>production.bom_items.view/manage</td></tr>
            <tr><td>BOM Deficits</td><td>production.bom_deficits.view, .bom_deficit_transactions.view/manage</td></tr>
            <tr><td>Routing</td><td>production.routings.view/manage, .steps.view</td></tr>
            <tr><td>Work Centers</td><td>production.work_centers.view/manage</td></tr>
            <tr><td>Work Orders</td><td>production.work_orders.view/create/edit/delete/release/execute/complete/cancel/close/export</td></tr>
            <tr><td>WO Materials / Steps</td><td>production.work_order_materials.view, .work_order_steps.view</td></tr>
            <tr><td>WO Cost Types</td><td>production.work_orders.cost_types.view/manage</td></tr>
            <tr><td>Analytics</td><td>production.analytics.view</td></tr>
        </table>
        <p class="muted">Note: granular per-action Work Order permissions replaced an earlier single production.*.manage catch-all - a role built before that change needs these re-granted individually.</p>
    </div>
</body>
</html>
