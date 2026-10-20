<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

/**
 * Generic mailable for important business-event notifications outside the
 * task-assignment flow (TaskAssignedMail/TaskCompletedMail stay dedicated -
 * see App\Services\TaskNotifier). One Mailable + one Blade view serves every
 * module (Finance postings, Procurement approvals, Project transitions, ...)
 * rather than a bespoke Mailable per event type. See App\Services\EventNotifier.
 */
class BusinessEventMail extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @param array $event subject, heading, lines (assoc label=>value), view_url, view_label
     * @param array $company from pdf_company_branding()
     */
    public function __construct(public array $event, public array $company)
    {
    }

    public function build()
    {
        return $this->subject($this->event['subject'] ?? 'Notification')
            ->view('emails.events.generic')
            ->with([
                'event' => $this->event,
                'company' => $this->company,
            ]);
    }
}
