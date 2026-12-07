<?php

namespace App\Http\Requests;

use App\Models\Report;
use App\Models\ReportComment;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class StoreReportCommentRequest extends FormRequest
{
    /**
     * Officers and admins only (ReportCommentPolicy::create); runs before validation.
     */
    public function authorize(): Response
    {
        /** @var Report $report */
        $report = $this->route('report');

        return Gate::forUser($this->user())->inspect('create', [ReportComment::class, $report]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            /** Plain text (HTML is not interpreted), up to 2000 characters. */
            'body' => ['required', 'string', 'max:2000'],
        ];
    }
}
