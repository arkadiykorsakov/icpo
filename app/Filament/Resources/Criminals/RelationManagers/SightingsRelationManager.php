<?php

namespace App\Filament\Resources\Criminals\RelationManagers;

use App\Models\City;
use App\Models\Country;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TimePicker;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class SightingsRelationManager extends RelationManager
{
    protected static string $relationship = 'sightings';

    protected static ?string $title = 'Города, где замечали преступника';

    protected static ?string $modelLabel = 'город';

    protected static ?string $pluralModelLabel = 'записей';

    public function isReadOnly(): bool
    {
        return false;
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                // Страна в БД не хранится: она нужна только для выбора города.
                Select::make('country_id')
                    ->label('Страна')
                    ->placeholder('Выберите страну')
                    ->options(fn () => Country::query()
                        ->orderBy('name')
                        ->pluck('name', 'id')
                        ->all()
                    )
                    ->searchable()
                    ->native(false)
                    ->required()
                    ->live()
                    ->dehydrated(false)
                    ->afterStateHydrated(
                        fn (Select $component, ?Model $record) => $component->state(
                            $record?->city?->country_id
                        )
                    )
                    ->afterStateUpdated(fn (Set $set) => $set('city_id', null))
                    ->disabled(fn (string $operation) => $operation === 'edit'),

                Select::make('city_id')
                    ->label('Город')
                    ->placeholder(fn (Get $get): string => blank($get('country_id'))
                        ? 'Сначала выберите страну'
                        : 'Выберите город')
                    ->options(fn (Get $get): array => blank($get('country_id'))
                        ? []
                        : City::query()
                            ->where('country_id', $get('country_id'))
                            ->orderBy('name')
                            ->pluck('name', 'id')
                            ->all()
                    )
                    ->searchable()
                    ->native(false)
                    ->required()
                    ->disabled(fn (Get $get, string $operation): bool => $operation === 'edit'
                        || blank($get('country_id'))),

                DatePicker::make('effective_date')
                    ->label('Дата')
                    ->displayFormat('d.m.Y')
                    ->required()
                    ->maxDate(now())
                    ->disabled(fn (string $operation) => $operation === 'edit'),

                TimePicker::make('effective_time')
                    ->label('Время')
                    ->seconds(false)
                    ->nullable()
                    ->disabled(fn (string $operation) => $operation === 'edit'),

                Textarea::make('description')
                    ->label('Комментарий')
                    ->autosize()
                    ->columnSpanFull(),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('effective_date', 'desc')
            ->columns([
                TextColumn::make('city.full_name')
                    ->label('Город'),

                TextColumn::make('effective_date')
                    ->label('Дата')
                    ->date('d.m.Y'),

                TextColumn::make('effective_time')
                    ->label('Время')
                    ->time('H:i'),

                TextColumn::make('description')
                    ->label('Комментарий')
                    ->wrap(),
            ])
            ->headerActions([
                CreateAction::make()
                    ->label('Добавить город')
                    ->modalHeading('Добавить город'),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()
                    ->modalHeading(fn ($record) => "Удалить запись: {$record->city->full_name}, {$record->effective_date}?"),
            ]);
    }
}
