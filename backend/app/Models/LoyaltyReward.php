<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToRestaurant;
use App\Services\Wallet\WalletUpdates;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Something a guest gets for stamps or points, e.g. "Free coffee" for 10 stamps.
 *
 * @property string $id
 * @property string $restaurant_id
 * @property string $program_id
 * @property string $name
 * @property string|null $description
 * @property int $cost
 * @property bool $active
 * @property-read LoyaltyProgram $program
 */
class LoyaltyReward extends Model
{
    use BelongsToRestaurant;
    use HasUuids;

    protected $guarded = ['id', 'restaurant_id', 'program_id'];

    protected $attributes = ['active' => true];

    protected function casts(): array
    {
        return [
            'cost' => 'integer',
            'active' => 'boolean',
        ];
    }

    /** @return BelongsTo<LoyaltyProgram, $this> */
    public function program(): BelongsTo
    {
        return $this->belongsTo(LoyaltyProgram::class, 'program_id');
    }

    protected static function booted(): void
    {
        // The rewards are on the back of every pass of the program.
        $changed = static function (LoyaltyReward $reward): void {
            WalletUpdates::programChanged((string) $reward->program_id);
        };
        static::saved($changed);
        static::deleted($changed);
    }
}
