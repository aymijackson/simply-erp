@extends('layouts.master')

@section('title', 'Create Sales Quote')

@section('content')
<div class="container-fluid">

    <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
            <h1 class="h3 text-primary mb-0">Create Sales Quote</h1>
            <p class="text-muted mb-0">Sales / Quotes</p>
        </div>

        <a href="{{ route('admin.sales.quotes.index') }}" class="btn btn-outline-secondary">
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

    <form method="POST" action="{{ route('admin.sales.quotes.store') }}" id="quoteForm" enctype="multipart/form-data">
        @csrf

        <div class="card shadow mb-3">
            <div class="card-header bg-white">
                <h6 class="mb-0 text-primary">
                    <i class="fas fa-file-signature mr-1"></i> Quote Details
                </h6>
            </div>

            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label mb-1">Customer</label>
                        <select class="form-control" id="customer_id" name="customer_id" required style="width:100%;">
                            <option value="">-- Select Customer --</option>
                        </select>
                        @error('customer_id') <small class="text-danger d-block">{{ $message }}</small> @enderror
                    </div>

                    <div class="col-md-6">
                        <label class="form-label mb-1">Project (optional)</label>
                        <select class="form-control" id="project_id" name="project_id" style="width:100%;"></select>
                        <small class="text-muted">Pick an existing project, or type a new name to create one.</small>
                        @error('project_id') <small class="text-danger d-block">{{ $message }}</small> @enderror
                    </div>

                    <div class="col-md-3">
                        <label class="form-label mb-1">Quote Date</label>
                        <input type="date" name="quote_date" class="form-control"
                               value="{{ old('quote_date', date('Y-m-d')) }}" required>
                        @error('quote_date') <small class="text-danger d-block">{{ $message }}</small> @enderror
                    </div>

                    <div class="col-md-3">
                        <label class="form-label mb-1">Valid Until</label>
                        <input type="date" name="valid_until" class="form-control" value="{{ old('valid_until') }}">
                        @error('valid_until') <small class="text-danger d-block">{{ $message }}</small> @enderror
                    </div>

                    <div class="col-md-6">
                        <label class="form-label mb-1">Customer Site</label>
                        <select id="site_select" class="form-control" style="width:100%;">
                            <option value="">-- pick a saved site, or type a new one below --</option>
                        </select>
                        <input type="hidden" name="customer_site_id" id="customer_site_id" value="{{ old('customer_site_id') }}">
                        <div class="form-text">Select the customer first to see their saved sites.</div>
                    </div>

                    <div class="col-md-3">
                        <label class="form-label mb-1">Currency</label>
                        <input type="text" name="currency_code" class="form-control"
                               value="{{ old('currency_code', 'NGN') }}" maxlength="3">
                    </div>

                    <div class="col-md-3">
                        <label class="form-label mb-1">Reference (optional)</label>
                        <input type="text" name="reference" class="form-control"
                               value="{{ old('reference') }}" maxlength="100">
                    </div>

                    <div class="col-md-5">
                        <label class="form-label mb-1">Site Location</label>
                        <input type="text" name="site_location" id="site_location" class="form-control" value="{{ old('site_location') }}" placeholder="e.g. Etinan">
                    </div>

                    <div class="col-md-4">
                        <label class="form-label mb-1">State</label>
                        <input type="text" name="site_state" id="site_state" class="form-control" value="{{ old('site_state') }}" placeholder="e.g. Akwa Ibom">
                    </div>

                    <div class="col-md-3 d-flex align-items-end">
                        <div class="form-check form-switch mb-2">
                            <input type="checkbox" class="form-check-input" id="save_new_site" name="save_new_site" value="1">
                            <label class="form-check-label small" for="save_new_site">Save as a new site for this customer</label>
                        </div>
                    </div>

                    <div class="col-md-3">
                        <label class="form-label mb-1">Lead Time</label>
                        <input type="text" name="lead_time" class="form-control" value="{{ old('lead_time') }}" placeholder="e.g. 45 Days from advance payment">
                    </div>

                    <div class="col-md-3">
                        <label class="form-label mb-1">VAT %</label>
                        <input type="number" step="0.01" min="0" max="100" name="vat_rate" class="form-control" value="{{ old('vat_rate', 7.5) }}">
                    </div>

                    <div class="col-md-3">
                        <label class="form-label mb-1">Upfront Payment %</label>
                        <input type="number" step="0.01" min="0" max="100" name="upfront_percent" class="form-control" value="{{ old('upfront_percent', 80) }}">
                    </div>

                    <div class="col-md-12">
                        <label class="form-label mb-1">
                            Additional Charges (optional)
                            @can('sales.quotes.cost_types.manage')
                                <a href="{{ route('admin.sales.quotes.cost_types.index') }}" class="small ms-1" target="_blank">manage</a>
                            @endcan
                        </label>
                        <div class="row g-2">
                            @forelse($costTypes as $costType)
                                @php $checked = old("cost_elements.{$costType->id}.included", $costType->is_default_included); @endphp
                                <div class="col-md-4">
                                    <div class="input-group input-group-sm">
                                        <span class="input-group-text">
                                            <input type="checkbox" class="form-check-input mt-0 cost-element-toggle"
                                                   data-target="#cost_amount_{{ $costType->id }}"
                                                   name="cost_elements[{{ $costType->id }}][included]" value="1"
                                                   {{ $checked ? 'checked' : '' }}>
                                        </span>
                                        <span class="input-group-text">{{ $costType->name }}</span>
                                        <input type="number" step="0.01" min="0" class="form-control"
                                               id="cost_amount_{{ $costType->id }}"
                                               name="cost_elements[{{ $costType->id }}][amount]"
                                               value="{{ old("cost_elements.{$costType->id}.amount", 0) }}"
                                               {{ $checked ? '' : 'disabled' }}>
                                    </div>
                                </div>
                            @empty
                                <div class="col-12">
                                    <small class="text-muted">
                                        No charge types configured yet.
                                        @can('sales.quotes.cost_types.manage')
                                            <a href="{{ route('admin.sales.quotes.cost_types.index') }}" target="_blank">Add one</a>.
                                        @endcan
                                    </small>
                                </div>
                            @endforelse
                        </div>
                    </div>

                    <div class="col-md-12">
                        <label class="form-label mb-1">Notes (optional, internal)</label>
                        <textarea name="notes" class="form-control" rows="2">{{ old('notes') }}</textarea>
                    </div>

                    <div class="col-md-12">
                        <label class="form-label mb-1">Other Comments (shown on the quote)</label>
                        <textarea name="other_comments" class="form-control" rows="2">{{ old('other_comments') }}</textarea>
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
                <h6 class="mb-0 text-primary">
                    <i class="fas fa-list mr-1"></i> Quote Lines
                </h6>

                <div class="d-flex gap-2 align-items-center">
                    <select id="template_select" class="form-control form-control-sm" style="width:260px;">
                        <option value="">-- Load from Template --</option>
                    </select>
                    <button type="button" class="btn btn-sm btn-outline-info" id="loadTemplateBtn">
                        <i class="fas fa-download mr-1"></i> Load
                    </button>
                    <button type="button" class="btn btn-sm btn-outline-secondary" id="addSectionBtn">
                        <i class="fas fa-layer-group mr-1"></i> Add Section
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
                <p class="text-muted small">Pick an item from the Quote Catalog / Inventory, or just type a Description for a one-off line. "Add Section" inserts a group header (e.g. a building or room) — lines added after it belong to that section until another section is added.</p>
                <div class="table-responsive">
                    <table class="table table-bordered table-hover" id="linesTable" style="min-width:1400px;">
                        <thead class="bg-light">
                            <tr>
                                <th style="width:30px;"></th>
                                <th style="min-width:260px;">Item</th>
                                <th style="min-width:220px;">Description</th>
                                <th style="min-width:90px;">UOM</th>
                                <th style="min-width:100px;">Qty</th>
                                <th style="min-width:130px;">Unit Price</th>
                                <th style="min-width:100px;">Disc %</th>
                                <th style="min-width:180px;">Tax</th>
                                <th style="min-width:160px;">Image</th>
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
$(document).on('change', '.cost-element-toggle', function () {
    $($(this).data('target')).prop('disabled', !this.checked);
});

{{--
    If this page reloaded after a failed submit (e.g. one line missing a
    qty/unit price), old(...) holds exactly what was POSTed - restore it
    via the exact same QUOTE_PREFILL path the Edit page uses (customer,
    project, site, every section/line), instead of silently discarding it.
--}}
@if (old('sections') || old('lines'))
window.QUOTE_PREFILL = {
    customer_id: @json(old('customer_id')),
    customer_label: @json($oldCustomer->name ?? null),
    customer_site_id: @json(old('customer_site_id')),
    project_id: @json(old('project_id')),
    project_label: @json($oldProject->project_name ?? (ctype_digit((string) old('project_id', '')) ? null : old('project_id'))),
    sections: @json(old('sections', [])),
    lines: @json(old('lines', [])),
};
@endif
</script>
@include('sales.quotes.partials.line-builder-js')
<script>
$(function(){
    $('#template_select').select2({
        theme: 'bootstrap-5',
        placeholder: '-- Load from Template --',
        allowClear: true,
        width: '100%',
        ajax: {
            url: "{{ route('admin.sales.quote-templates.select2') }}",
            dataType: 'json',
            delay: 250,
            data: params => ({ q: params.term || '' }),
            processResults: (data) => ({ results: data || [] })
        }
    });

    $('#loadTemplateBtn').on('click', function(){
        const id = $('#template_select').val();
        if (!id) return;

        const apply = () => {
            $.get(`{{ url('admin/sales/quote-templates') }}/${id}/data`)
                .done(data => {
                    clearLinesAndSections();
                    applySectionsAndLines(data);
                    if (data.default_vat_rate !== null && data.default_vat_rate !== undefined) $('[name="vat_rate"]').val(data.default_vat_rate);
                    if (data.default_delivery_installation_amount) $('[name="delivery_installation_amount"]').val(data.default_delivery_installation_amount);
                    if (data.default_upfront_percent !== null && data.default_upfront_percent !== undefined) $('[name="upfront_percent"]').val(data.default_upfront_percent);
                    if (data.default_lead_time) $('[name="lead_time"]').val(data.default_lead_time);
                    if (data.default_other_comments) $('[name="other_comments"]').val(data.default_other_comments);
                    Swal.fire({ icon:'success', title:'Template loaded', timer:1200, showConfirmButton:false });
                })
                .fail(() => Swal.fire('Error', 'Could not load template.', 'error'));
        };

        if ($('#linesBody tr').length) {
            Swal.fire({
                title: 'Replace current lines?',
                text: 'Loading a template clears the lines/sections you\'ve already added.',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonText: 'Replace'
            }).then(r => { if (r.isConfirmed) apply(); });
        } else {
            apply();
        }
    });

});
</script>
{{-- old('project_id') after a failed submit is already restored via QUOTE_PREFILL above --}}
@if($presetProject && !old('lines'))
<script>window.QUOTE_PRESET_PROJECT = { id: {{ $presetProject->id }}, label: @json($presetProject->project_name) };</script>
@endif
@endpush
