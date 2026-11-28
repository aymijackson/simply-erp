@extends('layouts.master')

@section('title', 'Production Module Guide')

@section('content')
<div class="container-fluid">

    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
        <div>
            <h1 class="h3 text-primary mb-0">Production Module Guide</h1>
            <small class="text-muted">BOM/Routing setup, Work Order lifecycle, labour costing, yield tracking and analytics</small>
        </div>
        <a href="{{ route('admin.production.docs.pdf') }}" class="btn btn-danger">
            <i class="fas fa-file-pdf me-1"></i> Download PDF
        </a>
    </div>

    <div class="card shadow-sm border-0 mb-4">
        <div class="card-body">
            <h4 class="mb-2">Module Purpose</h4>
            <p class="mb-0">
                The Production module in <strong>{{ $appName }}</strong> manages manufacturing: what a finished item
                is made of (Bill of Materials), how it's made (Routing/Work Centers), the actual production run
                (Work Orders, from release through completion), what that run actually cost (hourly-rate labour
                costing), how much usable output it produced (good vs. scrap yield), and portfolio-level visibility
                across every work order.
            </p>
        </div>
    </div>

    {{-- COMPONENTS --}}
    <div class="card shadow-sm border-0 mb-4">
        <div class="card-header bg-white"><h5 class="mb-0">1. Core Components</h5></div>
        <div class="card-body table-responsive">
            <table class="table table-bordered align-middle mb-0">
                <thead class="table-light"><tr><th style="width:20%">Component</th><th>Purpose</th></tr></thead>
                <tbody>
                    <tr><td><strong>Bill of Materials (BOM)</strong></td><td>Defines what raw materials/components (and in what quantity) go into producing one unit of a finished item. Goes through a create→approve lifecycle before it can be used on a Work Order.</td></tr>
                    <tr><td><strong>Routing / Work Centers</strong></td><td>Defines the sequence of production steps and which work center performs each one - drives the labour-costing calculation for a Work Order.</td></tr>
                    <tr><td><strong>Work Orders</strong></td><td>A real production run: release raw materials, execute the routing steps, and complete it to receive finished goods into stock. Supports pause and cancel mid-run, not just a one-way complete/fail.</td></tr>
                    <tr><td><strong>Work Order Materials / Steps</strong></td><td>The actual materials consumed and steps executed for one specific Work Order, as distinct from the BOM/Routing templates they were generated from.</td></tr>
                    <tr><td><strong>BOM Deficits</strong></td><td>Flags when a Work Order's required materials exceed what's available, so a shortfall is visible before (or during) the run rather than discovered on the shop floor.</td></tr>
                    <tr><td><strong>Production Analytics</strong></td><td>Portfolio-level dashboard across every Work Order - cost, yield, and throughput, not just one run at a time.</td></tr>
                </tbody>
            </table>
        </div>
    </div>

    {{-- WORKFLOW --}}
    <div class="card shadow-sm border-0 mb-4">
        <div class="card-header bg-white"><h5 class="mb-0">2. End-to-End Workflow</h5></div>
        <div class="card-body">
            <ol class="mb-0">
                <li class="mb-2"><strong>Define the BOM</strong> - list every raw material/component and quantity needed per unit of finished item, then approve it.</li>
                <li class="mb-2"><strong>Define the Routing</strong> - the sequence of steps and which Work Center performs each, used to cost labour by the hour.</li>
                <li class="mb-2"><strong>Create the Work Order</strong> - references an approved BOM/Routing (duplicating an existing BOM/Routing/Work Order is supported, for a repeat run) and a target quantity.</li>
                <li class="mb-2"><strong>Release</strong> - materials are issued from stock against the Work Order; a BOM deficit is flagged here if stock falls short.</li>
                <li class="mb-2"><strong>Execute</strong> - routing steps are worked through; labour cost accrues per the hourly rate of the work center/step.</li>
                <li class="mb-2"><strong>Pause or Cancel (if needed)</strong> - a run in progress can be paused and resumed, or cancelled outright, instead of only ever running to completion or being stuck.</li>
                <li class="mb-2"><strong>Complete</strong> - finished goods are received into stock, split into good output vs. scrap/waste, and the Work Order closes.</li>
                <li class="mb-0"><strong>Review Analytics</strong> - the portfolio dashboard shows cost, yield and throughput across every Work Order, not just the one just completed.</li>
            </ol>
        </div>
    </div>

    {{-- SOP --}}
    <div class="card shadow-sm border-0 mb-4">
        <div class="card-header bg-white"><h5 class="mb-0">3. Standard Operating Procedure (SOP)</h5></div>
        <div class="card-body">
            <div class="row g-4">
                <div class="col-xl-6">
                    <div class="border rounded p-3 h-100 bg-light">
                        <h6>3.1 BOM/Routing SOP</h6>
                        <ol class="mb-0">
                            <li>Build the BOM with every material and quantity required.</li>
                            <li>Build the Routing with every step and its work center.</li>
                            <li>Approve both before they can be used on a real Work Order.</li>
                        </ol>
                    </div>
                </div>
                <div class="col-xl-6">
                    <div class="border rounded p-3 h-100 bg-light">
                        <h6>3.2 Work Order Lifecycle SOP</h6>
                        <ol class="mb-0">
                            <li>Create against an approved BOM/Routing and a target quantity.</li>
                            <li>Release - resolve any flagged material deficit before proceeding.</li>
                            <li>Execute through each routing step; pause instead of leaving it half-done if interrupted.</li>
                            <li>Complete to receive good output (and record scrap/waste) into stock, or cancel if the run can't proceed.</li>
                        </ol>
                    </div>
                </div>
                <div class="col-xl-6">
                    <div class="border rounded p-3 h-100 bg-light">
                        <h6>3.3 Labour Costing SOP</h6>
                        <ol class="mb-0">
                            <li>Each work center carries an hourly rate.</li>
                            <li>Time logged against a routing step accrues labour cost at that rate.</li>
                            <li>Review labour cost against the BOM's expected cost to catch overruns early.</li>
                        </ol>
                    </div>
                </div>
                <div class="col-xl-6">
                    <div class="border rounded p-3 h-100 bg-light">
                        <h6>3.4 Yield Tracking SOP</h6>
                        <ol class="mb-0">
                            <li>On completion, record good output separately from scrap/waste.</li>
                            <li>A consistently high scrap rate against a BOM is a signal to review the BOM or the process, not just the single run.</li>
                        </ol>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- PERMISSIONS --}}
    <div class="card shadow-sm border-0">
        <div class="card-header bg-white"><h5 class="mb-0">4. Permission Matrix</h5></div>
        <div class="card-body table-responsive">
            <table class="table table-bordered table-sm align-middle mb-0">
                <thead class="table-light"><tr><th>Area</th><th>Permission Keys</th></tr></thead>
                <tbody>
                    <tr><td>BOM</td><td class="font-monospace small">production.boms.view / .create / .edit / .delete / .approve</td></tr>
                    <tr><td>BOM Items</td><td class="font-monospace small">production.bom_items.view / .manage</td></tr>
                    <tr><td>BOM Deficits</td><td class="font-monospace small">production.bom_deficits.view, production.bom_deficit_transactions.view / .manage</td></tr>
                    <tr><td>Routing</td><td class="font-monospace small">production.routings.view / .manage, .steps.view</td></tr>
                    <tr><td>Work Centers</td><td class="font-monospace small">production.work_centers.view / .manage</td></tr>
                    <tr><td>Work Orders</td><td class="font-monospace small">production.work_orders.view / .create / .edit / .delete / .release / .execute / .complete / .cancel / .close / .export</td></tr>
                    <tr><td>Work Order Materials / Steps</td><td class="font-monospace small">production.work_order_materials.view, production.work_order_steps.view</td></tr>
                    <tr><td>Work Order Cost Types</td><td class="font-monospace small">production.work_orders.cost_types.view / .manage</td></tr>
                    <tr><td>Analytics</td><td class="font-monospace small">production.analytics.view</td></tr>
                    <tr><td>This Guide</td><td class="font-monospace small">production.docs.view</td></tr>
                </tbody>
            </table>
            <div class="alert alert-light border mt-3 mb-0 small">
                Note: granular per-action Work Order permissions (release/execute/complete/cancel/close, separate from
                create/edit) replaced an earlier single <code>production.*.manage</code> catch-all - a custom role
                built before that change needs these re-granted individually.
            </div>
        </div>
    </div>

</div>
@endsection
