@extends('layouts.master')

@php
    $fixedElements = collect($computation->template->elements ?? [])->map(fn ($el) => [
        'key' => $el['key'],
        'label' => $el['label'],
        'type' => $el['type'],
        'default_value' => $el['default_value'],
        'default_applicable' => $el['default_applicable'],
    ])->values()->all();

    $prefillLinesData = $computation->lines->map(fn ($l) => [
        'description' => $l->description,
        'uom' => $l->uom,
        'qty' => (float) $l->qty,
        'unit_price' => (float) $l->unit_price,
        'product_variant_id' => $l->product_variant_id,
        'catalog_item_id' => $l->catalog_item_id,
        'source_line_type' => $l->source_line_type,
        'source_line_id' => $l->source_line_id,
        'elements' => $l->elements,
    ])->values()->all();
@endphp

@section('title', 'Edit Computation')

@section('content')
<div class="container-fluid">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h1 class="h3 text-primary mb-0">{{ $computation->title }}</h1>
        <div class="d-flex gap-2">
            <a href="{{ route('admin.sales.computations.show', $computation->id) }}" class="btn btn-outline-dark"><i class="fas fa-eye mr-1"></i> View / Push</a>
            <a href="{{ route('admin.sales.computations.index') }}" class="btn btn-outline-secondary"><i class="fas fa-arrow-left mr-1"></i> Back</a>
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

    @if($computation->source_type)
        <div class="alert alert-info">Loaded from {{ strtoupper($computation->source_type) }} #{{ $computation->source_id }}. Re-use "Load from BoQ/Quote" below to refresh with that document's current lines.</div>
    @endif

    <form method="POST" action="{{ route('admin.sales.computations.update', $computation->id) }}" id="computationForm">
        @csrf
        @method('PUT')
        <input type="hidden" name="source_type" id="source_type" value="{{ $computation->source_type }}">
        <input type="hidden" name="source_id" id="source_id" value="{{ $computation->source_id }}">

        <div class="card shadow mb-3">
            <div class="card-header bg-white d-flex justify-content-between align-items-center">
                <h6 class="mb-0 text-primary">Details</h6>
                <button type="button" class="btn btn-sm btn-outline-dark" id="loadSourceBtn"><i class="fas fa-file-import mr-1"></i> Load from BoQ/Quote</button>
            </div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-5">
                        <label class="form-label mb-1">Title *</label>
                        <input type="text" name="title" class="form-control" required value="{{ $computation->title }}">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label mb-1">Project (optional)</label>
                        <select class="form-control" id="project_id" name="project_id" style="width:100%;">
                            <option value="">-- none --</option>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label mb-1">Computation Template</label>
                        <input type="text" class="form-control" value="{{ $computation->template->name }}" readonly>
                        <input type="hidden" id="computation_template_id" value="{{ $computation->computation_template_id }}">
                    </div>
                    <div class="col-md-12">
                        <label class="form-label mb-1">Notes</label>
                        <textarea name="notes" class="form-control" rows="2">{{ $computation->notes }}</textarea>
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

window.COMP_FIXED_ELEMENTS = @json($fixedElements);

$('#project_id').select2({
    theme: 'bootstrap-5', placeholder: '-- none --', allowClear: true, width: '100%',
    ajax: {
        url: "{{ route('admin.sales.computations.lookups.projects') }}",
        dataType: 'json', delay: 250,
        data: p => ({ q: p.term || '' }),
        processResults: d => (d && d.results ? d : { results: [] })
    }
});

@if($computation->project_id)
(function(){
    const opt = new Option(@json($computation->project->project_name ?? ('Project #'.$computation->project_id)), {{ $computation->project_id }}, true, true);
    $('#project_id').append(opt).trigger('change');
})();
@endif

$('#markup_type').val(@json($computation->markup_type));
$('#markup_value').val({{ (float) $computation->markup_value }});
$('#markup_label').val(@json($computation->markup_label));

const prefillLines = @json($prefillLinesData);

$(document).ready(function(){
    if (prefillLines.length) {
        prefillLines.forEach(l => addLineRow(l));
    } else {
        addLineRow();
    }
    recalcFooter();
});
</script>
@include('sales.computations.partials.line-builder-js')
@endpush
