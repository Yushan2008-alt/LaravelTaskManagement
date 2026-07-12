<?php

namespace App\Http\Requests\Application;

use App\Enums\ApplicationStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Enum;
use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'UpdateApplicationStatusRequest',
    title: 'Update Application Status Request',
    description: 'Application status update form data (Employer/Admin only)',
    required: ['status'],
    properties: [
        new OA\Property(property: 'status', type: 'string', enum: ['pending', 'reviewing', 'shortlisted', 'rejected', 'accepted', 'withdrawn'], example: 'reviewing'),
        new OA\Property(property: 'notes', type: 'string', maxLength: 2000, nullable: true, example: 'Schedule interview for next week'),
        new OA\Property(property: 'rejection_reason', type: 'string', maxLength: 2000, nullable: true, example: 'Position has been filled'),
    ],
    type: 'object'
)]
class UpdateApplicationStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // handled by policy
    }

    public function rules(): array
    {
        return [
            'status'           => ['required', new Enum(ApplicationStatus::class)],
            'notes'            => ['nullable', 'string', 'max:2000'],
            'rejection_reason' => ['nullable', 'string', 'max:2000'],
        ];
    }
}