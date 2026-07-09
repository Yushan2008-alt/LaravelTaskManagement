<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class JobListingResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'                  => $this->id,
            'title'               => $this->title,
            'slug'                => $this->slug,
            'description'         => $this->description,
            'requirements'        => $this->requirements,
            'responsibilities'    => $this->responsibilities,
            'benefits'            => $this->benefits,
            'job_type'            => $this->job_type instanceof \BackedEnum ? $this->job_type->value : $this->job_type,
            'experience_level'    => $this->experience_level instanceof \BackedEnum ? $this->experience_level->value : $this->experience_level,
            'status'              => $this->status instanceof \BackedEnum ? $this->status->value : $this->status,
            'location'            => $this->location,
            'city'                => $this->city,
            'country'             => $this->country,
            'is_remote'           => $this->is_remote,
            'salary'              => $this->when($this->is_salary_visible, [
                'min'      => $this->salary_min,
                'max'      => $this->salary_max,
                'currency' => $this->salary_currency,
                'period'   => $this->salary_period,
            ]),
            'deadline_at'         => $this->deadline_at?->toDateString(),
            'is_featured'         => $this->is_featured,
            'is_urgent'           => $this->is_urgent,
            'tags'                => $this->tags ?? [],
            'views_count'         => $this->views_count,
            'applications_count'  => $this->applications_count,
            'published_at'        => $this->published_at?->toISOString(),
            'created_at'          => $this->created_at->toISOString(),
            'updated_at'          => $this->updated_at->toISOString(),
            // Relations
            'company'             => new CompanyResource($this->whenLoaded('company')),
            'category'            => new CategoryResource($this->whenLoaded('category')),
            'has_applied'         => $this->when(
                $request->user()?->isJobSeeker(),
                fn() => $this->applications->where('user_id', $request->user()?->id)->isNotEmpty()
            ),
        ];
    }
}