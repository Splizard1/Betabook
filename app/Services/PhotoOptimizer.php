<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Imagick;
use ImagickException;

class PhotoOptimizer
{
    private const MAX_EDGE = 1920;

    private const MAX_SOURCE_PIXELS = 64_000_000;

    private const WEBP_QUALITY = 86;

    /** @return resource|null A temporary file containing a smaller WebP, when available. */
    public function makeWebp(UploadedFile $photo)
    {
        if (! class_exists(Imagick::class)) {
            return null;
        }

        $format = match ($photo->getMimeType()) {
            'image/jpeg' => 'jpeg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            default => null,
        };
        if ($format === null || ($format === 'png' && str_contains($photo->get(), 'acTL'))) {
            // The PNG decoder can expose only the first frame of an animated PNG.
            return null;
        }

        $image = new Imagick;
        $source = $format.':'.$photo->getPathname();

        try {
            $image->pingImage($source);
            if ($image->getNumberImages() !== 1
                || $image->getImageWidth() * $image->getImageHeight() > self::MAX_SOURCE_PIXELS) {
                return null;
            }

            $image->clear();
            $image->readImage($source);
            if ($image->getImageColorspace() === Imagick::COLORSPACE_CMYK) {
                return null;
            }

            $image->autoOrient();
            if (max($image->getImageWidth(), $image->getImageHeight()) > self::MAX_EDGE) {
                $image->resizeImage(self::MAX_EDGE, self::MAX_EDGE, Imagick::FILTER_LANCZOS, 1, true);
            }

            // Strip camera metadata while preserving the embedded colour profile.
            $profile = $image->getImageProfiles('icc', true)['icc'] ?? null;
            $image->stripImage();
            if ($profile !== null) {
                $image->profileImage('icc', $profile);
            }

            $image->setImageFormat('webp');
            $image->setImageCompressionQuality(self::WEBP_QUALITY);
            $encoded = $image->getImageBlob();
        } catch (ImagickException) {
            return null;
        } finally {
            $image->clear();
        }

        if ($encoded === '' || strlen($encoded) >= $photo->getSize()) {
            return null;
        }

        $file = tmpfile();
        if ($file === false) {
            return null;
        }

        if (fwrite($file, $encoded) !== strlen($encoded) || ! fflush($file)) {
            fclose($file);

            return null;
        }

        return $file;
    }
}
