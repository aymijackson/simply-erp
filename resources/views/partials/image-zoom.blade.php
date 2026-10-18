{{-- Shared click-to-zoom lightbox: mark any image with data-zoomable,
     data-zoom-src="<full-size url>" (data-zoom-caption optional) and this
     wires it up automatically, no per-page JS required. One Bootstrap
     modal reused app-wide instead of a new JS dependency. --}}
<div class="modal fade" id="imageZoomModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content bg-transparent border-0">
            <div class="modal-body text-center p-0 position-relative">
                <button type="button" class="btn-close btn-close-white position-absolute top-0 end-0 m-2" data-bs-dismiss="modal" style="z-index:1;"></button>
                <img id="imageZoomModalImg" src="" alt="" style="max-width:100%; max-height:85vh; border-radius:4px;">
                <div id="imageZoomModalCaption" class="text-white mt-2"></div>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    function zoomImage(src, caption) {
        var $modal = $('#imageZoomModal');
        $('#imageZoomModalImg').attr('src', src);
        $('#imageZoomModalCaption').text(caption || '');
        bootstrap.Modal.getOrCreateInstance($modal[0]).show();
    }
    window.zoomImage = zoomImage;

    $(document).on('click', '[data-zoomable]', function (e) {
        e.preventDefault();
        var src = $(this).attr('data-zoom-src') || $(this).attr('src');
        var caption = $(this).attr('data-zoom-caption') || '';
        zoomImage(src, caption);
    });
})();
</script>
