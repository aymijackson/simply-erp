# Project conventions

## Audit logging and notifications are mandatory on new mutating actions

Every new controller action that creates, updates, deletes, posts, approves,
rejects, cancels, or otherwise changes state **must** call an audit method in
the same change. Use `$this->audit(...)` by extending
`App\Http\Controllers\BaseController` (preferred for new controllers), or
match whatever equivalent the file already uses if it has its own local
`audit()`/`auditLog()` helper. Never add a call to an `audit()` method
without also checking that the method body actually writes something - this
codebase has twice shipped `audit()` methods that looked wired up but were
empty stubs.

Every new controller action representing a significant state transition
visible to other users (an approval, a posting, a completion, an assignment,
a reversal/void) **should** notify the relevant people, via:
- `App\Services\TaskNotifier` for task assignment/completion specifically
  (`Modules\Projects\Models\ProjectTask`, `Modules\Production\Models\WorkOrderTask`).
- `App\Services\EventNotifier` for any other business event. It takes a
  plain recipient array (`email`, `name`, `user_id`) and an event payload
  (`subject`, `heading`, `lines`, `view_url`) and sends a branded email
  (always, when an address is known) plus an in-app bell notification (only
  when `user_id` is known).

Only skip the notification half when there is genuinely no resolvable
recipient (the table has no requester/owner/supervisor column to notify) -
don't invent a broadcast-to-everyone-with-permission-X mechanism without
checking with the user first, since that's a real UX/noise decision, not a
mechanical one. Audit logging has no such exception - it's always possible
and always expected.

See `App\Http\Controllers\BaseController::audit()`, `App\Services\TaskNotifier`,
and `App\Services\EventNotifier` as the canonical examples to copy.
