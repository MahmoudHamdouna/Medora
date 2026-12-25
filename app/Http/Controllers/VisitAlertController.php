<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\Request;
use Inertia\Inertia;

final class VisitAlertController extends Controller
{
    private function alerts(Request $request): HasMany
    {
        $user = $request->user();
        abort_unless(in_array($user->role, [Role::PATIENT, Role::DOCTOR], true), 403);

        return $user->visitAlerts();
    }

    public function index(Request $request)
    {
        $alerts = $this->alerts($request)->latest('id')->simplePaginate(15, [
            'id', 'event', 'counterpart', 'clinic', 'starts_at', 'previous_at', 'read_at', 'created_at',
        ]);

        Inertia::encryptHistory();

        return Inertia::render('notifications/index', ['alerts' => $alerts])
            ->toResponse($request)->header('Cache-Control', 'private, no-store');
    }

    public function unread(Request $request)
    {
        return response()->json(['count' => $this->alerts($request)->whereNull('read_at')->count()])
            ->header('Cache-Control', 'private, no-store');
    }

    public function read(Request $request, ?int $id = null)
    {
        $alerts = $this->alerts($request);
        if ($id !== null) {
            $alerts->whereKey($id);
            abort_unless($alerts->exists(), 404);
        }
        $alerts->whereNull('read_at')->update(['read_at' => now()]);

        return back();
    }
}
