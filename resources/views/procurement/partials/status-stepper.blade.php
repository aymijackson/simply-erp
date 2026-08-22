{{--
    Shared progress stepper for procurement documents (Requisition, RFQ,
    Supplier Quotation, Purchase Order, Goods Receipt).

    All five "view" modals in this module are static shells populated by
    client-side JS from a `details()` JSON endpoint (there's no per-record
    Blade rendering to hook into), so this is a CSS block + a small global
    JS renderer rather than a server-rendered partial. Include this once
    per page (each index page only has one show-modal, so @once isn't
    strictly required, but it's harmless if this ever ends up on a page
    twice) via:

        @once
            @include('procurement.partials.status-stepper')
        @endonce

    then in the page's own modal-population JS:

        renderProcurementStepper(document.getElementById('vw_stepper'), [
            { key: 'draft',    label: 'Draft',    reached: true },
            { key: 'approved', label: 'Approved', reached: !!h.approved_at },
            ...
        ], badLabel); // badLabel: null, or e.g. 'Cancelled' / 'Rejected'

    A step's `reached` should come from real data on the record (usually
    "is the *_at timestamp for this stage set", or a status-membership
    check for a multi-value stage) rather than a single status-string
    match, so a terminated document (cancelled/rejected) still shows
    accurately how far it actually got before that happened.
--}}
<style>
    .pstepper {
        display: flex;
        align-items: flex-start;
        overflow-x: auto;
        padding: .5rem .25rem .25rem;
        gap: 0;
    }

    .pstepper-step {
        display: flex;
        flex-direction: column;
        align-items: center;
        flex: 1 1 0;
        min-width: 84px;
        position: relative;
    }

    .pstepper-step:not(:last-child)::after {
        content: '';
        position: absolute;
        top: 14px;
        left: 50%;
        width: 100%;
        height: 2px;
        background: var(--border-color, #e2e8f0);
        z-index: 0;
    }

    .pstepper-step.completed:not(:last-child)::after,
    .pstepper-step.current:not(:last-child)::after {
        background: var(--brand-primary, #4338CA);
    }

    .pstepper-dot {
        width: 28px;
        height: 28px;
        flex: 0 0 28px;
        border-radius: 50%;
        display: flex;
        align-items: center;
        justify-content: center;
        background: var(--surface-page, #F8FAFC);
        border: 2px solid var(--border-color, #e2e8f0);
        color: var(--text-muted, #94A3B8);
        font-size: .72rem;
        font-weight: 700;
        z-index: 1;
    }

    .pstepper-step.completed .pstepper-dot {
        background: var(--brand-primary, #4338CA);
        border-color: var(--brand-primary, #4338CA);
        color: #fff;
    }

    .pstepper-step.current .pstepper-dot {
        background: var(--surface-card, #fff);
        border-color: var(--brand-primary, #4338CA);
        color: var(--brand-primary, #4338CA);
        box-shadow: 0 0 0 4px var(--brand-primary-soft, #EEF2FF);
    }

    .pstepper-step.bad .pstepper-dot {
        background: var(--status-danger, #DC2626);
        border-color: var(--status-danger, #DC2626);
        color: #fff;
    }

    .pstepper-label {
        margin-top: .4rem;
        font-size: .72rem;
        text-align: center;
        color: var(--text-muted, #94A3B8);
        font-weight: 600;
        line-height: 1.2;
    }

    .pstepper-step.completed .pstepper-label,
    .pstepper-step.current .pstepper-label {
        color: var(--text-primary, #1E293B);
    }

    .pstepper-step.bad .pstepper-label {
        color: var(--status-danger, #DC2626);
    }
</style>

<script>
    function renderProcurementStepper(container, steps, badLabel) {
        if (!container) return;

        var lastReachedIndex = -1;
        steps.forEach(function (s, i) {
            if (s.reached) lastReachedIndex = i;
        });

        var html = '';

        steps.forEach(function (step, i) {
            var isCurrent = step.reached && i === lastReachedIndex && !badLabel;
            var isCompleted = step.reached && !isCurrent;
            var cls = (isCompleted ? 'completed ' : '') + (isCurrent ? 'current ' : '');
            var dotContent = isCompleted ? '<i class="fas fa-check"></i>' : String(i + 1);

            html += '<div class="pstepper-step ' + cls + '">'
                + '<div class="pstepper-dot">' + dotContent + '</div>'
                + '<div class="pstepper-label">' + step.label + '</div>'
                + '</div>';
        });

        if (badLabel) {
            html += '<div class="pstepper-step completed bad">'
                + '<div class="pstepper-dot"><i class="fas fa-times"></i></div>'
                + '<div class="pstepper-label">' + badLabel + '</div>'
                + '</div>';
        }

        container.innerHTML = html;
    }
</script>
