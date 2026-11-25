@extends('layouts.master')

@section('title', 'Edit Project Plan')

@php
    $levelMap = [];
    $itemsPrefill = $plan->items->map(function ($item) use (&$levelMap) {
        $level = $item->parent_item_id ? ($levelMap[$item->parent_item_id] ?? 0) + 1 : 0;
        $levelMap[$item->id] = $level;

        return [
            'client_id'             => (string) $item->id,
            'parent_client_id'      => $item->parent_item_id ? (string) $item->parent_item_id : null,
            'level'                 => $level,
            'project_component_id'  => $item->project_component_id,
            'title'                 => $item->title,
            'description'           => $item->description,
            'is_milestone'          => (bool) $item->is_milestone,
            'estimated_hours'       => $item->estimated_hours,
            'estimated_cost'        => $item->estimated_cost,
            'planned_start_date'    => optional($item->planned_start_date)->format('Y-m-d'),
            'planned_end_date'      => optional($item->planned_end_date)->format('Y-m-d'),
            'depends_on'            => $item->dependencies->pluck('depends_on_item_id')->map(fn ($v) => (string) $v)->values(),
        ];
    })->values();
@endphp

@section('content')
<div class="container-fluid">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
            <h1 class="h3 text-primary mb-0">Edit Project Plan</h1>
            <p class="text-muted mb-0">{{ $project->project_name }} / Planning / {{ $plan->title }}</p>
        </div>
        <div>
            <a href="{{ route('admin.project_plans.show', $plan->id) }}" class="btn btn-outline-primary">
                <i class="fas fa-eye mr-1"></i> View / Approve
            </a>
            <a href="{{ route('admin.projects.show', $project->id) }}" class="btn btn-outline-secondary">
                <i class="fas fa-arrow-left mr-1"></i> Back to Project
            </a>
        </div>
    </div>

    @if ($errors->any())
        <div class="alert alert-danger shadow-sm">
            <strong>Please fix the following:</strong>
            <ul class="mb-0 mt-2">
                @foreach ($errors->all() as $error) <li>{{ $error }}</li> @endforeach
            </ul>
        </div>
    @endif

    <form method="POST" action="{{ route('admin.project_plans.update', $plan->id) }}" id="planForm" novalidate>
        @csrf
        @method('PUT')

        <div class="card shadow mb-3">
            <div class="card-header bg-white"><h6 class="mb-0 text-primary">Plan Details</h6></div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-8">
                        <label class="form-label mb-1">Title *</label>
                        <input type="text" name="title" class="form-control" value="{{ $plan->title }}" required>
                    </div>
                    <div class="col-md-12">
                        <label class="form-label mb-1">Notes</label>
                        <textarea name="notes" class="form-control" rows="2">{{ $plan->notes }}</textarea>
                    </div>
                </div>
            </div>
        </div>

        @include('projects.project_plans.partials.items-table')

        <div class="card shadow mt-3">
            <div class="card-footer bg-white d-flex justify-content-end">
                <button class="btn btn-primary" type="submit"><i class="fas fa-save mr-1"></i> Save Draft</button>
            </div>
        </div>
    </form>
</div>
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/sortablejs@1.15.2/Sortable.min.js"></script>
<script>
$.ajaxSetup({ headers: {'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')} });
window.PLAN_ITEMS_PREFILL = @json($itemsPrefill);
window.PLAN_COMPONENTS = [];

$.get("{{ route('admin.project_components.select2') }}", { project_id: {{ $project->id }} }, function (res) {
    window.PLAN_COMPONENTS = res.results || [];
    $('#itemsBody > tr').each(function(){
        const $row = $(this);
        const selected = $row.find('.item-component').data('selected');
        $row.find('.item-component').html(componentOptionsHtml(selected));
    });
});
</script>
@include('projects.project_plans.partials.row-builder-js')
@endpush
