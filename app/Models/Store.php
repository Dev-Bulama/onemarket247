<?php

namespace App\Models;

use App\Enums\StoreStatus;
use App\Models\Scopes\BelongsToVendorScope;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Store extends Model
{
    use HasFactory, SoftDeletes;

    protected static function booted(): void
    {
        static::addGlobalScope(new BelongsToVendorScope);
    }

    protected $fillable = [
        'vendor_id', 'name', 'slug', 'description', 'email', 'phone', 'address',
        'country_id', 'state_id', 'city_id', 'status', 'is_verified', 'is_featured',
        'minimum_order_amount', 'seo_title', 'seo_description', 'social_links',
        'working_hours', 'vacation_message',
    ];

    protected function casts(): array
    {
        return [
            'status' => StoreStatus::class,
            'is_verified' => 'boolean',
            'is_featured' => 'boolean',
            'social_links' => 'array',
            'working_hours' => 'array',
        ];
    }

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    public function country(): BelongsTo
    {
        return $this->belongsTo(Country::class);
    }

    public function state(): BelongsTo
    {
        return $this->belongsTo(State::class);
    }

    public function city(): BelongsTo
    {
        return $this->belongsTo(City::class);
    }

    public function staff(): HasMany
    {
        return $this->hasMany(StoreStaff::class);
    }

    /**
     * A short "City, State, Country" locality line for places (the product
     * page, a storefront vendor card) that want to show roughly where a
     * vendor ships from without the full street address — unlike the store
     * page's own address block, this doesn't require $address to be filled
     * in, since city/state/country are commonly set even when it isn't.
     */
    public function locationLabel(): ?string
    {
        $parts = array_filter([$this->city?->name, $this->state?->name, $this->country?->name]);

        return $parts === [] ? null : implode(', ', $parts);
    }

    public function addresses(): MorphMany
    {
        return $this->morphMany(Address::class, 'addressable');
    }

    public function isOpen(): bool
    {
        return $this->status === StoreStatus::Active;
    }
}
