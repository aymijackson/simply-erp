@extends('layouts.master')

@section('title', 'Quote Catalog')

@section('content')
<div class="container-fluid">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h1 class="h4 text-primary mb-1">Quote Catalog</h1>
            <div class="text-muted">Pre-defined billable services/line items (not tied to Inventory SKUs) - searchable when building a Sales Quote's line items, e.g. "Repainting of kitchen back door".</div>
        </div>
        <button class="btn btn-primary" id="addCatalogItemBtn">
            <i class="fas fa-plus me-1"></i> Add Catalog Item
        </button>
    </div>

    <div class="card shadow-sm">
        <div class="card-body">
            <table class="table table-bordered w-100" id="catalogItemsTable">
                <thead class="table-light">
                    <tr>
                        <th>Photo</th>
                        <th>Code</th>
                        <th>Description</th>
                        <th>UOM</th>
                        <th class="text-end">Default Unit Price</th>
                        <th>Status</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody></tbody>
            </table>
        </div>
    </div>
</div>

<!-- Modal -->
<div class="modal fade" id="catalogItemModal" tabindex="-1" aria-labelledby="catalogItemModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <form class="modal-content" id="catalogItemForm">
            @csrf
            <input type="hidden" name="id" id="catalog_item_id">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title" id="catalogItemModalLabel">Add Catalog Item</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label">Code (optional)</label>
                        <input type="text" name="code" class="form-control" id="code" maxlength="40">
                    </div>
                    <div class="col-md-8">
                        <label class="form-label">Description *</label>
                        <input type="text" name="description" class="form-control" id="description" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Default UOM</label>
                        <input type="text" name="default_uom" class="form-control" id="default_uom" placeholder="e.g. EACH, SET, SQM">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Default Unit Price</label>
                        <input type="number" name="default_unit_price" class="form-control" id="default_unit_price" step="0.01" min="0" value="0">
                    </div>
                    <div class="col-12">
                        <label class="form-label">Photo</label>
                        <div id="current_image_wrap" class="mb-2 d-none">
                            <img id="current_image_preview" src="" alt="" style="width:60px;height:60px;object-fit:cover;cursor:zoom-in;" class="rounded border" data-zoomable>
                            <div class="form-check form-check-inline ms-2">
                                <input type="checkbox" class="form-check-input" id="remove_image" name="remove_image" value="1">
                                <label class="form-check-label" for="remove_image">Remove current photo</label>
                            </div>
                        </div>
                        <input type="file" name="image" class="form-control" id="image" accept="image/*">
                    </div>
                    <div class="col-12 form-check form-switch">
                        <input type="checkbox" class="form-check-input" id="is_active" name="is_active" value="1" checked>
                        <label class="form-check-label" for="is_active">Active</label>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-success">Save</button>
            </div>
        </form>
    </div>
</div>
@endsection

@push('scripts')
<script>
$(function () {
    const modal = new bootstrap.Modal(document.getElementById('catalogItemModal'));
    const table = $('#catalogItemsTable').DataTable({
        responsive: true,
        processing: true,
        ajax: '{{ route("admin.sales.quote-catalog.datatable") }}',
        columns: [
            { data: 'thumbnail', orderable: false, searchable: false },
            { data: 'code', render: v => v || '—' },
            { data: 'description' },
            { data: 'default_uom', render: v => v || '—' },
            { data: 'default_unit_price_fmt', className: 'text-end' },
            { data: 'active_badge', orderable: false },
            { data: 'actions', orderable: false, className: 'text-end' }
        ]
    });

    $('#addCatalogItemBtn').on('click', function () {
        $('#catalogItemForm')[0].reset();
        $('#catalog_item_id').val('');
        $('#is_active').prop('checked', true);
        $('#current_image_wrap').addClass('d-none');
        $('#remove_image').prop('checked', false);
        $('#catalogItemModalLabel').text('Add Catalog Item');
        modal.show();
    });

    $('#catalogItemForm').on('submit', function (e) {
        e.preventDefault();
        const id = $('#catalog_item_id').val();
        const url = id ? `{{ url('admin/sales/quote-catalog') }}/${id}` : '{{ route("admin.sales.quote-catalog.store") }}';

        const formData = new FormData(this);
        formData.set('is_active', $('#is_active').is(':checked') ? 1 : 0);
        if (id) formData.set('_method', 'PUT');

        $.ajax({
            url,
            method: 'POST',
            data: formData,
            processData: false,
            contentType: false,
        }).done(function (res) {
            modal.hide();
            table.ajax.reload(null, false);
            Swal.fire('Success', res.message, 'success');
        }).fail(err => {
            const errs = err.responseJSON?.errors;
            Swal.fire('Error', errs ? Object.values(errs).flat().join('<br>') : (err.responseJSON?.message || 'Something went wrong.'), 'error');
        });
    });

    $(document).on('click', '.edit-catalog-item', function () {
        const data = $(this).data('record');
        $('#catalog_item_id').val(data.id);
        $('#code').val(data.code);
        $('#description').val(data.description);
        $('#default_uom').val(data.default_uom);
        $('#default_unit_price').val(data.default_unit_price);
        $('#is_active').prop('checked', !!data.is_active);
        $('#image').val('');
        $('#remove_image').prop('checked', false);
        if (data.image_url) {
            $('#current_image_preview').attr('src', data.image_url).attr('data-zoom-src', data.image_url).attr('data-zoom-caption', data.description || '');
            $('#current_image_wrap').removeClass('d-none');
        } else {
            $('#current_image_wrap').addClass('d-none');
        }
        $('#catalogItemModalLabel').text('Edit Catalog Item');
        modal.show();
    });

    $(document).on('click', '.delete-catalog-item', function () {
        const id = $(this).data('id');
        Swal.fire({
            title: 'Are you sure?',
            text: 'This will delete the catalog item permanently.',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Yes, delete it!'
        }).then(result => {
            if (result.isConfirmed) {
                $.ajax({
                    url: `{{ url('admin/sales/quote-catalog') }}/${id}`,
                    type: 'DELETE',
                    data: { _token: '{{ csrf_token() }}' },
                    success: function (res) {
                        table.ajax.reload(null, false);
                        Swal.fire('Deleted!', res.message, 'success');
                    },
                    error: function (xhr) {
                        Swal.fire('Error', xhr.responseJSON?.message || 'Delete failed', 'error');
                    }
                });
            }
        });
    });
});
</script>
@endpush
