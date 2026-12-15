<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\GalleryCollection;
use App\Http\Requests\Concerns\UploadRules;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreGalleryBatchRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // GalleryImagePolicy::manage is checked in the controller
    }

    /**
     * Several photos uploaded together share one metadata set. Alt text is
     * optional here: when omitted each photo falls back to its file name.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'images' => ['required', 'array', 'min:1', 'max:20'],
            'images.*' => ['required', ...UploadRules::image()],
            'alt' => ['nullable', 'string', 'max:255'],
            'caption' => ['nullable', 'string', 'max:255'],
            'event' => ['nullable', 'string', 'max:255'],
            'year' => ['nullable', 'integer', 'min:1990', 'max:2100'],
            'collection' => ['required', Rule::in(GalleryCollection::values())],
        ];
    }
}
