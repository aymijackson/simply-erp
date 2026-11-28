@props(['href', 'icon' => null])

@if($href)
    <a {{ $attributes->merge(['href' => $href, 'class' => 'text-decoration-none']) }}>
        @if($icon)<i class="fas fa-{{ $icon }} me-1 text-muted"></i>@endif{{ $slot }}
    </a>
@else
    {{ $slot }}
@endif
