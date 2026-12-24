<?php

declare(strict_types=1);

namespace MulerTech\FileBundle\Tests\Image;

use MulerTech\FileBundle\Exception\ImageUnreadable;
use MulerTech\FileBundle\Image\WebpConverter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final class WebpConverterTest extends TestCase
{
    /** @var list<string> */
    private array $paths = [];

    protected function tearDown(): void
    {
        array_map(unlink(...), array_filter($this->paths, is_file(...)));
    }

    public function testAnImageBecomesAWebpNamedAfterIt(): void
    {
        $webp = $this->convert($this->png('Schéma.png', 300, 200));

        self::assertSame('Schéma.webp', $webp->getClientOriginalName());
        self::assertSame('image/webp', $webp->getMimeType());
        self::assertTrue($webp->isValid());
        self::assertSame([300, 200], $this->dimensions($webp));
    }

    public function testTheFileSentIsLeftInPlace(): void
    {
        $sent = $this->png('a.png', 10, 10);

        $webp = $this->convert($sent);

        self::assertFileExists($sent->getPathname());
        self::assertNotSame($sent->getPathname(), $webp->getPathname());
    }

    /**
     * A phone records where a photo was taken: publishing it would give the address of the
     * people it shows.
     */
    public function testTheMetadataOfAPhotoAreLeftOut(): void
    {
        $sent = $this->jpeg('photo.jpg', 40, 20, 6);
        self::assertStringContainsString('Exif', $sent->getContent());

        self::assertStringNotContainsStringIgnoringCase('exif', $this->convert($sent)->getContent());
    }

    public function testAnImageWiderThanTheMaximumIsBroughtDownToIt(): void
    {
        self::assertSame([160, 90], $this->dimensions($this->convert($this->png('large.png', 320, 180), 160)));
        self::assertSame([100, 50], $this->dimensions($this->convert($this->png('petite.png', 100, 50), 160)));
    }

    /**
     * The maximum bears on the width shown, not on the one the sensor recorded.
     */
    public function testAPhotoTurnedUprightIsMeasuredUpright(): void
    {
        self::assertSame([100, 200], $this->dimensions($this->convert($this->jpeg('portrait.jpg', 400, 200, 6), 100)));
        self::assertSame([200, 400], $this->dimensions($this->convert($this->jpeg('portrait.jpg', 400, 200, 6), 300)));
    }

    /**
     * The picture holds one red corner: where it ends up tells how it was turned.
     *
     * @param array{int, int} $size
     * @param array{int, int} $corner
     */
    #[DataProvider('orientations')]
    public function testAPhotoIsTurnedAsItsOrientationSays(int $orientation, array $size, array $corner): void
    {
        $webp = $this->convert($this->jpeg('photo.jpg', 80, 40, $orientation));

        self::assertSame($size, $this->dimensions($webp));
        $image = imagecreatefromwebp($webp->getPathname());
        self::assertNotFalse($image);
        $colour = imagecolorsforindex($image, (int) imagecolorat($image, $corner[0], $corner[1]));
        self::assertGreaterThan(200, $colour['red']);
        self::assertLessThan(60, $colour['green']);
    }

    /**
     * @return iterable<string, array{int, array{int, int}, array{int, int}}>
     */
    public static function orientations(): iterable
    {
        yield 'as recorded' => [1, [80, 40], [4, 4]];
        yield 'mirrored' => [2, [80, 40], [75, 4]];
        yield 'upside down' => [3, [80, 40], [75, 35]];
        yield 'upside down, mirrored' => [4, [80, 40], [4, 35]];
        yield 'on its side, mirrored' => [5, [40, 80], [4, 4]];
        yield 'on its left side' => [6, [40, 80], [35, 4]];
        yield 'on its other side, mirrored' => [7, [40, 80], [35, 75]];
        yield 'on its right side' => [8, [40, 80], [4, 75]];
        yield 'unknown value' => [9, [80, 40], [4, 4]];
    }

    public function testATransparentImageKeepsItsTransparencyOnceBroughtDown(): void
    {
        $image = imagecreatetruecolor(200, 100);
        imagealphablending($image, false);
        imagefill($image, 0, 0, (int) imagecolorallocatealpha($image, 0, 0, 0, 127));
        imagesavealpha($image, true);
        $path = $this->path();
        imagepng($image, $path);

        $stored = imagecreatefromwebp($this->convert(new UploadedFile($path, 'logo.png', 'image/png', test: true), 100)->getPathname());

        self::assertNotFalse($stored);
        self::assertSame(127, imagecolorsforindex($stored, (int) imagecolorat($stored, 10, 10))['alpha']);
    }

    public function testAnImageOfFewColoursIsConverted(): void
    {
        $path = $this->path();
        $image = imagecreate(200, 100);
        self::assertNotFalse($image);
        imagecolorallocate($image, 0, 0, 255);
        imagepng($image, $path);

        self::assertSame([100, 50], $this->dimensions($this->convert(new UploadedFile($path, 'plan.png', 'image/png', test: true), 100)));
    }

    #[DataProvider('unreadable')]
    public function testAnImageThatCannotBeDecodedIsRefusedByName(string $contents, string $message): void
    {
        $path = $this->path();
        file_put_contents($path, $contents);

        $this->expectException(ImageUnreadable::class);
        $this->expectExceptionMessage($message);

        $this->convert(new UploadedFile($path, 'abime.jpg', 'image/jpeg', test: true));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function unreadable(): iterable
    {
        yield 'damaged' => ["\xFF\xD8\xFF\xE0".str_repeat('x', 64), 'The image "abime.jpg" cannot be decoded as image/jpeg.'];
        yield 'empty' => ['', 'The image "abime.jpg" cannot be decoded as '];
    }

    private function convert(UploadedFile $image, ?int $maxWidth = null): UploadedFile
    {
        $webp = (new WebpConverter())->convert($image, $maxWidth);
        $this->paths[] = $webp->getPathname();

        return $webp;
    }

    /**
     * @return array{int, int}
     */
    private function dimensions(UploadedFile $image): array
    {
        $size = getimagesize($image->getPathname());
        self::assertIsArray($size);

        return [$size[0], $size[1]];
    }

    private function png(string $name, int $width, int $height): UploadedFile
    {
        \assert($width > 0 && $height > 0);
        $path = $this->path();
        imagepng(imagecreatetruecolor($width, $height), $path);

        return new UploadedFile($path, $name, 'image/png', test: true);
    }

    /**
     * A white JPEG with a red top left quarter, as a phone writes it: its EXIF segment tells how
     * to turn the picture upright.
     */
    private function jpeg(string $name, int $width, int $height, int $orientation): UploadedFile
    {
        \assert($width > 0 && $height > 0);
        $image = imagecreatetruecolor($width, $height);
        imagefill($image, 0, 0, (int) imagecolorallocate($image, 255, 255, 255));
        imagefilledrectangle($image, 0, 0, intdiv($width, 2) - 1, intdiv($height, 2) - 1, (int) imagecolorallocate($image, 255, 0, 0));
        ob_start();
        imagejpeg($image);
        $jpeg = (string) ob_get_clean();
        $exif = "Exif\x00\x00II*\x00".pack('V', 8).pack('v', 1).pack('vvVvv', 0x0112, 3, 1, $orientation, 0).pack('V', 0);
        $path = $this->path();
        file_put_contents($path, substr($jpeg, 0, 2)."\xFF\xE1".pack('n', \strlen($exif) + 2).$exif.substr($jpeg, 2));

        return new UploadedFile($path, $name, 'image/jpeg', test: true);
    }

    private function path(): string
    {
        return $this->paths[] = (string) tempnam(sys_get_temp_dir(), 'upload');
    }
}
