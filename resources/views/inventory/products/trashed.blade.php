@extends('layouts.master')

@section('title', 'Deleted Products')

@section('content')
<meta name="csrf-token" content="{{ csrf_token() }}">

<div class="container-fluid">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h1 class="h3 text-primary mb-1">Deleted Products</h1>
            <div class="text-muted">Soft-deleted products - restore one, or permanently delete it if it's never been used anywhere.</div>
        </div>
        <a href="{{ route('admin.inventory.products.index') }}" class="btn btn-outline-secondary">
            <i class="fas fa-arrow-left me-1"></i> Back to Products
        </a>
    </div>

    <div class="card shadow-sm">
        <div class="table-responsive">
            <table class="table table-bordered align-middle mb-0">
                <thead class="bg-light">
                    <tr>
                        <th>Code</th>
                        <th>Name</th>
                        <th>Brand</th>
                        <th>Deleted</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($products as $p)
                        <tr id="trashed-row-{{ $p->id }}">
                            <td>{{ $p->product_code }}</td>
                            <td>{{ $p->product_name }}</td>
                            <td>{{ $p->brand->brand_name ?? '—' }}</td>
                            <td>{{ optional($p->deleted_at)->format('d M Y, H:i') }}</td>
                            <td class="text-end">
                                <button type="button" class="btn btn-sm btn-outline-success btn-restore" data-id="{{ $p->id }}">
                                    <i class="fas fa-undo"></i> Restore
                                </button>
                                @can('inventory.products.force_delete')
                                    <button type="button" class="btn btn-sm btn-outline-danger btn-force-delete" data-id="{{ $p->id }}" data-name="{{ $p->product_name }}">
                                        <i class="fas fa-trash-alt"></i> Delete Permanently
                                    </button>
                                @endcan
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-center text-muted py-4">Nothing in the trash.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
$.ajaxSetup({ headers: {'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')} });

function notifyOk(msg){ window.Swal?.fire ? Swal.fire({icon:'success', title:'Success', text: msg}) : alert(msg); }
function notifyErr(msg){ window.Swal?.fire ? Swal.fire({icon:'error', title:'Error', text: msg}) : alert(msg); }

$(document).on('click', '.btn-restore', function(){
    const id = $(this).data('id');
    const $row = $(`#trashed-row-${id}`);

    $.post(`{{ url('admin/inventory/products/trashed') }}/${id}/restore`)
        .done(function(res){
            notifyOk(res.message || 'Restored.');
            $row.fadeOut(200, () => $row.remove());
        })
        .fail(function(xhr){
            notifyErr(xhr?.responseJSON?.message || 'Restore failed.');
        });
});

$(document).on('click', '.btn-force-delete', async function(){
    const id = $(this).data('id');
    const name = $(this).data('name');
    const $row = $(`#trashed-row-${id}`);

    let confirmed = false;
    if (window.Swal?.fire) {
        const r = await Swal.fire({
            icon: 'warning',
            title: `Permanently delete "${name}"?`,
            text: 'This cannot be undone. It will be blocked if anything still references this product.',
            showCancelButton: true,
            confirmButtonText: 'Yes, delete permanently',
            confirmButtonColor: '#dc3545',
        });
        confirmed = r.isConfirmed;
    } else {
        confirmed = confirm(`Permanently delete "${name}"? This cannot be undone.`);
    }
    if (!confirmed) return;

    $.ajax({
        url: `{{ url('admin/inventory/products/trashed') }}/${id}`,
        method: 'DELETE',
    })
        .done(function(res){
            notifyOk(res.message || 'Permanently deleted.');
            $row.fadeOut(200, () => $row.remove());
        })
        .fail(function(xhr){
            notifyErr(xhr?.responseJSON?.message || 'Could not permanently delete this product.');
        });
});
</script>
@endpush
