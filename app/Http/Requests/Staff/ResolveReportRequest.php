<?php

namespace App\Http\Requests\Staff;

use App\Http\Requests\Concerns\ValidatesPhotos;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

class ResolveReportRequest extends FormRequest
{
    use ValidatesPhotos;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'photo' => ['required', $this->photoRule()],
            'comment' => ['nullable', 'string', 'max:2000'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('comment'))) {
            $comment = trim($this->input('comment'));
            $this->merge(['comment' => $comment === '' ? null : $comment]);
        }
    }

    public function photo(): UploadedFile
    {
        /** @var UploadedFile $photo */
        $photo = $this->file('photo');

        return $photo;
    }

    public function comment(): ?string
    {
        $comment = $this->input('comment');

        return is_string($comment) ? $comment : null;
    }
}
