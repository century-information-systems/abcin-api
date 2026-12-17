<?php

declare(strict_types=1);

namespace App\Http\Requests\Concerns;

use App\Enums\AdPlacement;
use App\Rules\ImageAspectRatio;

/**
 * Field rules shared by the create and update advert requests. The image
 * rules depend on the placement, whose sizes live on {@see AdPlacement}.
 */
trait AdvertisementRules
{
    /**
     * @return list<mixed>
     */
    protected function desktopImageRules(?AdPlacement $placement, bool $required): array
    {
        return [
            $required ? 'required' : 'nullable',
            ...UploadRules::image(),
            ...($placement === null ? [] : [new ImageAspectRatio(
                $placement->desktopSize()['width'],
                $placement->desktopSize()['height'],
                $placement->label().' image',
            )]),
        ];
    }

    /**
     * @return list<mixed>
     */
    protected function mobileImageRules(?AdPlacement $placement, bool $required): array
    {
        $size = $placement?->mobileSize();

        return [
            $required ? 'required' : 'nullable',
            ...UploadRules::image(),
            ...($size === null ? [] : [new ImageAspectRatio($size['width'], $size['height'], $placement->label().' mobile image')]),
        ];
    }

    /**
     * Rules for the fields that are the same on create and update.
     *
     * @return array<string, list<mixed>>
     */
    protected function detailRules(string $presence): array
    {
        return [
            'title' => [$presence, 'string', 'max:120'],
            'advertiser' => [$presence, 'string', 'max:120'],
            'alt_text' => [$presence, 'string', 'max:255'],
            'link_url' => ['nullable', 'url:https', 'max:2048'],
            'starts_on' => [$presence, 'date_format:Y-m-d'],
            'ends_on' => [$presence, 'date_format:Y-m-d'],
            'priority' => ['nullable', 'integer', 'min:0', 'max:100'],
            'is_active' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
