<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>@yield('subject')</title>
</head>
<body style="font-family: Arial, sans-serif; color: #222; margin: 0; padding: 0; background: #f4f4f4;">
    <table width="100%" cellpadding="0" cellspacing="0" style="background: #f4f4f4; padding: 24px 0;">
        <tr>
            <td align="center">
                <table width="560" cellpadding="0" cellspacing="0" style="background: #fff; border-radius: 6px; overflow: hidden;">
                    <tr>
                        <td style="padding: 20px 28px; background: #2e5339; color: #fff;">
                            @if(!empty($company['logo_data_uri'] ?? null))
                                <img src="{{ $company['logo_data_uri'] }}" alt="{{ $company['name'] ?? '' }}" style="max-height: 40px; max-width: 160px; display:block; margin-bottom: 8px;">
                            @endif
                            <div style="font-size: 16px; font-weight: bold;">{{ $company['name'] ?? config('app.name') }}</div>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding: 28px;">
                            @yield('content')
                        </td>
                    </tr>
                    <tr>
                        <td style="padding: 16px 28px; background: #f0f0f0; color: #777; font-size: 12px;">
                            This is an automated notification from {{ $company['name'] ?? config('app.name') }}.
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
