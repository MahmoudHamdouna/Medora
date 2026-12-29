<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class PortfolioSeeder extends Seeder
{
    public function run(): void
    {
        if (! config('app.portfolio') || ! app()->environment('production', 'testing')) {
            throw new RuntimeException('Portfolio setup requires an isolated portfolio database.');
        }

        DB::transaction(function () {
            // Never promote an existing login, restore deleted users or overwrite changes.
            if (User::exists() || Organization::exists()) {
                return;
            }

            $owner = config('app.portfolio_admin');
            if (! filter_var($owner, FILTER_VALIDATE_EMAIL)) {
                throw new RuntimeException('Configure the portfolio administrator email before first startup.');
            }
            User::create([
                'name' => 'Medora', 'role' => Role::ADMIN, 'email' => $owner,
                'gender' => 'male', 'password' => Str::random(60),
            ]);

            $org = Organization::create(['name' => 'Medora Demo']);
            $clinics = [
                $org->clinics()->create(['name' => 'عيادات الندى', 'city' => 'غزة']),
                $org->clinics()->create(['name' => 'عيادات بلسم', 'city' => 'رام الله']),
            ];

            $profiles = [
                ['ليلى عادل', 'cardiologist', 'أمراض القلب والأوعية الدموية'],
                ['باسل خليل', 'dermatologist', 'الأمراض الجلدية'],
                ['دانا يوسف', 'pediatrician', 'طب الأطفال وحديثي الولادة'],
                ['رامي ناصر', 'orthopedic', 'جراحة العظام والمفاصل'],
                ['سما يونس', 'neurologist', 'أمراض الأعصاب'],
                ['طارق سامر', 'ophthalmologist', 'طب وجراحة العيون'],
                ['لينا فؤاد', 'gynecologist', 'النساء والتوليد'],
                ['نديم سالم', 'psychiatrist', 'الطب النفسي'],
                ['رغد سليم', 'oncologist', 'طب الأورام'],
                ['سليم فارس', 'anesthesiologist', 'التخدير والعناية المركزة'],
            ];

            foreach ($profiles as $i => [$name, $speciality, $field]) {
                $user = User::create([
                    'name' => $name, 'role' => Role::DOCTOR, 'gender' => $i % 2 ? 'male' : 'female',
                    'email' => $speciality.'@demo.medora.test', 'password' => Str::random(60),
                ]);
                $user->forceFill(['email_verified_at' => now()])->save();
                $qualification = $field.' · ملف تجريبي / Demo profile';
                $doctor = $user->doctor()->create(compact('speciality', 'qualification'));
                $doctor->applications()->create(compact('name', 'speciality', 'qualification') + [
                    'legacy' => true, 'status' => 'approved',
                ]);
                $doctor->practices()->create(['clinic_id' => $clinics[$i % 2]->id, 'duration_minutes' => 30]);
            }
        });
    }
}
