<?php

namespace App\Http\Requests;

use App\Models\Report;
use App\Models\ReportComment;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class StoreReportCommentRequest extends FormRequest
{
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
            'body' => ['required', 'string', 'max:2000'],
        ];
    }
}
