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

    <form method="POST" action="{{ route('admin.measurement_schedules.store') }}" id="scheduleForm" enctype="multipart/form-data" novalidate>
        @csrf

        <div class="card shadow mb-3">
            <div class="card-header bg-white"><h6 class="mb-0 text-primary">Schedule Details</h6></div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-12">
                        <div class="btn-group btn-group-sm mb-2" role="group">
                            <input type="radio" class="btn-check" name="subject_mode" id="subject_mode_project" value="project" {{ $presetCustomer ? '' : 'checked' }}>
                            <label class="btn btn-outline-primary" for="subject_mode_project">For a Project</label>
                            <input type="radio" class="btn-check" name="subject_mode" id="subject_mode_customer" value="customer" {{ $presetCustomer ? 'checked' : '' }}>
                            <label class="btn btn-outline-primary" for="subject_mode_customer">For a Customer (pre-sales visit, no project yet)</label>
                            <input type="radio" class="btn-check" name="subject_mode" id="subject_mode_none" value="none">
                            <label class="btn btn-outline-primary" for="subject_mode_none">Not assigned yet</label>
                        </div>
                        <div class="text-muted small mb-2 subject-none-hint" style="display:none;">Creates a standalone schedule you can assign to a project (or customer) later from its edit page.</div>
                    </div>

                    <div class="col-md-6 subject-project-field">
                        <label class="form-label mb-1">Project *</label>
                        <select class="form-control" id="project_id" name="project_id" style="width:100%;"></select>
                    </div>
                    <div class="col-md-6 subject-project-field">
                        <label class="form-label mb-1">Component (optional)</label>
                        <select class="form-control" id="project_component_id" name="project_component_id" style="width:100%;">
                            <option value="">-- none --</option>
                        </select>
                    </div>
                    <div class="col-md-6 subject-customer-field" style="display:none;">
                        <label class="form-label mb-1">Customer *</label>
                        <select class="form-control" id="customer_id" name="customer_id" style="width:100%;"></select>
                    </div>

                    <div class="col-md-4">
                        <label class="form-label mb-1">Template *</label>
                        <select class="form-control" id="template_type_id" name="template_type_id" required>
                            <option value="">-- select --</option>
                            @foreach($templateTypes as $t)
                                <option value="{{ $t->id }}" data-company-id="{{ $t->company_id }}">{{ $t->name }} &mdash; {{ $t->company->name ?? 'Unknown Company' }}</option>
                            @endforeach
                        </select>
                        <small class="text-muted template-company-hint" style="display:none;"></small>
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
                <button type="button" class="btn btn-sm btn-outline-primary addRowBtn" id="addRowBtn"><i class="fas fa-plus mr-1"></i> Add Row</button>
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
            <div class="card-footer bg-white d-flex justify-content-between align-items-center">
                <button type="button" class="btn btn-sm btn-outline-primary addRowBtn"><i class="fas fa-plus mr-1"></i> Add Row</button>
                <div class="d-flex align-items-center">
                    <span id="autosaveStatus" class="small text-muted"></span>
                    <button class="btn btn-primary ms-3" type="submit"><i class="fas fa-save mr-1"></i> Save Draft</button>
                </div>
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
window.CURRENT_COMPANY_ID = @json(current_company_id());

window.MS_AUTOSAVE_MODE = 'create';
window.MS_IS_DRAFT = true;
window.MS_AUTOSAVE_SCHEDULE_ID = null;
window.MS_AUTOSAVE_CREATE_URL = @json(route('admin.measurement_schedules.autosave_create'));
window.MS_AUTOSAVE_UPDATE_URL_TEMPLATE = @json(route('admin.measurement_schedules.autosave', ['schedule' => '__ID__']));
window.MS_REAL_UPDATE_URL_TEMPLATE = @json(route('admin.measurement_schedules.update', ['schedule' => '__ID__']));

// Every company gets its own same-named templates (e.g. "Door Schedule"),
// so with access to several companies the list is full of identical-looking
// entries - narrow it to the subject's own company the moment a
// project/customer is picked (falls back to the active company context
// otherwise, e.g. before anything is picked or in "Not assigned yet" mode).
function filterTemplatesByCompany(companyId){
    const $select = $('#template_type_id');
    const current = $select.val();
    let currentStillValid = false;

    $select.find('option[data-company-id]').each(function(){
        const matches = !companyId || String($(this).data('company-id')) === String(companyId);
        $(this).toggle(matches);
        if (matches && $(this).val() === current) currentStillValid = true;
    });

    if (current && !currentStillValid) {
        $select.val('').trigger('change');
    }
}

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

$('#customer_id').select2({
    theme: 'bootstrap-5', placeholder: 'Search customers...', width: '100%',
    ajax: {
        url: "{{ route('admin.customers.select2') }}",
        dataType: 'json', delay: 250,
        data: p => ({ q: p.term || '' }),
        processResults: d => {
            if (Array.isArray(d)) return { results: d };
            return (d && d.results ? d : { results: [] });
        }
    }
});

$('#project_id').on('select2:select', e => filterTemplatesByCompany(e.params.data.company_id));
$('#project_id').on('select2:clear', () => filterTemplatesByCompany(window.CURRENT_COMPANY_ID));
$('#customer_id').on('select2:select', e => filterTemplatesByCompany(e.params.data.company_id));
$('#customer_id').on('select2:clear', () => filterTemplatesByCompany(window.CURRENT_COMPANY_ID));

@if($presetProject)
(function(){
    const opt = new Option(@json($presetProject->project_name), {{ $presetProject->id }}, true, true);
    $('#project_id').append(opt).trigger('change');
    filterTemplatesByCompany({{ $presetProject->company_id }});
})();
@elseif($presetCustomer)
(function(){
    const opt = new Option(@json($presetCustomer->name), {{ $presetCustomer->id }}, true, true);
    $('#customer_id').append(opt).trigger('change');
    filterTemplatesByCompany({{ $presetCustomer->company_id }});
})();
@else
filterTemplatesByCompany(window.CURRENT_COMPANY_ID);
@endif

function toggleSubjectMode(){
    const mode = $('input[name="subject_mode"]:checked').val();
    const isCustomer = mode === 'customer';
    const isNone = mode === 'none';
    $('.subject-project-field').toggle(mode === 'project');
    $('.subject-customer-field').toggle(isCustomer);
    $('.subject-none-hint').toggle(isNone);
    if (isCustomer) {
        $('#project_id').val(null).trigger('change');
        $('#project_component_id').val(null).trigger('change');
        if (!$('#customer_id').val()) filterTemplatesByCompany(window.CURRENT_COMPANY_ID);
    } else if (isNone) {
        $('#project_id').val(null).trigger('change');
        $('#project_component_id').val(null).trigger('change');
        $('#customer_id').val(null).trigger('change');
        filterTemplatesByCompany(window.CURRENT_COMPANY_ID);
    } else {
        $('#customer_id').val(null).trigger('change');
        if (!$('#project_id').val()) filterTemplatesByCompany(window.CURRENT_COMPANY_ID);
    }
}
$('input[name="subject_mode"]').on('change', toggleSubjectMode);
toggleSubjectMode();

$('#scheduleForm').on('submit', function(e){
    const mode = $('input[name="subject_mode"]:checked').val();
    if (mode === 'customer' && !$('#customer_id').val()) {
        e.preventDefault();
        Swal.fire('Pick a customer', 'Select which customer this visit/schedule is for.', 'warning');
    } else if (mode === 'project' && !$('#project_id').val()) {
        e.preventDefault();
        Swal.fire('Pick a project', 'Select which project this schedule is for.', 'warning');
    }
});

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
@include('projects.measurement_schedules.partials.autosave-js')
@endpush
