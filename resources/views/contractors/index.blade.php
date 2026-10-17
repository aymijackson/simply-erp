@extends('layouts.master')

@section('title', 'Contractors')

@section('content')
<meta name="csrf-token" content="{{ csrf_token() }}">
<div class="container-fluid">
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
        <h1 class="h3 text-primary mb-0">Contractors <small class="text-muted">Companies &amp; individuals doing subcontracted work</small></h1>
        <button class="btn btn-primary" id="addContractorBtn">
            <i class="fas fa-plus me-1"></i> Add Contractor
        </button>
    </div>

    {{-- Filters --}}
    <div class="card shadow-sm mb-3">
        <div class="card-body">
            <div class="row g-2 align-items-end">
                <div class="col-6 col-md-2">
                    <label class="form-label mb-1">Type</label>
                    <select class="form-control" id="f_type">
                        <option value="">All</option>
                        <option value="company">Company</option>
                        <option value="individual">Individual</option>
                    </select>
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label mb-1">Status</label>
                    <select class="form-control" id="f_status">
                        <option value="">All</option>
                        <option value="active">Active</option>
                        <option value="inactive">Inactive</option>
                    </select>
                </div>
                <div class="col-12 col-md-4">
                    <label class="form-label mb-1">Search</label>
                    <input type="text" class="form-control" id="f_q" placeholder="Name, trade, contact...">
                </div>
                <div class="col-6 col-md-2">
                    <button class="btn btn-primary w-100" id="applyFiltersBtn">
                        <i class="fas fa-filter me-1"></i> Apply
                    </button>
                </div>
                <div class="col-6 col-md-2">
                    <button class="btn btn-outline-secondary w-100" id="resetFiltersBtn">
                        <i class="fas fa-undo me-1"></i> Reset
                    </button>
                </div>
            </div>
        </div>
    </div>

    {{-- Table --}}
    <div class="card shadow-sm">
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-bordered w-100" id="contractorTable">
                    <thead>
                        <tr>
                            <th>Name</th>
                            <th>Type</th>
                            <th>Trade</th>
                            <th>Contact</th>
                            <th>Email</th>
                            <th>Phone</th>
                            <th>Status</th>
                            <th>Created</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Add/Edit Modal -->
<div class="modal fade" id="contractorModal" tabindex="-1" aria-labelledby="contractorModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <form id="contractorForm" class="modal-content">
            @csrf
            <input type="hidden" id="contractorId">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title" id="contractorModalLabel">Add Contractor</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-6">
                        <label class="form-label">Type <span class="text-danger">*</span></label>
                        <select class="form-control" id="c_type" required>
                            <option value="company">Company</option>
                            <option value="individual">Individual</option>
                        </select>
                    </div>
                    <div class="col-6">
                        <label class="form-label">Status</label>
                        <select class="form-control" id="c_status">
                            <option value="active">Active</option>
                            <option value="inactive">Inactive</option>
                        </select>
                    </div>
                    <div class="col-12">
                        <label class="form-label">Name <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" id="c_name" required>
                    </div>
                    <div class="col-6">
                        <label class="form-label">Contact person</label>
                        <input type="text" class="form-control" id="c_contact_name">
                    </div>
                    <div class="col-6">
                        <label class="form-label">Trade / specialty</label>
                        <input type="text" class="form-control" id="c_trade" placeholder="e.g. Electrical, Scaffolding">
                    </div>
                    <div class="col-6">
                        <label class="form-label">Email</label>
                        <input type="email" class="form-control" id="c_email">
                    </div>
                    <div class="col-6">
                        <label class="form-label">Phone</label>
                        <input type="text" class="form-control" id="c_phone">
                    </div>
                    <div class="col-12">
                        <label class="form-label">Registration / Tax No.</label>
                        <input type="text" class="form-control" id="c_registration_no">
                    </div>
                    <div class="col-12">
                        <label class="form-label">Notes</label>
                        <textarea class="form-control" id="c_notes" rows="2"></textarea>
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
    $.ajaxSetup({ headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') } });

    function getFilterParams(){
        return {
            type: $('#f_type').val() || '',
            status: $('#f_status').val() || '',
            q: ($('#f_q').val() || '').trim(),
        };
    }

    const table = $('#contractorTable').DataTable({
        processing: true,
        serverSide: true,
        responsive: true,
        ajax: {
            url: "{{ route('admin.contractors.datatable') }}",
            data: d => Object.assign(d, getFilterParams())
        },
        columns: [
            { data: 'name' },
            { data: 'type_label' },
            { data: 'trade', defaultContent: '—' },
            { data: 'contact_name', defaultContent: '—' },
            { data: 'email', defaultContent: '—' },
            { data: 'phone', defaultContent: '—' },
            { data: 'status_badge' },
            { data: 'created_at_fmt' },
            { data: 'actions', orderable: false, searchable: false, className: 'text-end' },
        ],
        rawColumns: ['status_badge', 'actions']
    });

    $('#applyFiltersBtn').on('click', () => table.ajax.reload());
    $('#f_q').on('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); table.ajax.reload(); } });
    $('#resetFiltersBtn').on('click', function () {
        $('#f_type, #f_status').val('');
        $('#f_q').val('');
        table.ajax.reload();
    });

    $('#addContractorBtn').on('click', function () {
        $('#contractorForm')[0].reset();
        $('#contractorId').val('');
        $('#c_type').val('company');
        $('#c_status').val('active');
        $('#contractorModalLabel').text('Add Contractor');
        $('#contractorModal').modal('show');
    });

    $('#contractorTable').on('click', '.edit-contractor', function () {
        const r = $(this).data('record');
        $('#contractorId').val(r.id);
        $('#c_type').val(r.type);
        $('#c_status').val(r.status);
        $('#c_name').val(r.name);
        $('#c_contact_name').val(r.contact_name);
        $('#c_trade').val(r.trade);
        $('#c_email').val(r.email);
        $('#c_phone').val(r.phone);
        $('#c_registration_no').val(r.registration_no);
        $('#c_notes').val(r.notes);
        $('#contractorModalLabel').text('Edit Contractor');
        $('#contractorModal').modal('show');
    });

    $('#contractorForm').on('submit', function (e) {
        e.preventDefault();
        const id = $('#contractorId').val();
        const url = id ? `{{ url('admin/contractors') }}/${id}` : "{{ route('admin.contractors.store') }}";
        const payload = {
            type: $('#c_type').val(),
            status: $('#c_status').val(),
            name: $('#c_name').val(),
            contact_name: $('#c_contact_name').val(),
            trade: $('#c_trade').val(),
            email: $('#c_email').val(),
            phone: $('#c_phone').val(),
            registration_no: $('#c_registration_no').val(),
            notes: $('#c_notes').val(),
        };

        $.ajax({ url, type: id ? 'PUT' : 'POST', data: payload })
            .done(res => {
                $('#contractorModal').modal('hide');
                table.ajax.reload(null, false);
                Swal.fire('Saved', res.message, 'success');
            })
            .fail(xhr => {
                const errs = xhr.responseJSON?.errors;
                Swal.fire('Error', errs ? Object.values(errs).flat().join('<br>') : (xhr.responseJSON?.message || 'Save failed'), 'error');
            });
    });

    $('#contractorTable').on('click', '.delete-contractor', function () {
        const id = $(this).data('id');
        Swal.fire({ title: 'Delete this contractor?', icon: 'warning', showCancelButton: true, confirmButtonText: 'Yes, delete' })
            .then(result => {
                if (!result.isConfirmed) return;
                $.ajax({ url: `{{ url('admin/contractors') }}/${id}`, type: 'DELETE' })
                    .done(res => { table.ajax.reload(null, false); Swal.fire('Deleted', res.message, 'success'); })
                    .fail(xhr => Swal.fire('Error', xhr.responseJSON?.message || 'Delete failed', 'error'));
            });
    });
});
</script>
@endpush
