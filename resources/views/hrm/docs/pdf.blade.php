<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>HRM Module Guide</title>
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
        <h2>HRM Module Guide</h2>
        <div class="muted">Employee lifecycle, attendance, leave, payroll, recruitment and permissions</div>
    </div>

    <div class="section box">
        <h3>1. Module Purpose</h3>
        <p>Manages the people side of the business: employee master records, attendance, leave, payroll, recruitment and performance - tied to a Company and, where relevant, an Employee's linked User account.</p>
    </div>

    <div class="section">
        <h3>2. Core Components</h3>
        <table>
            <tr><th style="width:22%">Component</th><th>Purpose</th></tr>
            <tr><td>Employees</td><td>Master record per staff member, with an optional linked User account.</td></tr>
            <tr><td>Attendance</td><td>Daily clock-in/out records.</td></tr>
            <tr><td>Leave Types / Leave</td><td>Leave categories and employee leave requests with approve/reject.</td></tr>
            <tr><td>Shifts / Rosters</td><td>Work shift patterns and roster assignment.</td></tr>
            <tr><td>Job Grades / Positions</td><td>Organizational structure used for reporting and payroll banding.</td></tr>
            <tr><td>Contracts</td><td>Employment contract records, terminated (not deleted) at end of employment.</td></tr>
            <tr><td>Payroll / Payroll Runs</td><td>Per-employee payroll, processed in approvable/postable batches.</td></tr>
            <tr><td>Recruitment</td><td>Job openings, applicants, and interviews.</td></tr>
            <tr><td>Performance</td><td>Partly auto-built from Task assignment history when linked to a User account.</td></tr>
        </table>
    </div>

    <div class="section">
        <h3>3. Standard Operating Procedure</h3>
        <div class="box">
            <h4>3.1 Leave</h4>
            <ol><li>Submit request against a Leave Type.</li><li>Supervisor approves or rejects.</li></ol>
        </div>
        <div class="box">
            <h4>3.2 Payroll</h4>
            <ol><li>Create a payroll run.</li><li>Review each payslip.</li><li>Approve, then post - use a correction run for fixes, not direct edits.</li></ol>
        </div>
        <div class="box">
            <h4>3.3 Contracts</h4>
            <ol><li>Record at start of employment.</li><li>Terminate (not delete) at end of employment.</li></ol>
        </div>
        <div class="box">
            <h4>3.4 Recruitment</h4>
            <ol><li>Open a job opening.</li><li>Log applicants and interviews.</li><li>Convert a successful hire into a real Employee record.</li></ol>
        </div>
    </div>

    <div class="section">
        <h3>4. Permission Matrix</h3>
        <table>
            <tr><th style="width:30%">Area</th><th>Permission Keys</th></tr>
            <tr><td>Employees</td><td>hrm.employees.view/create/edit/delete</td></tr>
            <tr><td>Attendance</td><td>hrm.attendance.view/create/edit/delete</td></tr>
            <tr><td>Leave</td><td>hrm.leaves.view, hrm.leave.create/edit/delete/approve/reject</td></tr>
            <tr><td>Leave Types</td><td>hrm.leave_types.view/create/edit/delete</td></tr>
            <tr><td>Shifts / Rosters</td><td>hrm.shifts.view/manage, hrm.rosters.view/manage</td></tr>
            <tr><td>Job Grades / Positions</td><td>hrm.job_grades.view/manage, hrm.job_positions.view/manage</td></tr>
            <tr><td>Contracts</td><td>hrm.contracts.view/create/edit/delete/terminate</td></tr>
            <tr><td>Payroll</td><td>hrm.payroll.view/create/edit/delete</td></tr>
            <tr><td>Payroll Runs</td><td>hrm.payroll_runs.view/create/edit_payslip/approve/post/delete</td></tr>
            <tr><td>Recruitment</td><td>hrm.recruitment.openings.view/manage, .applicants.view/manage, .interviews.manage</td></tr>
        </table>
    </div>
</body>
</html>
