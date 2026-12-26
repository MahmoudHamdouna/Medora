<?php

namespace App\Filament\Resources;

use App\Enums\Role;
use App\Filament\Resources\UserResource\Pages;
use App\Models\ClinicMembership;
use App\Models\User;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-users';

    protected static ?int $navigationSort = 1;

    public static function getModelLabel(): string
    {
        return __('admin.user');
    }

    public static function getPluralModelLabel(): string
    {
        return __('admin.users');
    }

    public static function canDelete(Model $record): bool
    {
        // Doctor and patient profiles retain appointment history. Suspend assigned staff per branch.
        return parent::canDelete($record)
            && ! $record->is(auth()->user())
            && ! in_array($record->role, [Role::DOCTOR, Role::PATIENT], true)
            && ! ClinicMembership::where('user_id', $record->id)->exists();
    }

    public static function form(Schema $form): Schema
    {
        return $form
            ->schema([
                Section::make(__('admin.general'))
                    ->schema([
                        TextInput::make('name')->label(__('admin.name'))->maxLength(255)->required(),
                        TextInput::make('email')->label(__('admin.email'))->maxLength(255)->email()->unique(ignoreRecord: true)->required(),
                        Select::make('gender')->label(__('admin.gender'))
                            ->options(['male' => __('admin.male'), 'female' => __('admin.female')])
                            ->required(),
                        Select::make('role')->label(__('admin.role'))
                            ->live()
                            ->disabled(fn ($operation) => $operation !== 'create')
                            ->options(Role::options())
                            ->required(),
                        TextInput::make('password')->label(__('admin.password'))
                            ->password()->visible(fn (callable $get, $operation) => $operation === 'create' && $get('role') !== Role::STAFF->value)
                            ->required(fn (callable $get, $operation) => $operation === 'create' && $get('role') !== Role::STAFF->value)->minLength(8)->dehydrated(fn ($state) => filled($state))->afterStateHydrated(fn ($component) => $component->state(null)),
                    ])
                    ->columns(['xl' => 2]),

                Section::make(__('admin.more'))
                    ->schema([
                        // Doctor
                        Textarea::make('qualification')->label(__('admin.qualification'))
                            ->formatStateUsing(fn (?User $record) => $record ? $record->doctor?->qualification : '')
                            ->visible(fn (callable $get) => $get('role') === Role::DOCTOR->value),
                        Select::make('speciality')->label(__('admin.speciality'))
                            ->formatStateUsing(fn (?User $record) => $record ? str_replace('orthopedic Surgeon', 'orthopedic', $record->doctor?->speciality ?? '') : '')
                            ->options(static::getDoctorSpecialityOptions())
                            ->visible(fn (callable $get) => $get('role') === Role::DOCTOR->value),
                    ])
                    ->columns(['xl' => 2])
                    ->hidden(fn (callable $get, $operation) => $get('role') !== Role::DOCTOR->value),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->stackedOnMobile()
            ->columns([
                TextColumn::make('name')->label(__('admin.name'))
                    ->sortable()
                    ->searchable(),
                TextColumn::make('email')->label(__('admin.email'))
                    ->searchable(),
                TextColumn::make('role')->label(__('admin.role'))->badge()
                    ->color(fn (User $record) => $record->role->toFilamentBadgeColor())
                    ->formatStateUsing(fn (Role $state) => __('admin.'.$state->value)),
                TextColumn::make('gender')->label(__('admin.gender'))
                    ->sortable()
                    ->formatStateUsing(fn ($state) => __('admin.'.$state)),
                TextColumn::make('created_at')->label(__('admin.created_at'))
                    ->dateTime('d/m/Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('updated_at')->label(__('admin.updated_at'))
                    ->dateTime('d/m/Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('role')->label(__('admin.role'))
                    ->options(Role::options()),
                SelectFilter::make('speciality')->label(__('admin.speciality'))->query(fn (Builder $query, array $data) => $query->when($data['value'], fn ($q, $value) => $q->whereHas('doctor', fn ($doctor) => $doctor->whereIn('speciality', $value === 'orthopedic' ? ['orthopedic', 'orthopedic Surgeon'] : [$value]))))
                    ->options(static::getDoctorSpecialityOptions()),
            ])
            ->recordActions([
                \Filament\Actions\Action::make('invite')
                    ->label(fn () => app()->isLocale('ar') ? 'إعادة إرسال الدعوة' : 'Resend invitation')
                    ->visible(fn (User $record) => $record->role === Role::STAFF && ! $record->hasVerifiedEmail())
                    ->action(fn (User $record) => Pages\CreateUser::sendInvitation($record)),
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->toolbarActions([
                DeleteBulkAction::make()->authorizeIndividualRecords(),
            ]);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->sorted();
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListUsers::route('/'),
            'create' => Pages\CreateUser::route('/create'),
            'edit' => Pages\EditUser::route('/{record}/edit'),
        ];
    }

    public static function getDoctorSpecialityOptions(): array
    {
        return [
            'cardiologist' => __('admin.cardiologist'),
            'dermatologist' => __('admin.dermatologist'),
            'orthopedic' => __('admin.orthopedic'),
            'neurologist' => __('admin.neurologist'),
            'gynecologist' => __('admin.gynecologist'),
            'psychiatrist' => __('admin.psychiatrist'),
            'pediatrician' => __('admin.pediatrician'),
            'oncologist' => __('admin.oncologist'),
            'ophthalmologist' => __('admin.ophthalmologist'),
            'anesthesiologist' => __('admin.anesthesiologist'),
        ];
    }
}
