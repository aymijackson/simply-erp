@extends('layouts.master')
@section('title', 'Employment Contracts')

@section('content')
<div class="container-fluid">
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
        <div>
            <h1 class="h3 text-primary mb-0"><i class="fas fa-file-signature me-2"></i>Employment Contracts</h1>
            <small class="text-muted">HRM / Contracts</small>
        </div>
        @can('hrm.contracts.create')
        <button class="btn btn-primary btn-sm" id="btnCreate">
            <i class="fas fa-plus me-1"></i> New Contract
        </button>
        @endcan
    </div>

    <div class="card shadow">
        <div class="card-body">
            <div class="row g-2 mb-3">
                <div class="col-6 col-md-3">
                    <select class="form-select form-select-sm" id="f_status">
                        <option value="">All statuses</option>
                        <option value="draft">Draft</option>
                        <option value="active">Active</option>
                        <option value="expired">Expired</option>
                        <option value="terminated">Terminated</option>
                    </select>
                </div>
            </div>
            <div class="table-responsive">
                <table class="table table-bordered table-sm table-hover w-100" id="tblContracts">
                    <thead class="table-light">
                        <tr>
                            <th>Employee</th>
                            <th>Position</th>
                            <th>Grade</th>
                            <th>Type</th>
                            <th>Start</th>
                            <th>End</th>
                            <th>Salary</th>
                            <th>Hourly Rate</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                </table>
            </div>
        </div>
    </div>
</div>

{{-- MODAL --}}
<div class="modal fade" id="modalContract" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title" id="contractModalTitle">New Contract</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <form id="frmContract" novalidate>
                    @csrf
                    <input type="hidden" id="c_id">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Employee <span class="text-danger">*</span></label>
                            <select class="form-select" id="c_employee" name="employee_id" required></select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Contract Type <span class="text-danger">*</span></label>
                            <select class="form-select" id="c_type" name="contract_type" required>
                                <option value="permanent">Permanent</option>
                                <option value="fixed_term">Fixed Term</option>
                                <option value="probation">Probation</option>
                                <option value="part_time">Part Time</option>
                                <option value="contract">Contract</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Job Position</label>
                            <select class="form-select" id="c_position" name="job_position_id"></select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Job Grade</label>
                            <select class="form-select" id="c_grade" name="job_grade_id"></select>
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="form-label fw-semibold">Start Date <span class="text-danger">*</span></label>
                            <input type="date" class="form-control" id="c_start" name="start_date" required>
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="form-label fw-semibold">End Date</label>
                            <input type="date" class="form-control" id="c_end" name="end_date">
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="form-label fw-semibold">Basic Salary <span class="text-danger">*</span></label>
                            <input type="number" step="0.01" min="0" class="form-control" id="c_salary" name="basic_salary" required>
                            <div class="form-text">Periodic pay, per the frequency below.</div>
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="form-label fw-semibold">Hourly Rate</label>
                            <input type="number" step="0.01" min="0" class="form-control" id="c_hourly_rate" name="hourly_rate">
                            <div class="form-text">Optional — used to cost logged Work Order task time.</div>
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="form-label fw-semibold">Currency</label>
                            <input type="text" class="form-control" id="c_currency" name="currency_code" maxlength="3" value="NGN">
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="form-label fw-semibold">Pay Frequency <span class="text-danger">*</span></label>
                            <select class="form-select" id="c_frequency" name="pay_frequency" required>
                                <option value="monthly">Monthly</option>
                                <option value="bi_weekly">Bi-weekly</option>
                                <option value="weekly">Weekly</option>
                            </select>
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="form-label fw-semibold">Status <span class="text-danger">*</span></label>
                            <select class="form-select" id="c_status" name="status" required>
                                <option value="draft">Draft</option>
                                <option value="active">Active</option>
                                <option value="expired">Expired</option>
                                <option value="terminated">Terminated</option>
                            </select>
                        </div>
                        <div class="col-12">
                            <label class="form-label fw-semibold">Notes</label>
                            <textarea class="form-control" id="c_notes" name="notes" rows="2"></textarea>
                        </div>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button class="btn btn-primary" id="btnSaveContract">
                    <i class="fas fa-save me-1"></i> Save
                </button>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
(function () {
    const CSRF = $('meta[name="csrf-token"]').attr('content');
    $.ajaxSetup({ headers: { 'X-CSRF-TOKEN': CSRF } });

    const URLS = {
        datatable : '{{ route('admin.hrm.contracts.datatable') }}',
        store     : '{{ route('admin.hrm.contracts.store') }}',
        update    : (id) => `/admin/hrm/contracts/${id}`,
        destroy   : (id) => `/admin/hrm/contracts/${id}`,
        terminate : (id) => `/admin/hrm/contracts/${id}/terminate`,
        employees : '{{ route('admin.hrm.employees.select2') }}',
        positions : '{{ route('admin.hrm.job-positions.select2') }}',
        grades    : '{{ route('admin.hrm.job-grades.select2') }}',
    };
    const $modal = new bootstrap.Modal(document.getElementById('modalContract'));

    // employees.select2 already returns {results:[...]}; positions/grades
    // return a bare array and need wrapping - verified live against each
    // endpoint, not assumed (two previous bugs this session came from
    // guessing this wrong).
    $('#c_employee').select2({
        dropdownParent: $modal._element, width: '100%', placeholder: '-- select employee --',
        ajax: { url: URLS.employees, dataType: 'json', delay: 250, data: p => ({ q: p.term }), processResults: d => d }
    });
    $('#c_position').select2({
        dropdownParent: $modal._element, width: '100%', placeholder: '-- optional --', allowClear: true,
        ajax: { url: URLS.positions, dataType: 'json', delay: 250, data: p => ({ q: p.term }), processResults: d => ({ results: d }) }
    });
    $('#c_grade').select2({
        dropdownParent: $modal._element, width: '100%', placeholder: '-- optional --', allowClear: true,
        ajax: { url: URLS.grades, dataType: 'json', delay: 250, data: p => ({ q: p.term }), processResults: d => ({ results: d }) }
    });

    const table = $('#tblContracts').DataTable({
        processing: true, serverSide: true, responsive: true,
        ajax: { url: URLS.datatable, data: d => { d.status = $('#f_status').val(); } },
        columns: [
            { data: 'employee_name' },
            { data: 'position_title' },
            { data: 'grade_name' },
            { data: 'contract_type' },
            { data: 'start_date' },
            { data: 'end_date', defaultContent: '—' },
            { data: 'salary_fmt' },
            { data: 'hourly_rate', defaultContent: '—', render: v => v ? Number(v).toFixed(2) : '—' },
            { data: 'status_badge', orderable: false },
            { data: 'actions', orderable: false, searchable: false },
        ],
    });

    $('#f_status').on('change', () => table.ajax.reload());

    function resetForm() {
        $('#frmContract')[0].reset();
        $('#c_id').val('');
        $('#c_employee, #c_position, #c_grade').val(null).trigger('change');
        $('#c_currency').val('NGN');
    }

    $('#btnCreate').on('click', function () {
        resetForm();
        $('#contractModalTitle').text('New Contract');
        $modal.show();
    });

    $('#tblContracts').on('click', '.btn-edit-contract', function () {
        const r = $(this).data('record');
        resetForm();
        $('#c_id').val(r.id);
        $('#c_type').val(r.contract_type);
        $('#c_start').val(r.start_date ? r.start_date.substring(0, 10) : '');
        $('#c_end').val(r.end_date ? r.end_date.substring(0, 10) : '');
        $('#c_salary').val(r.basic_salary);
        $('#c_hourly_rate').val(r.hourly_rate || '');
        $('#c_currency').val(r.currency_code || 'NGN');
        $('#c_frequency').val(r.pay_frequency);
        $('#c_status').val(r.status);
        $('#c_notes').val(r.notes || '');

        // r comes from the model's own toArray() (eager-loaded relations
        // nested as employee/job_position/job_grade) - it has no
        // employee_name/position_title/grade_name flat strings, those are
        // DataTables addColumn()s computed separately for the grid, not
        // part of the row model itself.
        if (r.employee_id) {
            const empLabel = r.employee ? `${r.employee.first_name || ''} ${r.employee.last_name || ''}`.trim() : ('Employee #' + r.employee_id);
            $('#c_employee').append(new Option(empLabel, r.employee_id, true, true)).trigger('change');
        }
        if (r.job_position_id) {
            const posLabel = r.job_position?.title || ('Position #' + r.job_position_id);
            $('#c_position').append(new Option(posLabel, r.job_position_id, true, true)).trigger('change');
        }
        if (r.job_grade_id) {
            const gradeLabel = r.job_grade?.name || ('Grade #' + r.job_grade_id);
            $('#c_grade').append(new Option(gradeLabel, r.job_grade_id, true, true)).trigger('change');
        }

        $('#contractModalTitle').text('Edit Contract');
        $modal.show();
    });

    $('#btnSaveContract').on('click', function () {
        const id = $('#c_id').val();
        const url = id ? URLS.update(id) : URLS.store;
        const data = $('#frmContract').serialize() + (id ? '&_method=PUT' : '');
        $.post(url, data)
            .done(() => {
                $modal.hide();
                table.ajax.reload(null, false);
                Swal.fire({ icon: 'success', title: 'Saved', timer: 1400, showConfirmButton: false });
            })
            .fail(xhr => {
                const errs = xhr.responseJSON?.errors;
                Swal.fire('Error', errs ? Object.values(errs).flat().join('<br>') : (xhr.responseJSON?.message || 'Save failed.'), 'error');
            });
    });

    $('#tblContracts').on('click', '.btn-terminate', function () {
        const id = $(this).data('id');
        Swal.fire({ title: 'Terminate this contract?', icon: 'warning', showCancelButton: true, confirmButtonColor: '#e74a3b' })
            .then(r => {
                if (!r.isConfirmed) return;
                $.post(URLS.terminate(id), { _token: CSRF })
                    .done(() => { table.ajax.reload(null, false); Swal.fire('Terminated', '', 'success'); })
                    .fail(xhr => Swal.fire('Error', xhr.responseJSON?.message || 'Failed.', 'error'));
            });
    });

    $('#tblContracts').on('click', '.btn-delete-contract', function () {
        const id = $(this).data('id');
        Swal.fire({ title: 'Delete contract?', icon: 'warning', showCancelButton: true, confirmButtonColor: '#e74a3b' })
            .then(r => {
                if (!r.isConfirmed) return;
                $.post(URLS.destroy(id), { _token: CSRF, _method: 'DELETE' })
                    .done(() => table.ajax.reload(null, false))
                    .fail(xhr => Swal.fire('Error', xhr.responseJSON?.message || 'Cannot delete.', 'error'));
            });
    });
})();
</script>
@endpush
