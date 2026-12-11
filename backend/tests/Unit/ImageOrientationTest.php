<?php

namespace Tests\Unit;

use App\Domains\Media\ImageProcessor;
use GdImage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * EXIF orientation 1 to 8: the processor turns every photo upright. The upright picture is 300 x 200 with a red top
 * left quarter; each case stores the picture the way a camera with that orientation would, plus the EXIF tag.
 */
class ImageOrientationTest extends TestCase
{
    private const WIDTH = 300;

    private const HEIGHT = 200;

    /** @return array<string, array{int}> */
    public static function orientations(): array
    {
        return array_combine(array_map(fn (int $value): string => 'orientation '.$value, range(1, 8)), array_map(fn (int $value): array => [$value], range(1, 8)));
    }

    #[DataProvider('orientations')]
    public function test_a_photo_comes_out_upright(int $orientation): void
    {
        $result = app(ImageProcessor::class)->process($this->jpegWithOrientation($orientation));

        $this->assertSame([self::WIDTH, self::HEIGHT], [$result['width'], $result['height']]);
        $variant = imagecreatefromstring($result['variants'][self::WIDTH]);
        $this->assertInstanceOf(GdImage::class, $variant);
        $this->assertTrue($this->isRed($variant, 20, 20), 'top left must be red');
        $this->assertFalse($this->isRed($variant, 280, 20), 'top right must not be red');
        $this->assertFalse($this->isRed($variant, 20, 180), 'bottom left must not be red');
    }

    /**
     * The stored (camera) pixels for an orientation, as JPEG with an EXIF block that names the orientation. Every stored
     * pixel takes the colour of the upright pixel it shows, following the EXIF definitions (not the processor's code).
     */
    private function jpegWithOrientation(int $orientation): string
    {
        [$width, $height] = [self::WIDTH, self::HEIGHT];
        $sideways = $orientation >= 5;
        $stored = imagecreatetruecolor($sideways ? $height : $width, $sideways ? $width : $height);
        $red = (int) imagecolorallocate($stored, 220, 20, 20);
        $blue = (int) imagecolorallocate($stored, 30, 60, 200);
        for ($storedX = 0; $storedX < imagesx($stored); $storedX++) {
            for ($storedY = 0; $storedY < imagesy($stored); $storedY++) {
                [$x, $y] = match ($orientation) {
                    2 => [$width - 1 - $storedX, $storedY],
                    3 => [$width - 1 - $storedX, $height - 1 - $storedY],
                    4 => [$storedX, $height - 1 - $storedY],
                    5 => [$storedY, $storedX],
                    6 => [$width - 1 - $storedY, $storedX],
                    7 => [$width - 1 - $storedY, $height - 1 - $storedX],
                    8 => [$storedY, $height - 1 - $storedX],
                    default => [$storedX, $storedY],
                };
                imagesetpixel($stored, $storedX, $storedY, $x < $width / 2 && $y < $height / 2 ? $red : $blue);
            }
        }
        ob_start();
        imagejpeg($stored, null, 95);
        $jpeg = (string) ob_get_clean();

        // APP1 "Exif" with a big-endian TIFF block holding one tag: 0x0112 Orientation (SHORT).
        $tiff = "MM\x00\x2A\x00\x00\x00\x08".pack('n', 1).pack('nnNn', 0x0112, 3, 1, $orientation)."\x00\x00".pack('N', 0);
        $app1 = "Exif\x00\x00".$tiff;

        return substr($jpeg, 0, 2)."\xFF\xE1".pack('n', strlen($app1) + 2).$app1.substr($jpeg, 2);
    }

    private function isRed(GdImage $image, int $x, int $y): bool
    {
        $rgb = imagecolorat($image, $x, $y);

        return (($rgb >> 16) & 0xFF) > 150 && ($rgb & 0xFF) < 100;
    }
}
