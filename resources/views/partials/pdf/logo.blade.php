@if(!empty($company['logo_data_uri'] ?? null))
    <img src="{{ $company['logo_data_uri'] }}" alt="{{ $company['name'] ?? 'Company logo' }}" style="max-height: 60px; max-width: 220px;">
@endif
