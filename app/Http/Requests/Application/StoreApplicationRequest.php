<?php

namespace App\Http\Requests\Application;

use Illuminate\Foundation\Http\FormRequest;

class StoreApplicationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->isJobSeeker() && ! $this->user()->isSuspended();
    }

    public function rules(): array
    {
        return [
            'cover_letter_text' => ['nullable', 'string', 'max:5000'],
            'expected_salary'   => ['nullable', 'integer', 'min:0'],
            'availability'      => ['nullable', 'string', 'max:255'],
            'resume'            => ['nullable', 'file', 'mimes:pdf,doc,docx', 'max:5120'],
            'cover_letter_file' => ['nullable', 'file', 'mimes:pdf,doc,docx', 'max:5120'],
        ];
    }
}