@extends('layouts.master')

@section('title', $inspection->title)

@section('content')
<meta name="csrf-token" content="{{ csrf_token() }}">
<div class="container-fluid">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h1 class="h4 text-primary mb-1">{{ $inspection->title }}</h1>
            <div class="text-muted">
                {{ $inspection->inspection_type }} &middot;
                @if($inspection->result)
                    <span class="badge bg-{{ $inspection->result === 'fail' ? 'danger' : ($inspection->result === 'pass_with_findings' ? 'warning' : 'success') }}">{{ strtoupper(str_replace('_',' ', $inspection->result)) }}</span>
                    &middot;
                @endif
                Status: <span class="badge bg-{{ $inspection->status === 'completed' ? 'success' : 'secondary' }}">{{ strtoupper($inspection->status) }}</span>
            </div>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('admin.hse.inspections.index') }}" class="btn btn-outline-secondary"><i class="fas fa-arrow-left me-1"></i> Back</a>
            @if($inspection->status === 'draft')
                @can('hse.inspections.edit')
                <a href="{{ route('admin.hse.inspections.edit', $inspection->id) }}" class="btn btn-outline-primary"><i class="fas fa-edit me-1"></i> Edit</a>
                <button class="btn btn-success" id="btnComplete"><i class="fas fa-check me-1"></i> Complete Inspection</button>
                @endcan
            @endif
        </div>
    </div>

    <div class="row g-3">
        <div class="col-lg-8">
            <div class="card shadow-sm mb-3">
                <div class="card-body">
                    <div class="row g-3">
                        <div class="col-md-4"><div class="text-muted small">Inspected</div><div>{{ $inspection->inspected_at->format('d M Y, H:i') }}</div></div>
                        <div class="col-md-4"><div class="text-muted small">Inspector</div><div>{{ $inspection->inspector->name ?? '—' }}</div></div>
                        <div class="col-md-4"><div class="text-muted small">Project</div><div><x-entity-link :href="$inspection->project ? route('admin.projects.show', $inspection->project->id) : null">{{ $inspection->project->project_name ?? '—' }}</x-entity-link></div></div>
                        @if($inspection->work_order_id)
                        <div class="col-md-4"><div class="text-muted small">Work Order</div><div><x-entity-link :href="route('admin.production.work-orders.show', $inspection->work_order_id)">{{ $inspection->workOrder->work_order_number ?? '—' }}</x-entity-link></div></div>
                        @endif
                        @if($inspection->notes)
                        <div class="col-12"><div class="text-muted small">Notes</div><div style="white-space:pre-wrap;">{{ $inspection->notes }}</div></div>
                        @endif
                    </div>
                </div>
            </div>

            <div class="card shadow-sm">
                <div class="card-header bg-white d-flex justify-content-between align-items-center">
                    <strong>Checklist</strong>
                    @if($inspection->checklist_type === 'graded')
                        <span>
                            <span class="badge bg-{{ $inspection->is_passed ? 'success' : 'danger' }}">{{ $inspection->is_passed ? 'PASSED' : 'NOT PASSED' }}</span>
                            <span class="text-muted small ms-2">{{ $inspection->progress_percent }}% (threshold {{ $inspection->pass_threshold_percent ?? 0 }}%)</span>
                        </span>
                    @endif
                </div>
                <ul class="list-group list-group-flush">
                    @forelse($inspection->items as $item)
                        <li class="list-group-item d-flex justify-content-between align-items-start">
                            <div>
                                @if($inspection->checklist_type === 'graded')
                                    <span class="badge bg-secondary me-2">{{ $item->achieved_score ?? '—' }} / {{ $item->max_score }} (w{{ $item->weight }})</span>
                                @else
                                    <i class="fas {{ $item->is_checked ? 'fa-check-square text-success' : 'fa-square text-muted' }} me-2"></i>
                                @endif
                                {{ $item->label }}
                                @if($item->notes)
                                    <div class="text-muted small">{{ $item->notes }}</div>
                                @endif
                            </div>
                        </li>
                    @empty
                        <li class="list-group-item text-muted">No checklist items recorded.</li>
                    @endforelse
                </ul>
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
                    @forelse($inspection->tasks as $task)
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

<div class="modal fade" id="completeModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form class="modal-content" id="completeForm">
            <div class="modal-header">
                <h5 class="modal-title">Complete Inspection</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <label class="form-label">Result <span class="text-danger">*</span></label>
                <select name="result" class="form-control" required>
                    <option value="pass">Pass</option>
                    <option value="pass_with_findings">Pass with Findings</option>
                    <option value="fail">Fail</option>
                </select>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-success">Complete</button>
            </div>
        </form>
    </div>
</div>
@endsection

@push('scripts')
<script>
(function () {
    const csrf = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
    const completeModalEl = document.getElementById('completeModal');
    const completeModal = completeModalEl ? new bootstrap.Modal(completeModalEl) : null;

    $('#btnComplete').on('click', function () { completeModal?.show(); });

    $('#completeForm').on('submit', function (e) {
        e.preventDefault();
        $.ajax({
            url: "{{ route('admin.hse.inspections.complete', $inspection->id) }}",
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': csrf },
            data: { result: $('[name=result]').val() },
            success: () => window.location.reload(),
            error: xhr => alert(xhr.responseJSON?.message || 'Could not complete inspection.')
        });
    });
})();
</script>
@endpush
