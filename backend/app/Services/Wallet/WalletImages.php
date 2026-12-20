<?php

declare(strict_types=1);

namespace App\Services\Wallet;

use GdImage;
use RuntimeException;

/**
 * The pictures of a Wallet pass, drawn on the server: the icon (lock screen, notifications), the logo scaled into
 * Apple's logo box, and the strip: the restaurant's strip picture (if any) and, for stamp cards, one circle per stamp
 * (filled = collected, or the restaurant's stamp icon). Everything is drawn at three times the size and scaled down,
 * so the circles have smooth edges.
 */
final class WalletImages
{
    /** Geist (SIL Open Font License, resources/fonts/OFL.txt), for the dates under the stamps. */
    private const FONT = __DIR__.'/../../../resources/fonts/Geist-SemiBold.ttf';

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
    public static function icon(string $color, int $size, ?string $foreground = null): string
    {
        $scale = 3;
        $big = $size * $scale;
        $image = self::canvas($big, $big, $color);
        [$fr, $fg, $fb] = self::rgb($foreground ?? self::foreground($color));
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
     * The strip: the design's strip picture (cropped to fill) or the card colour, and for a stamp card one circle per
     * stamp, up to 10 a row, collected ones filled. Null for a points card without a strip picture (no strip then).
     *
     * @param  int|null  $required  stamps that fill the card; null for a points card
     * @param  int  $width  Apple's strip box: 375×123 points (750×246 at @2x); Google's hero image: 1032×336
     * @param  list<string>  $dates  a short date under each collected stamp, oldest first ("12.12."); none = no dates
     */
    public static function strip(WalletDesign $design, ?int $required, int $collected, int $width, int $height, array $dates = []): ?string
    {
        $photo = $design->strip === null ? false : @imagecreatefromstring($design->strip);
        $photo = $photo instanceof GdImage ? $photo : null;
        if ($required === null && $photo === null) {
            return null;
        }
        $scale = 3;
        [$w, $h] = [$width * $scale, $height * $scale];
        $image = self::canvas($w, $h, $design->background);
        if ($photo !== null) {
            self::cover($image, $photo, $w, $h, $design->stripPosition);
        }
        if ($required === null) {
            return self::png(self::resize($image, $width, $height));
        }

        [$fr, $fg, $fb] = self::rgb($design->stampColor);
        [$br, $bg, $bb] = self::rgb($design->background);
        $front = (int) imagecolorallocate($image, $fr, $fg, $fb);
        $faint = (int) imagecolorallocatealpha($image, $fr, $fg, $fb, 80);
        $back = (int) imagecolorallocate($image, $br, $bg, $bb);
        // On a picture the empty circles keep some of the card colour, so the stamps stay readable on any photo.
        $backdrop = $photo !== null ? (int) imagecolorallocatealpha($image, $br, $bg, $bb, 45) : $back;
        $icon = $design->stamp === null ? false : @imagecreatefromstring($design->stamp);
        $icon = $icon instanceof GdImage ? $icon : null;

        $required = max(1, min(50, $required));
        $perRow = min(10, $required);
        $rows = (int) ceil($required / $perRow);
        // Wallet shows the strip "aspect fill": on current iPhones the strip area is taller than 375x123, so up to
        // ~8% of each side is cut off. Stamps stay inside the middle 76% (seen clipped on an iPhone, 2026-12-17).
        // With dates every row also holds a line of small text under its circles.
        $font = $dates !== [] && function_exists('imagettftext') && is_file(self::FONT) ? self::FONT : null;
        $label = $font !== null ? 0.34 : 0.0;
        $cell = min(($w * 0.76) / $perRow, ($h * 0.8) / ($rows * (1 + $label)));
        $rowHeight = $cell * (1 + $label);
        $diameter = (int) ($cell * 0.78);
        $ring = max(2, (int) ($diameter * 0.09));
        $left = ($w - $cell * $perRow) / 2 + $cell / 2;
        $top = ($h - $rowHeight * $rows) / 2 + $cell / 2;

        for ($i = 0; $i < $required; $i++) {
            $x = (int) ($left + ($i % $perRow) * $cell);
            $y = (int) ($top + intdiv($i, $perRow) * $rowHeight);
            if ($font !== null && $i < $collected && isset($dates[$i])) {
                self::label($image, $font, $dates[$i], $x, (int) ($y + $cell * 0.5 + $cell * $label * 0.62), $cell * 0.2, $cell * 0.96, $front, $photo !== null ? $backdrop : null);
            }
            if ($i < $collected && $icon !== null) {
                // The restaurant's stamp icon on the card colour, in a ring of the stamp colour.
                imagefilledellipse($image, $x, $y, $diameter, $diameter, $front);
                imagefilledellipse($image, $x, $y, $diameter - 2 * $ring, $diameter - 2 * $ring, $back);
                self::fit($image, $icon, $x, $y, (int) (($diameter - 2 * $ring) * 0.7));
            } elseif ($i < $collected) {
                imagefilledellipse($image, $x, $y, $diameter, $diameter, $front);
                imagefilledellipse($image, $x, $y, (int) ($diameter * 0.34), (int) ($diameter * 0.34), $back);
            } else {
                if ($photo !== null) {
                    imagefilledellipse($image, $x, $y, $diameter, $diameter, $backdrop);
                }
                imagefilledellipse($image, $x, $y, $diameter, $diameter, $faint);
                imagefilledellipse($image, $x, $y, $diameter - 2 * $ring, $diameter - 2 * $ring, $photo !== null ? $backdrop : $back);
            }
        }

        return self::png(self::resize($image, $width, $height));
    }

    /**
     * A short text centred on x with its baseline-middle at y, shrunk to fit $maxWidth; on a photo it sits on a soft
     * patch of the card colour so it stays readable.
     */
    private static function label(GdImage $image, string $font, string $text, int $x, int $y, float $size, float $maxWidth, int $color, ?int $backdrop): void
    {
        $box = imagettfbbox($size, 0, $font, $text);
        if ($box === false) {
            return;
        }
        $width = $box[2] - $box[0];
        if ($width > $maxWidth && $width > 0) {
            $size *= $maxWidth / $width;
            $box = imagettfbbox($size, 0, $font, $text);
            if ($box === false) {
                return;
            }
            $width = $box[2] - $box[0];
        }
        $height = $box[1] - $box[7];
        $baseline = (int) ($y + $height / 2);
        if ($backdrop !== null) {
            $pad = (int) ($size * 0.3);
            imagefilledrectangle($image, (int) ($x - $width / 2 - $pad), $baseline - $height - $pad, (int) ($x + $width / 2 + $pad), $baseline + $pad, $backdrop);
        }
        imagettftext($image, $size, 0, (int) ($x - $width / 2 - $box[0]), $baseline, $color, $font, $text);
    }

    /**
     * The picture cropped so it fills the whole box: centred across, and from top (0) to bottom (100) as the
     * restaurant chose for a picture taller than the box.
     */
    private static function cover(GdImage $target, GdImage $source, int $w, int $h, int $position = 50): void
    {
        [$sw, $sh] = [imagesx($source), imagesy($source)];
        $ratio = max($w / $sw, $h / $sh);
        $cw = $w / $ratio;
        $ch = $h / $ratio;
        imagecopyresampled($target, $source, 0, 0, (int) (($sw - $cw) / 2), (int) (($sh - $ch) * $position / 100), $w, $h, (int) $cw, (int) $ch);
    }

    /** The picture fitted into a square box centred on x, y, transparency kept. */
    private static function fit(GdImage $target, GdImage $source, int $x, int $y, int $box): void
    {
        [$sw, $sh] = [imagesx($source), imagesy($source)];
        $scale = min($box / $sw, $box / $sh);
        $w = max(1, (int) round($sw * $scale));
        $h = max(1, (int) round($sh * $scale));
        imagecopyresampled($target, $source, $x - intdiv($w, 2), $y - intdiv($h, 2), 0, 0, $w, $h, $sw, $sh);
    }

    /**
     * The logo for Apple Wallet's logo box (160 × 50 pt, top left of the pass), drawn at $percent of the box height
     * with an even transparent margin above and to the left, so it does not touch the card's edges. The picture is
     * only as wide as the logo plus that margin, so the restaurant's name (if shown) follows right after it.
     */
    public static function passLogo(string $png, int $scale, int $percent): ?string
    {
        $source = @imagecreatefromstring($png);
        if (! $source instanceof GdImage) {
            return null;
        }
        [$boxW, $boxH] = [160 * $scale, 50 * $scale];
        $percent = max(40, min(100, $percent));
        $inset = (int) round($boxH * (100 - $percent) / 200);
        [$sw, $sh] = [imagesx($source), imagesy($source)];
        $fit = min(($boxW - $inset) / $sw, ($boxH - 2 * $inset) / $sh);
        $w = max(1, (int) round($sw * $fit));
        $h = max(1, (int) round($sh * $fit));
        $canvas = self::blank($w + $inset, $boxH);
        imagealphablending($canvas, false);
        imagesavealpha($canvas, true);
        imagefill($canvas, 0, 0, (int) imagecolorallocatealpha($canvas, 0, 0, 0, 127));
        imagecopyresampled($canvas, $source, $inset, intdiv($boxH - $h, 2), 0, 0, $w, $h, $sw, $sh);

        return self::png($canvas);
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
    public static function squareLogo(string $color, ?string $png, int $size, ?string $foreground = null, float $fill = 0.66): string
    {
        $source = $png === null ? false : @imagecreatefromstring($png);
        if (! $source instanceof GdImage) {
            return self::icon($color, $size, $foreground);
        }
        $canvas = self::canvas($size, $size, '#FFFFFF');
        [$sw, $sh] = [imagesx($source), imagesy($source)];
        // Google's circle crop keeps about the middle 70 %; Apple's icon is a rounded square ($fill 0.84).
        $scale = min($size * $fill / $sw, $size * $fill / $sh);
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
