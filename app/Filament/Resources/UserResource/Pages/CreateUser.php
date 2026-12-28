<?php

namespace App\Filament\Resources\UserResource\Pages;

use App\Enums\Role;
use App\Filament\Resources\UserResource;
use App\Models\User;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;

class CreateUser extends CreateRecord
{
    protected static string $resource = UserResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        if ($data['role'] === Role::STAFF->value) {
            $data['password'] = \Illuminate\Support\Str::random(48);
        }
        $user = User::create(Arr::only($data, ['name', 'email', 'password', 'role', 'gender']));
        if ($user->role === Role::PATIENT) {
            $user->patient()->create();
        } elseif ($user->role === Role::DOCTOR) {
            $user->doctor()->create(Arr::only($data, ['speciality', 'qualification']));
        }

        return $user;
    }

    protected function afterCreate(): void
    {
        $record = $this->getRecord();
        if ($record->role === Role::STAFF) {
            \Illuminate\Support\Facades\DB::afterCommit(fn () => self::sendInvitation($record));
        }
    }

    public static function sendInvitation(User $user): void
    {
        abort_unless($user->role === Role::STAFF && ! $user->hasVerifiedEmail(), 403);
        $sent = app(\App\Services\AccountMail::class)->sendLink($user->email);
        $ar = app()->isLocale('ar');
        $notice = \Filament\Notifications\Notification::make();
        if ($sent) {
            $notice->success()->title($ar ? 'أُرسلت دعوة تفعيل الحساب' : 'Activation invitation sent');
        } else {
            $notice->warning()->title($ar ? 'تعذّر إرسال الدعوة. تحقّق من البريد وأعد المحاولة بعد دقيقة.' : 'Invitation unavailable. Check email settings and retry in one minute.');
        }
        $notice->send();
    }
}
