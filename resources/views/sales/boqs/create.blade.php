@extends('layouts.master')

@section('title', 'New Bill of Quantities')

@section('content')
<div class="container-fluid">

    <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
            <h1 class="h3 text-primary mb-0">New Bill of Quantities</h1>
            <p class="text-muted mb-0">Sales / Bills of Quantities</p>
        </div>
        <a href="{{ route('admin.sales.boqs.index') }}" class="btn btn-outline-secondary">
            <i class="fas fa-arrow-left mr-1"></i> Back
        </a>
    </div>

    @if ($errors->any())
        <div class="alert alert-danger shadow-sm">
            <strong>Please fix the following before this can save:</strong>
            <ul class="mb-0 mt-2">
                @foreach ($errors->all() as $error) <li>{{ $error }}</li> @endforeach
            </ul>
        </div>
    @endif

    @include('sales.quotes.partials.company-preview')

    <form method="POST" action="{{ route('admin.sales.boqs.store') }}" id="boqForm">
        @csrf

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
                        <input type="date" name="boq_date" class="form-control" value="{{ old('boq_date', date('Y-m-d')) }}" required>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label mb-1">Customer (optional)</label>
                        <select class="form-control" id="customer_id" name="customer_id" style="width:100%;">
                            <option value="">-- none yet / tendering --</option>
                        </select>
                    </div>

                    <div class="col-md-12">
                        <label class="form-label mb-1">Notes (optional, internal)</label>
                        <textarea name="notes" class="form-control" rows="2">{{ old('notes') }}</textarea>
                    </div>

                    <div class="col-md-12">
                        <div class="form-check form-check-inline">
                            <input type="hidden" name="show_cost_breakdown" value="0">
                            <input type="checkbox" class="form-check-input" id="show_cost_breakdown" name="show_cost_breakdown" value="1" {{ old('show_cost_breakdown', false) ? 'checked' : '' }}>
                            <label class="form-check-label" for="show_cost_breakdown">Show cost breakdown to client</label>
                        </div>
                        <div class="form-check form-check-inline">
                            <input type="hidden" name="show_item_segmentation" value="0">
                            <input type="checkbox" class="form-check-input" id="show_item_segmentation" name="show_item_segmentation" value="1" {{ old('show_item_segmentation', true) ? 'checked' : '' }}>
                            <label class="form-check-label" for="show_item_segmentation">Show item segmentation summary</label>
                        </div>
                        <div class="form-check form-check-inline">
                            <input type="hidden" name="show_markup_line" value="0">
                            <input type="checkbox" class="form-check-input" id="show_markup_line" name="show_markup_line" value="1" {{ old('show_markup_line', false) ? 'checked' : '' }}>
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
                <p class="text-muted small">Pick an item from the Quote Catalog / Inventory, or type a one-off description. Tick "Lump Sum" for a flat-amount line (e.g. UoM "sum") instead of qty &times; unit price. "Add Bill / Section" starts a new numbered bill (e.g. "BILL NR. 1: CHAIRS") - lines added after it belong to that bill until another is added.</p>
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
                    <i class="fas fa-save mr-1"></i> Save Draft
                </button>
            </div>
        </div>
    </form>
</div>
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/sortablejs@1.15.2/Sortable.min.js"></script>
<script>
{{--
    If this page reloaded after a failed submit (e.g. one line missing a
    qty/unit price), old('sections')/old('lines') hold exactly what was
    POSTed - restore them the same way the Edit page prefills from a saved
    BoQ, instead of silently discarding everything the user entered.
--}}
@if (old('sections') || old('lines'))
window.BOQ_PREFILL = {
    sections: @json(old('sections', [])),
    lines: @json(old('lines', [])),
};
@endif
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

@if($oldCustomer)
(function(){
    const opt = new Option(@json($oldCustomer->name), {{ $oldCustomer->id }}, true, true);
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

@if(old('project_id'))
(function(){
    const opt = new Option(@json(old('project_id')), @json(old('project_id')), true, true);
    $('#project_id').append(opt).trigger('change');
})();
@elseif($presetProject)
(function(){
    const opt = new Option(@json($presetProject->project_name), {{ $presetProject->id }}, true, true);
    $('#project_id').append(opt).trigger('change');
})();
@endif
</script>
@endpush
