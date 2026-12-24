<?php

declare(strict_types=1);

namespace MulerTech\FileBundle\Image;

use MulerTech\FileBundle\Exception\ImageUnreadable;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Makes an image fit to be published: turned upright, brought down to a width, without its
 * metadata (a phone writes where the photo was taken), and as light as WebP allows.
 */
final readonly class WebpConverter
{
    private const int QUALITY = 85;

    /**
     * Only the first frame of an animated GIF is kept.
     *
     * @param positive-int|null $maxWidth the width shown beyond which the image is brought down
     *
     * @return UploadedFile a temporary file, which FileManagerInterface::upload() moves away; the
     *                      caller deletes it when the upload fails
     *
     * @throws ImageUnreadable when the image cannot be decoded, naming the file
     */
    public function convert(UploadedFile $image, ?int $maxWidth = null): UploadedFile
    {
        $name = $image->getClientOriginalName();
        $contents = $image->getContent();
        $bitmap = '' === $contents ? false : @imagecreatefromstring($contents);

        if (false === $bitmap) {
            throw new ImageUnreadable(sprintf('The image "%s" cannot be decoded as %s.', $name, $image->getMimeType()));
        }

        imagepalettetotruecolor($bitmap);
        $orientation = $this->orientation($image);

        // Brought down before being turned: turning holds two copies in memory, and a phone photo
        // weighs some 50 MB each at full size.
        $bitmap = $this->upright($this->scaledDown($bitmap, $orientation, $maxWidth, $name), $orientation, $name);
        imagesavealpha($bitmap, true);
        $path = tempnam(sys_get_temp_dir(), 'mulertech_file_image_');

        // Reached only with a temporary directory full or not writable.
        if (false === $path || !imagewebp($bitmap, $path, self::QUALITY)) {
            throw new \RuntimeException(sprintf('The image "%s" could not be encoded as WebP in %s.', $name, sys_get_temp_dir()));
        }

        // `test` lets the file manager accept a file that did not arrive through an HTTP upload,
        // which this one, written just above, never did.
        return new UploadedFile($path, pathinfo($name, \PATHINFO_FILENAME).'.webp', 'image/webp', test: true);
    }

    /**
     * How a phone recorded that the photo is to be turned: GD ignores it, and the WebP, which
     * carries no such record, would show the photo on its side.
     */
    private function orientation(UploadedFile $image): int
    {
        $exif = 'image/jpeg' === $image->getMimeType() ? @exif_read_data($image->getPathname()) : false;

        return \is_array($exif) && \is_int($exif['Orientation'] ?? null) ? $exif['Orientation'] : 1;
    }

    private function scaledDown(\GdImage $bitmap, int $orientation, ?int $maxWidth, string $name): \GdImage
    {
        $onItsSide = $orientation >= 5 && $orientation <= 8;
        $shownWidth = $onItsSide ? imagesy($bitmap) : imagesx($bitmap);

        if (null === $maxWidth || $shownWidth <= $maxWidth) {
            return $bitmap;
        }

        $ratio = $maxWidth / $shownWidth;
        imagealphablending($bitmap, false);
        $scaled = imagescale($bitmap, max(1, (int) round(imagesx($bitmap) * $ratio)), max(1, (int) round(imagesy($bitmap) * $ratio)));

        // Reached only when GD runs out of memory for the scaled copy.
        if (false === $scaled) {
            throw new \RuntimeException(sprintf('The image "%s" could not be scaled down to %d px.', $name, $maxWidth));
        }

        return $scaled;
    }

    private function upright(\GdImage $bitmap, int $orientation, string $name): \GdImage
    {
        $turned = match ($orientation) {
            3, 4 => imagerotate($bitmap, 180, 0),
            5, 6 => imagerotate($bitmap, -90, 0),
            7, 8 => imagerotate($bitmap, 90, 0),
            default => $bitmap,
        };

        // Reached only when GD runs out of memory for the turned copy.
        if (false === $turned) {
            throw new \RuntimeException(sprintf('The image "%s" could not be turned upright (EXIF orientation %d).', $name, $orientation));
        }

        if (\in_array($orientation, [2, 4, 5, 7], true)) {
            imageflip($turned, \IMG_FLIP_HORIZONTAL);
        }

        return $turned;
    }
}
