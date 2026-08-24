@extends('layouts.master')

@section('title', 'New Stock Adjustment')

@section('content')
<meta name="csrf-token" content="{{ csrf_token() }}">

<div class="container-fluid">

    <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
            <h1 class="h3 text-primary mb-0">New Stock Adjustment</h1>
            <p class="text-muted mb-0">Inventory / Stock / Adjustments</p>
        </div>

        <a href="{{ route('admin.inventory.stock.adjustments.index') }}" class="btn btn-outline-secondary">
            <i class="fas fa-arrow-left mr-1"></i> Back
        </a>
    </div>

    <div class="card shadow" style="max-width: 720px;">
        <div class="card-body">
            <div class="mb-3">
                <label class="form-label">Item</label>
                <select id="product_variant_id" class="form-control" style="width:100%;" required>
                    <option value=""></option>
                </select>
            </div>

            <div class="mb-3">
                <label class="form-label">Store</label>
                <select id="location_store_id" class="form-control" style="width:100%;" required>
                    <option value=""></option>
                </select>
                <div class="text-muted small mt-1" id="onHandText"></div>
            </div>

            <div class="mb-3">
                <label class="form-label">Adjustment</label>
                <div class="input-group">
                    <select id="direction" class="form-control" style="max-width:160px;">
                        <option value="1">Found (+)</option>
                        <option value="-1">Missing / Damaged (−)</option>
                    </select>
                    <input type="number" id="qty" class="form-control" step="0.0001" min="0.0001" placeholder="Quantity" required>
                </div>
                <div class="text-muted small mt-1">Resulting on-hand: <strong id="resultText">-</strong></div>
            </div>

            <div class="mb-3">
                <label class="form-label">Reason</label>
                <select id="reason" class="form-control">
                    <option value="Physical count correction">Physical count correction</option>
                    <option value="Damaged">Damaged</option>
                    <option value="Lost/Theft">Lost / Theft</option>
                    <option value="Found">Found</option>
                    <option value="Other">Other</option>
                </select>
            </div>

            <div class="mb-3">
                <label class="form-label">Notes (optional)</label>
                <textarea id="notes" class="form-control" rows="2"></textarea>
            </div>

            <button class="btn btn-primary" id="saveBtn">
                <i class="fas fa-save mr-1"></i> Record Adjustment
            </button>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
$.ajaxSetup({headers:{'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')}});

let currentOnHand = null;

$('#product_variant_id').select2({
    theme: 'bootstrap-5',
    placeholder: 'Search item...',
    allowClear: true,
    width: '100%',
    minimumInputLength: 1,
    ajax: {
        url: "{{ route('admin.inventory.stock.adjustments.fetch-variants') }}",
        dataType: 'json',
        delay: 250,
        data: params => ({ q: params.term || '' }),
        processResults: data => ({ results: data || [] })
    }
});

$('#location_store_id').select2({
    theme: 'bootstrap-5',
    placeholder: 'Select store...',
    allowClear: true,
    width: '100%',
    ajax: {
        url: "{{ route('admin.inventory.api.stores') }}",
        dataType: 'json',
        delay: 250,
        data: params => ({ q: params.term || '' }),
        processResults: data => {
            if (Array.isArray(data)) return { results: data };
            if (data.results) return data;
            return { results: [] };
        }
    }
});

function refreshOnHand() {
    const variantId = $('#product_variant_id').val();
    const storeId = $('#location_store_id').val();
    currentOnHand = null;
    $('#onHandText').text('');
    updateResult();

    if (!variantId || !storeId) return;

    $.ajax({
        url: "{{ url('admin/inventory/stock/levels/datatable') }}",
        data: { product_variant_id: variantId, location_store_id: storeId },
    }).done(function(res){
        const row = (res.data || []).find(r => String(r.product_variant_id) === String(variantId) && String(r.location_store_id) === String(storeId));
        currentOnHand = row ? Number(row.qty_on_hand) : 0;
        $('#onHandText').text('Current on-hand: ' + (currentOnHand ?? 0));
        updateResult();
    });
}

function updateResult() {
    const qty = parseFloat($('#qty').val() || 0);
    const dir = parseInt($('#direction').val());
    const base = currentOnHand ?? 0;
    const result = base + (dir * qty);
    $('#resultText').text(currentOnHand === null ? '-' : result);
}

$('#product_variant_id, #location_store_id').on('change', refreshOnHand);
$('#qty, #direction').on('input change', updateResult);

$('#saveBtn').on('click', function () {
    const variantId = $('#product_variant_id').val();
    const storeId = $('#location_store_id').val();
    const qty = parseFloat($('#qty').val() || 0);
    const dir = parseInt($('#direction').val());

    if (!variantId) { Swal.fire('Missing item', 'Please select an item.', 'warning'); return; }
    if (!storeId) { Swal.fire('Missing store', 'Please select a store.', 'warning'); return; }
    if (!qty || qty <= 0) { Swal.fire('Invalid quantity', 'Enter a quantity greater than 0.', 'warning'); return; }

    $.ajax({
        url: "{{ route('admin.inventory.stock.adjustments.store') }}",
        method: 'POST',
        data: {
            product_variant_id: variantId,
            location_store_id: storeId,
            qty_delta: dir * qty,
            reason: $('#reason').val(),
            notes: $('#notes').val(),
        }
    }).done(function (res) {
        Swal.fire('Saved', res.message || 'Adjustment recorded.', 'success')
            .then(() => window.location.href = "{{ route('admin.inventory.stock.adjustments.index') }}");
    }).fail(function (xhr) {
        const msg = xhr.responseJSON?.message
            || Object.values(xhr.responseJSON?.errors || {}).flat()[0]
            || 'Failed to save adjustment.';
        Swal.fire('Error', msg, 'error');
    });
});
</script>
@endpush
