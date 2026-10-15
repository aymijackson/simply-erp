<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keeps session('current_company_id') - the single-company selection made
 * via the topbar switcher - valid for the logged-in user on every request.
 * Clears it back to "All Companies" if it no longer matches a company the
 * user has visibility into (e.g. an admin revoked access mid-session).
 */
class SetCurrentCompany
{
    public function handle(Request $request, Closure $next): Response
    {
        if (Auth::check()) {
            $selected = session('current_company_id');

            if ($selected && ! in_array((int) $selected, user_company_ids(), true)) {
                session()->forget('current_company_id');
            }
        }

        return $next($request);
    }
}
