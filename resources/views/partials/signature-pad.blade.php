{{-- Shared, dependency-free signature capture widget: a <canvas> the user
     draws on with mouse/touch, plus a "Clear" button. No JS library - a
     signature is just a few lines on a canvas, hand-rolled to match this
     app's existing preference for shared Blade partials over new npm/CDN
     dependencies (see partials/image-zoom.blade.php for the same pattern).

     Usage: @include('partials.signature-pad', ['id' => 'ackSignaturePad'])
     then, on submit, call window.getSignatureDataUrl('ackSignaturePad') to
     get a 'data:image/png;base64,...' string, or
     window.isSignaturePadEmpty('ackSignaturePad') to check if anything was
     drawn yet. --}}
<div class="signature-pad-wrap" data-pad-id="{{ $id }}">
    <canvas id="{{ $id }}" class="border rounded w-100" style="touch-action:none; height:150px; background:#fff;"></canvas>
    <div class="d-flex justify-content-between mt-1">
        <small class="text-muted">Draw your signature above</small>
        <button type="button" class="btn btn-sm btn-outline-secondary signature-pad-clear" data-target="{{ $id }}">
            <i class="fas fa-eraser"></i> Clear
        </button>
    </div>
</div>

@once
<script>
(function () {
    const pads = {};

    function initPad(canvas) {
        const ctx = canvas.getContext('2d');
        let drawing = false;
        let hasDrawn = false;

        function resize() {
            const ratio = window.devicePixelRatio || 1;
            const rect = canvas.getBoundingClientRect();
            canvas.width = rect.width * ratio;
            canvas.height = rect.height * ratio;
            ctx.scale(ratio, ratio);
            ctx.lineWidth = 2;
            ctx.lineCap = 'round';
            ctx.strokeStyle = '#000';
        }
        resize();

        function pos(e) {
            const rect = canvas.getBoundingClientRect();
            const point = e.touches ? e.touches[0] : e;
            return { x: point.clientX - rect.left, y: point.clientY - rect.top };
        }

        function start(e) {
            e.preventDefault();
            drawing = true;
            hasDrawn = true;
            const p = pos(e);
            ctx.beginPath();
            ctx.moveTo(p.x, p.y);
        }
        function move(e) {
            if (!drawing) return;
            e.preventDefault();
            const p = pos(e);
            ctx.lineTo(p.x, p.y);
            ctx.stroke();
        }
        function end() { drawing = false; }

        canvas.addEventListener('mousedown', start);
        canvas.addEventListener('mousemove', move);
        canvas.addEventListener('mouseup', end);
        canvas.addEventListener('mouseleave', end);
        canvas.addEventListener('touchstart', start);
        canvas.addEventListener('touchmove', move);
        canvas.addEventListener('touchend', end);

        pads[canvas.id] = {
            canvas: canvas,
            ctx: ctx,
            clear: function () {
                ctx.clearRect(0, 0, canvas.width, canvas.height);
                hasDrawn = false;
            },
            isEmpty: function () { return !hasDrawn; },
            // Canvases inside a hidden Bootstrap modal have 0x0 dimensions
            // at page load (the modal isn't rendered yet) - call this once
            // the modal is actually shown, or the drawing coordinates end
            // up wrong/invisible.
            resize: function () { resize(); },
        };
    }

    document.querySelectorAll('.signature-pad-wrap canvas').forEach(initPad);

    document.addEventListener('click', function (e) {
        const btn = e.target.closest('.signature-pad-clear');
        if (!btn) return;
        const pad = pads[btn.dataset.target];
        if (pad) pad.clear();
    });

    window.getSignatureDataUrl = function (id) {
        const pad = pads[id];
        return pad ? pad.canvas.toDataURL('image/png') : null;
    };
    window.isSignaturePadEmpty = function (id) {
        const pad = pads[id];
        return pad ? pad.isEmpty() : true;
    };
    window.clearSignaturePad = function (id) {
        const pad = pads[id];
        if (pad) pad.clear();
    };
    window.resizeSignaturePad = function (id) {
        const pad = pads[id];
        if (pad) pad.resize();
    };
})();
</script>
@endonce
