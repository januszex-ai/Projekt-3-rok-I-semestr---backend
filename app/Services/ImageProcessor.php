<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\Encoders\JpegEncoder;
use Intervention\Image\Exceptions\DecoderException;
use Intervention\Image\ImageManager;
use Intervention\Image\Interfaces\ImageManagerInterface;

/**
 * Re-encodes uploaded photos so that no metadata from the user's device is published.
 */
class ImageProcessor
{
    private ImageManagerInterface $images;

    public function __construct()
    {
        // GD never writes EXIF/XMP/ICC metadata; `strip` makes it explicit (and keeps it true for Imagick).
        // The EXIF orientation is applied to the pixels first, so stripping it does not rotate the photo.
        $this->images = ImageManager::usingDriver(Driver::class, autoOrientation: true, decodeAnimation: false, strip: true);
    }

    /**
     * Decodes a jpg/png/webp upload and returns it re-encoded as a JPEG without any metadata
     * (EXIF incl. GPS position, camera model, date). Transparent areas become white.
     *
     * @throws DecoderException when the file is not a readable image
     */
    public function toJpeg(UploadedFile $file): string
    {
        return $this->images
            ->decodePath($file->getPathname())
            ->encode(new JpegEncoder(quality: (int) config('menel.photos.jpeg_quality'), strip: true))
            ->toString();
    }
}
