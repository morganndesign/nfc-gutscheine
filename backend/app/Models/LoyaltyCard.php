<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\LoyaltyCardStatus;
use App\Models\Concerns\BelongsToRestaurant;
use App\Services\Wallet\WalletUpdates;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A guest's member card in one program. `balance` is always the sum of its events (stamps or points).
 *
 * @property string $id
 * @property string $restaurant_id
 * @property string $program_id
 * @property string $customer_id
 * @property string $number
 * @property string $qr_hash
 * @property string $qr_secret The QR payload (encrypted at rest)
 * @property string $view_token_hash
 * @property int $balance
 * @property int $lifetime_earned
 * @property int $rewards_redeemed
 * @property int $visits
 * @property Carbon|null $last_visit_at
 * @property Carbon|null $birthday
 * @property string|null $message The latest message from the restaurant, shown on the pass
 * @property Carbon|null $message_at
 * @property Carbon|null $birthday_greeted_on
 * @property Carbon|null $winback_sent_at when the program's automatic "we miss you" message last went to this card
 * @property LoyaltyCardStatus $status
 * @property Carbon|null $google_wallet_at When the guest first asked for the "Add to Google Wallet" link
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read LoyaltyProgram $program
 * @property-read Customer $customer
 */
class LoyaltyCard extends Model
{
    use BelongsToRestaurant;
    use HasUuids;

    protected $guarded = ['id'];

    protected $hidden = ['qr_hash', 'qr_secret', 'view_token_hash'];

    protected $attributes = [
        'balance' => 0,
        'lifetime_earned' => 0,
        'rewards_redeemed' => 0,
        'visits' => 0,
        'status' => 'active',
    ];

    /**
     * One card for everything, in the member list only: the guest's programs, money and visits (never stored).
     *
     * @var array<string, mixed>|null
     */
    public ?array $oneCardSummary = null;

    protected function casts(): array
    {
        return [
            'qr_secret' => 'encrypted',
            'balance' => 'integer',
            'lifetime_earned' => 'integer',
            'rewards_redeemed' => 'integer',
            'visits' => 'integer',
            'last_visit_at' => 'datetime',
            'birthday' => 'date',
            'message_at' => 'datetime',
            'birthday_greeted_on' => 'date',
            'winback_sent_at' => 'datetime',
            'status' => LoyaltyCardStatus::class,
            'google_wallet_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<LoyaltyProgram, $this> */
    public function program(): BelongsTo
    {
        return $this->belongsTo(LoyaltyProgram::class, 'program_id');
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    /** @return HasMany<LoyaltyEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(LoyaltyEvent::class, 'card_id');
    }

    /**
     * Search by card number or the guest's name, e-mail or phone.
     *
     * @param  Builder<LoyaltyCard>  $query
     * @return Builder<LoyaltyCard>
     */
    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        if ($term === null || trim($term) === '') {
            return $query;
        }
        $like = '%'.addcslashes(trim($term), '%_\\').'%';

        return $query->where(static function (Builder $q) use ($like): void {
            $q->where('number', 'like', $like)
                ->orWhereHas('customer', static function (Builder $c) use ($like): void {
                    $c->where('first_name', 'like', $like)
                        ->orWhere('last_name', 'like', $like)
                        ->orWhere('email', 'like', $like)
                        ->orWhere('phone', 'like', $like);
                });
        });
    }

    protected static function booted(): void
    {
        // Apple and Google Wallet show balance, visits and status: a pass holding this card is told to update.
        static::updated(static function (LoyaltyCard $card): void {
            if ($card->wasChanged(['balance', 'visits', 'status'])) {
                WalletUpdates::cardChanged($card);
            }
        });
    }
}
