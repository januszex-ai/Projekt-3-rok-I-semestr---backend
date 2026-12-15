<?php

namespace App\Http\Requests\Concerns;

use Illuminate\Validation\Rules\File;

trait ValidatesPhotos
{
    protected function photoRule(): File
    {
        /** @var array{max_size_kb: int, allowed_extensions: list<string>} $photos */
        $photos = config('menel.photos');

        return File::types($photos['allowed_extensions'])->max($photos['max_size_kb']);
    }
}
