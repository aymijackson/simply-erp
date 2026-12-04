<script>
(function(){
    if (!window.MS_IS_DRAFT) return; // issued/read-only form - fieldset is disabled, nothing to save

    const isEditPage = window.MS_AUTOSAVE_MODE === 'edit';
    let scheduleId = window.MS_AUTOSAVE_SCHEDULE_ID || null;
    let knownUpdatedAt = window.MS_KNOWN_UPDATED_AT || null;
    let lastSavedSerialized = null;
    let inFlight = false;
    let inFlightPromise = null;
    let timerId = null;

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
        if (inFlight || !readyToAutosave()) return null;
        const serialized = currentSerialized();
        if (serialized === lastSavedSerialized) return null;

        inFlight = true;
        setStatus('saving');
        inFlightPromise = $.post(autosaveUrl(), serialized + '&known_updated_at=' + encodeURIComponent(knownUpdatedAt || ''))
            .done(function (res) {
                if (res && res.skipped) {
                    // something newer (a real Save, or another autosave
                    // tick) already won - don't keep retrying this exact
                    // stale snapshot, just adopt the newer baseline and
                    // wait for the user to actually change something else
                    if (res.updated_at) knownUpdatedAt = res.updated_at;
                    lastSavedSerialized = serialized;
                    setStatus('saved');
                    return;
                }
                lastSavedSerialized = serialized;
                if (!scheduleId && res && res.id) scheduleId = res.id;
                if (res && res.updated_at) knownUpdatedAt = res.updated_at;
                setStatus('saved');
            })
            .fail(function () { setStatus('error'); })
            .always(function () { inFlight = false; inFlightPromise = null; });

        return inFlightPromise;
    }

    timerId = setInterval(doAutosave, 20000);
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
            knownUpdatedAt = null;
            lastSavedSerialized = null;
            setStatus('');
        });
    }

    function finalizeFormForRealSubmit(form){
        if (!isEditPage && scheduleId) {
            // The real "Save Draft" submit must land on the SAME record
            // autosave has been using, not create a second one.
            $(form).attr('action', window.MS_REAL_UPDATE_URL_TEMPLATE.replace('__ID__', scheduleId));
            if (!$(form).find('input[name="_method"]').length) {
                $(form).append('<input type="hidden" name="_method" value="PUT">');
            }
        }
    }

    // A real Save must never race an in-flight autosave for the same
    // record - whichever request's transaction commits LAST wins, and a
    // slow autosave landing after a real Save is exactly how a completed
    // Save could look like it silently lost data, with no error shown
    // (the server-side lock above closes this for real network races;
    // this stops the timer and, in the common case, avoids the race
    // outright by holding the real submit until any in-flight autosave
    // has settled first).
    $('#scheduleForm').on('submit', function (e) {
        if (e.isDefaultPrevented()) return; // an earlier handler already blocked this submit

        if (timerId) { clearInterval(timerId); timerId = null; }

        const form = this;
        if (inFlight && inFlightPromise) {
            e.preventDefault();
            inFlightPromise.always(function () {
                finalizeFormForRealSubmit(form);
                form.submit();
            });
            return;
        }

        finalizeFormForRealSubmit(form);
    });
})();
</script>
