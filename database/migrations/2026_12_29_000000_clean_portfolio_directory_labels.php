<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        if (! config('app.portfolio')) {
            return;
        }

        // Only correct the original seeded directory and its matching legacy snapshots.
        $suffix = ' · ملف تجريبي / Demo profile';
        $profiles = DB::table('doctors as d')
            ->join('users as u', 'u.id', '=', 'd.user_id')
            ->join('doctor_applications as a', 'a.doctor_id', '=', 'd.id')
            ->where('u.email', 'like', '%@demo.medora.test')
            ->where('a.legacy', true)->where('a.status', 'approved')
            ->whereColumn('a.qualification', 'd.qualification')
            ->where('d.qualification', 'like', '%'.$suffix)
            ->get(['d.id', 'd.speciality', 'd.qualification', 'u.email', 'a.id as application_id']);

        foreach ($profiles as $profile) {
            if ($profile->email !== $profile->speciality.'@demo.medora.test') {
                continue;
            }

            $values = ['qualification' => Str::beforeLast($profile->qualification, $suffix)];
            DB::table('doctors')->where('id', $profile->id)->update($values);
            DB::table('doctor_applications')->where('id', $profile->application_id)->update($values);
        }

        DB::table('organizations')->where('name', 'Medora Demo')
            ->whereIn('id', DB::table('clinics')->whereIn('name', ['عيادات الندى', 'عيادات بلسم'])->select('organization_id'))
            ->update(['name' => 'Medora']);
    }

    public function down(): void
    {
        // Do not reintroduce obsolete copy into profiles that may have since been edited.
    }
};
