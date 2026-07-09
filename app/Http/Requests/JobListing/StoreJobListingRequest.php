<?php

namespace App\Http\Requests\JobListing;

use App\Enums\ExperienceLevel;
use App\Enums\JobType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Enum;

class StoreJobListingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->isCompany() && ! $this->user()->isSuspended();
    }

public function rules(): array
    {
        $isAdmin = $this->user()->isAdmin();

        return [
            'title'              => ['required', 'string', 'max:255'],
            'description'        => ['required', 'string', 'min:50'],
            'requirements'       => ['nullable', 'string'],
            'responsibilities'   => ['nullable', 'string'],
            'benefits'           => ['nullable', 'string'],
            'category_id'        => ['required', 'integer', 'exists:categories,id'],
            'job_type'           => ['required', new Enum(JobType::class)],
            'experience_level'   => ['required', new Enum(ExperienceLevel::class)],
            'location'           => ['nullable', 'string', 'max:255'],
            'city'               => ['nullable', 'string', 'max:100'],
            'country'            => ['nullable', 'string', 'max:100'],
            'is_remote'          => ['boolean'],
            'salary_min'         => ['nullable', 'integer', 'min:0'],
            'salary_max'         => ['nullable', 'integer', 'min:0', 'gte:salary_min'],
            'salary_currency'    => ['nullable', 'string', 'max:10'],
            'salary_period'      => ['nullable', 'string', 'in:hourly,daily,weekly,monthly,yearly'],
            'is_salary_visible'  => ['boolean'],
            'deadline_at'        => ['nullable', 'date', 'after:today'],
            'is_featured'        => $isAdmin ? ['boolean'] : ['prohibited'],
            'is_urgent'          => $isAdmin ? ['boolean'] : ['prohibited'],
            'tags'               => ['nullable', 'array'],
            'tags.*'             => ['string', 'max:50'],
        ];
    }
}