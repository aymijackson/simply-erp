<script>
let rowIndex = 0;
let currentColumns = window.MS_COLUMNS || [];

function renderColumnsHeader(){
    const thead = $('#rowsTable thead tr');
    thead.find('.dyn-col-head').remove();
    const addBtn = thead.find('th.action-col');
    currentColumns.forEach(col => {
        const unit = col.unit ? ` (${col.unit})` : '';
        $(`<th class="dyn-col-head">${$('<div>').text(col.label + unit).html()}${col.is_required ? ' <span class="text-danger">*</span>' : ''}</th>`).insertBefore(addBtn);
    });
}

// Image columns need two inputs: a hidden one carrying the existing stored
// path forward (name="rows[idx][values][key]", so it round-trips when no
// new file is chosen) and a file input on a SEPARATE top-level field
// (name="rows[idx][image_values][key]") the controller checks for an
// upload - "re-upload replaces, otherwise keep", same rule SalesQuote's
// own line images already use.
function fieldForColumn(col, value, imageUrl){
    value = value === undefined || value === null ? '' : value;
    const name = `__NAME__[values][${col.key}]`;

    if (col.data_type === 'image') {
        const imageName = `__NAME__[image_values][${col.key}]`;
        const previewSrc = imageUrl || '';
        return `
            <div class="dyn-image-field">
                <input type="hidden" class="dyn-field" data-name-tpl="${name}" value="${$('<div>').text(value).html()}">
                <img class="dyn-image-preview border rounded mb-1 ${previewSrc ? '' : 'd-none'}" src="${previewSrc}" style="max-width:70px; max-height:70px; display:block; object-fit:cover;">
                <input type="file" accept="image/*" class="form-control form-control-sm dyn-field-image" data-name-tpl="${imageName}">
            </div>
        `;
    }

    if (col.data_type === 'select') {
        const opts = (col.options || []).map(o => `<option value="${$('<div>').text(o).html()}" ${o === value ? 'selected' : ''}>${$('<div>').text(o).html()}</option>`).join('');
        return `<select class="form-control form-control-sm dyn-field" data-name-tpl="${name}">
                    <option value="">--</option>${opts}
                </select>`;
    }
    const type = col.data_type === 'number' ? 'number' : 'text';
    const step = col.data_type === 'number' ? 'step="0.01"' : '';
    return `<input type="${type}" ${step} class="form-control form-control-sm dyn-field" data-name-tpl="${name}" value="${$('<div>').text(value).html()}">`;
}

function addRow(prefill){
    prefill = prefill || {};
    const values = prefill.values || prefill || {};
    const imageUrls = prefill.image_urls || {};
    const idx = rowIndex++;

    let cells = `<td class="text-center" style="cursor:grab;"><i class="fas fa-grip-vertical text-muted row-drag-handle"></i></td>`;
    currentColumns.forEach(col => {
        cells += `<td>${fieldForColumn(col, values[col.key], imageUrls[col.key])}</td>`;
    });
    cells += `<td class="text-center action-col"><button type="button" class="btn btn-sm btn-outline-danger removeRowBtn"><i class="fas fa-trash"></i></button></td>`;

    $('#rowsBody').append(`<tr data-row="${idx}">${cells}</tr>`);
    reindexRows();
}

function reindexRows(){
    let i = 0;
    $('#rowsBody > tr').each(function(){
        const newIdx = i++;
        $(this).attr('data-row', newIdx);
        $(this).find('.dyn-field, .dyn-field-image').each(function(){
            const tpl = $(this).data('name-tpl');
            $(this).attr('name', tpl.replace('__NAME__', `rows[${newIdx}]`));
        });
    });
    rowIndex = i;
}

$(document).on('click', '.removeRowBtn', function(){
    $(this).closest('tr').remove();
    reindexRows();
});

// Live thumbnail preview as soon as a file is chosen, before it's uploaded
$(document).on('change', '.dyn-field-image', function(){
    const file = this.files && this.files[0];
    if (!file) return;
    const $preview = $(this).closest('.dyn-image-field').find('.dyn-image-preview');
    const reader = new FileReader();
    reader.onload = e => $preview.attr('src', e.target.result).removeClass('d-none');
    reader.readAsDataURL(file);
});

$(document).on('click', '.addRowBtn', () => addRow());

function clearRows(){
    $('#rowsBody').empty();
    rowIndex = 0;
}

$(document).ready(function(){
    new Sortable(document.getElementById('rowsBody'), {
        animation: 150,
        handle: '.row-drag-handle',
        onEnd: reindexRows,
    });

    renderColumnsHeader();

    if (window.MS_ROWS_PREFILL && window.MS_ROWS_PREFILL.length) {
        window.MS_ROWS_PREFILL.forEach(r => addRow(r));
    } else {
        addRow();
    }
});
</script>
