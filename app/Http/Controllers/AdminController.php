<?php

namespace App\Http\Controllers;

use App\Models\Module;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use DataTables;

class AdminController extends Controller
{
    public function profile()
    {
        $user = auth()->user();

        $sessions = DB::table('sessions')
            ->where('user_id', $user->id)
            ->orderByDesc('last_activity')
            ->get()
            ->map(fn ($row) => [
                'id'            => $row->id,
                'is_current'    => $row->id === session()->getId(),
                'ip_address'    => $row->ip_address,
                'device'        => $this->describeUserAgent($row->user_agent),
                'last_activity' => \Carbon\Carbon::createFromTimestamp($row->last_activity),
            ]);

        return view('profile.index', compact('user', 'sessions'));
    }

    /**
     * Logs this account out of one other session/device - deleting its
     * row from the `sessions` table (SESSION_DRIVER=database here) is
     * enough to force it to re-authenticate on its next request, since
     * Laravel can no longer find a session matching that id.
     */
    public function destroySession(Request $request, string $id)
    {
        abort_if($id === session()->getId(), 422, "You can't log out your own current session from here - use Logout instead.");

        $deleted = DB::table('sessions')->where('id', $id)->where('user_id', auth()->id())->delete();
        abort_unless($deleted, 404);

        auth()->user()->audit('profile.sessions', 'logged_out_device', 'Logged out a device from another session.', null, ['session_id' => $id]);

        return back()->with('success', 'That device has been logged out.');
    }

    /** Logs this account out everywhere except the browser making this request. */
    public function destroyOtherSessions(Request $request)
    {
        $count = DB::table('sessions')
            ->where('user_id', auth()->id())
            ->where('id', '!=', session()->getId())
            ->delete();

        auth()->user()->audit('profile.sessions', 'logged_out_other_devices', "Logged out {$count} other device(s).", null, ['count' => $count]);

        return back()->with('success', $count ? "Logged out {$count} other device(s)." : 'No other active sessions.');
    }

    /** Best-effort, dependency-free OS/browser label from a raw user agent string. */
    private function describeUserAgent(?string $userAgent): string
    {
        if (!$userAgent) {
            return 'Unknown device';
        }

        $os = match (true) {
            str_contains($userAgent, 'Windows') => 'Windows',
            str_contains($userAgent, 'Mac OS X') => 'Mac',
            str_contains($userAgent, 'Android') => 'Android',
            str_contains($userAgent, 'iPhone'), str_contains($userAgent, 'iPad') => 'iOS',
            str_contains($userAgent, 'Linux') => 'Linux',
            default => 'Unknown OS',
        };

        $browser = match (true) {
            str_contains($userAgent, 'Edg/') => 'Edge',
            str_contains($userAgent, 'Chrome/') => 'Chrome',
            str_contains($userAgent, 'Firefox/') => 'Firefox',
            str_contains($userAgent, 'Safari/') && !str_contains($userAgent, 'Chrome/') => 'Safari',
            default => 'Unknown browser',
        };

        return "{$os} · {$browser}";
    }

    /**
     * Self-service password change - requires the current password,
     * then logs out every OTHER session (same as destroyOtherSessions())
     * since a changed password is the standard reason to do that, but
     * keeps this browser signed in rather than forcing an immediate
     * re-login.
     */
    public function updatePassword(Request $request)
    {
        $data = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password'          => ['required', 'string', 'min:6', 'confirmed'],
        ]);

        $user = auth()->user();
        $user->update(['password' => Hash::make($data['password'])]);

        $count = DB::table('sessions')
            ->where('user_id', $user->id)
            ->where('id', '!=', session()->getId())
            ->delete();

        $user->audit('profile.password', 'changed', "Changed own password (logged out {$count} other device(s)).", null, ['other_sessions_cleared' => $count]);

        return back()->with('success', 'Password updated.'.($count ? " Logged out {$count} other device(s)." : ''));
    }

    /**
     * Partial update of the current user's own appearance preference.
     * Only touches whichever field(s) are present in the request, so the
     * topbar quick-toggle can send just theme_mode without clobbering a
     * previously-chosen accent/sidebar style.
     */
    public function updateTheme(Request $request)
    {
        $data = $request->validate([
            'theme_mode'    => ['sometimes', 'nullable', 'in:light,dark'],
            'theme_accent'  => ['sometimes', 'nullable', 'in:indigo,emerald,sky,rose,amber,slate'],
            'theme_sidebar' => ['sometimes', 'nullable', 'in:dark,light'],
        ]);

        auth()->user()->update($data);

        return response()->json(['message' => 'Appearance updated.']);
    }
}
