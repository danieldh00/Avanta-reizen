<?php

namespace App\Domains\Media;

use GdImage;

/**
 * Turns an uploaded image into WebP variants with GD. Re-encoding drops all metadata (EXIF, GPS, camera data); the
 * EXIF orientation is applied first so the photo stands upright. Only JPEG, PNG and WebP are accepted, recognised by
 * their content, never by name or browser type.
 */
final class ImageProcessor
{
    /** Widths of the variants; a photo is never enlarged, so a smaller one ends with a variant at its own width. */
    public const VARIANT_WIDTHS = [400, 800, 1600, 2400];

    /** Shortest side a photo must have. */
    public const MIN_SIDE = 200;

    /** Largest number of pixels, so a decompression bomb cannot exhaust the worker's memory. */
    public const MAX_PIXELS = 40_000_000;

    private const WEBP_QUALITY = 82;

    public const ACCEPTED = [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP];

    /**
     * @return array{width: int, height: int, variants: array<int, string>} variants: width => WebP bytes
     *
     * @throws ImageRejected when the content is no usable photo
     */
    public function process(string $bytes): array
    {
        $info = @getimagesizefromstring($bytes);
        if ($info === false || ! in_array($info[2], self::ACCEPTED, true)) {
            throw new ImageRejected('Dit bestand is geen JPEG-, PNG- of WebP-foto.');
        }
        $problem = self::sizeProblem($info[0], $info[1]);
        if ($problem !== null) {
            throw new ImageRejected($problem);
        }
        $orientation = $info[2] === IMAGETYPE_JPEG ? $this->orientation($bytes) : 1;
        // Orientation 5 to 8 lie on their side: the stored height is the width of the upright photo.
        [$width, $height] = $orientation >= 5 && $orientation <= 8 ? [$info[1], $info[0]] : [$info[0], $info[1]];

        $image = @imagecreatefromstring($bytes);
        if ($image === false) {
            throw new ImageRejected('De foto kan niet worden gelezen.');
        }
        // First down to the largest variant, then upright: two full-size copies of a large photo do not fit in memory.
        $largest = max(self::VARIANT_WIDTHS);
        if ($width > $largest) {
            $image = $this->scale($image, max(1, (int) round($info[0] * $largest / $width)));
        }
        $image = $this->upright($image, $orientation);

        return ['width' => $width, 'height' => $height, 'variants' => $this->variants($image, $width)];
    }

    /**
     * What is wrong with a photo of this size, for the office; null when it can be used. The order of the sides does
     * not matter, so it can be checked before the photo stands upright.
     */
    public static function sizeProblem(int $width, int $height): ?string
    {
        return match (true) {
            $width * $height > self::MAX_PIXELS => 'De foto heeft te veel pixels (maximaal '.intdiv(self::MAX_PIXELS, 1_000_000).' megapixel). Verklein hem en upload hem opnieuw.',
            min($width, $height) < self::MIN_SIDE => 'De foto is te klein: de kortste zijde moet minstens '.self::MIN_SIDE.' pixels zijn.',
            default => null,
        };
    }

    /**
     * @return array<int, string>
     */
    private function variants(GdImage $image, int $width): array
    {
        $variants = [];
        foreach (self::VARIANT_WIDTHS as $target) {
            $variantWidth = min($target, $width);
            $variants[$variantWidth] = $this->webp($this->scale($image, $variantWidth));
            if ($target >= $width) {
                // Never enlarged: the original width is the largest variant.
                break;
            }
        }

        return $variants;
    }

    private function scale(GdImage $image, int $width): GdImage
    {
        $scaled = imagescale($image, $width, -1, IMG_BICUBIC);

        return $scaled === false ? throw new ImageRejected('De foto kan niet worden verkleind.') : $scaled;
    }

    private function webp(GdImage $image): string
    {
        imagepalettetotruecolor($image);
        imagealphablending($image, true);
        imagesavealpha($image, true);
        ob_start();
        imagewebp($image, null, self::WEBP_QUALITY);

        return (string) ob_get_clean();
    }

    /** The EXIF orientation of a JPEG (1 = upright, also when unknown). */
    private function orientation(string $bytes): int
    {
        if (! function_exists('exif_read_data')) {
            return 1;
        }
        $exif = @exif_read_data('data://image/jpeg;base64,'.base64_encode($bytes));
        $orientation = is_array($exif) ? ($exif['Orientation'] ?? 1) : 1;

        return is_int($orientation) ? $orientation : 1;
    }

    private function upright(GdImage $image, int $orientation): GdImage
    {
        if (in_array($orientation, [2, 4, 5, 7], true)) {
            imageflip($image, IMG_FLIP_HORIZONTAL);
        }
        // imagerotate turns counter-clockwise. After the mirror above: 5 (transpose) needs 90, 7 (transverse) 270.
        $angle = match ($orientation) {
            3, 4 => 180,
            6, 7 => 270,
            5, 8 => 90,
            default => 0,
        };
        if ($angle === 0) {
            return $image;
        }
        $rotated = imagerotate($image, $angle, 0);

        return $rotated === false ? $image : $rotated;
    }
}
