<?php

namespace App\Filament\Resources;

use App\Filament\Resources\OrganizationResource\Pages;
use App\Models\Organization;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class OrganizationResource extends Resource
{
    protected static ?string $model = Organization::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-building-office';

    protected static ?int $navigationSort = 2;

    public static function getModelLabel(): string
    {
        return __('admin.organization');
    }

    public static function getPluralModelLabel(): string
    {
        return __('admin.organizations');
    }

    public static function form(Schema $form): Schema
    {
        return $form->components([
            TextInput::make('name')->label(__('admin.name'))->required()->maxLength(255),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->stackedOnMobile()->defaultSort('name')->columns([
            TextColumn::make('name')->label(__('admin.organization'))->searchable()->sortable(),
            TextColumn::make('clinics_count')->counts('clinics')->label(__('admin.clinics'))->sortable(),
        ])->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListOrganizations::route('/'),
            'create' => Pages\CreateOrganization::route('/create'),
            'edit' => Pages\EditOrganization::route('/{record}/edit'),
        ];
    }
}
