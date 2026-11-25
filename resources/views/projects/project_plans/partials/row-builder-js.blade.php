<script>
// Each row carries a stable clientId (independent of its position/index)
// so parent/dependency links survive reordering, add/remove - the server
// re-resolves these into real ids on save (see ProjectPlanController::
// saveItems()). "Depends on" is a plain multi-select whose OPTIONS are
// rebuilt from the other rows currently on the page every time something
// relevant changes, rather than an ajax-backed select2 - the whole
// document is small enough (a WBS, not a catalog) that this is simpler
// and more reliable than keeping a remote-options select2 in sync.
let clientSeq = 0;
function nextClientId(){ return 'c' + (++clientSeq); }

function componentOptionsHtml(selected){
    let html = '<option value="">-- none --</option>';
    (window.PLAN_COMPONENTS || []).forEach(c => {
        html += `<option value="${c.id}" ${String(c.id) === String(selected) ? 'selected' : ''}>${$('<div>').text(c.text).html()}</option>`;
    });
    return html;
}

function addItemRow(prefill){
    prefill = prefill || {};
    const clientId = prefill.client_id || nextClientId();
    const level = prefill.level || 0;

    const row = $(`
        <tr data-client-id="${clientId}" data-level="${level}" data-parent-client-id="${prefill.parent_client_id || ''}">
            <td class="text-center" style="cursor:grab;"><i class="fas fa-grip-vertical text-muted row-drag-handle"></i></td>
            <td class="text-center text-nowrap">
                <button type="button" class="btn btn-sm btn-outline-secondary outdentBtn" title="Outdent"><i class="fas fa-outdent"></i></button>
                <button type="button" class="btn btn-sm btn-outline-secondary indentBtn" title="Indent"><i class="fas fa-indent"></i></button>
            </td>
            <td style="min-width:220px;">
                <input type="text" class="form-control form-control-sm item-title" placeholder="Phase / task title" value="${$('<div>').text(prefill.title || '').html()}" required>
                <textarea class="form-control form-control-sm mt-1 item-description" rows="1" placeholder="Description (optional)">${$('<div>').text(prefill.description || '').html()}</textarea>
            </td>
            <td style="min-width:150px;">
                <select class="form-control form-control-sm item-component" data-selected="${prefill.project_component_id ?? ''}">${componentOptionsHtml(prefill.project_component_id)}</select>
            </td>
            <td class="text-center">
                <input type="checkbox" class="form-check-input item-is-milestone" ${prefill.is_milestone ? 'checked' : ''}>
            </td>
            <td style="min-width:90px;"><input type="number" step="0.01" min="0" class="form-control form-control-sm item-hours" value="${prefill.estimated_hours ?? ''}"></td>
            <td style="min-width:110px;"><input type="number" step="0.01" min="0" class="form-control form-control-sm item-cost" value="${prefill.estimated_cost ?? ''}"></td>
            <td style="min-width:130px;"><input type="date" class="form-control form-control-sm item-start" value="${prefill.planned_start_date || ''}"></td>
            <td style="min-width:130px;"><input type="date" class="form-control form-control-sm item-end" value="${prefill.planned_end_date || ''}"></td>
            <td style="min-width:180px;">
                <select class="form-control form-control-sm item-depends-on" multiple></select>
            </td>
            <td class="text-center"><button type="button" class="btn btn-sm btn-outline-danger removeItemBtn"><i class="fas fa-trash"></i></button></td>
        </tr>
    `);

    row.data('dependsOnPrefill', prefill.depends_on || []);
    $('#itemsBody').append(row);
    applyIndentVisual(row);
}

function applyIndentVisual(row){
    const level = parseInt(row.attr('data-level') || 0, 10);
    row.find('.item-title').css('margin-left', (level * 22) + 'px');
}

/** Walks rows top-to-bottom, clamps each row's level to at most the
 *  previous row's level + 1 (can't indent past an immediate child of
 *  the previous row), and recomputes each row's parent_client_id as the
 *  nearest preceding row one level up - the same "outline" rule any
 *  indent-based editor uses. */
function recomputeHierarchy(){
    const stack = []; // [{clientId, level}]
    let prevLevel = -1;

    $('#itemsBody > tr').each(function(){
        const $row = $(this);
        let level = parseInt($row.attr('data-level') || 0, 10);
        level = Math.max(0, Math.min(level, prevLevel + 1));
        $row.attr('data-level', level);

        while (stack.length && stack[stack.length - 1].level >= level) stack.pop();
        $row.attr('data-parent-client-id', stack.length ? stack[stack.length - 1].clientId : '');

        stack.push({ clientId: $row.attr('data-client-id'), level });
        prevLevel = level;
        applyIndentVisual($row);
    });

    refreshDependsOnOptions();
}

function refreshDependsOnOptions(){
    const rows = $('#itemsBody > tr').map(function(){
        return { clientId: $(this).attr('data-client-id'), title: $(this).find('.item-title').val() || '(untitled)' };
    }).get();

    $('#itemsBody > tr').each(function(){
        const $row = $(this);
        const myId = $row.attr('data-client-id');
        const $select = $row.find('.item-depends-on');
        const current = $select.val() || [];

        $select.empty();
        rows.filter(r => r.clientId !== myId).forEach(r => {
            $select.append(`<option value="${r.clientId}" ${current.includes(r.clientId) ? 'selected' : ''}>${$('<div>').text(r.title).html()}</option>`);
        });

        if ($select.hasClass('select2-hidden-accessible')) {
            $select.trigger('change.select2');
        } else {
            $select.select2({ theme: 'bootstrap-5', width: '100%', placeholder: 'None' });
        }
    });
}

$(document).on('click', '.indentBtn', function(){
    const $row = $(this).closest('tr');
    $row.attr('data-level', parseInt($row.attr('data-level') || 0, 10) + 1);
    recomputeHierarchy();
});

$(document).on('click', '.outdentBtn', function(){
    const $row = $(this).closest('tr');
    $row.attr('data-level', Math.max(0, parseInt($row.attr('data-level') || 0, 10) - 1));
    recomputeHierarchy();
});

$(document).on('click', '.removeItemBtn', function(){
    $(this).closest('tr').remove();
    recomputeHierarchy();
});

$(document).on('input', '.item-title', function(){
    refreshDependsOnOptions();
});

$('#addItemBtn').on('click', function(){
    addItemRow();
    recomputeHierarchy();
});

function clearItems(){
    $('#itemsBody').empty();
}

function serializeItemsInto($form){
    $form.find('input[name^="items"], select[name^="items"], textarea[name^="items"]').remove();

    $('#itemsBody > tr').each(function(idx){
        const $row = $(this);
        const clientId = $row.attr('data-client-id');
        const parentClientId = $row.attr('data-parent-client-id') || '';
        const prefix = `items[${idx}]`;

        const append = (name, value) => $form.append(`<input type="hidden" name="${prefix}[${name}]" value="${$('<div>').text(value ?? '').html()}">`);

        append('client_id', clientId);
        append('parent_client_id', parentClientId);
        append('project_component_id', $row.find('.item-component').val());
        append('title', $row.find('.item-title').val());
        append('description', $row.find('.item-description').val());
        append('is_milestone', $row.find('.item-is-milestone').is(':checked') ? '1' : '0');
        append('estimated_hours', $row.find('.item-hours').val());
        append('estimated_cost', $row.find('.item-cost').val());
        append('planned_start_date', $row.find('.item-start').val());
        append('planned_end_date', $row.find('.item-end').val());

        ($row.find('.item-depends-on').val() || []).forEach(dep => {
            $form.append(`<input type="hidden" name="${prefix}[depends_on][]" value="${dep}">`);
        });
    });
}

$('#planForm').on('submit', function(){
    if (!$('#itemsBody > tr').length) {
        Swal.fire('Add at least one row', 'A plan needs at least one phase/task row.', 'warning');
        return false;
    }
    serializeItemsInto($(this));
});

$(document).ready(function(){
    new Sortable(document.getElementById('itemsBody'), {
        animation: 150,
        handle: '.row-drag-handle',
        onEnd: recomputeHierarchy,
    });

    if (window.PLAN_ITEMS_PREFILL && window.PLAN_ITEMS_PREFILL.length) {
        window.PLAN_ITEMS_PREFILL.forEach(item => addItemRow(item));
    } else {
        addItemRow();
    }
    recomputeHierarchy();

    // depends_on selections for prefilled rows have to be applied after
    // every row exists (and therefore every <option> has been rendered)
    $('#itemsBody > tr').each(function(){
        const deps = $(this).data('dependsOnPrefill') || [];
        if (deps.length) $(this).find('.item-depends-on').val(deps).trigger('change');
    });
});
