<?php

namespace App\Http\Requests;

use App\Pricing\PriceList;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The same rules Pixelforge applies, checked here first so a typo never costs a round trip.
 */
class GenerationRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'prompt' => ['required', 'string', 'max:4000'],
            'size' => ['required', Rule::in(PriceList::SIZES)],
            'quality' => ['required', Rule::in(PriceList::QUALITIES)],
            'reference_images' => ['nullable', 'array', 'max:4'],
            'reference_images.*' => ['required', 'url:http,https', 'max:2048'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'reference_images.max' => 'Add at most 4 reference images.',
            'reference_images.*.url' => 'Each reference image must be an http(s) URL.',
        ];
    }

    /** @return array{prompt: string, size: string, quality: string, reference_images: list<string>} */
    public function generation(): array
    {
        return [
            'prompt' => (string) $this->validated('prompt'),
            'size' => (string) $this->validated('size'),
            'quality' => (string) $this->validated('quality'),
            'reference_images' => array_values(array_filter((array) $this->validated('reference_images', []))),
        ];
    }
}
