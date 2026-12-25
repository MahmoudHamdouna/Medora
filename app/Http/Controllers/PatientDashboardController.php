<?php

namespace App\Http\Controllers;

use App\Enums\AppointmentStatus;
use App\Enums\Role;
use App\Models\ClinicalRecord;
use Illuminate\Http\Request;
use Inertia\Inertia;

final class PatientDashboardController extends Controller
{
    public function __invoke(Request $request)
    {
        $user = $request->user();
        abort_unless($user->role === Role::PATIENT && $user->patient, 403);

        $patient = $user->patient;
        $next = $patient->appointments()
            ->where('status', AppointmentStatus::SCHEDULED)
            ->where(fn ($query) => $query->where('starts_at', '>', now())
                ->orWhere(fn ($waiting) => $waiting->whereNotNull('checked_in_at')->where('starts_at', '>=', today())))
            ->with(['doctor:id,user_id,speciality', 'doctor.user:id,name', 'clinic:id,name,city,address'])
            ->orderBy('starts_at')->orderBy('id')
            ->first(['doctor_id', 'clinic_id', 'starts_at', 'checked_in_at']);

        $report = ClinicalRecord::where('patient_id', $patient->id)->whereNotNull('published_at')
            ->latest('published_at')->latest('id')->first(['content'])?->content;

        Inertia::encryptHistory();

        return Inertia::render('patients/index', [
            'nextVisit' => $next ? [
                'doctor' => $next->doctor->user->name,
                'arrived' => (bool) $next->checked_in_at,
                'speciality' => $next->doctor->speciality,
                'starts_at' => $next->starts_at,
                'clinic' => $next->clinic?->only('name', 'city', 'address'),
            ] : null,
            'lastReport' => $report ? [
                'doctor' => $report['doctor'],
                'date' => $report['date'],
            ] : null,
            'updates' => $user->visitAlerts()->latest('id')->limit(3)
                ->get(['id', 'counterpart', 'event', 'starts_at', 'read_at']),
        ])->toResponse($request)->header('Cache-Control', 'private, no-store');
    }
}
