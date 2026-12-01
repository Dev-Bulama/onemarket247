<?php

namespace App\Http\Controllers\Api\V1\Vendor;

use App\Http\Controllers\Controller;
use App\Models\Attribute;
use App\Models\AttributeValue;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * The variation-eligible attributes (Colour, Size, etc.) and their values,
 * for the mobile vendor app's "add a variation" picker — the web Filament
 * equivalent is VariationsRelationManager's CheckboxList, which reads the
 * same is_variation flag.
 */
class AttributeController extends Controller
{
    public function index(): JsonResponse
    {
        $attributes = Attribute::where('is_variation', true)
            ->with('values')
            ->orderBy('sort_order')
            ->get()
            ->map(fn (Attribute $attribute) => [
                'id' => $attribute->id,
                'name' => $attribute->name,
                'input_type' => $attribute->input_type->value,
                'values' => $attribute->values->map(fn ($value) => [
                    'id' => $value->id,
                    'value' => $value->value,
                    'color_code' => $value->color_code,
                ])->values(),
            ]);

        return ApiResponse::success($attributes);
    }

    /**
     * Lets a vendor add a value the preset list doesn't have yet (e.g. a
     * "750g" under Weight) instead of being stuck with only what an admin
     * already seeded via the Attributes resource. Attribute values are a
     * shared, marketplace-wide catalog (see AttributeValue's unique
     * [attribute_id, slug] index, same one the admin panel's
     * ValuesRelationManager writes to) rather than per-vendor, so this
     * firstOrCreate()s by slug: a second vendor typing the same value
     * reuses it instead of creating a near-duplicate.
     */
    public function storeValue(Request $request, Attribute $attribute): JsonResponse
    {
        abort_unless($attribute->is_variation, 404);

        $validated = $request->validate([
            'value' => ['required', 'string', 'max:255'],
        ]);

        $slug = Str::slug($validated['value']);

        // A value made entirely of symbols/emoji (e.g. "***") slugifies to
        // "" — reject it rather than silently colliding with every other
        // such value under this attribute via the unique index.
        abort_if($slug === '', 422, 'Please enter a value using letters or numbers.');

        $attributeValue = AttributeValue::firstOrCreate(
            ['attribute_id' => $attribute->id, 'slug' => $slug],
            ['value' => $validated['value']],
        );

        return ApiResponse::success([
            'id' => $attributeValue->id,
            'value' => $attributeValue->value,
            'color_code' => $attributeValue->color_code,
        ], status: 201);
    }
}
