<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class TaskCompletedMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public array $taskData, public string $recipientRole)
    {
    }

    public function build()
    {
        return $this->subject("Task completed: {$this->taskData['task_title']}")
            ->view('emails.tasks.completed')
            ->with([
                'task' => $this->taskData,
                'recipientRole' => $this->recipientRole,
                'company' => $this->taskData['company'] ?? [],
            ]);
    }
}
