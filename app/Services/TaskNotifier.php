<?php

namespace App\Services;

use App\Mail\TaskAssignedMail;
use App\Mail\TaskCompletedMail;
use Illuminate\Support\Facades\Mail;

/**
 * Single place both Modules\Projects\ProjectTask and
 * Modules\Production\WorkOrderTask notify assignees/supervisors on
 * assignment and completion - email (always, when an address is known)
 * plus an in-app bell notification (only when the recipient has a real
 * user_id - Production's assignees are Employees who may have no login).
 *
 * A mail failure must never break the task action that triggered it -
 * every send is wrapped and reported, not rethrown.
 */
class TaskNotifier
{
    /**
     * @param array<int, array{email: ?string, name: string, user_id: ?int, role: string}> $recipients
     *        role is 'assignee' or 'supervisor' - drives the mail subject/wording.
     * @param array $taskData task_id, task_title, task_type, parent_label, due_label, actor_name, view_url, company
     */
    public static function notifyAssigned(array $recipients, array $taskData): void
    {
        foreach (self::dedupe($recipients) as $recipient) {
            self::sendMail($recipient, $taskData, TaskAssignedMail::class);

            if (!empty($recipient['user_id'])) {
                $roleLabel = $recipient['role'] === 'supervisor' ? 'under your supervision' : 'to you';
                NotificationService::send(
                    $recipient['user_id'],
                    'Task assigned',
                    "\"{$taskData['task_title']}\" was assigned {$roleLabel}.",
                    'task',
                    $taskData['task_type'] ?? null,
                    $taskData['task_id'] ?? null,
                );
            }
        }
    }

    public static function notifyCompleted(array $recipients, array $taskData): void
    {
        foreach (self::dedupe($recipients) as $recipient) {
            self::sendMail($recipient, $taskData, TaskCompletedMail::class);

            if (!empty($recipient['user_id'])) {
                NotificationService::send(
                    $recipient['user_id'],
                    'Task completed',
                    "\"{$taskData['task_title']}\" was marked completed.",
                    'task',
                    $taskData['task_type'] ?? null,
                    $taskData['task_id'] ?? null,
                );
            }
        }
    }

    /**
     * Same email appearing twice (e.g. a user who is both an assignee and
     * a supervisor) should only receive one message - first occurrence
     * wins, keeping whichever role it was tagged with first.
     */
    private static function dedupe(array $recipients): array
    {
        $seen = [];
        $out = [];

        foreach ($recipients as $r) {
            $key = $r['email'] ?: ('user:' . ($r['user_id'] ?? uniqid()));
            if (isset($seen[$key])) continue;
            $seen[$key] = true;
            $out[] = $r;
        }

        return $out;
    }

    private static function sendMail(array $recipient, array $taskData, string $mailableClass): void
    {
        if (empty($recipient['email'])) {
            return;
        }

        try {
            Mail::to($recipient['email'])->send(new $mailableClass($taskData, $recipient['role'] ?? 'assignee'));
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
