<?php

namespace App\Filament\Client\Widgets;

use App\Filament\Client\Resources\ProjectResource;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget as BaseWidget;

class MyProjectsWidget extends BaseWidget
{
    protected static ?int $sort = 2;

    protected int|string|array $columnSpan = 'full';

    protected static ?string $heading = 'مشاريعي';

    public function table(Table $table): Table
    {
        // Same columns and client filter as the projects list.
        return ProjectResource::table($table)
            ->query(ProjectResource::getEloquentQuery())
            ->paginated(false);
    }
}
