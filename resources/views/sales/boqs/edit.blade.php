@extends('layouts.master')

@section('title', 'Edit Bill of Quantities')

@section('content')
<div class="container-fluid">

    <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
            <h1 class="h3 text-primary mb-0">Edit Bill of Quantities</h1>
            <p class="text-muted mb-0">Sales / Bills of Quantities</p>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('admin.sales.boqs.show', $boq->id) }}" class="btn btn-outline-primary">
                <i class="fas fa-eye mr-1"></i> View
            </a>
            <a href="{{ route('admin.sales.boqs.index') }}" class="btn btn-outline-secondary">
                <i class="fas fa-arrow-left mr-1"></i> Back
            </a>
        </div>
    </div>

    @if ($errors->any())
        <div class="alert alert-danger shadow-sm">
            <strong>Please fix the following errors:</strong>
            <ul class="mb-0 mt-2">
                @foreach ($errors->all() as $error) <li>{{ $error }}</li> @endforeach
            </ul>
        </div>
    @endif

    @include('sales.quotes.partials.company-preview')

    <form method="POST" action="{{ route('admin.sales.boqs.update', $boq->id) }}" id="boqForm">
        @csrf
        @method('PUT')

        <div class="card shadow mb-3">
            <div class="card-header bg-white">
                <h6 class="mb-0 text-primary"><i class="fas fa-file-signature mr-1"></i> BoQ Details</h6>
            </div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-8">
                        <label class="form-label mb-1">Project *</label>
                        <select class="form-control" id="project_id" name="project_id" style="width:100%;" required></select>
                        <small class="text-muted">Pick an existing project, or type a new name to create one.</small>
                        @error('project_id') <small class="text-danger d-block">{{ $message }}</small> @enderror
                    </div>

                    <div class="col-md-4">
                        <label class="form-label mb-1">BoQ Date</label>
                        <input type="date" name="boq_date" class="form-control" value="{{ old('boq_date', optional($boq->boq_date)->format('Y-m-d')) }}" required>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label mb-1">Customer (optional)</label>
                        <select class="form-control" id="customer_id" name="customer_id" style="width:100%;"></select>
                    </div>

                    <div class="col-md-12">
                        <label class="form-label mb-1">Notes (optional, internal)</label>
                        <textarea name="notes" class="form-control" rows="2">{{ old('notes', $boq->notes) }}</textarea>
                    </div>

                    <div class="col-md-12">
                        <div class="form-check form-check-inline">
                            <input type="hidden" name="show_cost_breakdown" value="0">
                            <input type="checkbox" class="form-check-input" id="show_cost_breakdown" name="show_cost_breakdown" value="1" {{ old('show_cost_breakdown', $boq->show_cost_breakdown) ? 'checked' : '' }}>
                            <label class="form-check-label" for="show_cost_breakdown">Show cost breakdown to client</label>
                        </div>
                        <div class="form-check form-check-inline">
                            <input type="hidden" name="show_item_segmentation" value="0">
                            <input type="checkbox" class="form-check-input" id="show_item_segmentation" name="show_item_segmentation" value="1" {{ old('show_item_segmentation', $boq->show_item_segmentation) ? 'checked' : '' }}>
                            <label class="form-check-label" for="show_item_segmentation">Show item segmentation summary</label>
                        </div>
                        <div class="form-check form-check-inline">
                            <input type="hidden" name="show_markup_line" value="0">
                            <input type="checkbox" class="form-check-input" id="show_markup_line" name="show_markup_line" value="1" {{ old('show_markup_line', $boq->show_markup_line) ? 'checked' : '' }}>
                            <label class="form-check-label" for="show_markup_line">Show markup line to client</label>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="card shadow">
            <div class="card-header bg-white d-flex justify-content-between align-items-center">
                <h6 class="mb-0 text-primary"><i class="fas fa-list mr-1"></i> Bills (Sections) &amp; Line Items</h6>
                <div class="d-flex gap-2">
                    <button type="button" class="btn btn-sm btn-outline-secondary" id="addSectionBtn">
                        <i class="fas fa-layer-group mr-1"></i> Add Bill / Section
                    </button>
                    <button type="button" class="btn btn-sm btn-outline-secondary" id="loadComponentsBtn">
                        <i class="fas fa-sitemap mr-1"></i> Load Sections from Project Components
                    </button>
                    <button type="button" class="btn btn-sm btn-outline-primary" id="addLineBtn">
                        <i class="fas fa-plus mr-1"></i> Add Line
                    </button>
                </div>
            </div>

            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-bordered table-hover" id="linesTable" style="min-width:1200px;">
                        <thead class="bg-light">
                            <tr>
                                <th style="width:30px;"></th>
                                <th style="min-width:260px;">Item</th>
                                <th style="min-width:220px;">Description</th>
                                <th style="min-width:90px;">UoM</th>
                                <th style="min-width:70px;" class="text-center">Lump Sum</th>
                                <th style="min-width:220px;">Qty / Unit Price</th>
                                <th style="min-width:140px;">Amount</th>
                                <th class="text-center" style="min-width:70px;">Action</th>
                            </tr>
                        </thead>
                        <tbody id="linesBody"></tbody>
                    </table>
                </div>
                @error('lines') <small class="text-danger d-block">{{ $message }}</small> @enderror
            </div>

            <div class="card-footer bg-white d-flex justify-content-end">
                <button class="btn btn-primary" type="submit">
                    <i class="fas fa-save mr-1"></i> Update BoQ
                </button>
            </div>
        </div>
    </form>
</div>
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/sortablejs@1.15.2/Sortable.min.js"></script>
<script>
window.BOQ_PREFILL = @json($boqPrefill);
</script>
@include('sales.boqs.partials.line-builder-js')
<script>
$('#customer_id').select2({
    theme: 'bootstrap-5',
    placeholder: '-- none yet / tendering --',
    allowClear: true,
    width: '100%',
    ajax: {
        url: "{{ route('admin.customers.select2') }}",
        dataType: 'json',
        delay: 250,
        data: params => ({ q: params.term || '', page: params.page || 1 }),
        processResults: (data) => {
            if (Array.isArray(data)) return { results: data };
            if (data.results) return data;
            return { results: [] };
        }
    }
});

@if($boq->customer_id)
(function(){
    const opt = new Option(@json($boq->customer->name ?? ('Customer #'.$boq->customer_id)), {{ $boq->customer_id }}, true, true);
    $('#customer_id').append(opt).trigger('change');
})();
@endif

$('#project_id').select2({
    theme: 'bootstrap-5',
    placeholder: 'Search projects or type a new name...',
    allowClear: true,
    width: '100%',
    tags: true,
    ajax: {
        url: "{{ route('admin.sales.boqs.lookups.projects') }}",
        dataType: 'json',
        delay: 250,
        data: params => ({ q: params.term || '' }),
        processResults: (data) => (data && data.results ? data : { results: [] })
    }
});

(function(){
    const presetId = @json(old('project_id', $boq->project_id));
    const presetLabel = @json(old('project_id') ? old('project_id') : ($boq->project_name ?: null));
    if (presetId || presetLabel) {
        const opt = new Option(presetLabel || presetId, presetId || presetLabel, true, true);
        $('#project_id').append(opt).trigger('change');
    }
})();
</script>
@endpush
