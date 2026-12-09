<?php

namespace App\Http\Requests\Staff;

use App\Http\Requests\Concerns\ValidatesPhotos;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

/**
 * Body of POST /api/v1/staff/reports/{report}/resolve (multipart/form-data).
 * Access (officer/admin) is checked by the `role` middleware on the route group.
 */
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
            /** Photo of the fixed fault: jpg, png or webp (type checked by content), max 5 MB; re-encoded to JPEG without EXIF/GPS. */
            'photo' => ['required', $this->photoRule()],
            /** Optional note for residents, published as an official comment signed "Urząd". Plain text, up to 2000 characters. */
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
