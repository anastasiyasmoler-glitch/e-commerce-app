<?php

declare(strict_types=1);

namespace App\Filament\Resources\Products\Schemas;

use App\Models\Stock;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Fieldset;
use Filament\Schemas\Schema;
use Illuminate\Validation\ValidationException;

class ProductForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('store_id')
                    ->relationship('store', 'name')
                    ->required(),
                Select::make('category_id')
                    ->relationship(
                        name: 'category',
                        titleAttribute: 'name',
                        modifyQueryUsing: fn ($query, $get) => $query->where('store_id', (int) $get('store_id')),
                    )
                    ->required()
                    ->searchable()
                    ->preload(),
                TextInput::make('name')
                    ->required()
                    ->maxLength(255),
                TextInput::make('slug')
                    ->required()
                    ->unique(ignoreRecord: true, modifyRuleUsing: function ($rule, $get) {
                        $storeId = (int) $get('store_id');

                        return $storeId > 0 ? $rule->where('store_id', $storeId) : $rule;
                    }),
                TextInput::make('sku')
                    ->label('SKU')
                    ->maxLength(64),
                TextInput::make('price')
                    ->integer()
                    ->minValue(0)
                    ->maxValue(2_147_483_647)
                    ->default(0)
                    ->required()
                    ->helperText('Price in the smallest currency unit (cents).'),
                Toggle::make('is_published')
                    ->label('Published on storefront')
                    ->default(false)
                    ->helperText('Unpublished products are hidden from the public catalog and recommendation index events.'),
                Repeater::make('attributeValues')
                    ->relationship('attributeValues')
                    ->schema([
                        Select::make('attribute_id')
                            ->relationship(
                                name: 'attribute',
                                titleAttribute: 'name',
                                modifyQueryUsing: fn ($query, $get) => $query->where('store_id', (int) $get('../../store_id')),
                            )
                            ->required()
                            ->distinct()
                            ->searchable()
                            ->preload(),
                        TextInput::make('value')
                            ->required()
                            ->maxLength(255),
                    ])
                    ->columns(2)
                    ->columnSpanFull(),
                FileUpload::make('image')
                    ->image()
                    ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
                    ->maxSize(5120)
                    ->disk('s3')
                    ->directory('products')
                    ->visibility('public'),
                Textarea::make('description')
                    ->maxLength(16_000)
                    ->columnSpanFull(),
                Fieldset::make('Stock')
                    ->relationship('stock')
                    ->schema([
                        TextInput::make('quantity')
                            ->integer()
                            ->minValue(0)
                            ->default(0)
                            ->required(),
                        Placeholder::make('reserved_display')
                            ->label('Reserved')
                            ->content(fn ($get): string => (string) ($get('reserved') ?? '0'))
                            ->helperText('Managed by order saga only; not editable here.'),
                    ])
                    ->mutateRelationshipDataBeforeCreateUsing(function (array $data, $get): array {
                        $data['store_id'] = (int) $get('store_id');
                        unset($data['reserved']);
                        self::assertQuantityCoversReserved($data);

                        return $data;
                    })
                    ->mutateRelationshipDataBeforeSaveUsing(function (array $data, $get, $livewire): array {
                        $data['store_id'] = (int) $get('store_id');
                        unset($data['reserved']);
                        self::assertQuantityCoversReserved($data, $livewire->getRecord()?->getKey());

                        return $data;
                    }),
            ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private static function assertQuantityCoversReserved(array $data, int|string|null $productId = null): void
    {
        if (! isset($data['quantity']) || ! is_numeric($data['quantity'])) {
            return;
        }

        $quantity = (int) $data['quantity'];

        if ($productId === null) {
            return;
        }

        $reserved = (int) (Stock::query()
            ->where('product_id', (int) $productId)
            ->value('reserved') ?? 0);

        if ($quantity < $reserved) {
            throw ValidationException::withMessages([
                'stock.quantity' => ["Quantity cannot be less than reserved ({$reserved})."],
            ]);
        }
    }
}
