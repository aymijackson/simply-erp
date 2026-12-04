<script>
(function(){
    if (!window.MS_IS_DRAFT) return; // issued/read-only form - fieldset is disabled, nothing to save

    const isEditPage = window.MS_AUTOSAVE_MODE === 'edit';
    let scheduleId = window.MS_AUTOSAVE_SCHEDULE_ID || null;
    let lastSavedSerialized = null;
    let inFlight = false;

    function setStatus(state){
        const $el = $('#autosaveStatus');
        if (!$el.length) return;
        const text = {
            saving: 'Saving…',
            saved: 'All changes saved',
            error: 'Autosave failed — click Save to keep your changes',
        }[state] || '';
        const cls = { saving: 'text-muted', saved: 'text-success', error: 'text-danger' }[state] || 'text-muted';
        $el.attr('class', 'small ' + cls).text(text);
    }

    function currentSerialized(){
        return $.param($('#scheduleForm').serializeArray().filter(f => f.name !== '_method'));
    }

    function autosaveUrl(){
        if (scheduleId) return window.MS_AUTOSAVE_UPDATE_URL_TEMPLATE.replace('__ID__', scheduleId);
        return window.MS_AUTOSAVE_CREATE_URL;
    }

    // On the create page there's nothing to save against until a template
    // is picked (no schema, no rows card) - on the edit page a record
    // (and its fixed template) already exists, so always ready.
    function readyToAutosave(){
        return isEditPage || !!$('#template_type_id').val();
    }

    function doAutosave(){
        if (inFlight || !readyToAutosave()) return;
        const serialized = currentSerialized();
        if (serialized === lastSavedSerialized) return;

        inFlight = true;
        setStatus('saving');
        $.post(autosaveUrl(), serialized)
            .done(function (res) {
                lastSavedSerialized = serialized;
                if (!scheduleId && res && res.id) scheduleId = res.id;
                setStatus('saved');
            })
            .fail(function () { setStatus('error'); })
            .always(function () { inFlight = false; });
    }

    setInterval(doAutosave, 20000);
    document.addEventListener('visibilitychange', function () { if (document.hidden) doAutosave(); });

    if (!isEditPage) {
        // Switching templates on the create page invalidates whatever draft
        // autosave may already have created under the OLD template - its
        // rows are keyed by that template's column schema, so reusing the
        // same record under a new one would corrupt it. Starting a fresh
        // record on the next autosave leaves a small abandoned draft
        // behind (harmless - it's just a draft, visible and deletable from
        // the index) instead of silently mismatching schema and data.
        $('#template_type_id').on('change', function () {
            scheduleId = null;
            lastSavedSerialized = null;
            setStatus('');
        });

        // The real "Save Draft" submit must land on the SAME record
        // autosave has been using, not create a second one.
        $('#scheduleForm').on('submit', function () {
            if (scheduleId) {
                $(this).attr('action', window.MS_REAL_UPDATE_URL_TEMPLATE.replace('__ID__', scheduleId));
                if (!$(this).find('input[name="_method"]').length) {
                    $(this).append('<input type="hidden" name="_method" value="PUT">');
                }
            }
        });
    }
})();
</script>
