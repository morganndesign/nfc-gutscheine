<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * An iPhone holding a loyalty card in Apple Wallet. Reached only through Wallet's own web service (authenticated
 * per pass), never by staff, so it has no tenant scope; `restaurant_id` keeps it with its restaurant.
 *
 * @property string $id
 * @property string $restaurant_id
 * @property string $card_id
 * @property string $device_library_id
 * @property string $push_token
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read LoyaltyCard $card
 */
class WalletRegistration extends Model
{
    use HasUuids;

    protected $guarded = ['id'];

    /** @return BelongsTo<LoyaltyCard, $this> */
    public function card(): BelongsTo
    {
        return $this->belongsTo(LoyaltyCard::class, 'card_id')->withoutGlobalScopes();
    }
}
