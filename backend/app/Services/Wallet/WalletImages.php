<?php

declare(strict_types=1);

namespace App\Services\Wallet;

use GdImage;
use RuntimeException;

/**
 * The pictures of a Wallet pass, drawn on the server: the icon (lock screen, notifications), the restaurant's logo
 * scaled into Apple's logo box, and for stamp cards the strip with one circle per stamp (filled = collected).
 * Everything is drawn at three times the size and scaled down, so the circles have smooth edges.
 */
final class WalletImages
{
    /** @return array{0: int<0, 255>, 1: int<0, 255>, 2: int<0, 255>} */
    public static function rgb(string $hex): array
    {
        $hex = ltrim($hex, '#');
        if (preg_match('/^[0-9a-fA-F]{6}$/', $hex) !== 1) {
            $hex = '1F2937';
        }

        return [self::byte(substr($hex, 0, 2)), self::byte(substr($hex, 2, 2)), self::byte(substr($hex, 4, 2))];
    }

    /** @return int<0, 255> */
    private static function byte(string $pair): int
    {
        return max(0, min(255, (int) hexdec($pair)));
    }

    /** White on dark colours, near-black on light ones. */
    public static function foreground(string $hex): string
    {
        [$r, $g, $b] = self::rgb($hex);

        return (0.2126 * $r + 0.7152 * $g + 0.0722 * $b) / 255 > 0.6 ? '#111827' : '#FFFFFF';
    }

    /** A square icon in the card colour with a ring and a dot in the text colour. */
    public static function icon(string $color, int $size): string
    {
        $scale = 3;
        $big = $size * $scale;
        $image = self::canvas($big, $big, $color);
        [$fr, $fg, $fb] = self::rgb(self::foreground($color));
        [$br, $bg, $bb] = self::rgb($color);
        $front = (int) imagecolorallocate($image, $fr, $fg, $fb);
        $back = (int) imagecolorallocate($image, $br, $bg, $bb);
        $c = intdiv($big, 2);
        imagefilledellipse($image, $c, $c, (int) ($big * 0.72), (int) ($big * 0.72), $front);
        imagefilledellipse($image, $c, $c, (int) ($big * 0.56), (int) ($big * 0.56), $back);
        imagefilledellipse($image, $c, $c, (int) ($big * 0.28), (int) ($big * 0.28), $front);

        return self::png(self::resize($image, $size, $size));
    }

    /**
     * The stamp strip: up to 10 circles a row, collected ones filled.
     *
     * @param  int  $width  Apple's strip box: 375×123 points (750×246 at @2x)
     */
    public static function stamps(string $color, int $required, int $collected, int $width, int $height): string
    {
        $scale = 3;
        [$w, $h] = [$width * $scale, $height * $scale];
        $image = self::canvas($w, $h, $color);
        [$fr, $fg, $fb] = self::rgb(self::foreground($color));
        [$br, $bg, $bb] = self::rgb($color);
        $front = (int) imagecolorallocate($image, $fr, $fg, $fb);
        $faint = (int) imagecolorallocatealpha($image, $fr, $fg, $fb, 80);
        $back = (int) imagecolorallocate($image, $br, $bg, $bb);

        $required = max(1, min(50, $required));
        $perRow = min(10, $required);
        $rows = (int) ceil($required / $perRow);
        // Wallet shows the strip "aspect fill": on current iPhones the strip area is taller than 375x123, so up to
        // ~8% of each side is cut off. Stamps stay inside the middle 76% (seen clipped on an iPhone, 2026-12-17).
        $cell = min(($w * 0.76) / $perRow, ($h * 0.8) / $rows);
        $diameter = (int) ($cell * 0.78);
        $ring = max(2, (int) ($diameter * 0.09));
        $left = ($w - $cell * $perRow) / 2 + $cell / 2;
        $top = ($h - $cell * $rows) / 2 + $cell / 2;

        for ($i = 0; $i < $required; $i++) {
            $x = (int) ($left + ($i % $perRow) * $cell);
            $y = (int) ($top + intdiv($i, $perRow) * $cell);
            if ($i < $collected) {
                imagefilledellipse($image, $x, $y, $diameter, $diameter, $front);
                imagefilledellipse($image, $x, $y, (int) ($diameter * 0.34), (int) ($diameter * 0.34), $back);
            } else {
                imagefilledellipse($image, $x, $y, $diameter, $diameter, $faint);
                imagefilledellipse($image, $x, $y, $diameter - 2 * $ring, $diameter - 2 * $ring, $back);
            }
        }

        return self::png(self::resize($image, $width, $height));
    }

    /** The restaurant's logo (PNG bytes) fitted into a box, transparent around it. */
    public static function logo(string $png, int $maxWidth, int $maxHeight): ?string
    {
        $source = @imagecreatefromstring($png);
        if (! $source instanceof GdImage) {
            return null;
        }
        [$sw, $sh] = [imagesx($source), imagesy($source)];
        $scale = min($maxWidth / $sw, $maxHeight / $sh);
        $w = max(1, (int) round($sw * $scale));
        $h = max(1, (int) round($sh * $scale));
        $canvas = self::blank($w, $h);
        imagealphablending($canvas, false);
        imagesavealpha($canvas, true);
        imagefill($canvas, 0, 0, (int) imagecolorallocatealpha($canvas, 0, 0, 0, 127));
        imagecopyresampled($canvas, $source, 0, 0, 0, 0, $w, $h, $sw, $sh);

        return self::png($canvas);
    }

    /**
     * A square program logo for Google Wallet (shown in a circle): the restaurant's logo on white, or the stamp icon
     * in the card colour when there is none.
     */
    public static function squareLogo(string $color, ?string $png, int $size): string
    {
        $source = $png === null ? false : @imagecreatefromstring($png);
        if (! $source instanceof GdImage) {
            return self::icon($color, $size);
        }
        $canvas = self::canvas($size, $size, '#FFFFFF');
        [$sw, $sh] = [imagesx($source), imagesy($source)];
        // The circle crop keeps about the middle 70 %.
        $scale = min($size * 0.66 / $sw, $size * 0.66 / $sh);
        $w = max(1, (int) round($sw * $scale));
        $h = max(1, (int) round($sh * $scale));
        imagecopyresampled($canvas, $source, intdiv($size - $w, 2), intdiv($size - $h, 2), 0, 0, $w, $h, $sw, $sh);

        return self::png($canvas);
    }

    private static function canvas(int $w, int $h, string $color): GdImage
    {
        $image = self::blank($w, $h);
        [$r, $g, $b] = self::rgb($color);
        imagefill($image, 0, 0, (int) imagecolorallocate($image, $r, $g, $b));
        imagealphablending($image, true);

        return $image;
    }

    private static function resize(GdImage $image, int $w, int $h): GdImage
    {
        $out = self::blank($w, $h);
        imagecopyresampled($out, $image, 0, 0, 0, 0, $w, $h, imagesx($image), imagesy($image));

        return $out;
    }

    private static function blank(int $w, int $h): GdImage
    {
        $image = imagecreatetruecolor(max(1, $w), max(1, $h));
        if (! $image instanceof GdImage) {
            throw new RuntimeException('Out of memory for a Wallet image.');
        }

        return $image;
    }

    private static function png(GdImage $image): string
    {
        ob_start();
        imagepng($image, null, 9);

        return (string) ob_get_clean();
    }
}
