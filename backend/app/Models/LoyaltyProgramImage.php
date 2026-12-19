<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A picture of a program's Wallet pass (logo, strip, stamp icon or lock screen icon): a re-encoded PNG, base64 in the database. Always
 * read through its program, which is already scoped to the restaurant.
 *
 * @property string $id
 * @property string $program_id
 * @property string $kind
 * @property string $mime
 * @property int $width
 * @property int $height
 * @property string $data base64
 */
class LoyaltyProgramImage extends Model
{
    use HasUuids;

    public const KINDS = ['logo', 'strip', 'stamp', 'icon'];

    protected $fillable = ['program_id', 'kind', 'mime', 'width', 'height', 'data'];

    protected function casts(): array
    {
        return ['width' => 'integer', 'height' => 'integer'];
    }

    public function png(): ?string
    {
        $bytes = base64_decode($this->data, true);

        return $bytes === false || $bytes === '' ? null : $bytes;
    }
}
