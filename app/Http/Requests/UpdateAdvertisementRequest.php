<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\AdPlacement;
use App\Http\Requests\Concerns\AdvertisementRules;
use App\Models\Advertisement;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateAdvertisementRequest extends FormRequest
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
        $advertisement = $this->advertisement();
        $placement = AdPlacement::tryFrom((string) $this->input('placement', $advertisement->placement->value));

        // Moving an advert to another placement means its old images no
        // longer fit, so fresh ones are required.
        $moved = $placement !== null && $placement !== $advertisement->placement;
        $needsMobile = $placement?->requiresMobile() ?? false;

        return [
            ...$this->detailRules('sometimes'),
            'placement' => ['sometimes', Rule::in(AdPlacement::values())],
            'image' => $this->desktopImageRules($placement, $moved),
            'mobile_image' => $this->mobileImageRules(
                $placement,
                $needsMobile && ($moved || $advertisement->mobile_image_path === null),
            ),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'image.required' => 'Upload a new image: the placement changed, so the old one no longer fits.',
            'mobile_image.required' => 'This placement needs a mobile image as well.',
            'link_url.url' => 'The link must be a full https:// address.',
        ];
    }

    /**
     * The end date must not fall before the start date, counting the dates
     * already stored when only one of them is being changed.
     *
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->hasAny(['starts_on', 'ends_on'])) {
                return;
            }

            $advertisement = $this->advertisement();
            $starts = $this->input('starts_on') ?? $advertisement->starts_at->setTimezone(Advertisement::TIMEZONE)->toDateString();
            $ends = $this->input('ends_on') ?? $advertisement->ends_at->setTimezone(Advertisement::TIMEZONE)->toDateString();

            if (CarbonImmutable::parse($ends)->lt(CarbonImmutable::parse($starts))) {
                $validator->errors()->add('ends_on', 'The end date must be on or after the start date.');
            }
        }];
    }

    private function advertisement(): Advertisement
    {
        /** @var Advertisement */
        return $this->route('advertisement');
    }
}
