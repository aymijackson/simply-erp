<script>
$.ajaxSetup({ headers: {'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')} });

let lineIndex = 0;

function templateElementsSource(){
    if (window.COMP_FIXED_ELEMENTS) return window.COMP_FIXED_ELEMENTS;
    const tplId = $('#computation_template_id').val();
    const tpl = (window.COMP_TEMPLATES || []).find(t => String(t.id) === String(tplId));
    return tpl ? (tpl.elements || []) : [];
}

function defaultElementsForNewRow(){
    return templateElementsSource().map(el => ({
        key: el.key, label: el.label, type: el.type,
        value: el.default_value, is_applicable: !!el.default_applicable,
    }));
}

function elementsHtml(elements){
    return elements.map(el => `
        <div class="border rounded px-2 py-1 d-inline-flex align-items-center gap-1 me-1 mb-1 comp-element" data-key="${el.key}" data-type="${el.type}" data-label="${(el.label || '').replace(/"/g,'&quot;')}">
            <input type="checkbox" class="comp-el-applicable form-check-input mt-0" ${el.is_applicable ? 'checked' : ''}>
            <span class="small">${el.label}</span>
            <input type="number" step="0.01" class="form-control form-control-sm comp-el-value" style="width:70px;" value="${el.value ?? 0}">
            <span class="small text-muted">${el.type === 'percent' ? '%' : ''}</span>
            <span class="small text-muted comp-el-amount">= 0.00</span>
        </div>
    `).join('');
}

function addLineRow(prefill){
    prefill = prefill || {};
    const idx = lineIndex++;
    const elements = prefill.elements && prefill.elements.length ? prefill.elements : defaultElementsForNewRow();

    const row = `
        <tr data-row="${idx}" class="comp-line-row">
            <td class="text-center text-muted"><i class="fas fa-grip-vertical"></i></td>
            <td>
                <textarea class="form-control form-control-sm comp-description mb-1" rows="1" placeholder="Description">${prefill.description || ''}</textarea>
                <input type="hidden" class="comp-product-variant-id" value="${prefill.product_variant_id || ''}">
                <input type="hidden" class="comp-catalog-item-id" value="${prefill.catalog_item_id || ''}">
                <input type="hidden" class="comp-source-line-type" value="${prefill.source_line_type || ''}">
                <input type="hidden" class="comp-source-line-id" value="${prefill.source_line_id || ''}">
                <div class="comp-elements">${elementsHtml(elements)}</div>
            </td>
            <td><input type="text" class="form-control form-control-sm comp-uom" value="${prefill.uom || ''}"></td>
            <td><input type="number" step="0.0001" min="0" class="form-control form-control-sm comp-qty" value="${prefill.qty ?? 1}"></td>
            <td><input type="number" step="0.01" min="0" class="form-control form-control-sm comp-unit-price" value="${prefill.unit_price ?? 0}"></td>
            <td class="text-end comp-computed-unit-price">0.00</td>
            <td class="text-end comp-line-total">0.00</td>
            <td class="text-center"><button type="button" class="btn btn-sm btn-outline-danger removeLineBtn"><i class="fas fa-trash"></i></button></td>
        </tr>
    `;
    $('#linesBody').append(row);
    recalcRow($(`#linesBody tr[data-row="${idx}"]`));
}

function recalcRow($tr){
    const unitPrice = parseFloat($tr.find('.comp-unit-price').val()) || 0;
    const qty = parseFloat($tr.find('.comp-qty').val()) || 0;
    let addOn = 0;

    $tr.find('.comp-element').each(function(){
        const $el = $(this);
        const applicable = $el.find('.comp-el-applicable').is(':checked');
        const value = parseFloat($el.find('.comp-el-value').val()) || 0;
        const type = $el.data('type');
        const amount = applicable ? (type === 'fixed' ? value : (unitPrice * value / 100)) : 0;
        $el.find('.comp-el-amount').text('= ' + amount.toFixed(2));
        addOn += amount;
    });

    const computedUnitPrice = unitPrice + addOn;
    const lineTotal = computedUnitPrice * qty;
    $tr.find('.comp-computed-unit-price').text(computedUnitPrice.toFixed(2));
    $tr.find('.comp-line-total').text(lineTotal.toFixed(2));
    recalcFooter();
}

function recalcFooter(){
    let subtotal = 0;
    $('#linesBody tr.comp-line-row').each(function(){
        subtotal += parseFloat($(this).find('.comp-line-total').text()) || 0;
    });

    const markupType = $('#markup_type').val();
    const markupValue = parseFloat($('#markup_value').val()) || 0;
    const markupAmount = markupType === 'fixed' ? markupValue : (subtotal * markupValue / 100);
    const grandTotal = subtotal + markupAmount;

    $('#subtotalDisplay').text(subtotal.toFixed(2));
    $('#markupDisplay').text(markupAmount.toFixed(2));
    $('#grandTotalDisplay').text(grandTotal.toFixed(2));
}

function recalcAllRows(){
    $('#linesBody tr.comp-line-row').each(function(){ recalcRow($(this)); });
}

$(document).on('input change', '.comp-unit-price, .comp-qty, .comp-el-value, .comp-el-applicable', function(){
    recalcRow($(this).closest('tr.comp-line-row'));
});
$(document).on('input change', '#markup_type, #markup_value', recalcFooter);
$(document).on('click', '.removeLineBtn', function(){ $(this).closest('tr').remove(); recalcFooter(); });
$('#addLineBtn').on('click', () => addLineRow());

/** Right before submit: turn the live-edited visible inputs into name="lines[i][...]" hidden inputs (same technique this app's other builders use), including each line's elements[] snapshot. */
function serializeLinesInto(){
    $('#computationForm .dyn-line-input').remove();

    $('#linesBody tr.comp-line-row').each(function (i) {
        const $tr = $(this);
        const prefix = `lines[${i}]`;
        const fields = {
            description: $tr.find('.comp-description').val(),
            uom: $tr.find('.comp-uom').val(),
            qty: $tr.find('.comp-qty').val(),
            unit_price: $tr.find('.comp-unit-price').val(),
            product_variant_id: $tr.find('.comp-product-variant-id').val(),
            catalog_item_id: $tr.find('.comp-catalog-item-id').val(),
            source_line_type: $tr.find('.comp-source-line-type').val(),
            source_line_id: $tr.find('.comp-source-line-id').val(),
        };
        Object.keys(fields).forEach(key => {
            if (fields[key] === '' || fields[key] === null || fields[key] === undefined) return;
            $('<input>').attr({ type: 'hidden', name: `${prefix}[${key}]`, class: 'dyn-line-input' }).val(fields[key]).appendTo('#computationForm');
        });

        $tr.find('.comp-element').each(function (j) {
            const $el = $(this);
            const ePrefix = `${prefix}[elements][${j}]`;
            const eFields = {
                key: $el.data('key'),
                label: $el.data('label'),
                type: $el.data('type'),
                value: $el.find('.comp-el-value').val(),
                is_applicable: $el.find('.comp-el-applicable').is(':checked') ? 1 : 0,
            };
            Object.keys(eFields).forEach(key => {
                $('<input>').attr({ type: 'hidden', name: `${ePrefix}[${key}]`, class: 'dyn-line-input' }).val(eFields[key]).appendTo('#computationForm');
            });
        });
    });
}

$('#computationForm').on('submit', function () {
    serializeLinesInto();
    return true;
});

/** "Load from BoQ/Quote" modal */
$('#loadSourceBtn').on('click', function(){
    $('#loadSourceModal').modal('show');
});

$('#loadSourceSearchBtn, #source_doc_id').on('select2:select', function(){ /* no-op, kept for clarity */ });

function initSourceSelect2(){
    $('#source_doc_id').select2({
        theme: 'bootstrap-5', width: '100%', placeholder: 'Search by number...',
        ajax: {
            url: "{{ route('admin.sales.computations.source.select2') }}",
            dataType: 'json', delay: 250,
            data: p => ({ q: p.term || '', source_type: $('#source_type_radio input:checked').val() }),
            processResults: d => (d && d.results ? d : { results: [] })
        }
    });
}
initSourceSelect2();

$('input[name="source_type_radio"]').on('change', function(){
    $('#source_doc_id').val(null).trigger('change');
    $('#source_doc_id').select2('destroy');
    initSourceSelect2();
});

$('#confirmLoadSourceBtn').on('click', function(){
    const sourceType = $('#source_type_radio input:checked').val();
    const sourceId = $('#source_doc_id').val();
    if (!sourceId) { swalErr('Pick a document first.'); return; }
    const templateId = $('#computation_template_id').val();
    if (!templateId) { swalErr('Pick a computation template first.'); return; }

    $.get("{{ route('admin.sales.computations.load_source') }}", { source_type: sourceType, source_id: sourceId, computation_template_id: templateId })
        .done(function (res) {
            $('#linesBody').empty();
            lineIndex = 0;
            (res.lines || []).forEach(l => addLineRow(l));
            $('#source_type').val(sourceType);
            $('#source_id').val(sourceId);
            if (res.header && res.header.project_id && $('#project_id').length) {
                const opt = new Option('Project #' + res.header.project_id, res.header.project_id, true, true);
                $('#project_id').append(opt).trigger('change');
            }
            $('#loadSourceModal').modal('hide');
            swalOk('Lines loaded - review and adjust before saving.');
        })
        .fail(xhr => swalErr(xhr?.responseJSON?.message || 'Could not load that document.'));
});
</script>
