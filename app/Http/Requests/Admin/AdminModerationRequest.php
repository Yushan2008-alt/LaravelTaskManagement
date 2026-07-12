<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'AdminModerationRequest',
    title: 'Admin Moderation Request',
    description: 'Admin moderation action form data (Admin only)',
    required: ['action'],
    properties: [
        new OA\Property(property: 'action', type: 'string', enum: ['approve', 'reject', 'suspend', 'activate', 'feature', 'unfeature'], example: 'approve'),
        new OA\Property(property: 'reason', type: 'string', maxLength: 1000, nullable: true, example: 'Company documentation verified'),
        new OA\Property(property: 'rejection_reason', type: 'string', maxLength: 1000, nullable: true, example: 'Incomplete company profile'),
    ],
    type: 'object'
)]
class AdminModerationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->isAdmin();
    }

    public function rules(): array
    {
        return [
            'action'           => ['required', 'string', 'in:approve,reject,suspend,activate,feature,unfeature'],
            'reason'           => ['nullable', 'string', 'max:1000'],
            'rejection_reason' => ['nullable', 'string', 'max:1000'],
        ];
    }
}