<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

/**
 * Generic across Project Tasks and Work Order Tasks on purpose - both
 * notify the same two audiences (assignees/supervisors) on the same two
 * events (assigned/completed), so one pair of Mailables + Blade views is
 * reused rather than duplicated per module. See App\Services\TaskNotifier.
 */
class TaskAssignedMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public array $taskData, public string $recipientRole)
    {
    }

    public function build()
    {
        $subject = $this->recipientRole === 'supervisor'
            ? "New task assigned under your supervision: {$this->taskData['task_title']}"
            : "You've been assigned a task: {$this->taskData['task_title']}";

        return $this->subject($subject)
            ->view('emails.tasks.assigned')
            ->with([
                'task' => $this->taskData,
                'recipientRole' => $this->recipientRole,
                // Resolved by TaskNotifier (where auth() is guaranteed to be
                // the triggering user) rather than here, so branding doesn't
                // silently fall back to defaults if this mailable is ever
                // queued and runs outside the original request.
                'company' => $this->taskData['company'] ?? [],
            ]);
    }
}
