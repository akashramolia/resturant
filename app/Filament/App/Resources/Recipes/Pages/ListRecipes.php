<?php

declare(strict_types=1);

namespace App\Filament\App\Resources\Recipes\Pages;

use App\Filament\App\Resources\Recipes\RecipeResource;
use Filament\Resources\Pages\ListRecords;

class ListRecipes extends ListRecords
{
    protected static string $resource = RecipeResource::class;
}
