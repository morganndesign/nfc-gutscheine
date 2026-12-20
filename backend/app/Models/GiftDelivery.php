<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToRestaurant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A gift voucher sent to the recipient's e-mail, now or on `send_on` (decision 2026-12-20).
 *
 * @property string $id
 * @property string $restaurant_id
 * @property string $voucher_id
 * @property string $email
 * @property string|null $sender_name
 * @property Carbon|null $send_on
 * @property string|null $payload The gift link's QR payload (encrypted); null once sent or cancelled
 * @property string $status pending | sent | cancelled | failed
 * @property int $attempts
 * @property Carbon|null $sent_at
 * @property Carbon $created_at
 */
class GiftDelivery extends Model
{
    use BelongsToRestaurant;
    use HasUuids;

    public const PENDING = 'pending';

    public const SENT = 'sent';

    public const CANCELLED = 'cancelled';

    public const FAILED = 'failed';

    protected $guarded = ['id'];

    protected $hidden = ['payload'];

    protected function casts(): array
    {
        return [
            'send_on' => 'date',
            'sent_at' => 'datetime',
            'payload' => 'encrypted',
            'attempts' => 'integer',
        ];
    }

    /** @return BelongsTo<Voucher, $this> */
    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class);
    }
}
