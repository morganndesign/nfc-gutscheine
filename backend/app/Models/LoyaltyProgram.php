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
 * @property string|null $text_color Wallet pass text; null = white or black, whichever reads on the colour
 * @property string|null $stamp_color Wallet stamps; null = the text colour
 * @property bool $show_name the restaurant's name next to the logo on the pass too (without a logo it always shows)
 * @property int $logo_scale logo height in Apple Wallet's logo box, percent (40–100)
 * @property int $strip_position which part of a tall strip picture shows, 0 top … 100 bottom
 * @property string|null $logo_version
 * @property string|null $strip_version
 * @property string|null $stamp_version
 * @property string|null $icon_version
 * @property string|null $info_reservation_url
 * @property string|null $info_phone
 * @property string|null $info_email
 * @property string|null $info_website
 * @property string|null $info_address
 * @property string|null $info_hours
 * @property string|null $info_privacy_url
 * @property string|null $info_menu_url
 * @property string|null $info_review_url
 * @property string|null $info_instagram_url
 * @property string|null $info_facebook_url
 * @property string|null $info_tiktok_url
 * @property string $join_code
 * @property bool $join_enabled
 * @property bool $ask_phone
 * @property bool $ask_birthday
 * @property string|null $terms
 * @property string|null $birthday_message
 * @property string|null $winback_message sent by itself to guests not seen for winback_days (once per absence)
 * @property int $winback_days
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

    /** What guests find on the back of the pass. */
    public const INFO = ['info_reservation_url', 'info_phone', 'info_email', 'info_website', 'info_address', 'info_hours', 'info_privacy_url', ...self::LINKS];

    /** Links for guests: on the back of the pass and as buttons on the card page, in this order. */
    public const LINKS = ['info_menu_url', 'info_review_url', 'info_instagram_url', 'info_facebook_url', 'info_tiktok_url'];

    protected $guarded = ['id', 'restaurant_id', 'join_code', 'status', 'logo_version', 'strip_version', 'stamp_version', 'icon_version'];

    protected $attributes = [
        'welcome_bonus' => 0,
        'color' => '#1F2937',
        'show_name' => false,
        'logo_scale' => 80,
        'strip_position' => 50,
        'winback_days' => 30,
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
            'show_name' => 'boolean',
            'logo_scale' => 'integer',
            'strip_position' => 'integer',
            'winback_days' => 'integer',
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

    /** @return HasMany<LoyaltyProgramImage, $this> */
    public function images(): HasMany
    {
        return $this->hasMany(LoyaltyProgramImage::class, 'program_id');
    }

    /** @return HasMany<LoyaltyCard, $this> */
    public function cards(): HasMany
    {
        return $this->hasMany(LoyaltyCard::class, 'program_id');
    }

    protected static function booted(): void
    {
        // Name, design, rule, status and location are on every pass of the program.
        static::updated(static function (LoyaltyProgram $program): void {
            if ($program->wasChanged(['name', 'color', 'text_color', 'stamp_color', 'show_name', 'logo_scale', 'strip_position', 'logo_version', 'strip_version', 'stamp_version', 'icon_version', ...self::INFO, 'stamps_required', 'points_per_unit', 'terms', 'status', 'location_lat', 'location_lng', 'location_text'])) {
                WalletUpdates::programChanged((string) $program->getKey());
            }
        });
    }
}
