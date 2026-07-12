<?php

namespace App\Http\Requests\Application;

use Illuminate\Foundation\Http\FormRequest;
use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'StoreApplicationRequest',
    title: 'Job Application Request',
    description: 'Job application form data (Job Seeker only)',
    properties: [
        new OA\Property(property: 'cover_letter', type: 'string', maxLength: 5000, nullable: true, example: 'I am writing to express my interest in this position...'),
        new OA\Property(property: 'expected_salary', type: 'integer', minimum: 0, nullable: true, example: 20000000),
        new OA\Property(property: 'availability', type: 'string', maxLength: 255, nullable: true, example: 'immediate'),
        new OA\Property(property: 'resume', type: 'string', format: 'binary', nullable: true, description: 'Resume file (PDF, DOC, DOCX, max 2MB)'),
        new OA\Property(property: 'cover_letter_file', type: 'string', format: 'binary', nullable: true, description: 'Cover letter file (PDF, DOC, DOCX, max 2MB)'),
    ],
    type: 'object'
)]
class StoreApplicationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->isJobSeeker() && ! $this->user()->isSuspended();
    }

    public function rules(): array
    {
        return [
            'cover_letter'      => ['nullable', 'string', 'max:5000'],
            'expected_salary'   => ['nullable', 'integer', 'min:0'],
            'availability'      => ['nullable', 'string', 'max:255'],
            'resume'            => ['nullable', 'file', 'mimes:pdf,doc,docx', 'max:2048'],
            'cover_letter_file' => ['nullable', 'file', 'mimetypes:application/pdf,application/msword,application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'max:2048'],
        ];
    }
}