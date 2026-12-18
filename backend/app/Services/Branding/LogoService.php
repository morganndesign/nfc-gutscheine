<?php

declare(strict_types=1);

namespace App\Services\Branding;

use App\Models\Restaurant;
use App\Models\RestaurantLogo;
use App\Services\Audit\AuditLogger;
use App\Support\Actor;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * Stores a restaurant's logo. The upload is decoded and drawn again (PNG, transparency kept, at most 1200 px), so
 * what is served is always a clean image: no metadata, no polyglot or script payload of the original file.
 */
final class LogoService
{
    private const MAX_SIDE = 1200;

    private const MIN_SIDE = 32;

    public function __construct(private readonly AuditLogger $audit) {}

    public function store(Actor $actor, Restaurant $restaurant, UploadedFile $file): RestaurantLogo
    {
        ['png' => $png, 'width' => $w, 'height' => $h] = ImageSanitizer::png($file, 'logo', self::MAX_SIDE, self::MIN_SIDE, 'logo');

        return DB::transaction(function () use ($actor, $restaurant, $png, $w, $h): RestaurantLogo {
            $logo = RestaurantLogo::query()->updateOrCreate(
                ['restaurant_id' => $restaurant->getKey()],
                ['mime' => 'image/png', 'width' => $w, 'height' => $h, 'data' => base64_encode($png)],
            );
            $settings = $restaurant->settings;
            $settings->logo_version = hash('sha256', $png);
            $settings->save();
            $this->audit->log('restaurant.logo_updated', $actor, $settings, null, ['width' => $w, 'height' => $h]);

            return $logo;
        });
    }

    public function remove(Actor $actor, Restaurant $restaurant): void
    {
        DB::transaction(function () use ($actor, $restaurant): void {
            RestaurantLogo::query()->whereKey($restaurant->getKey())->delete();
            $settings = $restaurant->settings;
            if ($settings->logo_version !== null) {
                $settings->logo_version = null;
                $settings->save();
                $this->audit->log('restaurant.logo_removed', $actor, $settings);
            }
        });
    }
}
