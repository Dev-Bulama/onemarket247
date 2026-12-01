<?php

namespace App\Filament\Vendor\Resources\Products\Schemas;

use App\Enums\ProductType;
use App\Enums\StockStatus;
use App\Support\Filament\MinorUnitsInput;
use App\Support\PriceDisplay;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

/**
 * vendor_id/status/review fields are system-managed (injected on create,
 * transitioned via the "submit for review"/admin approve-reject actions),
 * never exposed here — see CreateProduct::handleRecordCreation().
 */
class ProductForm
{
    /**
     * $get('type') is the live form value while the vendor is actively
     * picking a type on create, but a plain '!== $enum->value' check
     * against it breaks the moment this form is used to edit an existing
     * record: Eloquent already cast the hydrated value to a real
     * ProductType enum instance, and an enum instance is never `===`/
     * `!==`-equal to a string, so every closure built that way (price,
     * stock, compare_at_price, digital_files, …) silently evaluated as
     * if the product were never Variable/Digital once you opened it for
     * editing — a vendor could see and fill in price/stock fields that
     * displayPrice() then quietly ignores for a Variable product.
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
                    ->label('Brand')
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
                    ->maxLength(255)
                    ->live(onBlur: true),
                TextInput::make('slug')
                    ->required()
                    ->maxLength(255)
                    ->unique(ignoreRecord: true),
                TextInput::make('sku')
                    ->label('SKU')
                    ->unique(ignoreRecord: true)
                    ->visible(fn (Get $get) => ! self::isType($get, ProductType::Variable)),
                Select::make('type')
                    ->options(ProductType::class)
                    ->default(ProductType::Simple->value)
                    ->live()
                    ->required()
                    // A Variable product's price comes from its
                    // variations (see Product::displayPrice()), not this
                    // record's own price column — switching type after
                    // creation silently orphans whatever price/stock was
                    // already set, so once a product exists its type is
                    // locked.
                    ->disabledOn('edit')
                    ->helperText('This can\'t be changed once the product is created.'),
                CheckboxList::make('categories')
                    ->relationship('categories', 'name')
                    ->columns(2),
                CheckboxList::make('tags')
                    ->relationship('tags', 'name')
                    ->columns(3),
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
                    ->content('Variable products are priced per option (e.g. per colour/weight combination), not here. Save this product first, then set a price and stock quantity for each variation in the "Variations" tab below.')
                    ->columnSpanFull(),
                Toggle::make('manage_stock')
                    ->default(true)
                    ->visible(fn (Get $get) => ! self::isType($get, ProductType::Variable)),
                TextInput::make('stock_quantity')
                    ->numeric()
                    ->visible(fn (Get $get) => ! self::isType($get, ProductType::Variable)),
                Select::make('stock_status')
                    ->options(StockStatus::class)
                    ->default(StockStatus::InStock->value)
                    ->required()
                    ->visible(fn (Get $get) => ! self::isType($get, ProductType::Variable)),
                TextInput::make('low_stock_threshold')
                    ->numeric()
                    ->visible(fn (Get $get) => ! self::isType($get, ProductType::Variable)),
                TextInput::make('weight')->numeric(),
                TextInput::make('length')->numeric(),
                TextInput::make('width')->numeric(),
                TextInput::make('height')->numeric(),
                FileUpload::make('images')
                    ->image()
                    ->multiple()
                    ->reorderable()
                    ->disk('public')
                    ->directory('tmp-product-media')
                    ->visibility('public')
                    ->columnSpanFull(),
                FileUpload::make('video')
                    ->label('Product video (optional)')
                    ->acceptedFileTypes(['video/mp4', 'video/quicktime'])
                    ->disk('public')
                    ->directory('tmp-product-media')
                    ->visibility('public')
                    ->maxSize(51200)
                    ->helperText('MP4 or MOV, up to 50MB. Especially useful for property, vehicle, and machinery listings. Uploading a new video replaces the current one.')
                    ->columnSpanFull(),
                FileUpload::make('digital_files')
                    ->multiple()
                    ->disk('local')
                    ->directory('tmp-product-digital-files')
                    ->visibility('private')
                    ->visible(fn (Get $get) => self::isType($get, ProductType::Digital))
                    ->columnSpanFull(),
                TextInput::make('seo_title')->maxLength(255),
                TextInput::make('seo_description')->maxLength(255),
            ]);
    }
}
