@extends('emails.layouts.branded')

@section('subject', $event['subject'] ?? 'Notification')

@section('content')
    <h2 style="margin: 0 0 12px; font-size: 18px;">{{ $event['heading'] ?? ($event['subject'] ?? 'Notification') }}</h2>

    @if(!empty($event['lines']))
        <table width="100%" cellpadding="6" cellspacing="0" style="border-collapse: collapse; margin: 12px 0;">
            @foreach($event['lines'] as $label => $value)
                <tr><td style="color:#666; width:160px;">{{ $label }}</td><td style="font-weight:bold;">{{ $value }}</td></tr>
            @endforeach
        </table>
    @endif

    @if(!empty($event['view_url']))
        <p style="margin: 20px 0;">
            <a href="{{ $event['view_url'] }}" style="background:#2e5339; color:#fff; padding:10px 18px; border-radius:4px; text-decoration:none; display:inline-block;">{{ $event['view_label'] ?? 'View' }}</a>
        </p>
    @endif
@endsection
