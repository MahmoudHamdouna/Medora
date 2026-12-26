<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class ProfileController extends Controller
{
    public function show(Request $request)
    {
        $user = $request->user()->load(['doctor', 'patient']);

        Inertia::encryptHistory();

        return Inertia::render('profile/show', [
            'user' => $user,
            'credentials_locked' => $user->role === Role::DOCTOR && $user->doctor?->credentialsLocked(),
        ])->toResponse($request)->header('Cache-Control', 'private, no-store');
    }

    public function update(Request $request)
    {
        $user = auth()->user();

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:users,email,'.$user->id,
            'gender' => 'required|in:male,female',
            // Doctor specific fields
            'speciality' => $user->role === Role::DOCTOR ? 'required|string' : 'nullable',
            'qualification' => $user->role === Role::DOCTOR ? 'required|string' : 'nullable',
            // Patient specific fields
            'medical_history' => $user->role === Role::PATIENT ? 'nullable|string' : 'nullable',
            'allergies' => $user->role === Role::PATIENT ? 'nullable|string' : 'nullable',
            'current_medications' => $user->role === Role::PATIENT ? 'nullable|string' : 'nullable',
        ]);

        $changingEmail = $validated['email'] !== $user->email;
        if ($changingEmail) {
            $request->validate(['current_password' => 'required|current_password']);
        }

        DB::transaction(function () use ($user, $validated) {
            if ($user->role === Role::DOCTOR) {
                $doctor = $user->doctor()->lockForUpdate()->firstOrFail();
                if ($doctor->credentialsLocked() && ($user->name !== $validated['name'] || $doctor->speciality !== $validated['speciality'] || $doctor->qualification !== $validated['qualification'])) {
                    throw ValidationException::withMessages(['credentials' => 'Contact the administration to update reviewed credentials.']);
                }
            }
            $user->update([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'gender' => $validated['gender'],
            ]);

            if ($user->role === Role::DOCTOR && $user->doctor) {
                $user->doctor->update([
                    'speciality' => $validated['speciality'],
                    'qualification' => $validated['qualification'],
                ]);
            }

            if ($user->role === Role::PATIENT && $user->patient) {
                $user->patient->update([
                    'medical_history' => $validated['medical_history'] ?? null,
                    'allergies' => $validated['allergies'] ?? null,
                    'current_medications' => $validated['current_medications'] ?? null,
                ]);
            }
        });

        if ($changingEmail) {
            $sent = app(\App\Services\AccountMail::class)->sendCode($user);

            return to_route('verification.notice')->with('account_status', $sent ? 'sent' : 'unavailable');
        }

        return back()->with('success', 'Profile updated successfully');
    }
}
