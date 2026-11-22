@extends('layouts.master')

@section('title', 'New Measurement Schedule')

@section('content')
<div class="container-fluid">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
            <h1 class="h3 text-primary mb-0">New Measurement Schedule</h1>
            <p class="text-muted mb-0">Projects / Measurement Schedules</p>
        </div>
        <a href="{{ route('admin.measurement_schedules.index') }}" class="btn btn-outline-secondary">
            <i class="fas fa-arrow-left mr-1"></i> Back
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

    <form method="POST" action="{{ route('admin.measurement_schedules.store') }}" id="scheduleForm">
        @csrf

        <div class="card shadow mb-3">
            <div class="card-header bg-white"><h6 class="mb-0 text-primary">Schedule Details</h6></div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label mb-1">Project *</label>
                        <select class="form-control" id="project_id" name="project_id" style="width:100%;" required></select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label mb-1">Component (optional)</label>
                        <select class="form-control" id="project_component_id" name="project_component_id" style="width:100%;">
                            <option value="">-- none --</option>
                        </select>
                    </div>

                    <div class="col-md-4">
                        <label class="form-label mb-1">Template *</label>
                        <select class="form-control" id="template_type_id" name="template_type_id" required>
                            <option value="">-- select --</option>
                            @foreach($templateTypes as $t)
                                <option value="{{ $t->id }}">{{ $t->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-5">
                        <label class="form-label mb-1">Title *</label>
                        <input type="text" name="title" class="form-control" placeholder="e.g. Door Schedule - Ground Floor" required>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label mb-1">Drawing No.</label>
                        <input type="text" name="drawing_no" class="form-control">
                    </div>

                    <div class="col-md-4">
                        <label class="form-label mb-1">Client</label>
                        <input type="text" name="client_name" class="form-control" placeholder="Defaults to the project's client">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label mb-1">Location</label>
                        <input type="text" name="location" class="form-control" placeholder="Defaults to the project's location">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label mb-1">Visit Date</label>
                        <input type="date" name="visit_date" class="form-control" value="{{ date('Y-m-d') }}">
                    </div>

                    <div class="col-md-4">
                        <label class="form-label mb-1">Prepared By</label>
                        <input type="text" name="prepared_by_name" class="form-control">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label mb-1">Checked By</label>
                        <input type="text" name="checked_by_name" class="form-control">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label mb-1">Approved By</label>
                        <input type="text" name="approved_by_name" class="form-control">
                    </div>

                    <div class="col-md-12">
                        <label class="form-label mb-1">General Notes</label>
                        <textarea name="notes" class="form-control" rows="4" placeholder="Leave blank for the standard notes">{{ old('notes') }}</textarea>
                    </div>
                </div>
            </div>
        </div>

        <div class="card shadow" id="rowsCard" style="display:none;">
            <div class="card-header bg-white d-flex justify-content-between align-items-center">
                <h6 class="mb-0 text-primary">Measurements</h6>
                <button type="button" class="btn btn-sm btn-outline-primary" id="addRowBtn"><i class="fas fa-plus mr-1"></i> Add Row</button>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-bordered table-hover" id="rowsTable">
                        <thead class="bg-light"><tr><th style="width:30px;"></th><th class="action-col"></th></tr></thead>
                        <tbody id="rowsBody"></tbody>
                    </table>
                </div>
                @error('rows') <small class="text-danger d-block">{{ $message }}</small> @enderror
            </div>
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

window.TEMPLATE_COLUMNS = @json($templateTypes->mapWithKeys(fn($t) => [$t->id => $t->columns]));
window.MS_COLUMNS = [];
window.MS_ROWS_PREFILL = [];

$('#project_id').select2({
    theme: 'bootstrap-5', placeholder: 'Search projects...', width: '100%',
    ajax: {
        url: "{{ route('admin.project_milestones.lookups.projects') }}",
        dataType: 'json', delay: 250,
        data: p => ({ q: p.term || '' }),
        processResults: d => (d && d.results ? d : { results: [] })
    }
});

$('#project_component_id').select2({
    theme: 'bootstrap-5', placeholder: '-- none --', allowClear: true, width: '100%',
    ajax: {
        url: "{{ route('admin.project_requirements.lookups.components') }}",
        dataType: 'json', delay: 250,
        data: p => ({ q: p.term || '', project_id: $('#project_id').val() }),
        processResults: d => (d && d.results ? d : { results: [] })
    }
});

@if($presetProject)
(function(){
    const opt = new Option(@json($presetProject->project_name), {{ $presetProject->id }}, true, true);
    $('#project_id').append(opt).trigger('change');
})();
@endif

$('#template_type_id').on('change', function(){
    const id = $(this).val();
    currentColumns = window.TEMPLATE_COLUMNS[id] || [];
    clearRows();
    renderColumnsHeader();
    $('#rowsCard').toggle(!!id);
    if (id) addRow();
});
</script>
@include('projects.measurement_schedules.partials.row-builder-js')
@endpush
