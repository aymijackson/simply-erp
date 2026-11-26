@extends('layouts.master')

@section('title', 'Computation Templates')

@section('content')
<div class="container-fluid">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h1 class="h4 text-primary mb-1">Computation Templates</h1>
            <div class="text-muted">Define the cost-build-up elements (Labour, Transport/Logistics, Diesel, Container & Clearance, etc.) used on the Computation workbench.</div>
        </div>
        <button class="btn btn-primary" id="createTemplateBtn">
            <i class="fas fa-plus me-1"></i> New Template
        </button>
    </div>

    <div class="card shadow-sm">
        <div class="card-body">
            <table class="table table-bordered w-100" id="templatesTable">
                <thead class="table-light">
                    <tr>
                        <th>Name</th>
                        <th>Company</th>
                        <th>Description</th>
                        <th class="text-end">Elements</th>
                        <th class="text-end">Computations</th>
                        <th>Status</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody></tbody>
            </table>
        </div>
    </div>
</div>

{{-- ===================== TEMPLATE MODAL ===================== --}}
<div class="modal fade" id="templateModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="templateModalTitle">New Computation Template</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body">
                <form id="templateForm">
                    <input type="hidden" id="t_id">
                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <label class="text-muted small">Name <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="t_name" required placeholder="e.g. Furniture Import Cost Build-up">
                        </div>
                        <div class="col-md-6">
                            <label class="text-muted small">Description</label>
                            <input type="text" class="form-control" id="t_description">
                        </div>
                        <div class="col-md-12">
                            <div class="form-check form-switch">
                                <input type="checkbox" class="form-check-input" id="t_is_active" checked>
                                <label class="form-check-label small" for="t_is_active">Active (selectable when starting a new computation)</label>
                            </div>
                        </div>
                    </div>

                    <div id="elementsWarning" class="alert alert-warning small d-none">
                        This template already has computations built from it. Renaming or removing an element here will <strong>not</strong> change those existing computations' data.
                    </div>

                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <strong>Elements</strong>
                        <button type="button" class="btn btn-sm btn-outline-secondary" id="addElementBtn"><i class="fas fa-plus"></i> Add Element</button>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-bordered table-sm">
                            <thead class="bg-light">
                                <tr>
                                    <th style="width:24px;"></th>
                                    <th>Key</th>
                                    <th>Label</th>
                                    <th>Type</th>
                                    <th>Default Value</th>
                                    <th class="text-center">Applies by Default</th>
                                    <th class="text-center">Visible on Document</th>
                                    <th></th>
                                </tr>
                            </thead>
                            <tbody id="elementsBody"></tbody>
                        </table>
                    </div>
                </form>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
                <button type="button" class="btn btn-primary" id="saveTemplateBtn">
                    <i class="fas fa-save"></i> Save
                </button>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/sortablejs@1.15.2/Sortable.min.js"></script>
<script>
$.ajaxSetup({ headers: {'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')} });

function swalOk(msg){ if (window.Swal?.fire) return Swal.fire({icon:'success', title:'Success', text: msg || 'Done.'}); alert(msg || 'Done.'); }
function swalErr(msg){ if (window.Swal?.fire) return Swal.fire({icon:'error', title:'Error', text: msg || 'Something went wrong.'}); alert(msg || 'Error'); }
function swalAsk(opts){ if (window.Swal?.fire) return Swal.fire(opts); return Promise.resolve({isConfirmed: confirm(opts?.title || 'Confirm?')}); }

let elIndex = 0;

function addElementRow(el){
    el = el || {};
    const idx = elIndex++;
    const row = `
        <tr data-row="${idx}">
            <td class="text-center" style="cursor:grab;"><i class="fas fa-grip-vertical text-muted el-drag-handle"></i></td>
            <td><input type="text" class="form-control form-control-sm el-key" value="${el.key || ''}" placeholder="labour"></td>
            <td><input type="text" class="form-control form-control-sm el-label" value="${el.label || ''}" placeholder="Labour"></td>
            <td>
                <select class="form-control form-control-sm el-type">
                    <option value="percent" ${el.type === 'percent' || !el.type ? 'selected' : ''}>% of unit price</option>
                    <option value="fixed" ${el.type === 'fixed' ? 'selected' : ''}>Fixed amount</option>
                </select>
            </td>
            <td><input type="number" step="0.01" min="0" class="form-control form-control-sm el-default-value" value="${el.default_value ?? 0}"></td>
            <td class="text-center"><input type="checkbox" class="el-default-applicable" ${el.default_applicable ? 'checked' : ''}></td>
            <td class="text-center"><input type="checkbox" class="el-visible" ${el.is_visible_on_document ? 'checked' : ''}></td>
            <td class="text-center"><button type="button" class="btn btn-sm btn-outline-danger removeElementBtn"><i class="fas fa-trash"></i></button></td>
        </tr>
    `;
    $('#elementsBody').append(row);
}

$(document).on('click', '.removeElementBtn', function(){ $(this).closest('tr').remove(); });
$('#addElementBtn').on('click', () => addElementRow());

/** The server only accepts lowercase/digits/underscore keys - sanitize
    live so a human label typed straight into the Key column (or a key
    auto-filled from the Label) can never fail that validation. */
function slugify(text){
    return (text || '').toLowerCase().replace(/[^a-z0-9]+/g, '_').replace(/^_+|_+$/g, '');
}

$(document).on('input', '.el-key', function(){
    const start = this.selectionStart;
    const sanitized = slugify($(this).val());
    if ($(this).val() !== sanitized) {
        $(this).val(sanitized);
        this.setSelectionRange(start, start);
    }
});

$(document).on('input', '.el-label', function(){
    const $key = $(this).closest('tr').find('.el-key');
    if (!$key.val().trim()) {
        $key.val(slugify($(this).val()));
    }
});

function resetTemplateModal(){
    $('#templateForm')[0].reset();
    $('#t_id').val('');
    $('#elementsBody').empty();
    $('#elementsWarning').addClass('d-none');
    elIndex = 0;
    addElementRow();
}

function collectElements(){
    const els = [];
    $('#elementsBody tr').each(function(){
        const $row = $(this);
        els.push({
            key: $row.find('.el-key').val().trim(),
            label: $row.find('.el-label').val().trim(),
            type: $row.find('.el-type').val(),
            default_value: $row.find('.el-default-value').val(),
            default_applicable: $row.find('.el-default-applicable').is(':checked') ? 1 : 0,
            is_visible_on_document: $row.find('.el-visible').is(':checked') ? 1 : 0,
        });
    });
    return els;
}

$(document).ready(function(){
    new Sortable(document.getElementById('elementsBody'), { animation: 150, handle: '.el-drag-handle' });

    const table = $('#templatesTable').DataTable({
        responsive: true,
        processing: true,
        ajax: '{{ route("admin.sales.computation_templates.datatable") }}',
        columns: [
            { data: 'name' },
            { data: 'company_name' },
            { data: 'description', render: v => v || '—' },
            { data: 'elements_count', className: 'text-end' },
            { data: 'computations_count', className: 'text-end' },
            { data: 'status_badge', orderable: false },
            { data: 'actions', orderable: false, className: 'text-end' }
        ]
    });

    $('#createTemplateBtn').on('click', function(){
        resetTemplateModal();
        $('#templateModalTitle').text('New Computation Template');
        $('#templateModal').modal('show');
    });

    $(document).on('click', '.btn-edit-computation-template', function(){
        resetTemplateModal();
        $('#elementsBody').empty();
        const t = $(this).data('json');
        $('#templateModalTitle').text('Edit Computation Template');
        $('#t_id').val(t.id);
        $('#t_name').val(t.name);
        $('#t_description').val(t.description || '');
        $('#t_is_active').prop('checked', !!t.is_active);
        $('#elementsWarning').toggleClass('d-none', !(t.computations_count > 0));
        (t.elements || []).forEach(el => addElementRow(el));
        if (!t.elements || !t.elements.length) addElementRow();
        $('#templateModal').modal('show');
    });

    $('#saveTemplateBtn').on('click', function(){
        const id = $('#t_id').val();
        const method = id ? 'PUT' : 'POST';
        const url = id ? `{{ url('admin/sales/computation-templates') }}/${id}` : '{{ route("admin.sales.computation_templates.store") }}';

        $.ajax({
            url, method,
            data: {
                name: $('#t_name').val(),
                description: $('#t_description').val(),
                is_active: $('#t_is_active').is(':checked') ? 1 : 0,
                elements: collectElements(),
            }
        })
            .done(res => { $('#templateModal').modal('hide'); swalOk(res.message); table.ajax.reload(null, false); })
            .fail(xhr => swalErr(xhr?.responseJSON?.message || Object.values(xhr?.responseJSON?.errors || {}).flat().join(' ') || 'Save failed.'));
    });

    $(document).on('click', '.btn-del-computation-template', async function(){
        if ($(this).is(':disabled')) return;
        const id = $(this).data('id');
        const r = await swalAsk({icon:'warning', title:'Delete this template?', showCancelButton:true, confirmButtonText:'Yes, delete'});
        if (!r.isConfirmed) return;
        $.ajax({ url: `{{ url('admin/sales/computation-templates') }}/${id}`, method: 'DELETE' })
            .done(res => { swalOk(res.message); table.ajax.reload(null, false); })
            .fail(xhr => swalErr(xhr?.responseJSON?.message || 'Delete failed.'));
    });
});
</script>
@endpush
