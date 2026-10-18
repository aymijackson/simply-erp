{{-- Shared by sales/quotes/pdf.blade.php and sales/boqs/pdf.blade.php -
     base64-embeds a line's resolved image (own upload -> catalog item photo
     -> product variant photo - see HasResolvedLineImage), regardless of
     which disk it actually lives on. Renders nothing if the line has no
     photo from any source. @props: $line (a SalesQuoteLine or BoqLine). --}}
@php $imageSource = $line->resolvedImageSource(); @endphp
@if($imageSource && \Illuminate\Support\Facades\Storage::disk($imageSource['disk'])->exists($imageSource['path']))
    <img class="line-image" src="data:{{ \Illuminate\Support\Facades\Storage::disk($imageSource['disk'])->mimeType($imageSource['path']) }};base64,{{ base64_encode(\Illuminate\Support\Facades\Storage::disk($imageSource['disk'])->get($imageSource['path'])) }}">
@endif
