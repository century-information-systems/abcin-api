<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\AdPlacement;
use App\Http\Requests\Concerns\AdvertisementRules;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreAdvertisementRequest extends FormRequest
{
    use AdvertisementRules;

    public function authorize(): bool
    {
        return true; // AdvertisementPolicy::manage is checked in the controller
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $placement = AdPlacement::tryFrom((string) $this->input('placement'));

        return [
            ...$this->detailRules('required'),
            'ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'placement' => ['required', Rule::in(AdPlacement::values())],
            'image' => $this->desktopImageRules($placement, true),
            'mobile_image' => $this->mobileImageRules($placement, $placement?->requiresMobile() ?? false),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'ends_on.after_or_equal' => 'The end date must be on or after the start date.',
            'mobile_image.required' => 'This placement needs a mobile image as well.',
            'link_url.url' => 'The link must be a full https:// address.',
        ];
    }
}
