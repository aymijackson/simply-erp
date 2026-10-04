@extends('layouts.master')

@section('title', 'Work Centers')

@section('content')
<div class="container-fluid">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h1 class="h4 text-primary mb-1">Work Centers</h1>
            <div class="text-muted">Workstations / machines / labour pools that Routing Steps run at, with a default labour and machine rate used to cost logged time.</div>
        </div>
        <button class="btn btn-primary" id="addWorkCenterBtn">
            <i class="fas fa-plus me-1"></i> Add Work Center
        </button>
    </div>

    <div class="card shadow-sm">
        <div class="card-body">
            <table class="table table-bordered w-100" id="workCentersTable">
                <thead class="table-light">
                    <tr>
                        <th>Code</th>
                        <th>Name</th>
                        <th>Description</th>
                        <th class="text-end">Labour Rate / hr</th>
                        <th class="text-end">Machine Rate / hr</th>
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
<div class="modal fade" id="workCenterModal" tabindex="-1" aria-labelledby="workCenterModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <form class="modal-content" id="workCenterForm">
            @csrf
            <input type="hidden" name="id" id="work_center_id">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title" id="workCenterModalLabel">Add Work Center</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label">Code *</label>
                        <input type="text" name="code" class="form-control" id="code" maxlength="40" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Name *</label>
                        <input type="text" name="name" class="form-control" id="name" required>
                    </div>
                    <div class="col-12">
                        <label class="form-label">Description</label>
                        <textarea name="description" class="form-control" id="description" rows="2"></textarea>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Default Labour Rate / hr</label>
                        <input type="number" name="default_labor_rate" class="form-control" id="default_labor_rate" step="0.01" min="0" value="0">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Default Machine Rate / hr</label>
                        <input type="number" name="default_machine_rate" class="form-control" id="default_machine_rate" step="0.01" min="0" value="0">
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
    const modal = new bootstrap.Modal(document.getElementById('workCenterModal'));
    const table = $('#workCentersTable').DataTable({
        responsive: true,
        processing: true,
        ajax: '{{ route("admin.production.work-centers.datatable") }}',
        columns: [
            { data: 'code' },
            { data: 'name' },
            { data: 'description', render: v => v || '—' },
            { data: 'default_labor_rate', className: 'text-end', render: v => Number(v).toLocaleString(undefined,{minimumFractionDigits:2, maximumFractionDigits:2}) },
            { data: 'default_machine_rate', className: 'text-end', render: v => Number(v).toLocaleString(undefined,{minimumFractionDigits:2, maximumFractionDigits:2}) },
            { data: 'active_badge', orderable: false },
            { data: 'actions', orderable: false, className: 'text-end' }
        ]
    });

    $('#addWorkCenterBtn').on('click', function () {
        $('#workCenterForm')[0].reset();
        $('#work_center_id').val('');
        $('#is_active').prop('checked', true);
        $('#workCenterModalLabel').text('Add Work Center');
        modal.show();
    });

    $('#workCenterForm').on('submit', function (e) {
        e.preventDefault();
        const id = $('#work_center_id').val();
        const url = id ? `{{ url('admin/production/work-centers') }}/${id}` : '{{ route("admin.production.work-centers.store") }}';
        const method = id ? 'PUT' : 'POST';
        const data = $(this).serialize() + (id ? '&_method=PUT' : '') + '&is_active=' + ($('#is_active').is(':checked') ? 1 : 0);

        $.post(url, data, function (res) {
            modal.hide();
            table.ajax.reload(null, false);
            Swal.fire('Success', res.message, 'success');
        }).fail(err => {
            const errs = err.responseJSON?.errors;
            Swal.fire('Error', errs ? Object.values(errs).flat().join('<br>') : (err.responseJSON?.message || 'Something went wrong.'), 'error');
        });
    });

    $(document).on('click', '.edit-work-center', function () {
        const data = $(this).data('record');
        $('#work_center_id').val(data.id);
        $('#code').val(data.code);
        $('#name').val(data.name);
        $('#description').val(data.description);
        $('#default_labor_rate').val(data.default_labor_rate);
        $('#default_machine_rate').val(data.default_machine_rate);
        $('#is_active').prop('checked', !!data.is_active);
        $('#workCenterModalLabel').text('Edit Work Center');
        modal.show();
    });

    $(document).on('click', '.delete-work-center', function () {
        const id = $(this).data('id');
        Swal.fire({
            title: 'Are you sure?',
            text: 'This will delete the work center permanently.',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Yes, delete it!'
        }).then(result => {
            if (result.isConfirmed) {
                $.ajax({
                    url: `{{ url('admin/production/work-centers') }}/${id}`,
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
