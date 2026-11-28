@extends('layouts.master')

@section('title', 'HRM Module Guide')

@section('content')
<div class="container-fluid">

    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
        <div>
            <h1 class="h3 text-primary mb-0">HRM Module Guide</h1>
            <small class="text-muted">Employee lifecycle, attendance, leave, payroll, recruitment and permissions</small>
        </div>
        <a href="{{ route('admin.hrm.docs.pdf') }}" class="btn btn-danger">
            <i class="fas fa-file-pdf me-1"></i> Download PDF
        </a>
    </div>

    <div class="card shadow-sm border-0 mb-4">
        <div class="card-body">
            <h4 class="mb-2">Module Purpose</h4>
            <p class="mb-0">
                The HRM module in <strong>{{ $appName }}</strong> manages the people side of the business: employee
                master records, attendance, leave, payroll, recruitment and performance - each tied to a Company and,
                where relevant, an Employee's linked User account (which is how Task assignments and project work
                get attributed to a specific person).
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
                    <tr><td><strong>Employees</strong></td><td>Master record per staff member - company, department, job grade/position, contract, and an optional link to a real User account (needed for Task assignment and the Employee's own Performance tab, which is built from Task assignments).</td></tr>
                    <tr><td><strong>Attendance</strong></td><td>Daily clock-in/clock-out records per employee.</td></tr>
                    <tr><td><strong>Leave Types &amp; Leave</strong></td><td>Admin-defined leave categories (annual, sick, etc.) and the employee leave requests raised against them, with an approve/reject lifecycle.</td></tr>
                    <tr><td><strong>Shifts &amp; Rosters</strong></td><td>Defines work shift patterns and assigns employees to a roster.</td></tr>
                    <tr><td><strong>Job Grades &amp; Job Positions</strong></td><td>Organizational structure - the grade/position an employee holds, used for reporting and payroll banding.</td></tr>
                    <tr><td><strong>Contracts</strong></td><td>Employment contract records per employee, with a termination action when employment ends.</td></tr>
                    <tr><td><strong>Payroll &amp; Payroll Runs</strong></td><td>Per-employee payroll records, processed in batches ("runs") that can be approved and posted.</td></tr>
                    <tr><td><strong>Recruitment</strong></td><td>Job openings, applicants, and interview scheduling for hiring.</td></tr>
                    <tr><td><strong>Performance</strong></td><td>Employee performance tracking - on the Employee's own detail page, this is partly auto-built from their Task assignment history (completion rate, overdue count) when they have a linked User account.</td></tr>
                </tbody>
            </table>
        </div>
    </div>

    {{-- WORKFLOW --}}
    <div class="card shadow-sm border-0 mb-4">
        <div class="card-header bg-white"><h5 class="mb-0">2. End-to-End Workflow</h5></div>
        <div class="card-body">
            <ol class="mb-0">
                <li class="mb-2"><strong>Onboard the Employee</strong> - create the master record (company, department, job grade/position), link a User account if they'll be assigned Tasks.</li>
                <li class="mb-2"><strong>Set up Contract &amp; Shift/Roster</strong> - record the employment contract and assign a shift/roster if attendance is shift-based.</li>
                <li class="mb-2"><strong>Track Attendance</strong> - daily clock-in/out records accumulate for the pay period.</li>
                <li class="mb-2"><strong>Handle Leave</strong> - employee raises a leave request against a Leave Type; a supervisor approves or rejects it.</li>
                <li class="mb-2"><strong>Run Payroll</strong> - a payroll run is created for the period, reviewed, approved, then posted.</li>
                <li class="mb-2"><strong>Recruit when needed</strong> - open a job opening, track applicants through to interview, and onboard the successful candidate as a new Employee.</li>
                <li class="mb-0"><strong>Review Performance</strong> - an Employee linked to a User account shows their Task completion/overdue history on their own detail page.</li>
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
                        <h6>3.1 Leave SOP</h6>
                        <ol class="mb-0">
                            <li>Employee selects a Leave Type and submits the request with dates.</li>
                            <li>Supervisor reviews and approves or rejects.</li>
                            <li>Approved leave should be reflected against attendance for that period.</li>
                        </ol>
                    </div>
                </div>
                <div class="col-xl-6">
                    <div class="border rounded p-3 h-100 bg-light">
                        <h6>3.2 Payroll SOP</h6>
                        <ol class="mb-0">
                            <li>Create a payroll run for the period.</li>
                            <li>Review each employee's payslip for accuracy before approval.</li>
                            <li>Approve the run, then post it - posted runs should not be edited directly; use a correction run instead.</li>
                        </ol>
                    </div>
                </div>
                <div class="col-xl-6">
                    <div class="border rounded p-3 h-100 bg-light">
                        <h6>3.3 Contract SOP</h6>
                        <ol class="mb-0">
                            <li>Record the contract at the start of employment.</li>
                            <li>Terminate the contract (not delete it) when employment ends, preserving history.</li>
                        </ol>
                    </div>
                </div>
                <div class="col-xl-6">
                    <div class="border rounded p-3 h-100 bg-light">
                        <h6>3.4 Recruitment SOP</h6>
                        <ol class="mb-0">
                            <li>Open a job opening against a job position.</li>
                            <li>Log applicants and schedule interviews.</li>
                            <li>On a successful hire, create the real Employee record and link their User account.</li>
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
                    <tr><td>Employees</td><td class="font-monospace small">hrm.employees.view / .create / .edit / .delete</td></tr>
                    <tr><td>Attendance</td><td class="font-monospace small">hrm.attendance.view / .create / .edit / .delete</td></tr>
                    <tr><td>Leave</td><td class="font-monospace small">hrm.leaves.view, hrm.leave.create / .edit / .delete / .approve / .reject</td></tr>
                    <tr><td>Leave Types</td><td class="font-monospace small">hrm.leave_types.view / .create / .edit / .delete</td></tr>
                    <tr><td>Shifts / Rosters</td><td class="font-monospace small">hrm.shifts.view / .manage, hrm.rosters.view / .manage</td></tr>
                    <tr><td>Job Grades / Positions</td><td class="font-monospace small">hrm.job_grades.view / .manage, hrm.job_positions.view / .manage</td></tr>
                    <tr><td>Contracts</td><td class="font-monospace small">hrm.contracts.view / .create / .edit / .delete / .terminate</td></tr>
                    <tr><td>Payroll</td><td class="font-monospace small">hrm.payroll.view / .create / .edit / .delete</td></tr>
                    <tr><td>Payroll Runs</td><td class="font-monospace small">hrm.payroll_runs.view / .create / .edit_payslip / .approve / .post / .delete</td></tr>
                    <tr><td>Recruitment</td><td class="font-monospace small">hrm.recruitment.openings.view / .manage, .applicants.view / .manage, .interviews.manage</td></tr>
                    <tr><td>This Guide</td><td class="font-monospace small">hrm.docs.view</td></tr>
                </tbody>
            </table>
        </div>
    </div>

</div>
@endsection
