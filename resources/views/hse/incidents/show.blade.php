@extends('layouts.master')

@section('title', $incident->title)

@section('content')
<meta name="csrf-token" content="{{ csrf_token() }}">
<div class="container-fluid">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h1 class="h4 text-primary mb-1">{{ $incident->title }}</h1>
            <div class="text-muted">
                {{ ucwords(str_replace('_', ' ', $incident->incident_type)) }} &middot;
                <span class="badge bg-{{ $incident->severity === 'fatal' ? 'danger' : ($incident->severity === 'major' ? 'warning' : 'secondary') }}">{{ ucfirst($incident->severity) }}</span>
                &middot; Status:
                <span class="badge bg-{{ $incident->status === 'closed' ? 'success' : ($incident->status === 'investigating' ? 'warning' : 'secondary') }}">{{ strtoupper($incident->status) }}</span>
            </div>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('admin.hse.incidents.index') }}" class="btn btn-outline-secondary"><i class="fas fa-arrow-left me-1"></i> Back</a>
            @if($incident->status !== 'closed')
                @can('hse.incidents.edit')
                <a href="{{ route('admin.hse.incidents.edit', $incident->id) }}" class="btn btn-outline-primary"><i class="fas fa-edit me-1"></i> Edit</a>
                @if($incident->status === 'reported')
                <button class="btn btn-warning" id="btnInvestigate"><i class="fas fa-search me-1"></i> Start Investigation</button>
                @endif
                <button class="btn btn-success" id="btnClose"><i class="fas fa-check me-1"></i> Close Incident</button>
                @endcan
            @endif
        </div>
    </div>

    <div class="row g-3">
        <div class="col-lg-8">
            <div class="card shadow-sm mb-3">
                <div class="card-body">
                    <div class="row g-3">
                        <div class="col-md-4"><div class="text-muted small">Occurred</div><div>{{ $incident->occurred_at->format('d M Y, H:i') }}</div></div>
                        <div class="col-md-4"><div class="text-muted small">Location</div><div>{{ $incident->location ?: '—' }}</div></div>
                        <div class="col-md-4"><div class="text-muted small">Project</div><div><x-entity-link :href="$incident->project ? route('admin.projects.show', $incident->project->id) : null">{{ $incident->project->project_name ?? '—' }}</x-entity-link></div></div>
                        @if($incident->work_order_id)
                        <div class="col-md-4"><div class="text-muted small">Work Order</div><div><x-entity-link :href="route('admin.production.work-orders.show', $incident->work_order_id)">{{ $incident->workOrder->work_order_number ?? '—' }}</x-entity-link></div></div>
                        @endif
                        <div class="col-md-4"><div class="text-muted small">Reported By</div><div>{{ $incident->reporter->name ?? '—' }}</div></div>
                        @if($incident->status === 'closed')
                        <div class="col-md-4"><div class="text-muted small">Closed By</div><div>{{ $incident->closer->name ?? '—' }}</div></div>
                        <div class="col-md-4"><div class="text-muted small">Closed At</div><div>{{ optional($incident->closed_at)->format('d M Y, H:i') ?: '—' }}</div></div>
                        @endif
                        <div class="col-12"><div class="text-muted small">Description</div><div style="white-space:pre-wrap;">{{ $incident->description }}</div></div>
                        @if($incident->immediate_action_taken)
                        <div class="col-12"><div class="text-muted small">Immediate Action Taken</div><div style="white-space:pre-wrap;">{{ $incident->immediate_action_taken }}</div></div>
                        @endif
                        @if($incident->closing_summary)
                        <div class="col-12"><div class="text-muted small">Closing Summary</div><div style="white-space:pre-wrap;">{{ $incident->closing_summary }}</div></div>
                        @endif
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-4">
            <div class="card shadow-sm">
                <div class="card-header bg-white d-flex justify-content-between align-items-center">
                    <strong>Corrective Actions</strong>
                    @can('tasks.create')
                    <a href="{{ route('admin.tasks.index') }}" class="btn btn-sm btn-outline-primary">+ New Task</a>
                    @endcan
                </div>
                <ul class="list-group list-group-flush">
                    @forelse($incident->tasks as $task)
                        <li class="list-group-item">
                            <div class="d-flex justify-content-between">
                                <span>{{ $task->task_name }}</span>
                                <span class="badge bg-secondary">{{ strtoupper($task->status) }}</span>
                            </div>
                            <div class="text-muted small">{{ $task->assignees->pluck('name')->implode(', ') ?: 'Unassigned' }}</div>
                        </li>
                    @empty
                        <li class="list-group-item text-muted">No corrective actions raised yet.</li>
                    @endforelse
                </ul>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="closeModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form class="modal-content" id="closeForm">
            <div class="modal-header">
                <h5 class="modal-title">Close Incident</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <label class="form-label">Closing Summary <span class="text-danger">*</span></label>
                <textarea name="closing_summary" class="form-control" rows="4" required></textarea>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-success">Close Incident</button>
            </div>
        </form>
    </div>
</div>
@endsection

@push('scripts')
<script>
(function () {
    const csrf = document.querySelector('meta[name="csrf-token"]').getAttribute('content');

    $('#btnInvestigate').on('click', function () {
        if (!confirm('Move this incident to Investigating?')) return;
        $.post({ url: "{{ route('admin.hse.incidents.investigate', $incident->id) }}", headers: { 'X-CSRF-TOKEN': csrf } })
            .done(() => window.location.reload())
            .fail(xhr => alert(xhr.responseJSON?.message || 'Could not update.'));
    });

    const closeModalEl = document.getElementById('closeModal');
    const closeModal = closeModalEl ? new bootstrap.Modal(closeModalEl) : null;

    $('#btnClose').on('click', function () { closeModal?.show(); });

    $('#closeForm').on('submit', function (e) {
        e.preventDefault();
        $.ajax({
            url: "{{ route('admin.hse.incidents.close', $incident->id) }}",
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': csrf },
            data: { closing_summary: $('[name=closing_summary]').val() },
            success: () => window.location.reload(),
            error: xhr => alert(xhr.responseJSON?.message || 'Could not close incident.')
        });
    });
})();
</script>
@endpush
