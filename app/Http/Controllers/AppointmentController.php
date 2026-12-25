<?php

namespace App\Http\Controllers;

use App\Enums\AppointmentStatus;
use App\Enums\Role;
use App\Models\Doctor;
use App\Services\DoctorSchedule;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class AppointmentController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        abort_unless(in_array($user->role, [Role::DOCTOR, Role::PATIENT], true), 403);
        $doctor = $user->role === Role::DOCTOR;
        $profile = $doctor ? $user->doctor : $user->patient;
        abort_unless($profile, 403);

        if ($doctor && ! $profile->isApproved()) {
            return to_route('verification.show');
        }

        if ($doctor) {
            $practices = $profile->practices()->with(['clinic', 'workingHours'])->get();
            $visits = $profile->appointments()
                ->select(['id', 'patient_id', 'clinic_id', 'starts_at', 'finishes_at', 'checked_in_at', 'status'])
                ->withExists('clinicalRecord')
                ->with(['patient:id,user_id', 'patient.user:id,name', 'clinic:id,name,city'])
                ->orderBy('starts_at')->orderBy('id')->get();

            Inertia::encryptHistory();

            return Inertia::render('appointments/doctor', [
                'schedules' => $practices->isEmpty() ? [DoctorSchedule::settings($profile, null)] : $practices->map(fn ($p) => DoctorSchedule::settings($profile, $p)),
                'leaves' => $profile->leaves()->where('ends_at', '>', now())->orderBy('starts_at')->get()->map(fn ($l) => ['id' => $l->id, 'from' => $l->starts_at->toDateString(), 'until' => $l->ends_at->subDay()->toDateString()]),
                'today' => today()->toDateString(),
                'visits' => $visits->map(fn ($visit) => [
                    'id' => $visit->id,
                    'arrived' => (bool) $visit->checked_in_at,
                    'documented' => $visit->clinical_record_exists,
                    'patient' => $visit->patient->user->name,
                    'clinic_id' => $visit->clinic_id,
                    'clinic' => $visit->clinic?->name,
                    'city' => $visit->clinic?->city,
                    'status' => $visit->status->value,
                    'date' => $visit->starts_at->toDateString(),
                    'time' => $visit->starts_at->format('H:i'),
                    'end' => ($visit->finishes_at ?? $visit->starts_at->copy()->addMinutes(30))->format('H:i'),
                    'start' => $visit->starts_at->timestamp,
                ]),
            ])->toResponse($request)->header('Cache-Control', 'private, no-store');
        }

        Inertia::encryptHistory();

        return Inertia::render('appointments/index', [
            'appointments' => $profile->appointments()
                ->select(['id', 'doctor_id', 'clinic_id', 'starts_at', 'finishes_at', 'status', 'checked_in_at', 'shared_at'])
                ->with(['doctor:id,user_id,speciality', 'doctor.user:id,name'])
                ->with('clinic:id,name,city,address')
                ->orderBy('starts_at')->get(),
            'available_doctors' => Doctor::approved()->whereIn('id', $profile->appointments()->select('doctor_id'))->get(['id']),
            'is_doctor' => false,
        ])->toResponse($request)->header('Cache-Control', 'private, no-store');
    }

    public function booking(Request $request, ?int $id = null)
    {
        $user = $request->user();
        abort_unless($user->role === Role::PATIENT && $user->patient, 403);
        $visit = $id !== null ? $user->patient->appointments()->where('status', 'scheduled')->whereNull('checked_in_at')->where('starts_at', '>', now())->findOrFail($id) : null;
        $doctorId = $visit?->doctor_id ?? $request->integer('doctor');

        return Inertia::render('appointments/booking', [
            'doctor' => $doctorId ? Doctor::forDirectory()->findOrFail($doctorId) : null,
            'available_doctors' => $doctorId ? [] : Doctor::forDirectory()->get(),
            'visit' => $visit?->only('id', 'starts_at', 'clinic_id'),
            'minimum' => today()->addDay()->toDateString(),
        ]);
    }

    public function store(Request $request)
    {
        $user = $request->user();
        abort_unless($user->role === Role::PATIENT && $user->patient, 403);
        $data = $request->validate([
            'clinic_id' => 'nullable|integer',
            'doctor_id' => 'required|integer|exists:doctors,id',
            'date' => 'required|date_format:Y-m-d|after:today',
            'time' => 'required|date_format:H:i',
        ]);
        DB::transaction(function () use ($user, $data) {
            $user->patient->appointments()->create([
                'clinic_id' => $data['clinic_id'] ?? null,
                'doctor_id' => $data['doctor_id'],
                'starts_at' => $data['date'].' '.$data['time'],
                'status' => AppointmentStatus::SCHEDULED,
            ]);
        }, 3);

        return to_route('appointments.index')->with('success', 'booked');
    }

    private function change(Request $request, int $id, bool $cancel)
    {
        $user = $request->user();
        abort_unless($user->role === Role::PATIENT && $user->patient, 403);
        $data = $request->validate(['expected' => 'required|integer'] + ($cancel ? [] : [
            'clinic_id' => 'nullable|integer', 'date' => 'required|date_format:Y-m-d|after:today', 'time' => 'required|date_format:H:i',
        ]));
        $visits = $user->patient->appointments();
        $doctorId = (clone $visits)->findOrFail($id)->doctor_id;
        DB::transaction(function () use ($visits, $id, $data, $cancel, $doctorId) {
            Doctor::lockForUpdate()->findOrFail($doctorId);
            $visit = $visits->where('doctor_id', $doctorId)->lockForUpdate()->findOrFail($id);
            if ($visit->status !== AppointmentStatus::SCHEDULED || $visit->checked_in_at || ! $visit->starts_at->isFuture() || $visit->starts_at->timestamp !== (int) $data['expected']) {
                throw ValidationException::withMessages(['expected' => 'Visit changed. Refresh and try again.']);
            }
            if ($cancel) {
                $visit->update(['status' => AppointmentStatus::CANCELLED]);

                return;
            }
            $visit->fill(['clinic_id' => $data['clinic_id'] ?? null, 'starts_at' => $data['date'].' '.$data['time']]);
            if (! $visit->isDirty(['starts_at', 'clinic_id'])) {
                throw ValidationException::withMessages(['time' => 'Choose a different time.']);
            }
            $visit->save();
        }, 3);

        return to_route('appointments.index')->with('success', $cancel ? 'cancelled' : 'rescheduled');
    }

    public function reschedule(Request $request, int $id)
    {
        return $this->change($request, $id, false);
    }

    public function cancel(Request $request, int $id)
    {
        return $this->change($request, $id, true);
    }
}
