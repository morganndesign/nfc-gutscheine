<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\LoyaltyEventType;
use App\Models\Concerns\BelongsToRestaurant;
use App\Models\Concerns\HashChained;
use App\Models\Concerns\Immutable;
use App\Models\Contracts\HashChainedRecord;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One entry of a loyalty card's history: append-only and hash-chained per restaurant. Every row satisfies
 * balance_after = balance_before + amount; corrections are new entries.
 *
 * @property string $id
 * @property string $restaurant_id
 * @property string $card_id
 * @property LoyaltyEventType $type
 * @property int $amount
 * @property int $balance_before
 * @property int $balance_after
 * @property string|null $reward_id
 * @property string|null $reward_name
 * @property int|null $spend
 * @property string|null $idempotency_key
 * @property string|null $note
 * @property string|null $user_id
 * @property string|null $device_id
 * @property Carbon $created_at
 * @property string $chain_scope
 * @property int $chain_seq
 * @property string $prev_hash
 * @property string $entry_hash
 * @property-read LoyaltyCard $card
 * @property-read User|null $user
 */
class LoyaltyEvent extends Model implements HashChainedRecord
{
    use BelongsToRestaurant;
    use HashChained;
    use HasUuids;
    use Immutable;

    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'type' => LoyaltyEventType::class,
            'amount' => 'integer',
            'balance_before' => 'integer',
            'balance_after' => 'integer',
            'spend' => 'integer',
            'chain_seq' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    public static function chainName(): string
    {
        return 'loyalty_events';
    }

    public function chainAttributes(): array
    {
        return [
            'id', 'restaurant_id', 'card_id', 'type', 'amount', 'balance_before', 'balance_after', 'reward_id',
            'reward_name', 'spend', 'idempotency_key', 'note', 'user_id', 'device_id', 'created_at',
        ];
    }

    /** @return BelongsTo<LoyaltyCard, $this> */
    public function card(): BelongsTo
    {
        return $this->belongsTo(LoyaltyCard::class, 'card_id');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }
}
