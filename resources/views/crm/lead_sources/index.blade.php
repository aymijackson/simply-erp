@extends('layouts.master')

@section('title', 'Lead Sources')

@section('content')
<div class="container-fluid">

    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h1 class="h3 mb-1">Lead Sources</h1>
            <p class="mb-0 text-muted">Maintain the list of sources leads can be attributed to, so analytics stay consistent.</p>
        </div>

        @can('crm.lead_sources.create')
        <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#createSourceModal">
            <i class="fas fa-plus me-1"></i> New Source
        </button>
        @endcan
    </div>

    <div class="card shadow">
        <div class="card-body table-responsive">

            <table id="sourcesTable" class="table table-bordered table-hover w-100">
                <thead class="table-light">
                    <tr>
                        <th>Name</th>
                        <th>Status</th>
                        <th width="140">Actions</th>
                    </tr>
                </thead>
            </table>

        </div>
    </div>
</div>

{{-- CREATE MODAL --}}
<div class="modal fade" id="createSourceModal" tabindex="-1">
    <div class="modal-dialog">
        <form id="createSourceForm" method="POST" action="{{ route('admin.crm.lead-sources.store') }}" class="modal-content">
            @csrf
            <div class="modal-header">
                <h5 class="modal-title">New Source</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">

                <div class="mb-3">
                    <label class="form-label">Name</label>
                    <input name="name" class="form-control" required>
                </div>

                <div class="form-check">
                    <input type="checkbox" class="form-check-input" name="is_active" value="1" checked>
                    <label class="form-check-label">Active</label>
                </div>

            </div>
            <div class="modal-footer">
                <button class="btn btn-light" type="button" data-bs-dismiss="modal">Close</button>
                <button class="btn btn-primary" type="submit">Create</button>
            </div>
        </form>
    </div>
</div>
{{-- EDIT MODAL --}}
<div class="modal fade" id="editSourceModal" tabindex="-1">
    <div class="modal-dialog">
        <form id="editSourceForm" class="modal-content">
            @csrf
            @method('PUT')
            <input type="hidden" id="edit_id">

            <div class="modal-header">
                <h5 class="modal-title">Edit Source</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body">

                <div class="mb-3">
                    <label class="form-label">Name</label>
                    <input id="edit_name" name="name" class="form-control" required>
                </div>

                <div class="form-check">
                    <input type="checkbox" id="edit_is_active" name="is_active" value="1" class="form-check-input">
                    <label class="form-check-label">Active</label>
                </div>

            </div>

            <div class="modal-footer">
                <button class="btn btn-light" type="button" data-bs-dismiss="modal">Close</button>
                <button class="btn btn-primary" type="submit">Save changes</button>
            </div>
        </form>
    </div>
</div>
@endsection

@push('scripts')
<script>
$(function () {

    let table = $('#sourcesTable').DataTable({
        processing: true,
        serverSide: true,
        ajax: "{{ route('admin.crm.lead-sources.index') }}",
        columns: [
            { data: 'name', name: 'name' },
            {
                data: 'is_active',
                name: 'is_active',
                render: function (data) {
                    return data
                        ? '<span class="badge bg-success">Active</span>'
                        : '<span class="badge bg-secondary">Inactive</span>';
                }
            },
            {
                data: 'actions',
                name: 'actions',
                orderable: false,
                searchable: false,
                className: 'text-center'
            }
        ]
    });

    $.ajaxSetup({
        headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}' }
    });

    // CREATE
    $('#createSourceForm').on('submit', function (e) {
        e.preventDefault();

        $.post("{{ route('admin.crm.lead-sources.store') }}", $(this).serialize())
            .done(() => {
                $('#createSourceModal').modal('hide');
                $('#createSourceForm')[0].reset();
                table.ajax.reload(null, false);

                Swal.fire({
                    icon: 'success',
                    title: 'Created',
                    text: 'Source created successfully'
                });
            })
            .fail(xhr => {
                Swal.fire({
                    icon: 'error',
                    title: 'Validation Error',
                    html: Object.values(xhr.responseJSON.errors).join('<br>')
                });
            });
    });

    // OPEN EDIT MODAL
    $(document).on('click', '.editSourceBtn', function () {
        let btn = $(this);

        $('#edit_id').val(btn.data('id'));
        $('#edit_name').val(btn.data('name'));

        let active = btn.data('active') == 1;
        $('#edit_is_active').prop('checked', active);

        $('#editSourceModal').modal('show');
    });

    // UPDATE
    $('#editSourceForm').on('submit', function (e) {
        e.preventDefault();

        let id = $('#edit_id').val();
        let url = "{{ route('admin.crm.lead-sources.update', ':id') }}".replace(':id', id);

        $.post(url, $(this).serialize())
            .done(() => {
                $('#editSourceModal').modal('hide');
                table.ajax.reload(null, false);

                Swal.fire({
                    icon: 'success',
                    title: 'Updated',
                    text: 'Source updated successfully'
                });
            })
            .fail(xhr => {
                Swal.fire({
                    icon: 'error',
                    title: 'Validation Error',
                    html: Object.values(xhr.responseJSON.errors).join('<br>')
                });
            });
    });

    // DELETE
    $(document).on('click', '.deleteSourceBtn', function () {
        let id = $(this).data('id');
        let url = "{{ route('admin.crm.lead-sources.destroy', ':id') }}".replace(':id', id);

        Swal.fire({
            title: 'Delete Source?',
            text: 'This action cannot be undone.',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#d33',
            confirmButtonText: 'Delete'
        }).then(result => {
            if (result.isConfirmed) {
                $.post(url, { _method: 'DELETE' })
                    .done(() => {
                        table.ajax.reload(null, false);

                        Swal.fire({
                            icon: 'success',
                            title: 'Deleted',
                            text: 'Source deleted successfully'
                        });
                    })
                    .fail(() => {
                        Swal.fire({
                            icon: 'error',
                            title: 'Error',
                            text: 'Failed to delete source'
                        });
                    });
            }
        });
    });

});
</script>
@endpush
