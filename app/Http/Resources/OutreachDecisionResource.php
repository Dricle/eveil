<?php

namespace App\Http\Resources;

use App\Models\OutreachDecision;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin OutreachDecision
 */
class OutreachDecisionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'label' => $this->type->label(),
            'about' => $this->subject(),
            'reasoning' => $this->reasoning,
            'status' => $this->status->value,
            'outcome' => $this->outcome,
            // What a person approving needs to read before saying yes.
            'subject' => $this->payload['subject'] ?? null,
            'body' => $this->payload['body'] ?? null,
            'criteria' => $this->payload['criteria'] ?? null,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
