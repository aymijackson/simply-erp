@extends('layouts.master')

@section('title', 'New Project Plan')

@section('content')
<div class="container-fluid">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
            <h1 class="h3 text-primary mb-0">New Project Plan</h1>
            <p class="text-muted mb-0">{{ $project->project_name }} / Planning</p>
        </div>
        <a href="{{ route('admin.projects.show', $project->id) }}" class="btn btn-outline-secondary">
            <i class="fas fa-arrow-left mr-1"></i> Back to Project
        </a>
    </div>

    @if ($errors->any())
        <div class="alert alert-danger shadow-sm">
            <strong>Please fix the following:</strong>
            <ul class="mb-0 mt-2">
                @foreach ($errors->all() as $error) <li>{{ $error }}</li> @endforeach
            </ul>
        </div>
    @endif

    <form method="POST" action="{{ route('admin.project_plans.store') }}" id="planForm" novalidate>
        @csrf
        <input type="hidden" name="project_id" value="{{ $project->id }}">

        <div class="card shadow mb-3">
            <div class="card-header bg-white"><h6 class="mb-0 text-primary">Plan Details</h6></div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-8">
                        <label class="form-label mb-1">Title *</label>
                        <input type="text" name="title" class="form-control" placeholder="e.g. Phase 1 Execution Plan" required>
                    </div>
                    <div class="col-md-12">
                        <label class="form-label mb-1">Notes</label>
                        <textarea name="notes" class="form-control" rows="2"></textarea>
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
window.PLAN_ITEMS_PREFILL = [];
window.PLAN_COMPONENTS = [];

$.get("{{ route('admin.project_components.select2') }}", { project_id: {{ $project->id }} }, function (res) {
    window.PLAN_COMPONENTS = res.results || [];
    $('#itemsBody > tr').each(function(){
        $(this).find('.item-component').html(componentOptionsHtml(null));
    });
});
</script>
@include('projects.project_plans.partials.row-builder-js')
@endpush
