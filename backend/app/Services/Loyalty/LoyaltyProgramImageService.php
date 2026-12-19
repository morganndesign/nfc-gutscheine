<?php

declare(strict_types=1);

namespace App\Services\Loyalty;

use App\Models\LoyaltyProgram;
use App\Models\LoyaltyProgramImage;
use App\Services\Audit\AuditLogger;
use App\Services\Branding\ImageSanitizer;
use App\Support\Actor;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * The pictures of a program's Wallet pass: its own logo (instead of the restaurant's), a strip picture behind the
 * stamps and a stamp icon. Uploads are re-encoded (ImageSanitizer); saving the new version on the program sends
 * the new look to every pass (LoyaltyProgram::booted).
 */
final class LoyaltyProgramImageService
{
    /** Largest side kept and smallest side accepted, per kind. */
    private const SIZES = [
        'logo' => [1200, 32],
        // Apple's strip is 1125×369 at @3x, Google's hero 1032×336.
        'strip' => [1600, 200],
        'stamp' => [400, 32],
        // Lock screen and notifications: Apple draws it at most 87 px, Google's program logo at 660 px.
        'icon' => [660, 64],
    ];

    public function __construct(private readonly AuditLogger $audit) {}

    public function store(Actor $actor, LoyaltyProgram $program, string $kind, UploadedFile $file): LoyaltyProgram
    {
        [$max, $min] = self::SIZES[$kind];
        ['png' => $png, 'width' => $w, 'height' => $h] = ImageSanitizer::png($file, 'image', $max, $min);

        return DB::transaction(function () use ($actor, $program, $kind, $png, $w, $h): LoyaltyProgram {
            LoyaltyProgramImage::query()->updateOrCreate(
                ['program_id' => $program->getKey(), 'kind' => $kind],
                ['mime' => 'image/png', 'width' => $w, 'height' => $h, 'data' => base64_encode($png)],
            );
            $program->forceFill(["{$kind}_version" => hash('sha256', $png)])->save();
            $this->audit->log('loyalty.program_image_updated', $actor, $program, null, ['kind' => $kind, 'width' => $w, 'height' => $h]);

            return $program;
        });
    }

    public function remove(Actor $actor, LoyaltyProgram $program, string $kind): LoyaltyProgram
    {
        return DB::transaction(function () use ($actor, $program, $kind): LoyaltyProgram {
            LoyaltyProgramImage::query()->where('program_id', $program->getKey())->where('kind', $kind)->delete();
            if ($program->getAttribute("{$kind}_version") !== null) {
                $program->forceFill(["{$kind}_version" => null])->save();
                $this->audit->log('loyalty.program_image_removed', $actor, $program, null, ['kind' => $kind]);
            }

            return $program;
        });
    }
}
