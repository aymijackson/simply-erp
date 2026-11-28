@extends('layouts.master')

@section('title', $user->name)

@section('content')
<div class="container-fluid">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h1 class="h3 mb-0 text-gray-800">{{ $user->name }}</h1>
        <a href="{{ route('admin.users.index') }}" class="btn btn-outline-secondary"><i class="fas fa-arrow-left me-1"></i> Back</a>
    </div>

    <div class="card shadow mb-4">
        <div class="card-header bg-white"><h6 class="mb-0 text-primary">Overview</h6></div>
        <div class="card-body">
            <div class="row g-3">
                <div class="col-md-4"><div class="text-muted small">Email</div><div>{{ $user->email }}</div></div>
                <div class="col-md-4">
                    <div class="text-muted small">Home Company</div>
                    <div><x-entity-link :href="$user->company ? route('admin.companies.show', $user->company->id) : null">{{ $user->company->name ?? '—' }}</x-entity-link></div>
                </div>
                <div class="col-md-4">
                    <div class="text-muted small">Roles</div>
                    <div>
                        @forelse($user->roles as $role)
                            <span class="badge bg-secondary">{{ $role->name }}</span>
                        @empty
                            —
                        @endforelse
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="card shadow">
        <div class="card-header bg-white"><h6 class="mb-0 text-primary">Assigned Tasks</h6></div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-bordered table-sm mb-0">
                    <thead class="bg-light">
                        <tr><th>Task</th><th>Project</th><th>Status</th><th>Due Date</th></tr>
                    </thead>
                    <tbody>
                    @forelse($tasks as $task)
                        <tr>
                            <td>{{ $task->task_name }}</td>
                            <td>
                                <x-entity-link :href="$task->project ? route('admin.projects.show', $task->project->id) : null">{{ $task->project->project_name ?? '—' }}</x-entity-link>
                            </td>
                            <td><span class="badge bg-secondary">{{ strtoupper($task->status) }}</span></td>
                            <td>{{ optional($task->due_date)->format('d M Y') ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="text-center text-muted py-3">No tasks assigned.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection
