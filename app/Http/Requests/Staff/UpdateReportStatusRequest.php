<?php

namespace App\Http\Requests\Staff;

use App\Enums\ReportStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateReportStatusRequest extends FormRequest
{
    /**
     * Statuses this endpoint can set. `assigned` needs an assignee (POST /staff/reports/{report}/assign, B044)
     * and `resolved` an after-fix photo (POST /staff/reports/{report}/resolve, B047).
     */
    public const TARGETS = [ReportStatus::Accepted, ReportStatus::Rejected, ReportStatus::InProgress];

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
            /**
             * New status: `accepted` (from `submitted`), `rejected` (from `submitted` or `accepted`)
             * or `in_progress` (from `assigned`). Other transitions respond 422.
             */
            'status' => ['required', 'string', Rule::enum(ReportStatus::class)],
            /** Required when `status` is `rejected` (shown to the author); not allowed otherwise. */
            'reason' => ['required_if:status,rejected', 'prohibited_unless:status,rejected', 'nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $input = $this->input('status');
                $status = is_string($input) ? ReportStatus::tryFrom($input) : null;

                $message = match ($status) {
                    ReportStatus::Assigned => 'Assign the report with POST /api/v1/staff/reports/{report}/assign.',
                    ReportStatus::Resolved => 'Resolve the report with an after-fix photo via POST /api/v1/staff/reports/{report}/resolve.',
                    ReportStatus::Submitted => 'A report cannot go back to submitted.',
                    default => null,
                };

                if ($message !== null && ! $validator->errors()->has('status')) {
                    $validator->errors()->add('status', $message);
                }
            },
        ];
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('reason'))) {
            $this->merge(['reason' => trim($this->input('reason')) === '' ? null : trim($this->input('reason'))]);
        }
    }

    public function status(): ReportStatus
    {
        return ReportStatus::from($this->string('status')->toString());
    }

    public function reason(): ?string
    {
        $reason = $this->input('reason');

        return is_string($reason) ? $reason : null;
    }
}
