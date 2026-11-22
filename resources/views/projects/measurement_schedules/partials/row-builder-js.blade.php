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

function fieldForColumn(col, value){
    value = value === undefined || value === null ? '' : value;
    const name = `__NAME__[values][${col.key}]`;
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

function addRow(prefillValues){
    prefillValues = prefillValues || {};
    const idx = rowIndex++;

    let cells = `<td class="text-center" style="cursor:grab;"><i class="fas fa-grip-vertical text-muted row-drag-handle"></i></td>`;
    currentColumns.forEach(col => {
        cells += `<td>${fieldForColumn(col, prefillValues[col.key])}</td>`;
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
        $(this).find('.dyn-field').each(function(){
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

$('#addRowBtn').on('click', () => addRow());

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
