<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\NewsStatus;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Admin listing (GET /admin/news) — every status. The public listing
 * (GET /news) takes only `category`/`page` and skips validation entirely,
 * since it's unauthenticated and has nothing sensitive to restrict.
 */
class ListNewsArticlesRequest extends FormRequest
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
            'search' => ['sometimes', 'nullable', 'string', 'max:255'],
            'status' => ['sometimes', 'nullable', Rule::in(NewsStatus::values())],
            'category' => ['sometimes', 'nullable', 'string', 'max:100'],
            'per_page' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:100'],
        ];
    }
}
