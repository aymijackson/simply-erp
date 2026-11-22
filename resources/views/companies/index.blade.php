@extends('layouts.master')

@section('title', 'Manage Companies')

@section('content')
<div class="container-fluid">
    <div class="d-sm-flex align-items-center justify-content-between mb-4">
        <h1 class="h3 mb-0 text-gray-800">Companies</h1>
        <div>
            <button class="btn btn-primary" id="createCompany">Add Company</button>
            <button class="btn btn-danger" id="bulkDeleteCompanies">Delete Selected</button>
        </div>
    </div>

    <div class="card shadow mb-4">
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-bordered" id="companiesTable" width="100%" cellspacing="0">
                    <thead>
                        <tr>
                            <th><input type="checkbox" id="selectAll"></th>
                            <th>Name</th>
                            <th>Email</th>
                            <th>Website</th>
                            <th>Address</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                </table>
            </div>
        </div>
    </div>

    <!-- Company Modal -->
    <div class="modal fade" id="companyModal" tabindex="-1" role="dialog" aria-labelledby="companyModalLabel" aria-hidden="true">
        <div class="modal-dialog" role="document">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="companyModalLabel">Add Company</h5>
                    <button type="button" class="close" data-bs-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <form id="companyForm" enctype="multipart/form-data">
                    <div class="modal-body">
                        <input type="hidden" name="id" id="company_id">
                        <input type="hidden" name="remove_logo" id="remove_logo" value="0">
                        <div class="form-group mb-3">
                            <label for="name">Name</label>
                            <input type="text" class="form-control" name="name" id="name" required>
                        </div>
                        <div class="form-group mb-3">
                            <label for="email">Email</label>
                            <input type="email" class="form-control" name="email" id="email">
                        </div>
                        <div class="form-group mb-3">
                            <label for="phone">Phone</label>
                            <input type="text" class="form-control" name="phone" id="phone">
                        </div>
                        <div class="form-group mb-3">
                            <label for="website">Website</label>
                            <input type="url" class="form-control" name="website" id="website">
                        </div>
                        <div class="form-group mb-3">
                            <label for="address">Address</label>
                            <textarea class="form-control" name="address" id="address"></textarea>
                        </div>
                        <div class="form-group mb-3">
                            <label for="logo">Logo</label>
                            <div class="d-flex align-items-center gap-2 mb-2" id="logoPreviewWrap" style="display:none;">
                                <img id="logoPreview" src="" alt="Current logo" style="max-height:48px; max-width:160px;">
                                <button type="button" class="btn btn-sm btn-outline-danger" id="btnRemoveLogo">Remove</button>
                            </div>
                            <input type="file" class="form-control" name="logo" id="logo" accept="image/*">
                            <small class="text-muted">Shown on generated PDFs (quotes, invoices, purchase orders, receipts, etc). PNG/JPG, up to 2MB.</small>
                        </div>

                        <hr>
                        <h6 class="mb-2">Quotation Letterhead</h6>
                        <p class="text-muted small mb-3">Shown on every quotation PDF/Excel footer - set once here.</p>
                        <div class="row g-2 mb-3">
                            <div class="col-md-6">
                                <label for="rc_number">RC Number</label>
                                <input type="text" class="form-control" name="rc_number" id="rc_number">
                            </div>
                            <div class="col-md-6">
                                <label for="tagline">Tagline</label>
                                <input type="text" class="form-control" name="tagline" id="tagline" placeholder="e.g. World Class Innovative Furniture Solution.">
                            </div>
                            <div class="col-md-4">
                                <label for="bank_name">Bank Name</label>
                                <input type="text" class="form-control" name="bank_name" id="bank_name">
                            </div>
                            <div class="col-md-4">
                                <label for="bank_account_name">Account Name</label>
                                <input type="text" class="form-control" name="bank_account_name" id="bank_account_name">
                            </div>
                            <div class="col-md-4">
                                <label for="bank_account_number">Account Number</label>
                                <input type="text" class="form-control" name="bank_account_number" id="bank_account_number">
                            </div>
                        </div>

                        <hr>
                        <h6 class="mb-2">Appearance Defaults</h6>
                        <p class="text-muted small mb-3">Applied to users of this company who haven't set a personal preference.</p>
                        @include('partials.theme-picker', [
                            'mode'     => null,
                            'accent'   => 'indigo',
                            'sidebar'  => 'dark',
                            'idSuffix' => 'company',
                            'autosave' => false,
                        ])
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-info me-auto d-none" id="btnAssignToAllUsers">
                            <i class="fas fa-users"></i> Assign to All Users
                        </button>
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                        <button type="submit" class="btn btn-primary">Save</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    $.ajaxSetup({
        headers: {
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
        }
    });

    function setThemePickerValues(mode, accent, sidebar) {
        const picker = document.getElementById('themePicker-company');
        if (!picker) return;

        const values = { theme_mode: mode || '', theme_accent: accent || 'indigo', theme_sidebar: sidebar || 'dark' };

        Object.keys(values).forEach(function (field) {
            const group = picker.querySelector('[data-field="' + field + '"]');
            if (!group) return;

            group.querySelectorAll('[data-value]').forEach(function (btn) {
                btn.classList.toggle('active', btn.dataset.value === values[field]);
            });

            const hidden = picker.querySelector('input[type="hidden"][name="' + field + '"]');
            if (hidden) hidden.value = values[field];
        });
    }

    $(function () {
        // Initialize DataTable
        const table = $('#companiesTable').DataTable({
            responsive: true,
            processing: true,
            serverSide: true,
            ajax: '{{ route("admin.companies.index") }}',
            columns: [
                { data: 'checkbox', orderable: false, searchable: false },
                { data: 'name' },
                { data: 'email' },
                { data: 'website' },
                { data: 'address' },
                { data: 'actions', orderable: false, searchable: false },
            ]
        });

        // Select all checkboxes
        $('#selectAll').on('click', function () {
            $('input[name="company_checkbox[]"]').prop('checked', this.checked);
        });

        // Add Company
        $('#createCompany').on('click', function () {
            $('#companyForm')[0].reset();
            $('#company_id').val('');
            $('#remove_logo').val('0');
            $('#logoPreviewWrap').hide();
            $('#logoPreview').attr('src', '');
            setThemePickerValues(null, 'indigo', 'dark');
            $('#companyModalLabel').text('Add Company');
            $('#btnAssignToAllUsers').addClass('d-none');
            $('#companyModal').modal('show');
        });

        // Assign this company to every user who doesn't already have it
        $('#btnAssignToAllUsers').on('click', function () {
            const id = $('#company_id').val();
            const name = $('#name').val();
            if (!id) return;

            Swal.fire({
                title: `Assign "${name}" to all users?`,
                text: 'Every user who does not already have access to this company will be granted it. Existing company access for any user is left untouched.',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonText: 'Yes, assign to all'
            }).then(result => {
                if (!result.isConfirmed) return;
                $.ajax({
                    url: `/admin/companies/${id}/assign-to-all-users`,
                    method: 'POST',
                    success: function (res) {
                        Swal.fire('Done', res.message, 'success');
                    },
                    error: function (xhr) {
                        Swal.fire('Error', xhr.responseJSON?.message || 'An error occurred', 'error');
                    }
                });
            });
        });

        $('#btnRemoveLogo').on('click', function () {
            $('#remove_logo').val('1');
            $('#logo').val('');
            $('#logoPreviewWrap').hide();
        });

        $('#logo').on('change', function () {
            if (this.files && this.files[0]) {
                $('#remove_logo').val('0');
            }
        });

        // Save Company (create or update)
        $('#companyForm').on('submit', function (e) {
            e.preventDefault();
            const id = $('#company_id').val();
            const url = id ? `/admin/companies/${id}` : '{{ route("admin.companies.store") }}';

            const formData = new FormData(this);
            if (id) {
                formData.append('_method', 'PUT');
            }

            $.ajax({
                url: url,
                method: 'POST',
                data: formData,
                processData: false,
                contentType: false,
                success: function (response) {
                    $('#companyModal').modal('hide');
                    table.ajax.reload();
                    Swal.fire({
                        icon: 'success',
                        title: 'Success',
                        text: response.message,
                        timer: 2000,
                        showConfirmButton: false
                    });
                },
                error: function (xhr) {
                    Swal.fire('Error', xhr.responseJSON.message || 'An error occurred', 'error');
                }
            });
        });

        // Edit Company
        $('#companiesTable').on('click', '.edit-company', function () {
            const id = $(this).data('id');
            $.get(`/admin/companies/${id}/edit`)
             .done(res => {
                const c = res.company;
                $('#company_id').val(c.id);
                $('#name').val(c.name);
                $('#email').val(c.email);
                $('#phone').val(c.phone);
                $('#website').val(c.website);
                $('#address').val(c.address);
                $('#rc_number').val(c.rc_number);
                $('#tagline').val(c.tagline);
                $('#bank_name').val(c.bank_name);
                $('#bank_account_name').val(c.bank_account_name);
                $('#bank_account_number').val(c.bank_account_number);
                $('#logo').val('');
                $('#remove_logo').val('0');
                if (c.logo_url) {
                    $('#logoPreview').attr('src', c.logo_url);
                    $('#logoPreviewWrap').show();
                } else {
                    $('#logoPreviewWrap').hide();
                }
                setThemePickerValues(c.theme_mode, c.theme_accent, c.theme_sidebar);
                $('#companyModalLabel').text('Edit Company');
                $('#btnAssignToAllUsers').removeClass('d-none');
                $('#companyModal').modal('show');
             })
             .fail(() => {
                Swal.fire('Error', 'Could not load company data', 'error');
             });
        });

        // Delete single Company
        $('#companiesTable').on('click', '.delete-company', function () {
            const id = $(this).data('id');
            Swal.fire({
                title: 'Delete this company?',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonText: 'Delete'
            }).then(result => {
                if (!result.isConfirmed) return;
                $.ajax({
                    url: `/admin/companies/${id}`,
                    method: 'DELETE',
                    success: function (res) {
                        table.ajax.reload();
                        Swal.fire('Deleted!', res.message, 'success');
                    },
                    error: function () {
                        Swal.fire('Error', 'Could not delete company', 'error');
                    }
                });
            });
        });

        // Bulk Delete Companies
        $('#bulkDeleteCompanies').on('click', function () {
            const ids = $('input[name="company_checkbox[]"]:checked')
                          .map(function () { return this.value; })
                          .get();

            if (!ids.length) {
                return Swal.fire({
                    icon: 'info',
                    title: 'Select at least one company'
                });
            }

            Swal.fire({
                title: `Delete ${ids.length} selected company(ies)?`,
                icon: 'warning',
                showCancelButton: true,
                confirmButtonText: 'Yes, delete'
            }).then(result => {
                if (!result.isConfirmed) return;

                $.ajax({
                    url: '{{ route("admin.companies.bulk-delete") }}',
                    method: 'POST',
                    data: { ids, _token: '{{ csrf_token() }}' },
                    success: function (res) {
                        table.ajax.reload();
                        Swal.fire({
                            icon: 'success',
                            title: 'Deleted!',
                            text: res.message,
                            timer: 2000,
                            showConfirmButton: false
                        });
                    },
                    error: function (xhr) {
                        Swal.fire('Error', xhr.responseJSON.message || 'An error occurred', 'error');
                    }
                });
            });
        });
    });
</script>
@endpush
