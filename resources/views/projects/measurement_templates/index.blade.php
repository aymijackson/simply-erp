@extends('layouts.master')

@section('title', 'Measurement Templates')

@section('content')
<div class="container-fluid">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h1 class="h4 text-primary mb-1">Measurement Templates</h1>
            <div class="text-muted">Define the columns for a site measurement schedule (Door Schedule, Window Schedule, etc.) - used when building a schedule on a project.</div>
        </div>
        <button class="btn btn-primary" id="createTemplateTypeBtn">
            <i class="fas fa-plus me-1"></i> New Template
        </button>
    </div>

    <div class="card shadow-sm">
        <div class="card-body">
            <table class="table table-bordered w-100" id="templateTypesTable">
                <thead class="table-light">
                    <tr>
                        <th>Name</th>
                        <th>Company</th>
                        <th>Description</th>
                        <th class="text-end">Columns</th>
                        <th class="text-end">Schedules</th>
                        <th>Status</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody></tbody>
            </table>
        </div>
    </div>
</div>

{{-- ===================== TEMPLATE TYPE MODAL ===================== --}}
<div class="modal fade" id="templateTypeModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="templateTypeModalTitle">New Template</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body">
                <form id="templateTypeForm">
                    <input type="hidden" id="tt_id">
                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <label class="text-muted small">Name <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="tt_name" required placeholder="e.g. Door Schedule">
                        </div>
                        <div class="col-md-6">
                            <label class="text-muted small">Description</label>
                            <input type="text" class="form-control" id="tt_description">
                        </div>
                        <div class="col-md-6">
                            <label class="text-muted small">Default Unit of Measure</label>
                            <input type="text" class="form-control" id="tt_default_uom" placeholder="e.g. Nos, Sqm, Lm">
                            <small class="text-muted">Used as the line unit when converting a schedule built from this template into a BoQ/Sales Quote.</small>
                        </div>
                        <div class="col-md-12">
                            <div class="form-check form-switch">
                                <input type="checkbox" class="form-check-input" id="tt_is_active" checked>
                                <label class="form-check-label small" for="tt_is_active">Active (selectable when building a new schedule)</label>
                            </div>
                        </div>
                    </div>

                    <div id="ttColumnsWarning" class="alert alert-warning small d-none">
                        This template already has schedules built from it. Renaming or removing a column here will <strong>not</strong> change those existing schedules' data - only new/future schedules use the updated column set.
                    </div>

                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <strong>Columns</strong>
                        <button type="button" class="btn btn-sm btn-outline-secondary" id="addColumnBtn"><i class="fas fa-plus"></i> Add Column</button>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-bordered table-sm">
                            <thead class="bg-light">
                                <tr>
                                    <th style="width:24px;"></th>
                                    <th>Key</th>
                                    <th>Label</th>
                                    <th>Type</th>
                                    <th>Unit</th>
                                    <th>Options (comma-separated, for Select)</th>
                                    <th class="text-center">Required</th>
                                    <th class="text-center">Qty Source</th>
                                    <th></th>
                                </tr>
                            </thead>
                            <tbody id="columnsBody"></tbody>
                        </table>
                    </div>
                </form>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
                <button type="button" class="btn btn-primary" id="saveTemplateTypeBtn">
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

let colIndex = 0;

function addColumnRow(col){
    col = col || {};
    const idx = colIndex++;
    const row = `
        <tr data-row="${idx}">
            <td class="text-center" style="cursor:grab;"><i class="fas fa-grip-vertical text-muted col-drag-handle"></i></td>
            <td><input type="text" class="form-control form-control-sm col-key" value="${col.key || ''}" placeholder="width_mm"></td>
            <td><input type="text" class="form-control form-control-sm col-label" value="${col.label || ''}" placeholder="Width (mm)"></td>
            <td>
                <select class="form-control form-control-sm col-type">
                    <option value="text" ${col.data_type === 'text' || !col.data_type ? 'selected' : ''}>Text</option>
                    <option value="number" ${col.data_type === 'number' ? 'selected' : ''}>Number</option>
                    <option value="select" ${col.data_type === 'select' ? 'selected' : ''}>Select</option>
                    <option value="image" ${col.data_type === 'image' ? 'selected' : ''}>Image</option>
                </select>
            </td>
            <td><input type="text" class="form-control form-control-sm col-unit" value="${col.unit || ''}" placeholder="mm"></td>
            <td><input type="text" class="form-control form-control-sm col-options" value="${(col.options || []).join(', ')}" placeholder="Option A, Option B"></td>
            <td class="text-center"><input type="checkbox" class="col-required" ${col.is_required ? 'checked' : ''}></td>
            <td class="text-center"><input type="radio" name="qty_source_radio" class="col-qty-source" ${col.data_type !== 'number' ? 'disabled' : ''} ${col.is_qty_source ? 'checked' : ''} title="Which column's value becomes the line quantity when converting to a BoQ/Sales Quote (only one, number columns only)"></td>
            <td class="text-center"><button type="button" class="btn btn-sm btn-outline-danger removeColumnBtn"><i class="fas fa-trash"></i></button></td>
        </tr>
    `;
    $('#columnsBody').append(row);
}

$(document).on('click', '.removeColumnBtn', function(){ $(this).closest('tr').remove(); });
$('#addColumnBtn').on('click', () => addColumnRow());
$(document).on('change', '.col-type', function(){
    const $qty = $(this).closest('tr').find('.col-qty-source');
    if ($(this).val() !== 'number') { $qty.prop('checked', false).prop('disabled', true); }
    else { $qty.prop('disabled', false); }
});

function resetTemplateTypeModal(){
    $('#templateTypeForm')[0].reset();
    $('#tt_id').val('');
    $('#tt_default_uom').val('');
    $('#columnsBody').empty();
    $('#ttColumnsWarning').addClass('d-none');
    colIndex = 0;
    addColumnRow();
}

function collectColumns(){
    const cols = [];
    $('#columnsBody tr').each(function(){
        const $row = $(this);
        cols.push({
            key: $row.find('.col-key').val().trim(),
            label: $row.find('.col-label').val().trim(),
            data_type: $row.find('.col-type').val(),
            unit: $row.find('.col-unit').val().trim(),
            options: $row.find('.col-options').val().trim(),
            is_required: $row.find('.col-required').is(':checked') ? 1 : 0,
            is_qty_source: $row.find('.col-qty-source').is(':checked') ? 1 : 0,
        });
    });
    return cols;
}

$(document).ready(function(){
    new Sortable(document.getElementById('columnsBody'), { animation: 150, handle: '.col-drag-handle' });

    const table = $('#templateTypesTable').DataTable({
        responsive: true,
        processing: true,
        ajax: '{{ route("admin.measurement_templates.datatable") }}',
        columns: [
            { data: 'name' },
            { data: 'company_name' },
            { data: 'description', render: v => v || '—' },
            { data: 'columns_count', className: 'text-end' },
            { data: 'schedules_count', className: 'text-end' },
            { data: 'status_badge', orderable: false },
            { data: 'actions', orderable: false, className: 'text-end' }
        ]
    });

    $('#createTemplateTypeBtn').on('click', function(){
        resetTemplateTypeModal();
        $('#templateTypeModalTitle').text('New Template');
        $('#templateTypeModal').modal('show');
    });

    $(document).on('click', '.btn-edit-template-type', function(){
        resetTemplateTypeModal();
        $('#columnsBody').empty();
        const t = $(this).data('json');
        $('#templateTypeModalTitle').text('Edit Template');
        $('#tt_id').val(t.id);
        $('#tt_name').val(t.name);
        $('#tt_description').val(t.description || '');
        $('#tt_default_uom').val(t.default_uom || '');
        $('#tt_is_active').prop('checked', !!t.is_active);
        $('#ttColumnsWarning').toggleClass('d-none', !(t.schedules_count > 0));
        (t.columns || []).forEach(c => addColumnRow(c));
        if (!t.columns || !t.columns.length) addColumnRow();
        $('#templateTypeModal').modal('show');
    });

    $('#saveTemplateTypeBtn').on('click', function(){
        const id = $('#tt_id').val();
        const method = id ? 'PUT' : 'POST';
        const url = id ? `{{ url('admin/measurement-templates') }}/${id}` : '{{ route("admin.measurement_templates.store") }}';

        $.ajax({
            url, method,
            data: {
                name: $('#tt_name').val(),
                description: $('#tt_description').val(),
                default_uom: $('#tt_default_uom').val(),
                is_active: $('#tt_is_active').is(':checked') ? 1 : 0,
                columns: collectColumns(),
            }
        })
            .done(res => { $('#templateTypeModal').modal('hide'); swalOk(res.message); table.ajax.reload(null, false); })
            .fail(xhr => swalErr(xhr?.responseJSON?.message || Object.values(xhr?.responseJSON?.errors || {}).flat().join(' ') || 'Save failed.'));
    });

    $(document).on('click', '.btn-del-template-type', async function(){
        if ($(this).is(':disabled')) return;
        const id = $(this).data('id');
        const r = await swalAsk({icon:'warning', title:'Delete this template?', showCancelButton:true, confirmButtonText:'Yes, delete'});
        if (!r.isConfirmed) return;
        $.ajax({ url: `{{ url('admin/measurement-templates') }}/${id}`, method: 'DELETE' })
            .done(res => { swalOk(res.message); table.ajax.reload(null, false); })
            .fail(xhr => swalErr(xhr?.responseJSON?.message || 'Delete failed.'));
    });
});
</script>
@endpush
