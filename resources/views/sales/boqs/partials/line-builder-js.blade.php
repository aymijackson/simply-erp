<script>
let lineIndex = 0;
let sectionIndex = 0;
let currentSectionIndex = null;

// Combined Quote Catalog + Inventory variant picker, same pattern as
// the Sales Quote line builder (admin.sales.boqs.lines.select2 unions
// both sources server-side).
function initLineSourceSelect2($el){
    if ($el.hasClass('select2-hidden-accessible')) return;

    $el.select2({
        theme: 'bootstrap-5',
        placeholder: '-- search catalog / inventory, or leave blank and type a description --',
        allowClear: true,
        width: '100%',
        minimumInputLength: 1,
        ajax: {
            url: "{{ route('admin.sales.boqs.lines.select2') }}",
            dataType: 'json',
            delay: 250,
            data: params => ({ q: params.term || '' }),
            processResults: (data) => ({ results: data || [] })
        }
    });

    $el.on('select2:select', function(e){
        const d = e.params.data;
        const $row = $(this).closest('tr');
        $row.find('.product-variant-id').val(d.product_variant_id || '');
        $row.find('.catalog-item-id').val(d.catalog_item_id || '');
        if (d.description) $row.find('.line-description').val(d.description);
        if (d.uom) $row.find('.line-uom').val(d.uom);
        if (d.unit_price !== null && d.unit_price !== undefined) $row.find('.line-unit-price').val(d.unit_price);
        recalcLineAmount($row);

        const $thumb = $row.find('.line-item-thumb');
        if (d.image_url) {
            $thumb.attr('src', d.image_url).attr('data-zoom-src', d.image_url).attr('data-zoom-caption', d.description || '').removeClass('d-none');
        } else {
            $thumb.addClass('d-none');
        }
    });

    $el.on('select2:clear', function(){
        const $row = $(this).closest('tr');
        $row.find('.product-variant-id').val('');
        $row.find('.catalog-item-id').val('');
        $row.find('.line-item-thumb').addClass('d-none');
    });
}

function recalcLineAmount($row){
    if ($row.find('.line-lump-sum').is(':checked')) return; // amount typed directly
    const qty = parseFloat($row.find('.line-qty').val()) || 0;
    const price = parseFloat($row.find('.line-unit-price').val()) || 0;
    $row.find('.line-amount').val((qty * price).toFixed(2));
}

function toggleLumpSum($row){
    const isLump = $row.find('.line-lump-sum').is(':checked');
    $row.find('.line-qty, .line-unit-price').prop('disabled', isLump).toggleClass('d-none', isLump);
    $row.find('.line-amount').prop('readonly', !isLump);
    if (isLump) {
        $row.find('.qty-price-wrap').addClass('d-none');
        $row.find('.lump-amount-wrap').removeClass('d-none');
    } else {
        $row.find('.qty-price-wrap').removeClass('d-none');
        $row.find('.lump-amount-wrap').addClass('d-none');
        recalcLineAmount($row);
    }
}

function addSectionRow(title, code, note){
    const sIdx = sectionIndex++;
    currentSectionIndex = sIdx;

    const row = `
        <tr class="table-secondary section-row" data-section="${sIdx}">
            <td></td>
            <td colspan="6">
                <div class="d-flex gap-2 align-items-center flex-wrap">
                    <i class="fas fa-layer-group"></i>
                    <input type="text" class="form-control form-control-sm" style="max-width:100px;" name="sections[${sIdx}][code]" placeholder="Code (A, B...)" value="${code || ''}">
                    <input type="text" class="form-control form-control-sm fw-bold" style="max-width:320px;" name="sections[${sIdx}][title]" placeholder="e.g. BILL NR. 1: CHAIRS" value="${title || ''}" required>
                    <input type="text" class="form-control form-control-sm" style="max-width:200px;" name="sections[${sIdx}][note]" placeholder="Note (e.g. All Provisional)" value="${note || ''}">
                </div>
            </td>
            <td class="text-center">
                <div class="btn-group">
                    <button type="button" class="btn btn-sm btn-outline-secondary moveSectionUpBtn" title="Move this whole section up"><i class="fas fa-arrow-up"></i></button>
                    <button type="button" class="btn btn-sm btn-outline-secondary moveSectionDownBtn" title="Move this whole section down"><i class="fas fa-arrow-down"></i></button>
                    <button type="button" class="btn btn-sm btn-outline-danger removeSectionBtn" title="Delete this section"><i class="fas fa-trash"></i></button>
                </div>
            </td>
        </tr>
    `;
    $('#linesBody').append(row);
    reindexRows();
}

function addLineRow(prefill){
    prefill = prefill || {};
    const idx = lineIndex++;
    const sectionAttr = currentSectionIndex !== null ? `data-section="${currentSectionIndex}"` : '';
    const sectionInput = `<input type="hidden" class="line-section-index" name="lines[${idx}][section_index]" value="${currentSectionIndex !== null ? currentSectionIndex : ''}">`;
    const isLump = !!prefill.is_lump_sum;

    const row = `
        <tr data-row="${idx}" ${sectionAttr}>
            <td class="text-center" style="cursor:grab;">
                <i class="fas fa-grip-vertical text-muted line-drag-handle"></i>
            </td>
            <td>
                <div class="d-flex align-items-start gap-2">
                    <img class="line-item-thumb d-none rounded border flex-shrink-0" style="width:32px;height:32px;object-fit:cover;cursor:zoom-in;" data-zoomable>
                    <select class="form-control line-source-select" style="width:100%;"></select>
                </div>
                <input type="hidden" class="product-variant-id" name="lines[${idx}][product_variant_id]" value="${prefill.product_variant_id || ''}">
                <input type="hidden" class="catalog-item-id" name="lines[${idx}][catalog_item_id]" value="${prefill.catalog_item_id || ''}">
                ${sectionInput}
            </td>
            <td>
                <input type="text" class="form-control line-description" name="lines[${idx}][description]" placeholder="required if no item picked" value="${prefill.description || ''}">
            </td>
            <td>
                <input type="text" class="form-control line-uom" name="lines[${idx}][uom]" placeholder="nr, sum, set..." value="${prefill.uom || ''}">
            </td>
            <td class="text-center" style="width:70px; max-width:70px;">
                <div class="form-check d-flex justify-content-center m-0 p-0">
                    <input type="checkbox" class="line-lump-sum" style="width:18px; height:18px; position:static; margin:0;" name="lines[${idx}][is_lump_sum]" value="1" ${isLump ? 'checked' : ''}>
                </div>
            </td>
            <td style="min-width:220px;">
                <div class="qty-price-wrap ${isLump ? 'd-none' : ''} d-flex gap-1">
                    <input type="number" step="0.01" min="0" class="form-control line-qty" name="lines[${idx}][qty]" value="${prefill.qty ?? ''}" placeholder="Qty">
                    <input type="number" step="0.01" min="0" class="form-control line-unit-price" name="lines[${idx}][unit_price]" value="${prefill.unit_price ?? ''}" placeholder="Unit Price">
                </div>
                <div class="lump-amount-wrap ${isLump ? '' : 'd-none'}">
                    <span class="text-muted small">Lump sum amount entered in the Amount column.</span>
                </div>
            </td>
            <td>
                <input type="number" step="0.01" min="0" class="form-control line-amount" name="lines[${idx}][amount]" value="${prefill.amount ?? ''}" ${isLump ? '' : 'readonly'}>
            </td>
            <td class="text-center">
                <button type="button" class="btn btn-sm btn-outline-danger removeLineBtn">
                    <i class="fas fa-trash"></i>
                </button>
            </td>
        </tr>
    `;

    $('#linesBody').append(row);
    const $row = $(`tr[data-row="${idx}"]`);
    initLineSourceSelect2($row.find('.line-source-select'));

    $row.find('.line-qty, .line-unit-price').on('input', () => recalcLineAmount($row));
    $row.find('.line-lump-sum').on('change', () => toggleLumpSum($row));

    if (prefill.source_label) {
        const $sel = $row.find('.line-source-select');
        const opt = new Option(prefill.source_label, 'prefilled', true, true);
        $sel.append(opt).trigger('change.select2');
    }

    if (!isLump) recalcLineAmount($row);
    reindexRows();
}

$(document).on('click', '.removeLineBtn', function(){
    $(this).closest('tr').remove();
    reindexRows();
});

$(document).on('click', '.removeSectionBtn', function(){
    const $row = $(this).closest('tr');
    const sIdx = $row.data('section');
    $row.remove();
    $(`#linesBody tr[data-row] input.line-section-index`).each(function(){
        if (parseInt($(this).val()) === sIdx) $(this).val('');
    });
    if (currentSectionIndex === sIdx) currentSectionIndex = null;
    reindexRows();
});

$('#addSectionBtn').on('click', () => addSectionRow());
$('#addLineBtn').on('click', () => addLineRow());

$(document).on('click', '#loadComponentsBtn', function(){
    const pid = $('#project_id').val();
    if (!pid || !/^\d+$/.test(String(pid))) {
        return Swal.fire('Pick a project first', 'Select an existing project above to load its components as sections.', 'info');
    }

    $.get(`{{ url('admin/project-components/prefill') }}/${pid}`).done(function(data){
        const existingTitles = $('#linesBody tr.section-row input[name*="[title]"]').map(function(){ return ($(this).val() || '').trim().toLowerCase(); }).get();
        let added = 0;
        (data.sections || []).forEach(function(s){
            if (!s.title || existingTitles.includes(s.title.trim().toLowerCase())) return;
            addSectionRow(s.title, s.code, null);
            added++;
        });
        Swal.fire({ icon: added ? 'success' : 'info', title: added ? `Added ${added} section(s) from components.` : 'No new components to add.', timer: 1500, showConfirmButton: false });
    }).fail(() => Swal.fire('Error', 'Could not load this project\'s components.', 'error'));
});

function clearLinesAndSections(){
    $('#linesBody').empty();
    lineIndex = 0;
    sectionIndex = 0;
    currentSectionIndex = null;
}

// Builds the DOM with each section's lines directly beneath it (not all
// section headers first, then all lines dumped below) - reindexRows() walks
// top-to-bottom and assigns every line to whichever section header it most
// recently passed, so adding sections before any of their lines would
// silently reassign every line to the LAST section once reindexed.
function applySectionsAndLines(p){
    const sections = p.sections || [];
    const lines = p.lines || [];

    const bySection = {};
    const ungrouped = [];
    lines.forEach(ln => {
        const idx = (ln.section_index !== null && ln.section_index !== undefined) ? ln.section_index : null;
        if (idx === null) { ungrouped.push(ln); return; }
        (bySection[idx] = bySection[idx] || []).push(ln);
    });

    sections.forEach((s, i) => {
        addSectionRow(s.title, s.code, s.note);
        (bySection[i] || []).forEach(ln => addLineRow(ln));
    });

    currentSectionIndex = null;
    ungrouped.forEach(ln => addLineRow(ln));

    reindexRows();
}

// Keeps every "sections[i]"/"lines[i]" field name (and each line's
// section_index reference) in sync with the actual on-screen order -
// after a drag, an add, or a remove - since the server trusts these
// indices as the true, final order (see ksort() in the controllers).
function reindexRows(){
    let newSectionIndex = 0;
    let newLineIndex = 0;
    let currentSection = null;

    $('#linesBody > tr').each(function(){
        const $row = $(this);

        if ($row.hasClass('section-row')) {
            const newIdx = newSectionIndex++;
            $row.attr('data-section', newIdx);
            $row.find('[name^="sections["]').each(function(){
                const m = $(this).attr('name').match(/^sections\[\d+\]\[(.+)\]$/);
                if (m) $(this).attr('name', `sections[${newIdx}][${m[1]}]`);
            });
            currentSection = newIdx;
        } else if ($row.is('[data-row]')) {
            const newLineIdx = newLineIndex++;
            $row.attr('data-row', newLineIdx);
            if (currentSection !== null) $row.attr('data-section', currentSection);
            else $row.removeAttr('data-section');

            $row.find('[name^="lines["]').each(function(){
                const m = $(this).attr('name').match(/^lines\[\d+\]\[(.+)\]$/);
                if (m) $(this).attr('name', `lines[${newLineIdx}][${m[1]}]`);
            });
            $row.find('.line-section-index').val(currentSection !== null ? currentSection : '');
        }
    });

    sectionIndex = newSectionIndex;
    lineIndex = newLineIndex;
}

// Moves a whole section (its code/title/note row + all the line rows
// currently under it) up or down as one unit, swapping places with
// the adjacent section's whole block - so the bill's items stay with
// its heading instead of being left behind.
function moveSectionBlock($sectionRow, direction){
    const rows = $('#linesBody > tr').toArray();
    const startIdx = rows.indexOf($sectionRow[0]);
    if (startIdx === -1) return;

    let endIdx = startIdx + 1;
    while (endIdx < rows.length && !rows[endIdx].classList.contains('section-row')) endIdx++;
    const blockRows = rows.slice(startIdx, endIdx);

    if (direction < 0) {
        let prevStart = startIdx - 1;
        while (prevStart >= 0 && !rows[prevStart].classList.contains('section-row')) prevStart--;
        if (prevStart < 0) return;
        $(rows[prevStart]).before(blockRows);
    } else {
        if (endIdx >= rows.length) return;
        let nextEnd = endIdx + 1;
        while (nextEnd < rows.length && !rows[nextEnd].classList.contains('section-row')) nextEnd++;
        $(rows[nextEnd - 1]).after(blockRows);
    }

    reindexRows();
}

$(document).on('click', '.moveSectionUpBtn', function(){
    moveSectionBlock($(this).closest('tr.section-row'), -1);
});
$(document).on('click', '.moveSectionDownBtn', function(){
    moveSectionBlock($(this).closest('tr.section-row'), 1);
});

$(document).ready(function(){
    new Sortable(document.getElementById('linesBody'), {
        animation: 150,
        handle: '.line-drag-handle',
        onEnd: reindexRows
    });

    if (window.BOQ_PREFILL) {
        applySectionsAndLines(window.BOQ_PREFILL);
    } else {
        addLineRow();
    }
});
</script>
