@extends('layouts.master')

@section('title', $contractor->name)

@section('content')
<div class="container-fluid">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h1 class="h3 text-primary mb-0">{{ $contractor->name }}</h1>
            <small class="text-muted">{{ ucfirst($contractor->type) }}{{ $contractor->trade ? ' · '.$contractor->trade : '' }}</small>
        </div>
        <a href="{{ route('admin.contractors.index') }}" class="btn btn-outline-secondary"><i class="fas fa-arrow-left me-1"></i> Back</a>
    </div>

    <div class="card shadow mb-4">
        <div class="card-header bg-white"><h6 class="mb-0 text-primary">Overview</h6></div>
        <div class="card-body">
            <div class="row g-3">
                <div class="col-md-3"><div class="text-muted small">Status</div><div><span class="badge bg-{{ $contractor->status === 'active' ? 'success' : 'secondary' }}">{{ ucfirst($contractor->status) }}</span></div></div>
                <div class="col-md-3"><div class="text-muted small">Contact</div><div>{{ $contractor->contact_name ?: '—' }}</div></div>
                <div class="col-md-3"><div class="text-muted small">Email</div><div>{{ $contractor->email ?: '—' }}</div></div>
                <div class="col-md-3"><div class="text-muted small">Phone</div><div>{{ $contractor->phone ?: '—' }}</div></div>
                <div class="col-md-3"><div class="text-muted small">Registration No.</div><div>{{ $contractor->registration_no ?: '—' }}</div></div>
                <div class="col-md-3">
                    <div class="text-muted small">Company</div>
                    <div><x-entity-link :href="$contractor->company ? route('admin.companies.show', $contractor->company->id) : null">{{ $contractor->company->name ?? '—' }}</x-entity-link></div>
                </div>
                <div class="col-md-3"><div class="text-muted small">Total Costs Recorded</div><div class="fw-bold">{{ number_format((float) $costsTotal, 2) }}</div></div>
            </div>
        </div>
    </div>

    <div class="row">
        <div class="col-md-6">
            <div class="card shadow mb-4">
                <div class="card-header bg-white"><h6 class="mb-0 text-primary">Employees (Secondment)</h6></div>
                <ul class="list-group list-group-flush">
                    @forelse($employees as $employee)
                        <li class="list-group-item">{{ $employee->full_name ?? trim(($employee->first_name ?? '').' '.($employee->last_name ?? '')) }}</li>
                    @empty
                        <li class="list-group-item text-muted">No employees linked.</li>
                    @endforelse
                </ul>
            </div>
        </div>

        <div class="col-md-6">
            <div class="card shadow mb-4">
                <div class="card-header bg-white"><h6 class="mb-0 text-primary">Assigned Tasks (WBS)</h6></div>
                <ul class="list-group list-group-flush">
                    @forelse($tasks as $task)
                        <li class="list-group-item d-flex justify-content-between align-items-center">
                            <div>
                                {{ $task->task_name }}
                                <div class="text-muted small"><x-entity-link :href="$task->project ? route('admin.projects.show', $task->project->id) : null">{{ $task->project->project_name ?? '—' }}</x-entity-link></div>
                            </div>
                            <span class="badge bg-secondary">{{ strtoupper($task->status) }}</span>
                        </li>
                    @empty
                        <li class="list-group-item text-muted">No tasks assigned.</li>
                    @endforelse
                </ul>
            </div>
        </div>
    </div>

    <div class="card shadow">
        <div class="card-header bg-white"><h6 class="mb-0 text-primary">Recent Project Costs (Subcontract)</h6></div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-bordered table-sm mb-0">
                    <thead class="bg-light">
                        <tr><th>Date</th><th>Project</th><th>Description</th><th class="text-end">Amount</th></tr>
                    </thead>
                    <tbody>
                    @forelse($recentCosts as $cost)
                        <tr>
                            <td>{{ optional($cost->cost_date)->format('d M Y') ?? '—' }}</td>
                            <td><x-entity-link :href="$cost->project ? route('admin.projects.show', $cost->project->id) : null">{{ $cost->project->project_name ?? '—' }}</x-entity-link></td>
                            <td>{{ $cost->description ?? '—' }}</td>
                            <td class="text-end">{{ number_format((float) $cost->amount, 2) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="text-center text-muted py-3">No costs recorded yet.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="card shadow mt-4">
        <div class="card-header bg-white"><h6 class="mb-0 text-primary">Documents (Certificates, Permits, Inductions)</h6></div>
        <div class="card-body">
            @include('documents.partials.linked-documents-tab', ['model' => $contractor])
        </div>
    </div>
</div>
@endsection
