@extends('layouts.master')

@section('title', 'Stock Lookup')

@section('content')
<meta name="csrf-token" content="{{ csrf_token() }}">

<div class="container-fluid">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
            <h1 class="h3 text-primary mb-0">Stock Lookup</h1>
            <small class="text-muted">Scan or type a product code / SKU / name to see what's in stock, and where</small>
        </div>
    </div>

    <div class="card shadow-sm mb-3">
        <div class="card-body">
            <div class="row g-2 align-items-end">
                <div class="col-md-8">
                    <label class="text-muted small">Product code, SKU, or name</label>
                    <input type="text" class="form-control form-control-lg" id="lookupQ" placeholder="Start typing or scan..." autofocus>
                </div>
                <div class="col-md-2 d-grid">
                    <button class="btn btn-primary btn-lg" id="lookupBtn"><i class="fas fa-search"></i> Search</button>
                </div>
                <div class="col-md-2 d-grid">
                    <button class="btn btn-outline-dark btn-lg" id="scanBtn" type="button" data-bs-toggle="modal" data-bs-target="#scanModal">
                        <i class="fas fa-camera"></i> Scan
                    </button>
                </div>
            </div>
        </div>
    </div>

    <div id="lookupEmpty" class="text-center text-muted py-5">
        <i class="fas fa-box-open fa-3x mb-3"></i>
        <div>Search or scan a product to see its stock here.</div>
    </div>

    <div id="lookupList" class="card shadow-sm mb-3 d-none">
        <div class="card-header py-3">
            <h6 class="m-0 font-weight-bold text-primary">Multiple matches - pick one</h6>
        </div>
        <div class="list-group list-group-flush" id="lookupListBody"></div>
    </div>

    <div id="lookupResult" class="d-none">
        <div class="card shadow-sm mb-3">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-start flex-wrap gap-2">
                    <div>
                        <h4 class="mb-0" id="res_product_name">—</h4>
                        <div class="text-muted" id="res_product_code">—</div>
                    </div>
                    <div class="text-end">
                        <div class="h3 mb-0" id="res_total_qty">0</div>
                        <div class="text-muted small">Total on hand<span id="res_unit"></span></div>
                    </div>
                </div>
                <div class="d-flex flex-wrap gap-2 mt-2">
                    <a href="#" id="res_details_link" target="_blank" class="btn btn-sm btn-outline-secondary">
                        <i class="fas fa-external-link-alt"></i> Open full product page
                    </a>
                    @can('inventory.stock.issues.view')
                        <a href="{{ route('admin.inventory.stock_issues.index') }}" id="res_issue_link" class="btn btn-sm btn-outline-primary d-none">
                            <i class="fas fa-dolly"></i> Issue Stock
                        </a>
                    @endcan
                    @can('inventory.stock.transfers.view')
                        <a href="{{ route('admin.inventory.stock.transfers.create') }}" id="res_transfer_link" class="btn btn-sm btn-outline-primary d-none">
                            <i class="fas fa-exchange-alt"></i> Transfer Stock
                        </a>
                    @endcan
                    @can('inventory.stock.adjustments.view')
                        <a href="{{ route('admin.inventory.stock.adjustments.create') }}" class="btn btn-sm btn-outline-primary">
                            <i class="fas fa-sliders-h"></i> Adjust Stock
                        </a>
                    @endcan
                </div>
            </div>
        </div>

        <div class="card shadow-sm">
            <div class="card-header py-3">
                <h6 class="m-0 font-weight-bold text-primary">By Store</h6>
            </div>
            <div class="table-responsive">
                <table class="table table-bordered align-middle mb-0">
                    <thead class="bg-light">
                        <tr><th>Store</th><th class="text-end">Qty on Hand</th></tr>
                    </thead>
                    <tbody id="res_stores_body"></tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="scanModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Scan a code</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div id="scanReader" style="width:100%"></div>
                <div class="small text-muted mt-2" id="scanStatus">Point the camera at a product's barcode or QR code.</div>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/html5-qrcode@2.3.8/html5-qrcode.min.js"></script>
<script>
$.ajaxSetup({ headers: {'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')} });

const searchUrl = "{{ route('admin.inventory.stock_lookup.search') }}";
const showUrlBase = "{{ url('admin/inventory/stock-lookup') }}";

function showEmpty(){
    $('#lookupEmpty').removeClass('d-none');
    $('#lookupList').addClass('d-none');
    $('#lookupResult').addClass('d-none');
}

function showList(results){
    $('#lookupEmpty').addClass('d-none');
    $('#lookupResult').addClass('d-none');
    $('#lookupList').removeClass('d-none');

    const $body = $('#lookupListBody').empty();
    if (!results.length) {
        $body.append('<div class="list-group-item text-muted">No matching products found.</div>');
        return;
    }

    results.forEach(r => {
        $body.append(`
            <button type="button" class="list-group-item list-group-item-action lookup-pick" data-id="${r.id}">
                <strong>${r.product_code || ''}</strong> - ${r.product_name || ''}
            </button>
        `);
    });
}

function showResult(p){
    $('#lookupEmpty').addClass('d-none');
    $('#lookupList').addClass('d-none');
    $('#lookupResult').removeClass('d-none');

    $('#res_product_name').text(p.product_name || '—');
    $('#res_product_code').text(p.product_code || '—');
    $('#res_total_qty').text(Number(p.total_qty || 0).toLocaleString());
    $('#res_unit').text(p.unit ? ` ${p.unit}` : '');
    $('#res_details_link').attr('href', p.details_url);

    // Issuing/transferring nothing makes no sense - only offer those once
    // there's actually something on hand to move. Adjusting a count is
    // valid either way (e.g. correcting a false zero), so it's always shown.
    const inStock = Number(p.total_qty || 0) > 0;
    $('#res_issue_link, #res_transfer_link').toggleClass('d-none', !inStock);

    const $tbody = $('#res_stores_body').empty();
    if (!p.stores || !p.stores.length) {
        $tbody.append('<tr><td colspan="2" class="text-center text-muted">Not currently in stock at any store.</td></tr>');
    } else {
        p.stores.forEach(s => {
            $tbody.append(`<tr><td>${s.store_name}</td><td class="text-end">${Number(s.qty_on_hand).toLocaleString()}</td></tr>`);
        });
    }
}

function lookupFailed(xhr){
    showEmpty();
    if (window.Swal?.fire) {
        Swal.fire({ icon: 'error', title: 'Lookup failed', text: xhr?.responseJSON?.message || 'Could not search stock.' });
    }
}

function loadById(id){
    $.get(`${showUrlBase}/${id}`)
        .done(res => showResult(res.product))
        .fail(lookupFailed);
}

function runSearch(term){
    term = (term || '').trim();
    if (!term) return;

    $.get(searchUrl, { q: term })
        .done(function(res){
            if (res.mode === 'single') {
                showResult(res.product);
            } else {
                showList(res.results || []);
            }
        })
        .fail(lookupFailed);
}

/**
 * This app's own Product QR code (the "QR Code" card on a product's
 * details page) encodes a full "…/inventory/products/details/{id}" URL,
 * not a bare code - scanning it here would otherwise get text-searched
 * verbatim and find nothing. Recognize that one URL shape and resolve the
 * id directly; anything else (a real barcode, a typed SKU/name) falls
 * through to the normal search.
 */
function runLookup(term){
    term = (term || '').trim();
    if (!term) return;

    const m = term.match(/\/inventory\/products\/details\/(\d+)(?:[/?#].*)?$/);
    if (m) {
        loadById(m[1]);
        return;
    }

    runSearch(term);
}

$('#lookupBtn').on('click', () => runLookup($('#lookupQ').val()));
$('#lookupQ').on('keydown', function(e){
    if (e.key === 'Enter') { e.preventDefault(); runLookup($(this).val()); }
});

$(document).on('click', '.lookup-pick', function(){
    loadById($(this).data('id'));
});

// --- Camera scanning ---
let html5QrCode = null;

function stopScanner(){
    if (html5QrCode) {
        html5QrCode.stop().then(() => html5QrCode.clear()).catch(() => {});
        html5QrCode = null;
    }
}

$('#scanModal').on('shown.bs.modal', function(){
    $('#scanStatus').text('Point the camera at a product\'s barcode or QR code.');

    if (typeof Html5Qrcode === 'undefined') {
        $('#scanStatus').text('Camera scanner failed to load. Use the text field instead.');
        return;
    }

    html5QrCode = new Html5Qrcode('scanReader');
    html5QrCode.start(
        { facingMode: 'environment' },
        { fps: 10, qrbox: { width: 250, height: 250 } },
        function(decodedText){
            $('#lookupQ').val(decodedText);
            $('#scanModal').modal('hide');
            runLookup(decodedText);
        },
        function(){ /* per-frame "no code found" noise - ignore */ }
    ).catch(function(err){
        $('#scanStatus').text('Could not access the camera (' + (err?.message || err) + '). Check camera permissions, or use the text field instead.');
    });
});

$('#scanModal').on('hidden.bs.modal', stopScanner);
</script>
@endpush
