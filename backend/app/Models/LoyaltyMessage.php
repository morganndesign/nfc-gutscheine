<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToRestaurant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A message the restaurant sent to the members of a loyalty program (shown on their Wallet pass), or the day's
 * automatic birthday greetings or "we miss you" messages of a program.
 *
 * @property string $id
 * @property string $restaurant_id
 * @property string $program_id
 * @property string $kind
 * @property string $audience
 * @property string $body
 * @property int $recipients
 * @property int $wallet_devices
 * @property string|null $user_id
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class LoyaltyMessage extends Model
{
    use BelongsToRestaurant;
    use HasUuids;

    public const KIND_MANUAL = 'manual';

    public const KIND_BIRTHDAY = 'birthday';

    /** The program's automatic "we miss you" message, sent by itself to guests not seen for a while. */
    public const KIND_WINBACK = 'winback';

    /** Every member of the program. */
    public const AUDIENCE_ALL = 'all';

    /** Members who have not been in for 30 days or more. */
    public const AUDIENCE_INACTIVE = 'inactive';

    /** Members who already have enough for a reward. */
    public const AUDIENCE_REWARD_READY = 'reward_ready';

    public const AUDIENCES = [self::AUDIENCE_ALL, self::AUDIENCE_INACTIVE, self::AUDIENCE_REWARD_READY];

    public const INACTIVE_DAYS = 30;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'recipients' => 'integer',
            'wallet_devices' => 'integer',
        ];
    }
}
