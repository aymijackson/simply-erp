@extends('layouts.master')

@section('title', 'Edit Measurement Schedule')

@section('content')
<div class="container-fluid">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
            <h1 class="h3 text-primary mb-0">{{ $schedule->title }} <small class="text-muted">v{{ $schedule->version }}</small></h1>
            <p class="text-muted mb-0">Projects / Measurement Schedules &middot; {{ $schedule->project->project_name ?? ($schedule->customer?->name ?? 'Unassigned - not yet linked to a project or customer') }}</p>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('admin.measurement_schedules.pdf', $schedule->id) }}" class="btn btn-outline-secondary"><i class="fas fa-file-pdf mr-1"></i> PDF</a>
            <a href="{{ route('admin.measurement_schedules.excel', $schedule->id) }}" class="btn btn-outline-success"><i class="fas fa-file-excel mr-1"></i> Excel</a>
            @if($schedule->status === 'draft')
                @can('projects.projects.measurement_schedules.issue')
                <button type="button" class="btn btn-outline-success" id="issueBtn"><i class="fas fa-stamp mr-1"></i> Issue</button>
                @endcan
            @else
                <span class="btn btn-success disabled"><i class="fas fa-check mr-1"></i> Issued</span>
                @can('projects.projects.measurement_schedules.edit')
                <button type="button" class="btn btn-outline-primary" id="newVersionBtn"><i class="fas fa-code-branch mr-1"></i> New Version</button>
                @endcan
                @can('projects.projects.measurement_schedules.convert')
                    @can('sales.boqs.create')
                    <a href="{{ route('admin.measurement_schedules.convert.form', [$schedule->id, 'boq']) }}" class="btn btn-outline-dark"><i class="fas fa-file-invoice mr-1"></i> Convert to BoQ</a>
                    @endcan
                    @can('sales.quotes.create')
                    <a href="{{ route('admin.measurement_schedules.convert.form', [$schedule->id, 'quote']) }}" class="btn btn-outline-dark"><i class="fas fa-file-signature mr-1"></i> Convert to Quote</a>
                    @endcan
                @endcan
            @endif
            <a href="{{ route('admin.measurement_schedules.index') }}{{ $schedule->project_id ? '?project_id='.$schedule->project_id : ($schedule->customer_id ? '?customer_id='.$schedule->customer_id : '') }}" class="btn btn-outline-secondary">
                <i class="fas fa-arrow-left mr-1"></i> Back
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

    @if($schedule->status !== 'draft')
        <div class="alert alert-info">This schedule has been issued and is read-only. Use "New Version" to make further changes.</div>
    @endif

    <fieldset {{ $schedule->status !== 'draft' ? 'disabled' : '' }}>
    <form method="POST" action="{{ route('admin.measurement_schedules.update', $schedule->id) }}" id="scheduleForm" enctype="multipart/form-data" novalidate>
        @csrf
        @method('PUT')

        <div class="card shadow mb-3">
            <div class="card-header bg-white"><h6 class="mb-0 text-primary">Schedule Details</h6></div>
            <div class="card-body">
                <div class="row g-3 mb-1">
                    <div class="col-md-12">
                        <div class="btn-group btn-group-sm mb-2" role="group">
                            <input type="radio" class="btn-check" name="subject_mode" id="subject_mode_project" value="project" {{ !$schedule->customer_id ? 'checked' : '' }}>
                            <label class="btn btn-outline-primary" for="subject_mode_project">Assign to a Project</label>
                            <input type="radio" class="btn-check" name="subject_mode" id="subject_mode_customer" value="customer" {{ $schedule->customer_id ? 'checked' : '' }}>
                            <label class="btn btn-outline-primary" for="subject_mode_customer">Assign to a Customer</label>
                        </div>
                    </div>
                    <div class="col-md-6 subject-project-field">
                        <label class="form-label mb-1">Project</label>
                        <select class="form-control" id="assign_project_id" name="project_id" style="width:100%;"></select>
                    </div>
                    <div class="col-md-6 subject-customer-field" style="display:none;">
                        <label class="form-label mb-1">Customer</label>
                        <select class="form-control" id="assign_customer_id" name="customer_id" style="width:100%;"></select>
                    </div>
                </div>

                <div class="row g-3">
                    <div class="col-md-6 subject-project-field">
                        <label class="form-label mb-1">Component (optional)</label>
                        <select class="form-control" id="project_component_id" name="project_component_id" style="width:100%;">
                            <option value="">-- none --</option>
                        </select>
                    </div>

                    <div class="col-md-4">
                        <label class="form-label mb-1">Template</label>
                        <input type="text" class="form-control" value="{{ $schedule->templateType->name ?? '' }}" readonly>
                    </div>
                    <div class="col-md-5">
                        <label class="form-label mb-1">Title *</label>
                        <input type="text" name="title" class="form-control" value="{{ $schedule->title }}" required>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label mb-1">Drawing No.</label>
                        <input type="text" name="drawing_no" class="form-control" value="{{ $schedule->drawing_no }}">
                    </div>

                    <div class="col-md-4">
                        <label class="form-label mb-1">Client</label>
                        <input type="text" name="client_name" class="form-control" value="{{ $schedule->client_name }}">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label mb-1">Location</label>
                        <input type="text" name="location" class="form-control" value="{{ $schedule->location }}">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label mb-1">Visit Date</label>
                        <input type="date" name="visit_date" class="form-control" value="{{ optional($schedule->visit_date)->format('Y-m-d') }}">
                    </div>

                    <div class="col-md-4">
                        <label class="form-label mb-1">Prepared By</label>
                        <input type="text" name="prepared_by_name" class="form-control" value="{{ $schedule->prepared_by_name }}">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label mb-1">Checked By</label>
                        <input type="text" name="checked_by_name" class="form-control" value="{{ $schedule->checked_by_name }}">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label mb-1">Approved By</label>
                        <input type="text" name="approved_by_name" class="form-control" value="{{ $schedule->approved_by_name }}">
                    </div>

                    <div class="col-md-12">
                        <label class="form-label mb-1">General Notes</label>
                        <textarea name="notes" class="form-control" rows="4">{{ $schedule->notes }}</textarea>
                    </div>
                </div>
            </div>
        </div>

        <div class="card shadow">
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
            @if($schedule->status === 'draft')
            <div class="card-footer bg-white d-flex justify-content-between align-items-center">
                <button type="button" class="btn btn-sm btn-outline-primary addRowBtn"><i class="fas fa-plus mr-1"></i> Add Row</button>
                <div class="d-flex align-items-center">
                    <span id="autosaveStatus" class="small text-muted"></span>
                    <button class="btn btn-primary ms-3" type="submit"><i class="fas fa-save mr-1"></i> Save</button>
                </div>
            </div>
            @endif
        </div>
    </form>
    </fieldset>
</div>
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/sortablejs@1.15.2/Sortable.min.js"></script>
<script>
$.ajaxSetup({ headers: {'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')} });

window.MS_COLUMNS = @json($schedule->templateType->columns ?? []);
window.MS_ROWS_PREFILL = @json($rowsPrefill);

window.MS_AUTOSAVE_MODE = 'edit';
window.MS_IS_DRAFT = {{ $schedule->status === 'draft' ? 'true' : 'false' }};
window.MS_AUTOSAVE_SCHEDULE_ID = {{ $schedule->id }};
window.MS_KNOWN_UPDATED_AT = @json(optional($schedule->updated_at)->toIso8601String());
window.MS_AUTOSAVE_UPDATE_URL_TEMPLATE = @json(route('admin.measurement_schedules.autosave', ['schedule' => '__ID__']));

$('#project_component_id').select2({
    theme: 'bootstrap-5', placeholder: '-- none --', allowClear: true, width: '100%',
    ajax: {
        url: "{{ route('admin.project_requirements.lookups.components') }}",
        dataType: 'json', delay: 250,
        data: p => ({ q: p.term || '', project_id: $('#assign_project_id').val() || '' }),
        processResults: d => (d && d.results ? d : { results: [] })
    }
});

@if($schedule->project_component_id)
(function(){
    const opt = new Option(@json($schedule->component->name ?? ('Component #'.$schedule->project_component_id)), {{ $schedule->project_component_id }}, true, true);
    $('#project_component_id').append(opt).trigger('change');
})();
@endif

$('#assign_project_id').select2({
    theme: 'bootstrap-5', placeholder: 'Search projects...', width: '100%',
    ajax: {
        url: "{{ route('admin.project_milestones.lookups.projects') }}",
        dataType: 'json', delay: 250,
        data: p => ({ q: p.term || '' }),
        processResults: d => (d && d.results ? d : { results: [] })
    }
});

$('#assign_customer_id').select2({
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

@if($schedule->project_id)
(function(){
    const opt = new Option(@json($schedule->project->project_name), {{ $schedule->project_id }}, true, true);
    $('#assign_project_id').append(opt).trigger('change');
})();
@endif

@if($schedule->customer_id)
(function(){
    const opt = new Option(@json($schedule->customer->name), {{ $schedule->customer_id }}, true, true);
    $('#assign_customer_id').append(opt).trigger('change');
})();
@endif

// changing the project invalidates whatever component was picked under
// the old one, so don't carry a now-meaningless component_id forward -
// registered only after the initial prefill above has already fired its
// own synthetic "change" events, so it doesn't wipe the just-loaded value
$('#assign_project_id').on('change', function(){
    $('#project_component_id').val(null).trigger('change');
});

function toggleAssignMode(){
    const isCustomer = $('#subject_mode_customer').is(':checked');
    $('.subject-project-field').toggle(!isCustomer);
    $('.subject-customer-field').toggle(isCustomer);
    if (isCustomer) {
        $('#assign_project_id').val(null).trigger('change');
    } else {
        $('#assign_customer_id').val(null).trigger('change');
    }
}
$('input[name="subject_mode"]').on('change', toggleAssignMode);
toggleAssignMode();

$('#issueBtn').on('click', async function(){
    const r = await (window.Swal ? Swal.fire({icon:'question', title:'Issue this schedule?', text:'It becomes read-only - use "New Version" for further changes.', showCancelButton:true, confirmButtonText:'Yes, issue'}) : Promise.resolve({isConfirmed: confirm('Issue this schedule?')}));
    if (!r.isConfirmed) return;
    $.post("{{ route('admin.measurement_schedules.issue', $schedule->id) }}")
        .done(() => window.location.reload())
        .fail(xhr => Swal.fire('Error', xhr?.responseJSON?.message || 'Could not issue.', 'error'));
});

$('#newVersionBtn').on('click', async function(){
    const r = await (window.Swal ? Swal.fire({icon:'question', title:'Create a new version?', text:'Starts a new editable copy of this schedule, carrying its rows forward.', showCancelButton:true, confirmButtonText:'Yes, create'}) : Promise.resolve({isConfirmed: confirm('Create a new version?')}));
    if (!r.isConfirmed) return;
    $.post("{{ route('admin.measurement_schedules.new_version', $schedule->id) }}")
        .done(res => { window.location.href = res.redirect || window.location.href; })
        .fail(xhr => Swal.fire('Error', xhr?.responseJSON?.message || 'Could not create version.', 'error'));
});
</script>
@include('projects.measurement_schedules.partials.row-builder-js')
@include('projects.measurement_schedules.partials.autosave-js')
@endpush
