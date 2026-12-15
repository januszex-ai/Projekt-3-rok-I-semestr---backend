<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\Encoders\JpegEncoder;
use Intervention\Image\Exceptions\DecoderException;
use Intervention\Image\ImageManager;
use Intervention\Image\Interfaces\ImageManagerInterface;

class ImageProcessor
{
    private ImageManagerInterface $images;

    public function __construct()
    {
        $this->images = ImageManager::usingDriver(Driver::class, autoOrientation: true, decodeAnimation: false, strip: true);
    }

    /**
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
