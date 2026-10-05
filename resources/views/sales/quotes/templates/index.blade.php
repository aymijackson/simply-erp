@extends('layouts.master')

@section('title', 'Quote Templates')

@section('content')
<div class="container-fluid">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h1 class="h4 text-primary mb-1">Quote Templates</h1>
            <div class="text-muted">Reusable sets of sections/line items - load one into a new quote and go straight to adjusting line items instead of rebuilding them.</div>
        </div>
        <a href="{{ route('admin.sales.quote-templates.create') }}" class="btn btn-primary">
            <i class="fas fa-plus me-1"></i> New Template
        </a>
    </div>

    <div class="card shadow-sm">
        <div class="card-body">
            <table class="table table-bordered w-100" id="templatesTable">
                <thead class="table-light">
                    <tr>
                        <th>Name</th>
                        <th>Description</th>
                        <th class="text-end">Lines</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody></tbody>
            </table>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
$(function () {
    const table = $('#templatesTable').DataTable({
        responsive: true,
        processing: true,
        ajax: '{{ route("admin.sales.quote-templates.datatable") }}',
        columns: [
            { data: 'name' },
            { data: 'description', render: v => v || '—' },
            { data: 'lines_count', className: 'text-end' },
            { data: 'actions', orderable: false, className: 'text-end' }
        ]
    });

    $(document).on('click', '.delete-template', function () {
        const id = $(this).data('id');
        Swal.fire({
            title: 'Delete this template?',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Yes, delete it!'
        }).then(result => {
            if (result.isConfirmed) {
                $.ajax({
                    url: `{{ url('admin/sales/quote-templates') }}/${id}`,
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
