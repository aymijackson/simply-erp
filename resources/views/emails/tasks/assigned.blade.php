<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Task Assigned</title>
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
                            <h2 style="margin: 0 0 12px; font-size: 18px;">
                                @if($recipientRole === 'supervisor')
                                    New task assigned under your supervision
                                @else
                                    You've been assigned a task
                                @endif
                            </h2>

                            <table width="100%" cellpadding="6" cellspacing="0" style="border-collapse: collapse; margin: 12px 0;">
                                <tr><td style="color:#666; width:140px;">Task</td><td style="font-weight:bold;">{{ $task['task_title'] }}</td></tr>
                                @if(!empty($task['parent_label']))
                                <tr><td style="color:#666;">{{ $task['task_type'] ?? 'Context' }}</td><td>{{ $task['parent_label'] }}</td></tr>
                                @endif
                                @if(!empty($task['due_label']))
                                <tr><td style="color:#666;">Due</td><td>{{ $task['due_label'] }}</td></tr>
                                @endif
                                <tr><td style="color:#666;">Assigned by</td><td>{{ $task['actor_name'] ?? '—' }}</td></tr>
                            </table>

                            @if(!empty($task['view_url']))
                                <p style="margin: 20px 0;">
                                    <a href="{{ $task['view_url'] }}" style="background:#2e5339; color:#fff; padding:10px 18px; border-radius:4px; text-decoration:none; display:inline-block;">View Task</a>
                                </p>
                            @endif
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
