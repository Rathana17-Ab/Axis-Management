<?php

namespace App\Http\Resources;

use App\Models\MainTask;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin MainTask
 */
class MainTaskResource extends JsonResource
{
    /**
     * Main task as consumed by the Axis workspace JS.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'productIds' => $this->modules->pluck('id')->values()->all(),
        ];
    }
}
