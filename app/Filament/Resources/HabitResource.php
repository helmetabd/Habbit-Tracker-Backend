<?php

namespace App\Filament\Resources;

use App\Filament\Resources\HabitResource\Pages;
use App\Models\Habit;
use Closure;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

class HabitResource extends Resource
{
    protected static ?string $model = Habit::class;

    protected static ?string $navigationIcon = 'heroicon-o-check-circle';

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Select::make('user_id')
                ->relationship('user', 'name')
                ->searchable()
                ->required()
                ->live()
                // A stack target belongs to the old owner, so clear it when the owner changes.
                ->afterStateUpdated(fn (Set $set) => $set('stack_after_habit_id', null)),
            Forms\Components\TextInput::make('name')->required(),
            Forms\Components\TextInput::make('identity')
                ->label('Identity')
                ->placeholder('e.g. "Reader", "Runner"')
                ->helperText('The person this habit is voting for (Atomic Habits, ch. 2).'),
            Forms\Components\Select::make('stack_after_habit_id')
                ->label('Stack after')
                ->relationship('stackAfter', 'name', fn ($query, $get) => $query->where('user_id', $get('user_id')))
                ->searchable()
                ->rule(fn (Get $get, ?Habit $record) => function (string $attribute, $value, Closure $fail) use ($get, $record) {
                    if (blank($value)) {
                        return;
                    }

                    $target = Habit::find($value);
                    if (! $target || (int) $target->user_id !== (int) $get('user_id')) {
                        return $fail('Pick a habit that belongs to the same owner.');
                    }

                    if ($record && (int) $value === $record->id) {
                        return $fail('A habit cannot stack after itself.');
                    }

                    if ($record && $record->wouldLoopIfStackedOn((int) $value)) {
                        return $fail('That would make habits stacked in a loop.');
                    }
                }),
            Forms\Components\ColorPicker::make('color'),
            Forms\Components\Select::make('kind')
                ->options(['build' => 'Build (do it)', 'break' => 'Break (avoid it)'])
                ->default('build')
                ->required(),
            Forms\Components\TextInput::make('cue')->label('Cue')->placeholder('e.g. "after dinner"'),
            Forms\Components\TextInput::make('replacement')->label('Replacement')->placeholder('e.g. "walk instead"'),
            Forms\Components\TextInput::make('consequence')->label('Consequence (if I miss)')->placeholder('e.g. "no phone tonight"'),
            Forms\Components\TextInput::make('witness')->label('Witness'),
            Forms\Components\Toggle::make('archived'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('name')->searchable(),
                Tables\Columns\TextColumn::make('kind')->badge(),
                Tables\Columns\TextColumn::make('identity')->placeholder('—'),
                Tables\Columns\TextColumn::make('user.name')->label('Owner')->searchable(),
                Tables\Columns\ColorColumn::make('color'),
                Tables\Columns\TextColumn::make('completions_count')->counts('completions')->label('Completions'),
                Tables\Columns\IconColumn::make('archived')->boolean(),
                Tables\Columns\TextColumn::make('created_at')->dateTime()->sortable(),
            ])
            ->filters([
                Tables\Filters\TernaryFilter::make('archived'),
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListHabits::route('/'),
            'create' => Pages\CreateHabit::route('/create'),
            'edit' => Pages\EditHabit::route('/{record}/edit'),
        ];
    }
}
