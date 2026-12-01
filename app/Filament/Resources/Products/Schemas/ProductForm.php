<?php

namespace App\Filament\Resources\Products\Schemas;

use App\Enums\ProductType;
use App\Enums\StockStatus;
use App\Support\Filament\MinorUnitsInput;
use App\Support\PriceDisplay;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

/**
 * Admin-side editing only — products are created by vendors (see
 * App\Filament\Vendor\Resources\Products), never originated from this
 * panel, so status/review fields are handled by the table's approve/reject
 * actions rather than this form (same pattern as VendorForm in Phase 4).
 */
class ProductForm
{
    /**
     * $get('type') is the live form value while picking a type on
     * create, but a plain '!== $enum->value' check against it breaks
     * once this form edits an existing record: Eloquent already cast
     * the hydrated value to a real ProductType enum instance, and an
     * enum instance is never `===`/`!==`-equal to a string — see the
     * identical fix and full explanation in the vendor panel's
     * ProductForm, which has the same closures.
     */
    private static function isType(Get $get, ProductType $type): bool
    {
        $value = $get('type');

        return ($value instanceof ProductType ? $value : ProductType::tryFrom($value)) === $type;
    }

    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('brand_id')
                    ->relationship('brand', 'name')
                    ->searchable(),
                Select::make('shipping_class_id')
                    ->label('Shipping class')
                    ->relationship('shippingClass', 'name')
                    ->searchable()
                    ->preload(),
                Select::make('tax_class_id')
                    ->label('Tax class')
                    ->relationship('taxClass', 'name')
                    ->searchable()
                    ->preload(),
                TextInput::make('name')
                    ->required()
                    ->maxLength(255),
                TextInput::make('slug')
                    ->required()
                    ->maxLength(255)
                    ->unique(ignoreRecord: true),
                TextInput::make('sku')
                    ->label('SKU')
                    ->unique(ignoreRecord: true),
                Select::make('type')
                    ->options(ProductType::class)
                    ->live()
                    // Variable products are priced per variation (see
                    // Product::displayPrice()) — the vendor panel already
                    // locks this on edit for the same reason; mirrored
                    // here so an admin can't do the same by switching
                    // type after the fact.
                    ->disabledOn('edit')
                    ->helperText('This can\'t be changed once the product is created.')
                    ->required(),
                Textarea::make('short_description')
                    ->columnSpanFull(),
                Textarea::make('description')
                    ->columnSpanFull(),
                TextInput::make('price')
                    ->numeric()
                    ->required(fn (Get $get) => ! self::isType($get, ProductType::Variable))
                    ->visible(fn (Get $get) => ! self::isType($get, ProductType::Variable))
                    ->prefix(PriceDisplay::baseCurrencyCode())
                    ->helperText('The selling price, e.g. 29.99.')
                    ->afterStateHydrated(MinorUnitsInput::hydrate())
                    ->dehydrateStateUsing(MinorUnitsInput::dehydrate()),
                TextInput::make('compare_at_price')
                    ->numeric()
                    ->visible(fn (Get $get) => ! self::isType($get, ProductType::Variable))
                    ->prefix(PriceDisplay::baseCurrencyCode())
                    ->helperText('Optional "was" price shown struck through, e.g. 39.99.')
                    ->afterStateHydrated(MinorUnitsInput::hydrate())
                    ->dehydrateStateUsing(MinorUnitsInput::dehydrate()),
                Placeholder::make('variable_pricing_note')
                    ->label('Pricing & stock')
                    ->visible(fn (Get $get) => self::isType($get, ProductType::Variable))
                    ->content('This product is priced per variation, not here. Manage prices and stock for each option from the "Variations" tab below.')
                    ->columnSpanFull(),
                Toggle::make('manage_stock')
                    ->default(true)
                    ->visible(fn (Get $get) => ! self::isType($get, ProductType::Variable)),
                TextInput::make('stock_quantity')
                    ->numeric()
                    ->visible(fn (Get $get) => ! self::isType($get, ProductType::Variable)),
                Select::make('stock_status')
                    ->options(StockStatus::class)
                    ->visible(fn (Get $get) => ! self::isType($get, ProductType::Variable))
                    ->required(),
                Toggle::make('is_featured'),
                TextInput::make('seo_title')
                    ->maxLength(255),
                TextInput::make('seo_description')
                    ->maxLength(255),
            ]);
    }
}
