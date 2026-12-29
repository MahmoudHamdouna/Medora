<?php

namespace App\Http\Middleware;

use App\Enums\Role;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'auth' => ['user' => $request->user()?->only('id', 'name', 'email', 'role', 'email_verified_at')],
            'unread_count' => fn () => $request->user()?->visitAlerts()->whereNull('read_at')->count() ?? 0,
            'doctor_approved' => $request->user()?->role === Role::DOCTOR && $request->user()->doctor?->isApproved(),
            'portfolio' => (bool) config('app.portfolio'),
            'registrationReady' => ! config('app.portfolio') || app(\App\Services\AccountMail::class)->available(),
            'security' => ['current_route' => $request->route()?->getName()],
            'account_status' => $request->session()->get('account_status'),
            'flash' => ['success' => $request->session()->get('success')],
        ];
    }
}
