<?php

namespace App\Http\Requests\Concerns;

use Illuminate\Validation\Rules\File;

/**
 * One rule for every photo upload (report photos B033, after-fix photo B047):
 * jpg, png or webp checked by content (not by name), size limit from config/menel.php.
 */
trait ValidatesPhotos
{
    protected function photoRule(): File
    {
        /** @var array{max_size_kb: int, allowed_extensions: list<string>} $photos */
        $photos = config('menel.photos');

        return File::types($photos['allowed_extensions'])->max($photos['max_size_kb']);
    }
}
