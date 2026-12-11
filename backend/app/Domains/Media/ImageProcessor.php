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
        [$width, $height] = $info;
        if ($width * $height > self::MAX_PIXELS) {
            throw new ImageRejected('De foto heeft te veel pixels (maximaal 40 megapixel).');
        }

        $image = @imagecreatefromstring($bytes);
        if ($image === false) {
            throw new ImageRejected('De foto kan niet worden gelezen.');
        }
        $image = $this->upright($image, $info[2] === IMAGETYPE_JPEG ? $this->orientation($bytes) : 1);
        $width = imagesx($image);
        $height = imagesy($image);
        if (min($width, $height) < self::MIN_SIDE) {
            throw new ImageRejected('De foto is te klein: de kortste zijde moet minstens '.self::MIN_SIDE.' pixels zijn.');
        }

        return ['width' => $width, 'height' => $height, 'variants' => $this->variants($image, $width)];
    }

    /**
     * @return array<int, string>
     */
    private function variants(GdImage $image, int $width): array
    {
        $variants = [];
        foreach (self::VARIANT_WIDTHS as $target) {
            $variantWidth = min($target, $width);
            $scaled = imagescale($image, $variantWidth, -1, IMG_BICUBIC);
            if ($scaled === false) {
                throw new ImageRejected('De foto kan niet worden verkleind.');
            }
            $variants[$variantWidth] = $this->webp($scaled);
            if ($target >= $width) {
                // Never enlarged: the original width is the largest variant.
                break;
            }
        }

        return $variants;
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
