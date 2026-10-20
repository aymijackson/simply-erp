@extends('emails.layouts.branded')

@section('subject', 'Task Assigned')

@section('content')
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
@endsection
