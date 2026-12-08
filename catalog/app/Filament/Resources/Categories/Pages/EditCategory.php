<?php

declare(strict_types=1);

namespace App\Filament\Resources\Categories\Pages;

use App\Filament\Resources\Categories\CategoryResource;
use App\Models\Category;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Validation\ValidationException;

class EditCategory extends EditRecord
{
    protected static string $resource = CategoryResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()
                ->before(function (Category $record): void {
                    if ($record->products()->exists()) {
                        throw ValidationException::withMessages([
                            'id' => 'Cannot delete a category that still has products. Move or delete them first.',
                        ]);
                    }
                }),
        ];
    }
}
