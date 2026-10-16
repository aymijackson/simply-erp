<?php

namespace App\Http\Controllers;

/**
 * Laravel 11's default skeleton generates this class with no parent, which
 * drops the legacy $this->middleware(...) constructor helper that a lot of
 * this app's controllers (and Modules\*\Http\Controllers\*, many of which
 * import this same class) rely on for permission gating. Extending the
 * framework's own Illuminate\Routing\Controller restores middleware()/
 * getMiddleware() for every controller built on this base, without
 * reintroducing the old AuthorizesRequests/ValidatesRequests/DispatchesJobs
 * trait bundle Laravel 11 deliberately dropped.
 */
abstract class Controller extends \Illuminate\Routing\Controller
{
    //
}
