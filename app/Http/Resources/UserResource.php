<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'         => $this->id,
            'name'       => $this->name,
            'email'      => $this->email,
            'role'       => $this->role instanceof \BackedEnum ? $this->role->value : $this->role,
            'phone'      => $this->when(
                $request->user()?->id === $this->id || $request->user()?->isAdmin(),
                fn() => $this->phone
            ),
            'avatar'     => $this->avatar ? asset('storage/' . $this->avatar) : null,
            'is_active'  => $this->is_active,
            'status'     => $this->status,
            'last_login_at'    => $this->last_login_at?->toISOString(),
            'email_verified_at'=> $this->email_verified_at?->toISOString(),
            'created_at' => $this->created_at->toISOString(),
            'updated_at' => $this->updated_at->toISOString(),
            // Conditional relations
            'company'    => new CompanyResource($this->whenLoaded('company')),
        ];
    }
}