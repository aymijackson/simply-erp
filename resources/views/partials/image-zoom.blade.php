{{-- Shared click-to-zoom lightbox: mark any image with data-zoomable,
     data-zoom-src="<full-size url>" (data-zoom-caption optional) and this
     wires it up automatically, no per-page JS required. One Bootstrap
     modal reused app-wide instead of a new JS dependency.

     Optional navigation: give a set of [data-zoomable] elements the same
     data-zoom-group="<id>" and the modal gains Prev/Next (and left/right
     arrow keys) cycling through that group in DOM order, with its caption
     updating per image. Elements with no data-zoom-group (every existing
     caller - BoQ/Quote line images, Catalog items) keep today's exact
     single-image behavior; Prev/Next simply don't appear for them. --}}
<div class="modal fade" id="imageZoomModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content bg-transparent border-0">
            <div class="modal-body text-center p-0 position-relative">
                <button type="button" class="btn-close btn-close-white position-absolute top-0 end-0 m-2" data-bs-dismiss="modal" style="z-index:2;"></button>

                <button type="button" id="imageZoomModalPrev" class="btn btn-light btn-sm position-absolute top-50 start-0 translate-middle-y ms-2 d-none" style="z-index:2;">
                    <i class="fas fa-chevron-left"></i>
                </button>
                <button type="button" id="imageZoomModalNext" class="btn btn-light btn-sm position-absolute top-50 end-0 translate-middle-y me-2 d-none" style="z-index:2;">
                    <i class="fas fa-chevron-right"></i>
                </button>

                <img id="imageZoomModalImg" src="" alt="" style="max-width:100%; max-height:85vh; border-radius:4px;">
                <div id="imageZoomModalCaption" class="text-white mt-2"></div>
                <div id="imageZoomModalCounter" class="text-white-50 small"></div>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    var currentGroup = [];
    var currentIndex = -1;

    function renderCurrent() {
        if (currentIndex < 0 || !currentGroup[currentIndex]) return;
        var item = currentGroup[currentIndex];
        $('#imageZoomModalImg').attr('src', item.src);
        $('#imageZoomModalCaption').text(item.caption || '');

        var hasNav = currentGroup.length > 1;
        $('#imageZoomModalPrev, #imageZoomModalNext').toggleClass('d-none', !hasNav);
        $('#imageZoomModalCounter').text(hasNav ? (currentIndex + 1) + ' / ' + currentGroup.length : '');
    }

    function zoomImage(src, caption) {
        currentGroup = [{ src: src, caption: caption || '' }];
        currentIndex = 0;
        renderCurrent();
        bootstrap.Modal.getOrCreateInstance($('#imageZoomModal')[0]).show();
    }
    window.zoomImage = zoomImage;

    function step(delta) {
        if (!currentGroup.length) return;
        currentIndex = (currentIndex + delta + currentGroup.length) % currentGroup.length;
        renderCurrent();
    }

    $(document).on('click', '[data-zoomable]', function (e) {
        e.preventDefault();

        var $clicked = $(this);
        var group = $clicked.attr('data-zoom-group');

        if (group) {
            var $members = $('[data-zoomable][data-zoom-group="' + group + '"]:visible');
            currentGroup = $members.map(function () {
                var $el = $(this);
                return { src: $el.attr('data-zoom-src') || $el.attr('src'), caption: $el.attr('data-zoom-caption') || '' };
            }).get();
            currentIndex = Math.max(0, $members.index($clicked));
        } else {
            currentGroup = [{
                src: $clicked.attr('data-zoom-src') || $clicked.attr('src'),
                caption: $clicked.attr('data-zoom-caption') || ''
            }];
            currentIndex = 0;
        }

        renderCurrent();
        bootstrap.Modal.getOrCreateInstance($('#imageZoomModal')[0]).show();
    });

    $('#imageZoomModalPrev').on('click', function () { step(-1); });
    $('#imageZoomModalNext').on('click', function () { step(1); });

    $(document).on('keydown', function (e) {
        if (!$('#imageZoomModal').hasClass('show')) return;
        if (e.key === 'ArrowLeft') step(-1);
        if (e.key === 'ArrowRight') step(1);
    });
})();
</script>
