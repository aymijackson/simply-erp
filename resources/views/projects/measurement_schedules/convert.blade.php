@extends('layouts.master')

@section('title', 'Convert Measurement Schedule')

@section('content')
<div class="container-fluid">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
            <h1 class="h3 text-primary mb-0">Convert to {{ $target === 'quote' ? 'Sales Quote' : 'Bill of Quantities' }}</h1>
            <p class="text-muted mb-0">{{ $schedule->title }} &middot; {{ $schedule->templateType->name }} &middot; {{ $schedule->project->project_name ?? ($schedule->customer->name ?? 'Unassigned') }}</p>
        </div>
        <a href="{{ route('admin.measurement_schedules.edit', $schedule->id) }}" class="btn btn-outline-secondary"><i class="fas fa-arrow-left mr-1"></i> Back</a>
    </div>

    @if ($errors->any())
        <div class="alert alert-danger shadow-sm">
            <strong>Please fix the following:</strong>
            <ul class="mb-0 mt-2">
                @foreach ($errors->all() as $error) <li>{{ $error }}</li> @endforeach
            </ul>
        </div>
    @endif

    <div class="alert alert-info">
        Schedules don't carry pricing - review each row below, set its unit price, and choose whether to add
        unmatched items to the shared catalog (this is the only way a <strong>BoQ</strong> line can show a photo,
        since BoQ lines only display an image via a linked catalog item).
    </div>

    <form method="POST" action="{{ route('admin.measurement_schedules.convert.store', [$schedule->id, $target]) }}" id="convertForm">
        @csrf

        @if($target === 'quote' && !$schedule->customer_id)
        <div class="card shadow mb-3">
            <div class="card-body">
                <label class="form-label mb-1">Customer <span class="text-danger">*</span></label>
                <select class="form-control" id="customer_id" name="customer_id" style="width:100%;" required></select>
                <small class="text-muted">This schedule isn't linked to a customer yet - a Sales Quote needs one.</small>
            </div>
        </div>
        @endif

        <div class="card shadow">
            <div class="card-header bg-white"><h6 class="mb-0 text-primary">Rows</h6></div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-bordered table-hover align-middle">
                        <thead class="bg-light">
                            <tr>
                                <th style="width:30px;">
                                    <input type="checkbox" id="checkAll" checked>
                                </th>
                                <th style="width:70px;">Photo</th>
                                <th>Description</th>
                                <th style="width:110px;">Qty</th>
                                <th style="width:110px;">UOM</th>
                                <th style="width:140px;">Unit Price</th>
                                <th style="width:140px;">Catalog</th>
                            </tr>
                        </thead>
                        <tbody>
                        @foreach($rows as $i => $row)
                            <tr>
                                <td>
                                    <input type="hidden" name="rows[{{ $i }}][row_id]" value="{{ $row['row_id'] }}">
                                    <input type="checkbox" class="row-include" name="rows[{{ $i }}][include]" value="1" {{ $row['already_converted'] ? '' : 'checked' }}>
                                    @if($row['already_converted'])
                                        <div><span class="badge bg-success mt-1">Converted</span></div>
                                    @endif
                                </td>
                                <td class="text-center">
                                    @if($row['image_url'])
                                        <img src="{{ $row['image_url'] }}" data-zoomable data-zoom-src="{{ $row['image_url'] }}" style="width:48px;height:48px;object-fit:cover;cursor:zoom-in;border-radius:4px;">
                                    @else
                                        <span class="text-muted">—</span>
                                    @endif
                                </td>
                                <td>
                                    <textarea class="form-control form-control-sm" name="rows[{{ $i }}][description]" rows="2">{{ $row['description'] }}</textarea>
                                </td>
                                <td>
                                    <input type="number" step="0.0001" min="0" class="form-control form-control-sm" name="rows[{{ $i }}][qty]" value="{{ $row['qty'] }}">
                                </td>
                                <td>
                                    <input type="text" class="form-control form-control-sm" name="rows[{{ $i }}][uom]" value="{{ $defaultUom }}">
                                </td>
                                <td>
                                    <input type="number" step="0.01" min="0" class="form-control form-control-sm" name="rows[{{ $i }}][unit_price]" value="0" required>
                                </td>
                                <td>
                                    @if($row['matched_catalog_item_id'])
                                        <input type="hidden" name="rows[{{ $i }}][matched_catalog_item_id]" value="{{ $row['matched_catalog_item_id'] }}">
                                        <span class="badge bg-info text-dark" title="{{ $row['matched_catalog_item_desc'] }}">Existing catalog item</span>
                                    @else
                                        <div class="form-check">
                                            <input type="checkbox" class="form-check-input" name="rows[{{ $i }}][add_to_catalog]" value="1" {{ $row['has_image'] ? 'checked' : '' }} id="catalog_{{ $i }}">
                                            <label class="form-check-label small" for="catalog_{{ $i }}">Add to catalog</label>
                                        </div>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="card-footer bg-white d-flex justify-content-end">
                <button class="btn btn-primary" type="submit"><i class="fas fa-check mr-1"></i> Create {{ $target === 'quote' ? 'Sales Quote' : 'Bill of Quantities' }}</button>
            </div>
        </div>
    </form>
</div>

@include('partials.image-zoom')
@endsection

@push('scripts')
<script>
$.ajaxSetup({ headers: {'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')} });

$('#checkAll').on('change', function(){
    $('.row-include').prop('checked', $(this).is(':checked'));
});

@if($target === 'quote' && !$schedule->customer_id)
$('#customer_id').select2({
    theme: 'bootstrap-5', placeholder: 'Search customers...', width: '100%',
    ajax: {
        url: "{{ route('admin.customers.select2') }}",
        dataType: 'json', delay: 250,
        data: p => ({ q: p.term || '' }),
        processResults: d => (Array.isArray(d) ? { results: d } : (d && d.results ? d : { results: [] }))
    }
});
@endif
</script>
@endpush
