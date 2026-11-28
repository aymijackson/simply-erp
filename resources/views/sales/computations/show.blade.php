@extends('layouts.master')

@section('title', 'Computation')

@section('content')
<div class="container-fluid">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
            <h1 class="h3 text-primary mb-0">{{ $computation->title }}</h1>
            <p class="text-muted mb-0">
                {{ $computation->project->project_name ?? 'No project' }} &middot; {{ $computation->template->name }}
                @if($computation->source_type) &middot; Loaded from {{ strtoupper($computation->source_type) }} #{{ $computation->source_id }} @endif
            </p>
        </div>
        <div class="d-flex gap-2">
            @can('sales.computations.push')
            <button type="button" class="btn btn-success" id="pushBtn"><i class="fas fa-paper-plane mr-1"></i> Push to BoQ/Quote</button>
            @endcan
            @can('sales.computations.edit')
            <a href="{{ route('admin.sales.computations.edit', $computation->id) }}" class="btn btn-outline-primary"><i class="fas fa-edit mr-1"></i> Edit</a>
            @endcan
            <a href="{{ route('admin.sales.computations.index') }}" class="btn btn-outline-secondary"><i class="fas fa-arrow-left mr-1"></i> Back</a>
        </div>
    </div>

    <div class="card shadow">
        <div class="card-header bg-white"><h6 class="mb-0 text-primary">Lines</h6></div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-bordered table-sm">
                    <thead class="bg-light">
                        <tr>
                            <th>Description</th>
                            <th>UOM</th>
                            <th class="text-end">Qty</th>
                            <th class="text-end">Unit Price</th>
                            <th>Applied Elements</th>
                            <th class="text-end">Computed Unit Price</th>
                            <th class="text-end">Line Total (before markup)</th>
                            <th class="text-end">Markup Share</th>
                            <th class="text-end">Final Unit Price</th>
                            <th class="text-end">Final Line Total</th>
                        </tr>
                    </thead>
                    <tbody>
                    @php $markupShares = $computation->markupShares(); @endphp
                    @foreach($computation->lines as $line)
                        @php
                            $markupShare = $markupShares[$line->id] ?? 0;
                            $finalLineTotal = $line->line_total + $markupShare;
                            $finalUnitPrice = $line->qty != 0 ? $finalLineTotal / $line->qty : $finalLineTotal;
                        @endphp
                        <tr>
                            <td>{{ $line->description ?: ($line->catalogItem->description ?? '—') }}</td>
                            <td>{{ $line->uom }}</td>
                            <td class="text-end">{{ number_format($line->qty, 2) }}</td>
                            <td class="text-end">{{ number_format($line->unit_price, 2) }}</td>
                            <td>
                                @foreach(collect($line->elements ?? [])->where('is_applicable', true) as $el)
                                    <span class="badge bg-light text-dark border">{{ $el['label'] }}: {{ number_format($el['computed_amount'] ?? 0, 2) }}</span>
                                @endforeach
                            </td>
                            <td class="text-end">{{ number_format($line->computed_unit_price, 2) }}</td>
                            <td class="text-end">{{ number_format($line->line_total, 2) }}</td>
                            <td class="text-end text-success">+{{ number_format($markupShare, 2) }}</td>
                            <td class="text-end fw-bold">{{ number_format($finalUnitPrice, 2) }}</td>
                            <td class="text-end fw-bold">{{ number_format($finalLineTotal, 2) }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                    <tfoot>
                        <tr>
                            <td colspan="6" class="text-end fw-bold">Subtotal</td>
                            <td class="text-end fw-bold">{{ number_format($computation->subtotal(), 2) }}</td>
                            <td colspan="3"></td>
                        </tr>
                        <tr>
                            <td colspan="6" class="text-end fw-bold">{{ $computation->markup_label }} ({{ $computation->markup_type === 'percent' ? $computation->markup_value.'%' : 'Fixed' }})</td>
                            <td class="text-end fw-bold">{{ number_format($computation->markupAmount(), 2) }}</td>
                            <td colspan="3"></td>
                        </tr>
                        <tr>
                            <td colspan="6" class="text-end fw-bold">Grand Total</td>
                            <td class="text-end fw-bold text-primary">{{ number_format($computation->grandTotal(), 2) }}</td>
                            <td colspan="3" class="text-muted small align-middle">= sum of every line's Final Line Total</td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>
    </div>
</div>

{{-- ===================== PUSH MODAL ===================== --}}
<div class="modal fade" id="pushModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Push Computation</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <label class="form-label mb-1">Target Document Type</label>
                <div class="btn-group d-block mb-3" role="group">
                    <input type="radio" class="btn-check" name="push_target" id="push_target_boq" value="boq" checked>
                    <label class="btn btn-outline-primary" for="push_target_boq">Bill of Quantities</label>
                    <input type="radio" class="btn-check" name="push_target" id="push_target_quote" value="quote">
                    <label class="btn btn-outline-primary" for="push_target_quote">Sales Quote</label>
                </div>

                <label class="form-label mb-1">Mode</label>
                <div class="form-check">
                    <input class="form-check-input" type="radio" name="push_mode" id="push_mode_update" value="update_source" {{ $sourceStillExists ? '' : 'disabled' }}>
                    <label class="form-check-label" for="push_mode_update">
                        Update source document
                        @if(!$sourceStillExists)<span class="text-muted">(no matching source for this target)</span>@endif
                    </label>
                </div>
                <div class="form-check mb-3">
                    <input class="form-check-input" type="radio" name="push_mode" id="push_mode_new" value="create_new" checked>
                    <label class="form-check-label" for="push_mode_new">Create a new document</label>
                </div>

                <div id="pushNewFields">
                    <label class="form-label mb-1" id="push_customer_label">Customer (optional)</label>
                    <select class="form-control mb-2" id="push_customer_id" style="width:100%;"></select>
                    <small class="text-muted d-none" id="push_customer_required_hint">A new Sales Quote needs a customer.</small>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-success" id="confirmPushBtn">Push</button>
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

const hasSource = {{ $computation->source_type ? 'true' : 'false' }};
const sourceType = @json($computation->source_type);
const sourceStillExists = {{ $sourceStillExists ? 'true' : 'false' }};

$('#push_customer_id').select2({
    theme: 'bootstrap-5', placeholder: 'Search customers...', allowClear: true, width: '100%',
    ajax: {
        url: "{{ route('admin.customers.select2') }}",
        dataType: 'json', delay: 250,
        data: p => ({ q: p.term || '' }),
        processResults: d => (Array.isArray(d) ? { results: d } : (d && d.results ? d : { results: [] }))
    }
});

function syncPushTargetDefaults(){
    const target = $('input[name="push_target"]:checked').val();
    const canUpdate = hasSource && sourceType === target && sourceStillExists;
    $('#push_mode_update').prop('disabled', !canUpdate);
    if (!canUpdate && $('#push_mode_update').is(':checked')) {
        $('#push_mode_new').prop('checked', true);
    }
    $('#pushNewFields').toggle($('#push_mode_new').is(':checked'));

    const customerRequired = target === 'quote' && $('#push_mode_new').is(':checked');
    $('#push_customer_label').text(customerRequired ? 'Customer *' : 'Customer (optional)');
    $('#push_customer_required_hint').toggleClass('d-none', !customerRequired);
}
$('input[name="push_target"], input[name="push_mode"]').on('change', syncPushTargetDefaults);

$('#pushBtn').on('click', function(){
    syncPushTargetDefaults();
    $('#pushModal').modal('show');
});

$('#confirmPushBtn').on('click', function(){
    const target = $('input[name="push_target"]:checked').val();
    const mode = $('input[name="push_mode"]:checked').val();
    const customerId = $('#push_customer_id').val() || null;

    if (target === 'quote' && mode === 'create_new' && !customerId) {
        swalErr('Pick a customer first - a new Sales Quote needs one.');
        return;
    }

    const payload = { target, mode, customer_id: customerId };

    $.post("{{ route('admin.sales.computations.push', $computation->id) }}", payload)
        .done(res => { swalOk(res.message); window.location.href = res.redirect; })
        .fail(xhr => swalErr(xhr?.responseJSON?.message || 'Could not push.'));
});
</script>
@endpush
