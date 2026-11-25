@extends('layouts.master')

@section('title', 'Project Plan')

@php
    $statusBadge = match ($plan->status) {
        'approved'  => '<span class="badge bg-info">APPROVED</span>',
        'converted' => '<span class="badge bg-success">CONVERTED</span>',
        'cancelled' => '<span class="badge bg-secondary">CANCELLED</span>',
        default     => '<span class="badge bg-light text-dark border">DRAFT</span>',
    };
    $byParent = $plan->items->groupBy('parent_item_id');
    $totalHours = $plan->items->sum('estimated_hours');
    $totalCost = $plan->items->sum('estimated_cost');
@endphp

@section('content')
<div class="container-fluid">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
            <h1 class="h3 text-primary mb-0">{{ $plan->title }} {!! $statusBadge !!}</h1>
            <p class="text-muted mb-0">{{ $project->project_name }} / Planning / v{{ $plan->version }}</p>
        </div>
        <div>
            @if($plan->status === 'draft')
                @can('projects.projects.plans.edit')
                    <a href="{{ route('admin.project_plans.edit', $plan->id) }}" class="btn btn-outline-primary"><i class="fas fa-edit mr-1"></i> Edit</a>
                @endcan
                @can('projects.projects.plans.approve')
                    <button type="button" class="btn btn-info" id="approveBtn"><i class="fas fa-check mr-1"></i> Approve</button>
                @endcan
            @elseif($plan->status === 'approved')
                @can('projects.projects.plans.approve')
                    <button type="button" class="btn btn-outline-secondary" id="reopenBtn"><i class="fas fa-undo mr-1"></i> Reopen to Draft</button>
                @endcan
                @can('projects.projects.plans.convert')
                    <button type="button" class="btn btn-success" id="convertBtn"><i class="fas fa-random mr-1"></i> Convert to Tasks</button>
                @endcan
            @endif
            @if(!$plan->isTerminal())
                @can('projects.projects.plans.cancel')
                    <button type="button" class="btn btn-outline-danger" id="cancelBtn"><i class="fas fa-ban mr-1"></i> Cancel</button>
                @endcan
            @endif
            <a href="{{ route('admin.projects.show', $project->id) }}" class="btn btn-outline-secondary"><i class="fas fa-arrow-left mr-1"></i> Back to Project</a>
        </div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-md-3"><div class="card shadow-sm"><div class="card-body"><div class="text-muted small">Rows</div><div class="h5 mb-0">{{ $plan->items->count() }}</div></div></div></div>
        <div class="col-md-3"><div class="card shadow-sm"><div class="card-body"><div class="text-muted small">Estimated Hours</div><div class="h5 mb-0">{{ number_format($totalHours, 2) }}</div></div></div></div>
        <div class="col-md-3"><div class="card shadow-sm"><div class="card-body"><div class="text-muted small">Estimated Cost</div><div class="h5 mb-0">{{ number_format($totalCost, 2) }}</div></div></div></div>
        <div class="col-md-3"><div class="card shadow-sm"><div class="card-body"><div class="text-muted small">Project Budget</div><div class="h5 mb-0">{{ $project->budget !== null ? number_format($project->budget, 2) : '—' }}</div></div></div></div>
    </div>

    @if($plan->notes)
        <div class="card shadow-sm mb-3"><div class="card-body"><strong>Notes:</strong> {{ $plan->notes }}</div></div>
    @endif

    <div class="card shadow">
        <div class="card-header bg-white"><h6 class="mb-0 text-primary">Work Breakdown Structure</h6></div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-bordered align-middle">
                    <thead class="bg-light">
                        <tr>
                            <th>Title</th>
                            <th>Component</th>
                            <th class="text-center">Milestone</th>
                            <th>Est. Hours</th>
                            <th>Est. Cost</th>
                            <th>Planned Start</th>
                            <th>Planned End</th>
                            <th>Depends On</th>
                            <th>Converted</th>
                        </tr>
                    </thead>
                    <tbody>
                        @include('projects.project_plans.partials.item-tree', ['byParent' => $byParent, 'parentId' => null, 'level' => 0])
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
$.ajaxSetup({ headers: {'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')} });

$('#approveBtn').on('click', function(){
    Swal.fire({ title: 'Approve this plan?', text: 'It will be locked and ready to convert into tasks.', icon: 'question', showCancelButton: true }).then(r => {
        if (!r.isConfirmed) return;
        $.post("{{ route('admin.project_plans.approve', $plan->id) }}").done(() => location.reload())
            .fail(x => Swal.fire('Error', x.responseJSON?.message || 'Could not approve.', 'error'));
    });
});

$('#reopenBtn').on('click', function(){
    $.post("{{ route('admin.project_plans.reopen', $plan->id) }}").done(() => location.reload())
        .fail(x => Swal.fire('Error', x.responseJSON?.message || 'Could not reopen.', 'error'));
});

$('#convertBtn').on('click', function(){
    Swal.fire({ title: 'Convert to real tasks?', text: 'This creates Tasks/Milestones from every row and cannot be undone.', icon: 'warning', showCancelButton: true }).then(r => {
        if (!r.isConfirmed) return;
        $.post("{{ route('admin.project_plans.convert', $plan->id) }}").done(res => {
            Swal.fire('Converted', res.message, 'success').then(() => location.reload());
        }).fail(x => Swal.fire('Error', x.responseJSON?.message || 'Could not convert.', 'error'));
    });
});

$('#cancelBtn').on('click', function(){
    Swal.fire({ title: 'Cancel this plan?', input: 'text', inputLabel: 'Reason', inputValidator: v => !v && 'A reason is required.', showCancelButton: true }).then(r => {
        if (!r.isConfirmed) return;
        $.post("{{ route('admin.project_plans.cancel', $plan->id) }}", { reason: r.value }).done(() => location.reload())
            .fail(x => Swal.fire('Error', x.responseJSON?.message || 'Could not cancel.', 'error'));
    });
});
</script>
@endpush
