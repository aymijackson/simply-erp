@php
    $hasLetterhead = !empty($company['rc_number']) || !empty($company['tagline']) || !empty($company['bank_name']);
@endphp
<div class="card border-0 bg-light mb-3">
    <div class="card-body py-2 d-flex align-items-center gap-3">
        @if(!empty($company['logo_data_uri']))
            <img src="{{ $company['logo_data_uri'] }}" alt="{{ $company['name'] }}" style="max-height:40px; max-width:140px;">
        @endif
        <div class="flex-grow-1">
            <div class="fw-bold">{{ $company['name'] }}</div>
            <div class="text-muted small">
                @if(!empty($company['rc_number'])) RC No: {{ $company['rc_number'] }} @endif
                @if(!empty($company['tagline'])) &middot; {{ $company['tagline'] }} @endif
            </div>
        </div>
        @if(!$hasLetterhead)
            <a href="{{ route('admin.companies.index') }}" class="btn btn-sm btn-outline-secondary">
                <i class="fas fa-cog me-1"></i> Add letterhead details
            </a>
        @endif
    </div>
</div>
