<script>
let lineIndex = 0;
let sectionIndex = 0;
let currentSectionIndex = null; // null = lines go ungrouped until a section is added

function initProjectSelect2(){
    const $el = $('#project_id');
    if (!$el.length || $el.hasClass('select2-hidden-accessible')) return;

    $el.select2({
        theme: 'bootstrap-5',
        placeholder: 'Search projects or type a new name...',
        allowClear: true,
        width: '100%',
        tags: true,
        ajax: {
            url: "{{ route('admin.sales.quotes.lookups.projects') }}",
            dataType: 'json',
            delay: 250,
            data: params => ({ q: params.term || '' }),
            processResults: (data) => (data && data.results ? data : { results: [] })
        }
    });
}

function initCustomerSelect2(){
    const $el = $('#customer_id');
    if ($el.hasClass('select2-hidden-accessible')) return;

    $el.select2({
        theme: 'bootstrap-5',
        placeholder: '-- Select Customer --',
        allowClear: true,
        width: '100%',
        ajax: {
            url: "{{ route('admin.customers.select2') }}",
            dataType: 'json',
            delay: 250,
            data: params => ({ q: params.term || '', page: params.page || 1 }),
            processResults: (data) => {
                if (Array.isArray(data)) return { results: data };
                if (data.results) return data;
                return { results: [] };
            }
        }
    });

    $el.on('select2:select select2:clear', function(e){
        const customerId = e.params?.data?.id || $el.val();
        refreshSiteSelect2(customerId || null);
    });
}

// Customer Site picker, scoped to whichever customer is currently selected.
// Re-initialized (destroyed + rebuilt) every time the customer changes,
// since Select2's ajax URL needs the new customer id baked in.
function refreshSiteSelect2(customerId){
    const $site = $('#site_select');
    if (!$site.length) return;

    if ($site.hasClass('select2-hidden-accessible')) $site.select2('destroy');
    $('#customer_site_id').val('');

    $site.prop('disabled', !customerId);

    $site.select2({
        theme: 'bootstrap-5',
        placeholder: customerId ? '-- pick a saved site, or type a new one below --' : '-- select a customer first --',
        allowClear: true,
        width: '100%',
        ajax: customerId ? {
            url: @json(url('admin/crm/customers')) + '/' + customerId + '/sites/select2',
            dataType: 'json',
            delay: 250,
            processResults: (data) => ({ results: data || [] })
        } : undefined,
        data: customerId ? undefined : []
    });

    $site.off('select2:select select2:clear').on('select2:select', function(e){
        const d = e.params.data;
        $('#customer_site_id').val(d.id);
        $('#site_location').val(d.location || '');
        $('#site_state').val(d.state || '');
    }).on('select2:clear', function(){
        $('#customer_site_id').val('');
    });
}

// Combined Quote Catalog + Inventory variant picker. Selecting a catalog
// result prefills description/uom/price; selecting a variant result only
// prefills the description (matches how a plain variant line behaved
// before - price is typed). Typing with nothing selected just leaves the
// line fully freeform.
function initLineSourceSelect2($el){
    if ($el.hasClass('select2-hidden-accessible')) return;

    $el.select2({
        theme: 'bootstrap-5',
        placeholder: '-- search catalog / inventory, or leave blank and type a description --',
        allowClear: true,
        width: '100%',
        minimumInputLength: 1,
        ajax: {
            url: "{{ route('admin.sales.quotes.lines.select2') }}",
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

function initTaxCodeSelect2($el){
    if ($el.hasClass('select2-hidden-accessible')) return;

    $el.select2({
        theme: 'bootstrap-5',
        placeholder: 'Tax code',
        allowClear: true,
        width: '100%',
        ajax: {
            url: "{{ route('admin.sales.quotes.lookups.tax_codes') }}",
            dataType: 'json',
            delay: 250,
            data: params => ({ q: params.term || '' }),
            processResults: (data) => {
                if (Array.isArray(data)) return { results: data };
                if (data.results) return data;
                return { results: [] };
            }
        }
    });

    $el.on('select2:select', function(e){
        const rate = parseFloat(e.params?.data?.rate || 0);
        const $row = $(this).closest('tr');
        $row.find('.tax-code-id').val(e.params.data.id);
        $row.find('.tax-rate').val(rate);
        $row.find('.tax-rate-text').text(`Rate: ${rate.toFixed(2)}%`);
    });

    $el.on('select2:clear', function(){
        const $row = $(this).closest('tr');
        $row.find('.tax-code-id').val('');
        $row.find('.tax-rate').val(0);
        $row.find('.tax-rate-text').text('Rate: 0.00%');
    });
}

function addSectionRow(title, code){
    const sIdx = sectionIndex++;
    currentSectionIndex = sIdx;

    const row = `
        <tr class="table-secondary section-row" data-section="${sIdx}">
            <td></td>
            <td colspan="8">
                <div class="d-flex gap-2 align-items-center">
                    <i class="fas fa-layer-group"></i>
                    <input type="text" class="form-control form-control-sm" style="max-width:140px;" name="sections[${sIdx}][code]" placeholder="Code (optional)" value="${code || ''}">
                    <input type="text" class="form-control form-control-sm fw-bold" name="sections[${sIdx}][title]" placeholder="Section title, e.g. Kitchen / Building A" value="${title || ''}" required>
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
    const sectionInput = currentSectionIndex !== null
        ? `<input type="hidden" class="line-section-index" name="lines[${idx}][section_index]" value="${currentSectionIndex}">`
        : `<input type="hidden" class="line-section-index" name="lines[${idx}][section_index]" value="">`;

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
                <input type="text" class="form-control line-uom" name="lines[${idx}][uom]" placeholder="EACH" value="${prefill.uom || ''}">
            </td>
            <td>
                <input type="number" step="0.01" min="0.01" class="form-control" name="lines[${idx}][qty]" value="${prefill.qty ?? 1}" required>
            </td>
            <td>
                <input type="number" step="0.01" min="0" class="form-control line-unit-price" name="lines[${idx}][unit_price]" value="${prefill.unit_price ?? 0}" required>
            </td>
            <td>
                <input type="number" step="0.01" min="0" class="form-control" name="lines[${idx}][discount_percent]" value="${prefill.discount_percent ?? 0}">
            </td>
            <td>
                <select class="form-control tax-code-select" style="width:100%;">
                    <option value=""></option>
                </select>
                <div class="text-muted small tax-rate-text">Rate: ${parseFloat(prefill.tax_rate || 0).toFixed(2)}%</div>
                <input type="hidden" name="lines[${idx}][tax_code_id]" class="tax-code-id" value="${prefill.tax_code_id || ''}">
                <input type="hidden" name="lines[${idx}][tax_rate]" class="tax-rate" value="${prefill.tax_rate || 0}">
            </td>
            <td>
                <input type="file" class="form-control form-control-sm" name="lines[${idx}][image]" accept="image/*">
                ${prefill.existing_image_path ? `<input type="hidden" name="lines[${idx}][existing_image_path]" value="${prefill.existing_image_path}">` : ''}
                ${prefill.image_url ? `<img src="${prefill.image_url}" style="max-height:32px; margin-top:4px;">` : ''}
            </td>
            <td class="text-center">
                <button type="button" class="btn btn-sm btn-outline-danger removeLineBtn">
                    <i class="fas fa-trash"></i>
                </button>
            </td>
        </tr>
    `;

    $('#linesBody').append(row);
    initLineSourceSelect2($(`tr[data-row="${idx}"] .line-source-select`));
    initTaxCodeSelect2($(`tr[data-row="${idx}"] .tax-code-select`));

    if (prefill.source_label) {
        const $sel = $(`tr[data-row="${idx}"] .line-source-select`);
        const opt = new Option(prefill.source_label, 'prefilled', true, true);
        $sel.append(opt).trigger('change.select2');
    }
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
    // Any line rows tagged with this section become ungrouped rather than vanish.
    $(`#linesBody tr[data-row] input.line-section-index`).each(function(){
        if (parseInt($(this).val()) === sIdx) $(this).val('');
    });
    if (currentSectionIndex === sIdx) currentSectionIndex = null;
    reindexRows();
});

$('#addSectionBtn').on('click', () => addSectionRow());
$('#addLineBtn').on('click', () => addLineRow());

// Wipes the Section/Line builder back to empty - used both before applying
// a freshly-loaded template and (implicitly, via page reload) anywhere
// else the builder needs a clean slate.
function clearLinesAndSections(){
    $('#linesBody').empty();
    lineIndex = 0;
    sectionIndex = 0;
    currentSectionIndex = null;
}

// Renders a {sections, lines} payload into the builder - shared by the
// edit-mode QUOTE_PREFILL bootstrap below and the on-demand "Load from
// Template" action (resources/views/sales/quotes/create.blade.php).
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
        addSectionRow(s.title, s.code);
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

// Moves a whole section (its code/title row + all the line rows
// currently under it) up or down as one unit, swapping places with
// the adjacent section's whole block - so a section's items stay with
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

$(document).ready(function(){
    initCustomerSelect2();
    initProjectSelect2();

    new Sortable(document.getElementById('linesBody'), {
        animation: 150,
        handle: '.line-drag-handle',
        onEnd: reindexRows
    });

    if (window.QUOTE_PREFILL) {
        const p = window.QUOTE_PREFILL;
        if (p.customer_id) {
            const opt = new Option(p.customer_label || ('Customer #'+p.customer_id), p.customer_id, true, true);
            $('#customer_id').append(opt).trigger('change');
            refreshSiteSelect2(p.customer_id);
            if (p.customer_site_id) $('#customer_site_id').val(p.customer_site_id);
        } else {
            refreshSiteSelect2(null);
        }
        if (p.project_id) {
            const popt = new Option(p.project_label || ('Project #'+p.project_id), p.project_id, true, true);
            $('#project_id').append(popt).trigger('change');
        }
        applySectionsAndLines(p);
    } else {
        refreshSiteSelect2(null);
        addLineRow();
    }

    if (window.QUOTE_PRESET_PROJECT) {
        const pp = window.QUOTE_PRESET_PROJECT;
        const popt = new Option(pp.label || pp.id, pp.id, true, true);
        $('#project_id').append(popt).trigger('change');
    }
});
</script>
