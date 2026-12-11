<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\GalleryCollection;
use App\Http\Requests\Concerns\UploadRules;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreGalleryImageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // GalleryImagePolicy::manage is checked in the controller
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'image' => ['required', ...UploadRules::image()],
            'alt' => ['required', 'string', 'max:255'],
            'caption' => ['nullable', 'string', 'max:255'],
            'event' => ['nullable', 'string', 'max:255'],
            'year' => ['nullable', 'integer', 'min:1990', 'max:2100'],
            'collection' => ['required', Rule::in(GalleryCollection::values())],
            'sort_order' => ['nullable', 'integer', 'min:0'],
        ];
    }
}
