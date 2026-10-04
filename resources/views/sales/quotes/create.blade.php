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
                        <label class="form-label mb-1">Site Location</label>
                        <input type="text" name="site_location" class="form-control" value="{{ old('site_location') }}" placeholder="e.g. Etinan">
                    </div>

                    <div class="col-md-3">
                        <label class="form-label mb-1">State</label>
                        <input type="text" name="site_state" class="form-control" value="{{ old('site_state') }}" placeholder="e.g. Akwa Ibom">
                    </div>

                    <div class="col-md-3">
                        <label class="form-label mb-1">Currency</label>
                        <input type="text" name="currency_code" class="form-control"
                               value="{{ old('currency_code', 'NGN') }}" maxlength="3">
                    </div>

                    <div class="col-md-9">
                        <label class="form-label mb-1">Reference (optional)</label>
                        <input type="text" name="reference" class="form-control"
                               value="{{ old('reference') }}" maxlength="100">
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
                        <label class="form-label mb-1">Delivery / Installation</label>
                        <input type="number" step="0.01" min="0" name="delivery_installation_amount" class="form-control" value="{{ old('delivery_installation_amount', 0) }}">
                    </div>

                    <div class="col-md-3">
                        <label class="form-label mb-1">Upfront Payment %</label>
                        <input type="number" step="0.01" min="0" max="100" name="upfront_percent" class="form-control" value="{{ old('upfront_percent', 80) }}">
                    </div>

                    <div class="col-md-12">
                        <label class="form-label mb-1">Notes (optional, internal)</label>
                        <textarea name="notes" class="form-control" rows="2">{{ old('notes') }}</textarea>
                    </div>

                    <div class="col-md-12">
                        <label class="form-label mb-1">Other Comments (shown on the quote)</label>
                        <textarea name="other_comments" class="form-control" rows="2">{{ old('other_comments') }}</textarea>
                    </div>
                </div>
            </div>
        </div>

        <div class="card shadow">
            <div class="card-header bg-white d-flex justify-content-between align-items-center">
                <h6 class="mb-0 text-primary">
                    <i class="fas fa-list mr-1"></i> Quote Lines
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
                <p class="text-muted small">Pick an item from the Quote Catalog / Inventory, or just type a Description for a one-off line. "Add Section" inserts a group header (e.g. a building or room) — lines added after it belong to that section until another section is added.</p>
                <div class="table-responsive">
                    <table class="table table-bordered table-hover" id="linesTable" style="min-width:1400px;">
                        <thead class="bg-light">
                            <tr>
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
@include('sales.quotes.partials.line-builder-js')
@endpush
