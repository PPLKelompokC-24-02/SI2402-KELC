<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AssessmentQuestionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'statement' => $this->statement,
            'category' => $this->whenLoaded('category', fn () => $this->category->only(['id', 'code', 'name'])),
            'options' => $this->whenLoaded('options', fn () => $this->options->map->only(['id', 'value', 'label'])),
            'options_count' => $this->whenCounted('options'),
            'is_active' => $this->is_active,
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
