<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AuditLogResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'          => $this->id,
            'user_id'     => $this->user_id,
            'action'      => $this->action,
            'description' => $this->description,
            'model_type'  => $this->model_type,
            'model_id'    => $this->model_id,
            'old_values'  => $this->old_values,
            'new_values'  => $this->new_values,
            'ip_address'  => $this->ip_address,
            'user_agent'  => $this->user_agent,
            'url'         => $this->url,
            'method'      => $this->method,
            'created_at'  => $this->created_at?->toISOString(),
            // Relations
            'user'        => new UserResource($this->whenLoaded('user')),
        ];
    }
}