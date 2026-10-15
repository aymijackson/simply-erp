<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

/**
 * Backs the topbar company switcher: sets or clears
 * session('current_company_id'), the single-company view selection that
 * current_company_ids()/current_company_id() (app/Support/helpers.php)
 * resolve against. Passing no company_id (or one the user can't see)
 * switches back to "All Companies".
 */
class CompanyContextController extends Controller
{
    public function switch(Request $request)
    {
        $data = $request->validate([
            'company_id' => ['nullable', 'integer'],
        ]);

        $companyId = $data['company_id'] ?? null;
        $allowed = user_company_ids();

        if ($companyId && in_array((int) $companyId, $allowed, true)) {
            session(['current_company_id' => (int) $companyId]);
        } else {
            session()->forget('current_company_id');
        }

        return back();
    }
}
