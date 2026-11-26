<?php

namespace App\Filament\Resources\Criminals\Tables;

use App\Enums\Gender;
use App\Enums\LanguageLevel;
use App\Models\Citizenship;
use App\Models\City;
use App\Models\Country;
use App\Models\Criminal;
use App\Models\CriminalOffense;
use App\Models\CriminalSighting;
use App\Models\EyeColor;
use App\Models\HairColor;
use App\Models\Language;
use App\Models\OffenseCategory;
use App\Models\SpokenLanguage;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Colors\Color;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\Indicator;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

class CriminalsTable
{
    /**
     * Базовый запрос для текущей вкладки.
     *
     * deleted  — удалённые записи;
     * archived — архивные записи;
     * остальные — активные, не архивные записи.
     */
    protected static function criminalsQueryForTab($livewire = null): Builder
    {
        $query = Criminal::query();

        $activeTab = $livewire?->activeTab;

        if ($activeTab === 'deleted') {
            return Criminal::onlyTrashed();
        }

        if ($activeTab === 'archived') {
            return $query->where('is_archived', true);
        }

        return $query->where('is_archived', false);
    }

    /**
     * Получить границы числовых и датовых фильтров
     * для текущей вкладки.
     */
    protected static function getBounds($livewire = null): object
    {
        return static::criminalsQueryForTab($livewire)
            ->toBase()
            ->selectRaw('
                MIN(height_cm) AS min_height,
                MAX(height_cm) AS max_height,
                MIN(weight_kg) AS min_weight,
                MAX(weight_kg) AS max_weight,
                MIN(birth_date) AS min_birth_date,
                MAX(birth_date) AS max_birth_date
            ')
            ->first();
    }

    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with([
                'hairColor',
                'eyeColor',
                'birthCity',
                'deathCity',
            ]))
            ->columns([
                TextColumn::make('last_name')
                    ->label('Фамилия')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('first_name')
                    ->label('Имя')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('middle_name')
                    ->label('Отчество')
                    ->searchable(),

                TextColumn::make('nickname')
                    ->label('Кличка')
                    ->searchable(),

                TextColumn::make('gender')
                    ->label('Пол')
                    ->formatStateUsing(fn ($state) => $state instanceof Gender
                        ? $state->label()
                        : (Gender::tryFrom((string) $state)?->label() ?? 'Неизвестно'))
                    ->badge()
                    ->color(fn ($state) => match (
                    $state instanceof Gender
                        ? $state
                        : Gender::tryFrom((string) $state)
                    ) {
                        Gender::Male => Color::Blue,
                        Gender::Female => Color::Pink,
                        default => 'gray',
                    }),

                TextColumn::make('height_cm')
                    ->label('Рост')
                    ->suffix(' см')
                    ->sortable(),

                TextColumn::make('weight_kg')
                    ->label('Вес')
                    ->suffix(' кг')
                    ->sortable(),

                TextColumn::make('has_head_hair')
                    ->label('Волосы')
                    ->formatStateUsing(fn ($state) => $state ? 'Есть' : 'Нет')
                    ->badge(),

                TextColumn::make('hairColor.name')
                    ->label('Цвет волос')
                    ->state(fn (Criminal $record) => ! $record->has_head_hair
                        ? '-'
                        : ($record->hairColor?->name ?? 'Неизвестно')),

                TextColumn::make('eyeColor.name')
                    ->label('Цвет глаз'),

                TextColumn::make('birth_date')
                    ->label('Дата рождения')
                    ->date('d.m.Y')
                    ->sortable(),

                TextColumn::make('birthCity.full_name')
                    ->label('Город рождения')
                    ->searchable(),

                TextColumn::make('death_date')
                    ->label('Дата смерти')
                    ->date('d.m.Y')
                    ->sortable(),

                TextColumn::make('deathCity.full_name')
                    ->label('Город смерти')
                    ->searchable(),

                ToggleColumn::make('is_archived')
                    ->label('Архив')
                    ->disabled(fn (Criminal $record): bool => $record->trashed())
                    ->visible(fn ($livewire) => $livewire->activeTab !== 'deleted'),

                TextColumn::make('created_at')
                    ->label('Создан')
                    ->dateTime('d.m.Y H:i')
                    ->toUserTimezone(),

                TextColumn::make('updated_at')
                    ->label('Обновлён')
                    ->dateTime('d.m.Y H:i')
                    ->toUserTimezone(),
                TextColumn::make('deleted_at')
                    ->label('Удалён')
                    ->dateTime('d.m.Y H:i')
                    ->toUserTimezone()
                    ->visible(fn ($livewire) => $livewire->activeTab === 'deleted'),
            ])
            ->filters([
                SelectFilter::make('offense_category')
                    ->label('Категория преступления')
                    ->placeholder('Выберите категории')
                    ->options(function ($livewire): array {
                        $categoryIds = CriminalOffense::query()
                            ->whereIn(
                                'criminal_id',
                                static::criminalsQueryForTab($livewire)->select('id'),
                            )
                            ->whereNotNull('offense_category_id')
                            ->select('offense_category_id')
                            ->distinct();

                        return OffenseCategory::query()
                            ->whereIn('id', $categoryIds)
                            ->orderBy('name')
                            ->pluck('name', 'id')
                            ->all();
                    })
                    ->multiple()
                    ->searchable()
                    ->preload()
                    ->query(
                        fn (Builder $query, array $data): Builder => $query->when(
                            filled($data['values'] ?? null),
                            fn (Builder $q): Builder => $q->whereHas(
                                'offenses',
                                fn (Builder $offense): Builder => $offense->whereIn(
                                    'offense_category_id',
                                    $data['values'],
                                ),
                            ),
                        ),
                    ),

                SelectFilter::make('citizenship')
                    ->label('Гражданство')
                    ->placeholder('Выберите страны')
                    ->options(fn ($livewire) => Country::query()
                        ->whereIn(
                            'id',
                            Citizenship::query()
                                ->whereIn(
                                    'criminal_id',
                                    static::criminalsQueryForTab($livewire)->select('id'),
                                )
                                ->select('country_id'),
                        )
                        ->orderBy('name')
                        ->pluck('name', 'id')
                        ->all())
                    ->multiple()
                    ->searchable()
                    ->preload()
                    ->query(fn (Builder $query, array $data) => $query->when(
                        filled($data['values'] ?? null),
                        fn (Builder $q) => $q->whereHas(
                            'citizenships',
                            fn (Builder $c) => $c->whereIn(
                                'country_id',
                                $data['values'],
                            ),
                        ),
                    )),

                Filter::make('presence_location')
                    ->label('Место присутствия')
                    ->schema([
                        Grid::make(2)->schema([
                            Select::make('presence_country_id')
                                ->label('Страна присутствия')
                                ->placeholder('Сначала выберите страну')
                                ->options(fn ($livewire) => Country::query()
                                    ->whereIn(
                                        'id',
                                        City::query()
                                            ->whereIn(
                                                'id',
                                                CriminalSighting::query()
                                                    ->whereIn(
                                                        'criminal_id',
                                                        static::criminalsQueryForTab($livewire)->select('id'),
                                                    )
                                                    ->select('city_id'),
                                            )
                                            ->select('country_id'),
                                    )
                                    ->orderBy('name')
                                    ->pluck('name', 'id')
                                    ->all())
                                ->searchable()
                                ->live()
                                ->afterStateUpdated(
                                    fn (Set $set) => $set('presence_city_id', null),
                                ),

                            Select::make('presence_city_id')
                                ->label('Город присутствия')
                                ->placeholder('Выберите город')
                                ->options(fn (Get $get, $livewire) => $get('presence_country_id')
                                    ? City::query()
                                        ->where('country_id', $get('presence_country_id'))
                                        ->whereIn(
                                            'id',
                                            CriminalSighting::query()
                                                ->whereIn(
                                                    'criminal_id',
                                                    static::criminalsQueryForTab($livewire)->select('id'),
                                                )
                                                ->select('city_id'),
                                        )
                                        ->orderBy('name')
                                        ->pluck('name', 'id')
                                        ->all()
                                    : [])
                                ->searchable()
                                ->disabled(
                                    fn (Get $get) => ! $get('presence_country_id'),
                                ),
                        ]),
                    ])
                    ->indicateUsing(function (array $data): array {
                        $indicators = [];

                        if ($countryId = $data['presence_country_id'] ?? null) {
                            $country = Country::find($countryId);

                            if ($country) {
                                $indicators[] = Indicator::make(
                                    'Страна присутствия: ' . $country->name,
                                )->removeField('presence_country_id');
                            }
                        }

                        if ($cityId = $data['presence_city_id'] ?? null) {
                            $city = City::find($cityId);

                            if ($city) {
                                $indicators[] = Indicator::make(
                                    'Город присутствия: ' . $city->name,
                                )->removeField('presence_city_id');
                            }
                        }

                        return $indicators;
                    })
                    ->query(function (Builder $query, array $data): Builder {
                        $countryId = $data['presence_country_id'] ?? null;
                        $cityId = $data['presence_city_id'] ?? null;

                        if (blank($countryId) && blank($cityId)) {
                            return $query;
                        }

                        return $query->whereHas(
                            'sightings',
                            function (Builder $sighting) use ($countryId, $cityId) {
                                $sighting
                                    ->when(
                                        $countryId,
                                        fn (Builder $q) => $q->whereIn(
                                            'city_id',
                                            City::query()
                                                ->where('country_id', $countryId)
                                                ->select('id'),
                                        ),
                                    )
                                    ->when(
                                        $cityId,
                                        fn (Builder $q) => $q->where('city_id', $cityId),
                                    );
                            },
                        );
                    }),

                Filter::make('languages')
                    ->label('Языки и уровень владения')
                    ->schema([
                        Grid::make(2)->schema([
                            Select::make('language_ids')
                                ->label('Языки')
                                ->placeholder('Выберите языки')
                                ->options(fn ($livewire) => Language::query()
                                    ->whereIn(
                                        'id',
                                        SpokenLanguage::query()
                                            ->whereIn(
                                                'criminal_id',
                                                static::criminalsQueryForTab($livewire)->select('id'),
                                            )
                                            ->select('language_id'),
                                    )
                                    ->orderBy('name')
                                    ->pluck('name', 'id')
                                    ->all())
                                ->multiple()
                                ->searchable(),

                            Select::make('levels')
                                ->label('Уровень владения')
                                ->placeholder('Выберите уровень')
                                ->options(LanguageLevel::options())
                                ->multiple(),
                        ]),
                    ])
                    ->indicateUsing(function (array $data): array {
                        $indicators = [];

                        $languageIds = $data['language_ids'] ?? [];
                        $levels = $data['levels'] ?? [];

                        if (filled($languageIds)) {
                            $languages = Language::query()
                                ->whereIn('id', $languageIds)
                                ->pluck('name')
                                ->implode(', ');

                            $indicators[] = Indicator::make(
                                'Языки: ' . $languages,
                            )->removeField('language_ids');
                        }

                        if (filled($levels)) {
                            $options = LanguageLevel::options();

                            $levelLabels = collect($levels)
                                ->map(fn ($level) => $options[$level] ?? $level)
                                ->implode(', ');

                            $indicators[] = Indicator::make(
                                'Уровень владения: ' . $levelLabels,
                            )->removeField('levels');
                        }

                        return $indicators;
                    })
                    ->query(function (Builder $query, array $data): Builder {
                        $languageIds = $data['language_ids'] ?? [];
                        $levels = $data['levels'] ?? [];

                        if (blank($languageIds) && blank($levels)) {
                            return $query;
                        }

                        return $query->whereHas(
                            'spokenLanguages',
                            fn (Builder $spoken) => $spoken
                                ->when(
                                    filled($languageIds),
                                    fn (Builder $q) => $q->whereIn(
                                        'language_id',
                                        $languageIds,
                                    ),
                                )
                                ->when(
                                    filled($levels),
                                    fn (Builder $q) => $q->whereIn(
                                        'level',
                                        $levels,
                                    ),
                                ),
                        );
                    }),

                static::rangeFilter(
                    name: 'height',
                    label: 'Рост',
                    column: 'height_cm',
                    unit: 'см',
                    min: fn ($livewire) => static::getBounds($livewire)->min_height,
                    max: fn ($livewire) => static::getBounds($livewire)->max_height,
                    step: 1,
                ),

                static::rangeFilter(
                    name: 'weight',
                    label: 'Вес',
                    column: 'weight_kg',
                    unit: 'кг',
                    min: fn ($livewire) => static::getBounds($livewire)->min_weight,
                    max: fn ($livewire) => static::getBounds($livewire)->max_weight,
                    step: 0.1,
                ),

                Filter::make('birth_date')
                    ->label('Дата рождения')
                    ->schema([
                        Grid::make(2)->schema([
                            DatePicker::make('from')
                                ->label('Дата рождения С')
                                ->minDate(fn ($livewire) => static::getBounds($livewire)->min_birth_date)
                                ->maxDate(fn ($livewire) => static::getBounds($livewire)->max_birth_date),

                            DatePicker::make('to')
                                ->label('Дата рождения По')
                                ->minDate(fn ($livewire) => static::getBounds($livewire)->min_birth_date)
                                ->maxDate(fn ($livewire) => static::getBounds($livewire)->max_birth_date),
                        ]),
                    ])
                    ->indicateUsing(function (array $data): array {
                        $indicators = [];

                        if ($data['from'] ?? null) {
                            $indicators[] = Indicator::make(
                                'Дата рождения с: '
                                . Carbon::parse($data['from'])->format('d.m.Y'),
                            )->removeField('from');
                        }

                        if ($data['to'] ?? null) {
                            $indicators[] = Indicator::make(
                                'Дата рождения по: '
                                . Carbon::parse($data['to'])->format('d.m.Y'),
                            )->removeField('to');
                        }

                        return $indicators;
                    })
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when(
                            $data['from'] ?? null,
                            fn (Builder $q, $date) => $q->where('birth_date', '>=', $date),
                        )
                        ->when(
                            $data['to'] ?? null,
                            fn (Builder $q, $date) => $q->where('birth_date', '<=', $date),
                        )),

                Filter::make('birth_location')
                    ->label('Место рождения')
                    ->schema([
                        Grid::make(2)->schema([
                            Select::make('birth_country_id')
                                ->label('Страна рождения')
                                ->placeholder('Сначала выберите страну')
                                ->options(fn ($livewire) => Country::query()
                                    ->whereHas('birthCriminals', function (Builder $criminal) use ($livewire) {
                                        $criminal->whereIn(
                                            'criminals.id',
                                            static::criminalsQueryForTab($livewire)->select('id'),
                                        );
                                    })
                                    ->orderBy('name')
                                    ->pluck('name', 'id')
                                    ->all())
                                ->searchable()
                                ->live()
                                ->afterStateUpdated(
                                    fn (Set $set) => $set('birth_city_id', null),
                                ),

                            Select::make('birth_city_id')
                                ->label('Город рождения')
                                ->placeholder('Выберите город')
                                ->options(fn (Get $get, $livewire) => $get('birth_country_id')
                                    ? City::query()
                                        ->where('country_id', $get('birth_country_id'))
                                        ->whereHas('birthCriminals', function (Builder $criminal) use ($livewire) {
                                            $criminal->whereIn(
                                                'criminals.id',
                                                static::criminalsQueryForTab($livewire)->select('id'),
                                            );
                                        })
                                        ->orderBy('name')
                                        ->pluck('name', 'id')
                                        ->all()
                                    : [])
                                ->searchable()
                                ->disabled(
                                    fn (Get $get) => ! $get('birth_country_id'),
                                ),
                        ]),
                    ])
                    ->indicateUsing(function (array $data): array {
                        $indicators = [];

                        if ($countryId = $data['birth_country_id'] ?? null) {
                            $country = Country::find($countryId);

                            if ($country) {
                                $indicators[] = Indicator::make(
                                    'Страна рождения: ' . $country->name,
                                )->removeField('birth_country_id');
                            }
                        }

                        if ($cityId = $data['birth_city_id'] ?? null) {
                            $city = City::find($cityId);

                            if ($city) {
                                $indicators[] = Indicator::make(
                                    'Город рождения: ' . $city->name,
                                )->removeField('birth_city_id');
                            }
                        }

                        return $indicators;
                    })
                    ->query(fn (Builder $query, array $data) => $query
                        ->when(
                            $data['birth_country_id'] ?? null,
                            fn (Builder $q, $countryId) => $q->whereHas(
                                'birthCity',
                                fn (Builder $city) => $city->where('country_id', $countryId),
                            ),
                        )
                        ->when(
                            $data['birth_city_id'] ?? null,
                            fn (Builder $q, $cityId) => $q->where('birth_city_id', $cityId),
                        )),

                TernaryFilter::make('has_head_hair')
                    ->label('Волосы на голове')
                    ->placeholder('Все')
                    ->trueLabel('Есть')
                    ->falseLabel('Нет'),

                SelectFilter::make('gender')
                    ->label('Пол')
                    ->options(Gender::options()),

                SelectFilter::make('hair_color_id')
                    ->label('Цвет волос')
                    ->options(fn ($livewire) => HairColor::query()
                        ->whereIn(
                            'id',
                            static::criminalsQueryForTab($livewire)->select('hair_color_id'),
                        )
                        ->orderBy('name')
                        ->pluck('name', 'id')
                        ->all())
                    ->multiple()
                    ->searchable()
                    ->preload(),

                SelectFilter::make('eye_color_id')
                    ->label('Цвет глаз')
                    ->options(fn ($livewire) => EyeColor::query()
                        ->whereIn(
                            'id',
                            static::criminalsQueryForTab($livewire)->select('eye_color_id'),
                        )
                        ->orderBy('name')
                        ->pluck('name', 'id')
                        ->all())
                    ->multiple()
                    ->searchable()
                    ->preload(),
            ], FiltersLayout::Modal)
            ->filtersFormWidth('5xl')
            ->filtersFormColumns(2)
            ->filtersTriggerAction(
                fn (Action $action) => $action
                    ->button()
                    ->label('Фильтры')
                    ->icon('heroicon-o-funnel'),
            )
            ->recordActions([
                EditAction::make(),
                ViewAction::make(),

                DeleteAction::make()
                    ->modalHeading(
                        fn (Criminal $record) => "Удалить запись: {$record->full_name}?",
                    )
                    ->modalDescription(
                        'Запись будет перемещена во вкладку «Удалённые». '
                        . 'Её можно будет восстановить.',
                    )
                    ->modalSubmitActionLabel('Удалить')
                    ->successNotificationTitle('Запись удалена'),

                RestoreAction::make()
                    ->modalHeading(
                        fn (Criminal $record) => "Восстановить запись: {$record->full_name}?",
                    )
                    ->successNotificationTitle('Запись восстановлена'),

                ForceDeleteAction::make()
                    ->modalHeading(
                        fn (Criminal $record) => "Удалить навсегда: {$record->full_name}?",
                    )
                    ->modalDescription(
                        'Запись и связанные данные (гражданства, языки, наблюдения) '
                        . 'будут удалены безвозвратно.',
                    )
                    ->modalSubmitActionLabel('Удалить навсегда')
                    ->successNotificationTitle('Запись удалена навсегда'),
            ]);
    }

    /**
     * Фильтр-диапазон из двух полей «От» и «До».
     * Минимум и максимум рассчитываются для текущей вкладки.
     */
    protected static function rangeFilter(
        string $name,
        string $label,
        string $column,
        string $unit,
        callable $min,
        callable $max,
        int|float $step = 1,
    ): Filter {
        $decimals = str_contains((string) $step, '.')
            ? strlen(explode('.', (string) $step)[1])
            : 0;

        $format = function ($value) use ($decimals): ?string {
            if ($value === null) {
                return null;
            }

            if ($decimals === 0) {
                return number_format((float) $value, 0, '.', '');
            }

            return rtrim(
                rtrim(
                    number_format((float) $value, $decimals, '.', ''),
                    '0',
                ),
                '.',
            );
        };

        return Filter::make($name)
            ->label($label)
            ->columnSpanFull()
            ->schema([
                Grid::make(2)->schema([
                    TextInput::make('from')
                        ->label("{$label} от ({$unit})")
                        ->numeric()
                        ->step($step)
                        ->placeholder(fn ($livewire) => $format($min($livewire)))
                        ->rules(fn ($livewire) => array_filter([
                            'numeric',
                            $min($livewire) !== null ? 'gte:' . $min($livewire) : null,
                            $max($livewire) !== null ? 'lte:' . $max($livewire) : null,
                        ])),

                    TextInput::make('to')
                        ->label("{$label} до ({$unit})")
                        ->numeric()
                        ->step($step)
                        ->placeholder(fn ($livewire) => $format($max($livewire)))
                        ->rules(fn ($livewire) => array_filter([
                            'numeric',
                            $min($livewire) !== null ? 'gte:' . $min($livewire) : null,
                            $max($livewire) !== null ? 'lte:' . $max($livewire) : null,
                        ])),
                ]),
            ])
            ->indicateUsing(function (array $data) use ($label, $unit): array {
                $indicators = [];

                foreach (['from', 'to'] as $key) {
                    if (($data[$key] ?? null) !== null && $data[$key] !== '') {
                        $prefix = $key === 'from' ? 'от' : 'до';

                        $indicators[] = Indicator::make(
                            "{$label} {$prefix}: {$data[$key]} {$unit}",
                        )->removeField($key);
                    }
                }

                return $indicators;
            })
            ->query(function (Builder $query, array $data) use ($column): Builder {
                $from = $data['from'] ?? null;
                $to = $data['to'] ?? null;

                $hasFrom = $from !== null && $from !== '';
                $hasTo = $to !== null && $to !== '';

                if ($hasFrom && $hasTo && (float) $from > (float) $to) {
                    return $query->whereRaw('1 = 0');
                }

                return $query
                    ->when(
                        $hasFrom,
                        fn (Builder $q) => $q->where($column, '>=', $from),
                    )
                    ->when(
                        $hasTo,
                        fn (Builder $q) => $q->where($column, '<=', $to),
                    );
            });
    }
}
