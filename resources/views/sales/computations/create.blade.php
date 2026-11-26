@extends('layouts.master')

@section('title', 'New Computation')

@section('content')
<div class="container-fluid">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h1 class="h3 text-primary mb-0">New Computation</h1>
        <a href="{{ route('admin.sales.computations.index') }}" class="btn btn-outline-secondary"><i class="fas fa-arrow-left mr-1"></i> Back</a>
    </div>

    @if ($errors->any())
        <div class="alert alert-danger shadow-sm">
            <strong>Please fix the following:</strong>
            <ul class="mb-0 mt-2">
                @foreach ($errors->all() as $error) <li>{{ $error }}</li> @endforeach
            </ul>
        </div>
    @endif

    <form method="POST" action="{{ route('admin.sales.computations.store') }}" id="computationForm">
        @csrf
        <input type="hidden" name="source_type" id="source_type">
        <input type="hidden" name="source_id" id="source_id">

        <div class="card shadow mb-3">
            <div class="card-header bg-white d-flex justify-content-between align-items-center">
                <h6 class="mb-0 text-primary">Details</h6>
                <button type="button" class="btn btn-sm btn-outline-dark" id="loadSourceBtn" disabled title="Pick a computation template first"><i class="fas fa-file-import mr-1"></i> Load from BoQ/Quote</button>
            </div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-5">
                        <label class="form-label mb-1">Title *</label>
                        <input type="text" name="title" class="form-control" required value="{{ old('title') }}">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label mb-1">Project (optional)</label>
                        <select class="form-control" id="project_id" name="project_id" style="width:100%;">
                            <option value="">-- none --</option>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label mb-1">Computation Template *</label>
                        <select class="form-control" id="computation_template_id" name="computation_template_id" required>
                            <option value="">-- select --</option>
                            @foreach($templates as $t)
                                <option value="{{ $t->id }}">{{ $t->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-12">
                        <label class="form-label mb-1">Notes</label>
                        <textarea name="notes" class="form-control" rows="2">{{ old('notes') }}</textarea>
                    </div>
                </div>
            </div>
        </div>

        <div class="card shadow">
            <div class="card-header bg-white d-flex justify-content-between align-items-center">
                <h6 class="mb-0 text-primary">Lines</h6>
                <button type="button" class="btn btn-sm btn-outline-primary" id="addLineBtn"><i class="fas fa-plus mr-1"></i> Add Line</button>
            </div>
            <div class="card-body">
                @include('sales.computations.partials.lines-table')
            </div>
            <div class="card-footer bg-white d-flex justify-content-end">
                <button class="btn btn-primary" type="submit"><i class="fas fa-save mr-1"></i> Save Computation</button>
            </div>
        </div>
    </form>
</div>

{{-- ===================== LOAD SOURCE MODAL ===================== --}}
<div class="modal fade" id="loadSourceModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Load from BoQ or Sales Quote</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="alert alert-info small">Pick a computation template above first - its elements become the starting point for every loaded row.</div>
                <div class="btn-group mb-3" id="source_type_radio" role="group">
                    <input type="radio" class="btn-check" name="source_type_radio" id="src_type_boq" value="boq" checked>
                    <label class="btn btn-outline-primary" for="src_type_boq">Bill of Quantities</label>
                    <input type="radio" class="btn-check" name="source_type_radio" id="src_type_quote" value="quote">
                    <label class="btn btn-outline-primary" for="src_type_quote">Sales Quote</label>
                </div>
                <label class="form-label mb-1">Document</label>
                <select class="form-control" id="source_doc_id" style="width:100%;"></select>
                <div class="alert alert-warning small mt-3 mb-0">This replaces any lines already in the builder below.</div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary" id="confirmLoadSourceBtn">Load Lines</button>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
$.ajaxSetup({ headers: {'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')} });

function swalOk(msg){ if (window.Swal?.fire) return Swal.fire({icon:'success', title:'Success', text: msg || 'Done.'}); alert(msg || 'Done.'); }
function swalErr(msg){ if (window.Swal?.fire) return Swal.fire({icon:'error', title:'Error', text: msg || 'Something went wrong.'}); alert(msg || 'Error'); }

window.COMP_TEMPLATES = @json($templates);

$('#project_id').select2({
    theme: 'bootstrap-5', placeholder: '-- none --', allowClear: true, width: '100%',
    ajax: {
        url: "{{ route('admin.sales.computations.lookups.projects') }}",
        dataType: 'json', delay: 250,
        data: p => ({ q: p.term || '' }),
        processResults: d => (d && d.results ? d : { results: [] })
    }
});

@if($presetProjectId)
(function(){
    const opt = new Option('Project #{{ $presetProjectId }}', {{ $presetProjectId }}, true, true);
    $('#project_id').append(opt).trigger('change');
})();
@endif

$('#computation_template_id').on('change', function(){
    const hasTemplate = !!$(this).val();
    $('#loadSourceBtn').prop('disabled', !hasTemplate).attr('title', hasTemplate ? '' : 'Pick a computation template first');
    if (hasTemplate && $('#linesBody tr').length) {
        swalOk('Template changed - new rows will use its elements. Existing rows keep theirs.');
    }
});

$(document).ready(function(){
    addLineRow();
});
</script>
@include('sales.computations.partials.line-builder-js')
@endpush
