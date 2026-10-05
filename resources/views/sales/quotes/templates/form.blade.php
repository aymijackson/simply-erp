@extends('layouts.master')

@section('title', $template ? 'Edit Quote Template' : 'New Quote Template')

@section('content')
<div class="container-fluid">

    <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
            <h1 class="h3 text-primary mb-0">{{ $template ? 'Edit Quote Template' : 'New Quote Template' }}</h1>
            <p class="text-muted mb-0">Sales / Quote Templates</p>
        </div>

        <a href="{{ route('admin.sales.quote-templates.index') }}" class="btn btn-outline-secondary">
            <i class="fas fa-arrow-left mr-1"></i> Back
        </a>
    </div>

    @if ($errors->any())
        <div class="alert alert-danger shadow-sm">
            <strong>Please fix the following errors:</strong>
            <ul class="mb-0 mt-2">
                @foreach ($errors->all() as $error) <li>{{ $error }}</li> @endforeach
            </ul>
        </div>
    @endif

    <form method="POST" action="{{ $template ? route('admin.sales.quote-templates.update', $template->id) : route('admin.sales.quote-templates.store') }}" id="quoteForm">
        @csrf
        @if($template) @method('PUT') @endif

        <div class="card shadow mb-3">
            <div class="card-header bg-white">
                <h6 class="mb-0 text-primary">
                    <i class="fas fa-file-signature mr-1"></i> Template Details
                </h6>
            </div>

            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label mb-1">Name *</label>
                        <input type="text" name="name" class="form-control" required
                               value="{{ old('name', $template->name ?? '') }}" placeholder="e.g. Standard Kitchen Repaint Package">
                    </div>

                    <div class="col-md-6">
                        <label class="form-label mb-1">Description</label>
                        <input type="text" name="description" class="form-control" value="{{ old('description', $template->description ?? '') }}">
                    </div>

                    <div class="col-md-3">
                        <label class="form-label mb-1">Default VAT %</label>
                        <input type="number" step="0.01" min="0" max="100" name="default_vat_rate" class="form-control" value="{{ old('default_vat_rate', $template->default_vat_rate ?? '') }}" placeholder="e.g. 7.5">
                    </div>

                    <div class="col-md-3">
                        <label class="form-label mb-1">Default Delivery / Installation</label>
                        <input type="number" step="0.01" min="0" name="default_delivery_installation_amount" class="form-control" value="{{ old('default_delivery_installation_amount', $template->default_delivery_installation_amount ?? 0) }}">
                    </div>

                    <div class="col-md-3">
                        <label class="form-label mb-1">Default Upfront %</label>
                        <input type="number" step="0.01" min="0" max="100" name="default_upfront_percent" class="form-control" value="{{ old('default_upfront_percent', $template->default_upfront_percent ?? '') }}" placeholder="e.g. 80">
                    </div>

                    <div class="col-md-3">
                        <label class="form-label mb-1">Default Lead Time</label>
                        <input type="text" name="default_lead_time" class="form-control" value="{{ old('default_lead_time', $template->default_lead_time ?? '') }}">
                    </div>

                    <div class="col-md-12">
                        <label class="form-label mb-1">Default Other Comments</label>
                        <textarea name="default_other_comments" class="form-control" rows="2">{{ old('default_other_comments', $template->default_other_comments ?? '') }}</textarea>
                    </div>
                </div>
            </div>
        </div>

        <div class="card shadow">
            <div class="card-header bg-white d-flex justify-content-between align-items-center">
                <h6 class="mb-0 text-primary">
                    <i class="fas fa-list mr-1"></i> Template Lines
                </h6>

                <div class="d-flex gap-2">
                    <button type="button" class="btn btn-sm btn-outline-secondary" id="addSectionBtn">
                        <i class="fas fa-layer-group mr-1"></i> Add Section
                    </button>
                    <button type="button" class="btn btn-sm btn-outline-primary" id="addLineBtn">
                        <i class="fas fa-plus mr-1"></i> Add Line
                    </button>
                </div>
            </div>

            <div class="card-body">
                <p class="text-muted small">Same line builder as a quote - pick from the Quote Catalog / Inventory, or type a one-off description. Any image set here is ignored - images are specific to one job's quote, not saved on the template.</p>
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
                                <th style="min-width:160px;">Image (ignored)</th>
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
                    <i class="fas fa-save mr-1"></i> Save Template
                </button>
            </div>
        </div>

    </form>
</div>
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/sortablejs@1.15.2/Sortable.min.js"></script>
<script>
window.QUOTE_PREFILL = @json($templatePrefill);
</script>
@include('sales.quotes.partials.line-builder-js')
@endpush
