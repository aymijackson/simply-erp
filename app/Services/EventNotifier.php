<?php

namespace App\Services;

use App\Mail\BusinessEventMail;
use Illuminate\Support\Facades\Mail;

/**
 * General-purpose counterpart to App\Services\TaskNotifier: notifies
 * relevant people about significant business-state transitions (a posting,
 * an approval, a completion) anywhere in the ERP, not just task
 * assignment/completion. Same resilience rules as TaskNotifier - a mail
 * failure must never break the action that triggered it.
 */
class EventNotifier
{
    /**
     * @param array<int, array{email: ?string, name: string, user_id: ?int}> $recipients
     * @param array $event subject, heading, lines, view_url, view_label (mail payload)
     *        plus title, message, type, reference_type, reference_id (in-app bell payload)
     */
    public static function notify(array $recipients, array $event): void
    {
        $company = pdf_company_branding();

        foreach (self::dedupe($recipients) as $recipient) {
            if (!empty($recipient['email'])) {
                try {
                    Mail::to($recipient['email'])->send(new BusinessEventMail($event, $company));
                } catch (\Throwable $e) {
                    report($e);
                }
            }

            if (!empty($recipient['user_id'])) {
                NotificationService::send(
                    $recipient['user_id'],
                    $event['title'] ?? ($event['subject'] ?? 'Notification'),
                    $event['message'] ?? ($event['heading'] ?? null),
                    $event['type'] ?? 'info',
                    $event['reference_type'] ?? null,
                    $event['reference_id'] ?? null,
                );
            }
        }
    }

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
}
