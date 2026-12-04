<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Http\Requests\Concerns\UploadRules;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Partial update — send only the fields that change. When uploading a new
 * cover image, send multipart/form-data as POST with `_method=PATCH` (PHP
 * does not parse files on a real PATCH request).
 */
class UpdateNewsArticleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // NewsArticlePolicy::manage is checked in the controller
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'title' => ['sometimes', 'required', 'string', 'max:255'],
            'body' => ['sometimes', 'required', 'string'],
            'category' => ['sometimes', 'nullable', 'string', 'max:100'],
            'cover_image' => ['sometimes', ...UploadRules::image()],
        ];
    }
}
