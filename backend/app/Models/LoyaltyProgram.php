<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\LoyaltyProgramType;
use App\Models\Concerns\BelongsToRestaurant;
use App\Services\Wallet\WalletUpdates;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A restaurant's loyalty program: a stamp card or a points card, with its rewards and public join link.
 *
 * @property string $id
 * @property string $restaurant_id
 * @property LoyaltyProgramType $type
 * @property string $name
 * @property string|null $description
 * @property int|null $stamps_required
 * @property int|null $points_per_unit
 * @property int $welcome_bonus
 * @property string $color
 * @property string $join_code
 * @property bool $join_enabled
 * @property bool $ask_phone
 * @property bool $ask_birthday
 * @property string|null $terms
 * @property string|null $birthday_message
 * @property float|null $location_lat
 * @property float|null $location_lng
 * @property string|null $location_text
 * @property string $status
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Restaurant $restaurant
 */
class LoyaltyProgram extends Model
{
    use BelongsToRestaurant;
    use HasUuids;

    public const STATUS_ACTIVE = 'active';

    public const STATUS_ARCHIVED = 'archived';

    protected $guarded = ['id', 'restaurant_id', 'join_code', 'status'];

    protected $attributes = [
        'welcome_bonus' => 0,
        'color' => '#1F2937',
        'join_enabled' => true,
        'ask_phone' => false,
        'ask_birthday' => false,
        'status' => self::STATUS_ACTIVE,
    ];

    protected function casts(): array
    {
        return [
            'type' => LoyaltyProgramType::class,
            'stamps_required' => 'integer',
            'points_per_unit' => 'integer',
            'welcome_bonus' => 'integer',
            'join_enabled' => 'boolean',
            'ask_phone' => 'boolean',
            'ask_birthday' => 'boolean',
            'location_lat' => 'float',
            'location_lng' => 'float',
        ];
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    /** @return HasMany<LoyaltyReward, $this> */
    public function rewards(): HasMany
    {
        return $this->hasMany(LoyaltyReward::class, 'program_id');
    }

    /** @return HasMany<LoyaltyCard, $this> */
    public function cards(): HasMany
    {
        return $this->hasMany(LoyaltyCard::class, 'program_id');
    }

    protected static function booted(): void
    {
        // Name, colour, rule, status and location are on every pass of the program.
        static::updated(static function (LoyaltyProgram $program): void {
            if ($program->wasChanged(['name', 'color', 'stamps_required', 'points_per_unit', 'terms', 'status', 'location_lat', 'location_lng', 'location_text'])) {
                WalletUpdates::programChanged((string) $program->getKey());
            }
        });
    }
}
