<?php

namespace Modules\Inventory\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Modules\Inventory\Services\InventoryFlushService;

class InventoryFlushController extends Controller
{
    private function blockedInProduction(): bool
    {
        return app()->environment('production') && !config('inventory.allow_flush_in_production', false);
    }

    public function index(InventoryFlushService $service)
    {
        if ($this->blockedInProduction()) {
            abort(403, 'Inventory flush is disabled in production.');
        }

        return view('inventory.flush.index', [
            'modes'       => InventoryFlushService::MODES,
            'modeLabels'  => InventoryFlushService::MODE_LABELS,
            'modeDescs'   => InventoryFlushService::MODE_DESCRIPTIONS,
            'isProduction' => app()->environment('production'),
        ]);
    }

    public function preview(Request $request, InventoryFlushService $service)
    {
        $data = $request->validate([
            'mode' => ['required', 'string', 'in:' . implode(',', InventoryFlushService::MODES)],
        ]);

        return response()->json($service->plan($data['mode']));
    }

    public function flush(Request $request, InventoryFlushService $service)
    {
        if ($this->blockedInProduction()) {
            abort(403, 'Inventory flush is disabled in production.');
        }

        $isProduction = app()->environment('production');

        $data = $request->validate([
            'mode'                 => ['required', 'string', 'in:' . implode(',', InventoryFlushService::MODES)],
            'confirm_word'         => 'required|string',
            'password'             => 'required|string',
            'backup_confirmed'     => 'required|accepted',
            'production_confirmed' => $isProduction ? 'required|accepted' : 'nullable',
            'dry_run'              => 'nullable|boolean',
        ]);

        if (trim($data['confirm_word']) !== 'FLUSH INVENTORY') {
            return back()->with('error', 'Confirmation phrase must be exactly "FLUSH INVENTORY".')->withInput();
        }

        $user = Auth::user();
        if (!$user || !Hash::check($data['password'], $user->password)) {
            return back()->with('error', 'Password confirmation failed.')->withInput();
        }

        $mode = $data['mode'];
        $plan = $service->plan($mode);
        $dryRun = (bool) $request->boolean('dry_run');

        if ($dryRun) {
            $this->logAudit($user->id, 'flush.preview', "Dry-run inventory flush preview (mode: {$mode})", [
                'mode' => $mode,
                'plan' => $plan,
            ]);

            return back()->with('ok', 'Dry-run complete. No data was deleted.');
        }

        try {
            DB::transaction(function () use ($service, $mode) {
                $service->run($mode);
            });
        } catch (\Throwable $e) {
            return back()->with('error', 'Flush failed: ' . $e->getMessage());
        }

        try {
            $this->logAudit($user->id, 'flush', "Inventory flushed (mode: {$mode})", [
                'mode' => $mode,
                'plan_before' => $plan,
            ]);
        } catch (\Throwable $e) {
            // Don't fail the request if audit logging fails
        }

        return back()->with('ok', "Inventory flushed successfully (mode: {$mode}).");
    }

    private function logAudit(int $userId, string $action, string $description, array $meta = []): void
    {
        AuditLog::create([
            'user_id'     => $userId,
            'module'      => 'inventory',
            'action'      => $action,
            'description' => $description,
            'route'       => request()->route()?->getName(),
            'url'         => request()->fullUrl(),
            'method'      => request()->method(),
            'ip'          => request()->ip(),
            'user_agent'  => request()->userAgent(),
            'meta'        => $meta,
        ]);
    }
}
