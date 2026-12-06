<?php

namespace App\Http\Requests;

/**
 * Estimating is allowed while the form is still being filled in: an empty
 * prompt or half-typed URL just counts as what's there.
 */
class EstimateRequest extends GenerationRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'prompt' => ['nullable', 'string', 'max:4000'],
            'reference_images.*' => ['nullable', 'string', 'max:2048'],
        ];
    }
}
