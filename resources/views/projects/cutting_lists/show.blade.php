@extends('layouts.master')

@section('title', $cuttingList->title)

@section('content')
<meta name="csrf-token" content="{{ csrf_token() }}">
<div class="container-fluid">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h1 class="h4 text-primary mb-1">{{ $cuttingList->title }}</h1>
            <div class="text-muted">
                {{ $cuttingList->project->project_name }} &middot; {{ $cuttingList->component?->fullPath() ?? '—' }}
                &middot; Status:
                <span class="badge {{ $cuttingList->status === 'pushed' ? 'bg-success' : 'bg-secondary' }}">{{ strtoupper($cuttingList->status) }}</span>
            </div>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('admin.cutting_lists.index') }}?project_id={{ $cuttingList->project_id }}" class="btn btn-outline-secondary">
                <i class="fas fa-arrow-left me-1"></i> Back
            </a>

            @if ($cuttingList->status === 'draft')
                @can('projects.cutting_lists.edit')
                <a href="{{ route('admin.cutting_lists.edit', $cuttingList->id) }}" class="btn btn-outline-primary">
                    <i class="fas fa-edit me-1"></i> Edit
                </a>
                @endcan

                @can('projects.cutting_lists.push')
                <button class="btn btn-success" id="btnPush">
                    <i class="fas fa-industry me-1"></i> Push to Production
                </button>
                @endcan
            @else
                <a href="{{ route('admin.production.work-orders.show', $cuttingList->work_order_id) }}" class="btn btn-success" target="_blank">
                    <i class="fas fa-external-link-alt me-1"></i> View Work Order ({{ $cuttingList->workOrder?->work_order_number }})
                </a>
            @endif
        </div>
    </div>

    @if ($cuttingList->measurementSchedule)
        <div class="alert alert-light border mb-3">
            Derived from measurement schedule: <strong>{{ $cuttingList->measurementSchedule->title }}</strong>
        </div>
    @endif

    @if ($cuttingList->notes)
        <div class="card shadow-sm mb-3">
            <div class="card-body">
                <strong>Notes:</strong> {{ $cuttingList->notes }}
            </div>
        </div>
    @endif

    <div class="card shadow-sm">
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-bordered align-middle">
                    <thead class="table-light">
                        <tr>
                            <th>Part Name</th><th>Material</th>
                            <th class="text-end">Length (mm)</th><th class="text-end">Width (mm)</th><th class="text-end">Thickness (mm)</th>
                            <th class="text-end">Qty</th><th>Edge Banding</th><th>Grain</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($cuttingList->items as $item)
                            <tr>
                                <td>{{ $item->part_name }}</td>
                                <td>{{ trim(($item->productVariant?->product?->product_name ?? '').' - '.($item->productVariant->sku ?? '')) }}</td>
                                <td class="text-end">{{ $item->length_mm ?? '—' }}</td>
                                <td class="text-end">{{ $item->width_mm ?? '—' }}</td>
                                <td class="text-end">{{ $item->thickness_mm ?? '—' }}</td>
                                <td class="text-end">{{ $item->qty }}</td>
                                <td>{{ $item->edge_banding ?? '—' }}</td>
                                <td>{{ $item->grain_direction ?? '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

@if ($cuttingList->status === 'draft')
<div class="modal fade" id="pushModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form class="modal-content" id="pushForm">
            <div class="modal-header">
                <h5 class="modal-title">Push to Production</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p class="text-muted">This creates a draft Work Order ready for release in the Production module.</p>
                <div class="mb-3">
                    <label class="form-label">Store <span class="text-danger">*</span></label>
                    <select name="store_id" class="form-control" required>
                        <option value="">Select a store...</option>
                        @foreach ($stores as $store)
                            <option value="{{ $store->id }}">{{ $store->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label">Quantity to Produce</label>
                    <input type="number" step="0.01" min="0.0001" name="quantity_to_produce" class="form-control" value="1">
                </div>
                <small class="text-danger d-block" data-err="push"></small>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-success">Confirm Push</button>
            </div>
        </form>
    </div>
</div>
@endif
@endsection

@push('scripts')
<script>
(function () {
    const csrf = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
    const pushUrl = @json(route('admin.cutting_lists.push', $cuttingList->id));

    const pushModalEl = document.getElementById('pushModal');
    if (!pushModalEl) return;
    const pushModal = new bootstrap.Modal(pushModalEl);

    $('#btnPush').on('click', function () { pushModal.show(); });

    $('#pushForm').on('submit', function (e) {
        e.preventDefault();
        $('[data-err="push"]').text('');

        $.ajax({
            url: pushUrl,
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': csrf },
            data: {
                store_id: $('[name=store_id]').val(),
                quantity_to_produce: $('[name=quantity_to_produce]').val(),
            },
            success: function (res) {
                window.location.href = res.redirect;
            },
            error: function (xhr) {
                $('[data-err="push"]').text(xhr.responseJSON?.message || 'Could not push to production.');
            }
        });
    });
})();
</script>
@endpush
