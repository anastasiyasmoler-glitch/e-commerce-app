<?php

declare(strict_types=1);

namespace App\Filament\Resources\Categories\Schemas;

use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class CategoryForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('store_id')
                    ->relationship('store', 'name')
                    ->required(),
                Select::make('parent_id')
                    ->relationship(
                        name: 'parent',
                        titleAttribute: 'name',
                        modifyQueryUsing: function ($query, $get, $record): void {
                            $storeId = (int) $get('store_id');
                            if ($storeId > 0) {
                                $query->where('store_id', $storeId);
                            }
                            if ($record?->id !== null) {
                                $query->where('id', '!=', $record->id);
                            }
                        },
                    )
                    ->searchable()
                    ->preload(),
                TextInput::make('name')
                    ->required()
                    ->maxLength(255),
                TextInput::make('slug')
                    ->required()
                    ->maxLength(255)
                    ->unique(ignoreRecord: true, modifyRuleUsing: function ($rule, $get) {
                        $storeId = (int) $get('store_id');

                        return $storeId > 0 ? $rule->where('store_id', $storeId) : $rule;
                    }),
            ]);
    }
}
