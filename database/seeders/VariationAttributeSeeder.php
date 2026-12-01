<?php

namespace Database\Seeders;

use App\Enums\AttributeInputType;
use App\Models\Attribute;
use App\Models\AttributeValue;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Seeds the three variation attributes the site owner asked for by name
 * ("Weight: kg, g; Size: cm, inches, feet, meters; Colors: Color palette
 * selector") — without this, a vendor building a variable product has
 * nothing to pick from for these on a fresh install, because the generic
 * Attribute/AttributeValue mechanism (see App\Models\Attribute,
 * App\Filament\Resources\Attributes) was already fully built but never
 * seeded with any actual attributes. The admin can add more values, or
 * whole new attributes, through the existing Attributes panel afterward;
 * this just proves the mechanism and gives vendors a usable starting set.
 *
 * Uses firstOrCreate() per attribute/value (not a whole-seeder skip, like
 * CommissionRuleSeeder's) so re-running this after an admin has already
 * added some of these — or after this seeder itself grows a new value in
 * a later release — only fills in what's missing, never duplicates or
 * overwrites what's there.
 *
 * Size-attribute design decision: the owner named four *length* units
 * (cm, inches, feet, meters), not clothing sizes (S/M/L/XL, EU/US shoe
 * sizes, etc.) — a real vendor thinking in feet and meters is sizing a
 * physical object (furniture, rugs, cables, picture frames, garden gear,
 * screens), not a garment. So this seeds ONE "Size" attribute whose
 * values carry their own unit explicitly in the string ("30cm", "12in"),
 * matching exactly what was asked, rather than inventing a separate
 * apparel-sizing attribute nobody requested. A vendor selling clothing
 * still needs S/M/L/XL, but that's a different kind of attribute (an
 * ordinal fit, not a measurement) for a different kind of vendor than
 * the one this request describes — the admin can add a "Clothing Size"
 * attribute through the existing UI in minutes if/when this marketplace
 * carries apparel; guessing that catalog mix here and seeding it anyway
 * would be more likely to confuse than help.
 */
class VariationAttributeSeeder extends Seeder
{
    public function run(): void
    {
        $this->seedWeight();
        $this->seedSize();
        $this->seedColor();
    }

    private function seedWeight(): void
    {
        $attribute = $this->attribute('Weight', AttributeInputType::Select, sortOrder: 10);

        $this->values($attribute, ['100g', '250g', '500g', '1kg', '2kg', '5kg', '10kg']);
    }

    private function seedSize(): void
    {
        $attribute = $this->attribute('Size', AttributeInputType::Select, sortOrder: 20);

        $this->values($attribute, [
            // cm
            '10cm', '20cm', '30cm', '50cm', '100cm',
            // inches
            '6in', '12in', '24in', '36in',
            // feet
            '1ft', '2ft', '3ft', '5ft',
            // meters
            '1m', '2m', '3m', '5m',
        ]);
    }

    private function seedColor(): void
    {
        $attribute = $this->attribute('Color', AttributeInputType::Swatch, sortOrder: 30);

        $this->values($attribute, [
            'Black' => '#000000',
            'White' => '#FFFFFF',
            'Grey' => '#808080',
            'Red' => '#FF0000',
            'Orange' => '#FFA500',
            'Yellow' => '#FFFF00',
            'Green' => '#008000',
            'Blue' => '#0000FF',
            'Navy' => '#000080',
            'Purple' => '#800080',
            'Pink' => '#FFC0CB',
            'Brown' => '#8B4513',
        ]);
    }

    private function attribute(string $name, AttributeInputType $inputType, int $sortOrder): Attribute
    {
        return Attribute::firstOrCreate(
            ['slug' => Str::slug($name)],
            [
                'name' => $name,
                'input_type' => $inputType,
                'is_filterable' => true,
                'is_variation' => true,
                'sort_order' => $sortOrder,
            ],
        );
    }

    /**
     * @param  list<string>|array<string, string>  $values  A plain list of
     *                                                      value strings, or (for colors) a [value => hex color_code] map.
     */
    private function values(Attribute $attribute, array $values): void
    {
        $isColorMap = array_is_list($values) === false;
        $index = 0;

        foreach ($values as $key => $value) {
            $label = $isColorMap ? $key : $value;
            $colorCode = $isColorMap ? $value : null;

            AttributeValue::firstOrCreate(
                ['attribute_id' => $attribute->id, 'slug' => Str::slug($label)],
                [
                    'value' => $label,
                    'color_code' => $colorCode,
                    'sort_order' => $index,
                ],
            );

            $index++;
        }
    }
}
