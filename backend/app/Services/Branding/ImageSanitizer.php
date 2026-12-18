<?php

declare(strict_types=1);

namespace App\Services\Branding;

use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

/**
 * Turns an uploaded PNG or JPEG into a clean PNG: decoded and drawn again (transparency kept, scaled down to a
 * maximum side), so what is served never carries metadata, polyglot or script payloads of the original file.
 */
final class ImageSanitizer
{
    /**
     * Largest source accepted, checked from the file header before decoding: GD holds 4 bytes per pixel, so a few
     * hundred kilobytes of PNG declaring 12000 × 12000 pixels would need over half a gigabyte (decompression bomb).
     * 4096 × 4096 (~64 MB decoded) still fits a PHP-FPM worker with its default 128 MB.
     */
    public const MAX_SOURCE_SIDE = 4096;

    /**
     * @param  string  $field  the request field the validation errors belong to
     * @param  string  $messages  'logo' or 'image': which wording the size errors use
     * @return array{png: string, width: int, height: int}
     */
    public static function png(UploadedFile $file, string $field, int $maxSide, int $minSide, string $messages = 'image'): array
    {
        $bytes = (string) file_get_contents($file->getRealPath());
        $info = @getimagesizefromstring($bytes);
        if ($info === false || ! in_array($info[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG], true)) {
            throw ValidationException::withMessages([$field => __('api.logo_unreadable')]);
        }
        if (max($info[0], $info[1]) > self::MAX_SOURCE_SIDE) {
            throw ValidationException::withMessages([$field => __("api.{$messages}_too_large", ['max' => self::MAX_SOURCE_SIDE])]);
        }

        $source = @imagecreatefromstring($bytes);
        unset($bytes);
        if (! $source instanceof GdImage) {
            throw ValidationException::withMessages([$field => __('api.logo_unreadable')]);
        }
        [$width, $height] = [imagesx($source), imagesy($source)];
        if (min($width, $height) < $minSide) {
            throw ValidationException::withMessages([$field => __("api.{$messages}_too_small", ['min' => $minSide])]);
        }

        $scale = min(1, $maxSide / max($width, $height));
        $w = max(1, (int) round($width * $scale));
        $h = max(1, (int) round($height * $scale));
        $canvas = imagecreatetruecolor($w, $h);
        imagealphablending($canvas, false);
        imagesavealpha($canvas, true);
        imagefill($canvas, 0, 0, (int) imagecolorallocatealpha($canvas, 0, 0, 0, 127));
        imagecopyresampled($canvas, $source, 0, 0, 0, 0, $w, $h, $width, $height);

        ob_start();
        imagepng($canvas, null, 9);

        return ['png' => (string) ob_get_clean(), 'width' => $w, 'height' => $h];
    }
}
