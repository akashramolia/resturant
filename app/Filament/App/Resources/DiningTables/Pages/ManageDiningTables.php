<?php

declare(strict_types=1);

namespace App\Filament\App\Resources\DiningTables\Pages;

use App\Filament\App\Resources\DiningTables\DiningTableResource;
use App\Models\DiningTable;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;

class ManageDiningTables extends ManageRecords
{
    protected static string $resource = DiningTableResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('bulk')->label('Add many tables')->color('gray')
                ->schema([
                    TextInput::make('count')->label('How many tables')->numeric()->minValue(1)->maxValue(100)->default(10)->required(),
                    TextInput::make('prefix')->label('Name prefix')->default('T')->maxLength(10),
                    TextInput::make('seats')->numeric()->minValue(1)->maxValue(50)->default(4)->required(),
                ])
                ->action(function (array $data): void {
                    $added = 0;
                    $start = (int) DiningTable::query()->count();
                    for ($i = 1; $i <= (int) $data['count']; $i++) {
                        $name = ($data['prefix'] ?? '').($start + $i);
                        if (DiningTable::query()->where('name', $name)->exists()) {
                            continue;
                        }
                        DiningTable::query()->create(['name' => $name, 'seats' => (int) $data['seats'], 'sort' => $start + $i]);
                        $added++;
                    }
                    Notification::make()->success()->title($added.' tables added')->send();
                }),
            CreateAction::make()->label('Add table'),
        ];
    }
}
