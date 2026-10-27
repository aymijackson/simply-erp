<?php

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;

if (! function_exists('canAccessModule')) {
    function canAccessModule(string $moduleSlug): bool
    {
        $user = Auth::user();
        if (! $user) return false;

        // If Super Admin should see everything (optional)
        if (method_exists($user, 'hasRole') && $user->hasRole('Super Admin')) {
            return true;
        }

        // role_has_modules table: role_id, module_id
        return DB::table('role_has_modules')
            ->join('modules', 'modules.id', '=', 'role_has_modules.module_id')
            ->where('modules.slug', $moduleSlug)
            ->whereIn('role_has_modules.role_id', $user->roles()->pluck('id'))
            ->exists();
    }
}

if (! function_exists('pdf_company_branding')) {
    /**
     * Company name/contact/logo for the currently authenticated user's
     * company, in the shape every PDF template expects. Falls back to
     * app-level config when there's no authenticated user/company (e.g. a
     * queued job) or no logo has been uploaded.
     */
    function pdf_company_branding(): array
    {
        $company = auth()->user()?->company;

        return [
            'name'                 => $company->name ?? config('app.name'),
            'address'              => $company->address ?? config('app.company_address'),
            'phone'                => $company->phone ?? config('app.company_phone'),
            'email'                => $company->email ?? config('app.company_email'),
            'logo_data_uri'        => $company?->logo_data_uri,
            'logo_path'            => $company->logo_path ?? null,
            'website'              => $company->website ?? null,
            'rc_number'            => $company->rc_number ?? null,
            'tagline'              => $company->tagline ?? null,
            'bank_name'            => $company->bank_name ?? null,
            'bank_account_name'    => $company->bank_account_name ?? null,
            'bank_account_number'  => $company->bank_account_number ?? null,
        ];
    }
}

if (! function_exists('user_company_ids')) {
    /**
     * Full set of company IDs a user is allowed to see: their home
     * company (users.company_id) plus any companies granted via the
     * company_user pivot. Assigning additional companies only ever adds
     * access - the home company is always included.
     */
    function user_company_ids(?\App\Models\User $user = null): array
    {
        $user = $user ?: auth()->user();
        if (! $user) {
            return [];
        }

        $ids = $user->companies()->pluck('companies.id')->all();
        if ($user->company_id) {
            $ids[] = $user->company_id;
        }

        return array_values(array_unique($ids));
    }
}

if (! function_exists('user_in_companies_rule')) {
    /**
     * Rule::exists('users','id') variant for assignee/supervisor-style
     * validation that also matches candidates granted a company only via
     * the company_user pivot, not just their home company_id column - the
     * validation-side counterpart to User::scopeInCompanies(). Plain
     * ->whereIn('company_id', $ids) silently rejected anyone whose company
     * access came only from the pivot.
     */
    function user_in_companies_rule(array $companyIds): \Illuminate\Validation\Rules\Exists
    {
        return \Illuminate\Validation\Rule::exists('users', 'id')->where(function ($q) use ($companyIds) {
            $q->where(function ($w) use ($companyIds) {
                $w->whereIn('company_id', $companyIds)
                  ->orWhereIn('id', function ($sub) use ($companyIds) {
                      $sub->select('user_id')->from('company_user')->whereIn('company_id', $companyIds);
                  });
            });
        });
    }
}

if (! function_exists('current_company_ids')) {
    /**
     * Company IDs the CURRENT request should scope data to: the single
     * company picked via the topbar switcher (session('current_company_id')),
     * or - when no selection is active ("All Companies") - every company the
     * user has visibility into. This is the replacement for the old
     * `auth()->user()->company_id ?? 1` pattern in list/query scoping:
     * `->whereIn('company_id', current_company_ids())`.
     */
    function current_company_ids(): array
    {
        $allowed = user_company_ids();
        $selected = session('current_company_id');

        if ($selected && in_array((int) $selected, $allowed, true)) {
            return [(int) $selected];
        }

        return $allowed;
    }
}

if (! function_exists('current_company_id')) {
    /**
     * Single company ID to write a NEW record into: the session-selected
     * company if one is active, else the user's home company. Replacement
     * for the old `auth()->user()->company_id ?? 1` pattern in store()
     * actions that need exactly one company to assign.
     */
    function current_company_id(): ?int
    {
        $selected = session('current_company_id');
        $user = auth()->user();

        if ($selected && in_array((int) $selected, user_company_ids(), true)) {
            return (int) $selected;
        }

        return $user->company_id ?? null;
    }
}

if (! function_exists('visible_project_ids')) {
    /**
     * Null means "no restriction" - callers should skip filtering entirely
     * rather than treating null as an empty list. Only users whose role
     * carries `projects.projects.view.assigned-only` get restricted to
     * projects they manage or are an explicit member of; every other role
     * is unaffected (this permission is opt-in per role, granted nowhere
     * by default).
     */
    function visible_project_ids(): ?array
    {
        $user = auth()->user();

        if (! $user || ! $user->can('projects.projects.view.assigned-only')) {
            return null;
        }

        return \Modules\Projects\Models\Project::visibleToCompanies(current_company_ids())
            ->where(fn ($q) => $q->where('project_manager_id', $user->id)
                ->orWhereHas('members', fn ($m) => $m->where('user_id', $user->id)))
            ->pluck('id')
            ->all();
    }
}

if (! function_exists('current_employee')) {
    /**
     * The HRM Employee record linked to the current auth user, via
     * employees.user_id. Several modules (Production's WorkOrderTask
     * assignees, CRM's Lead/Opportunity/Activity/SupportTicket owners) key
     * "mine" off an Employee id rather than a User id - this is the single
     * place that resolves that link, instead of re-querying it per module.
     * Returns null for a user with no linked Employee record (most non-
     * operational roles never get one), and callers must treat that as
     * "nothing is mine here", not an error.
     */
    function current_employee(): ?\Modules\HRM\Models\Employee
    {
        $user = auth()->user();
        if (! $user) {
            return null;
        }

        return \Modules\HRM\Models\Employee::where('user_id', $user->id)->first();
    }
}

if (! function_exists('audit_log')) {
    function audit_log(string $module, string $action, ?string $description = null, ?Model $subject = null, array $meta = []): ?AuditLog
    {
        $user = auth()->user();

        if ($user) {
            return $user->audit($module, $action, $description, $subject, $meta);
        }

        // optional: if you want guest logs too
        return AuditLog::create([
            'user_id'      => null,
            'module'       => $module,
            'action'       => $action,
            'description'  => $description,
            'subject_type' => $subject ? get_class($subject) : null,
            'subject_id'   => $subject?->getKey(),
            'route'        => optional(request()->route())->getName(),
            'url'          => request()->fullUrl(),
            'method'       => request()->method(),
            'ip'           => request()->ip(),
            'user_agent'   => substr((string) request()->userAgent(), 0, 500),
            'meta'         => $meta,
        ]);
    }
}
