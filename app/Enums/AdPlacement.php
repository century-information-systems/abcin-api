<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Where on the public site an advert appears. This enum is the single
 * source of truth for the placement specification: the upload rules, the
 * admin form (via GET /admin/advertisements/placements) and the public
 * endpoint all read their sizes and limits from here.
 */
enum AdPlacement: string
{
    case HomepageBanner = 'homepage_banner';
    case Sidebar = 'sidebar';
    case FooterStrip = 'footer_strip';
    case SponsorLogo = 'sponsor_logo';

    public function label(): string
    {
        return match ($this) {
            self::HomepageBanner => 'Homepage banner',
            self::Sidebar => 'Sidebar box',
            self::FooterStrip => 'Site-wide strip',
            self::SponsorLogo => 'Sponsor logo',
        };
    }

    /** Where the advert shows, in words for the admin form. */
    public function description(): string
    {
        return match ($this) {
            self::HomepageBanner => 'Carousel on the landing page, between the tournaments and the news (up to 5 shown).',
            self::Sidebar => 'Box on tournament pages and after news articles.',
            self::FooterStrip => 'Strip above the footer on every public page.',
            self::SponsorLogo => 'Logo in the "Our Sponsors" row on the landing page.',
        };
    }

    /**
     * Required desktop image size in pixels.
     *
     * @return array{width: int, height: int}
     */
    public function desktopSize(): array
    {
        return match ($this) {
            self::HomepageBanner => ['width' => 1200, 'height' => 300],
            self::Sidebar => ['width' => 600, 'height' => 500],
            self::FooterStrip => ['width' => 1456, 'height' => 180],
            self::SponsorLogo => ['width' => 400, 'height' => 200],
        };
    }

    /**
     * Required mobile image size in pixels, or null when the placement
     * reuses the desktop image.
     *
     * @return array{width: int, height: int}|null
     */
    public function mobileSize(): ?array
    {
        return match ($this) {
            self::HomepageBanner => ['width' => 800, 'height' => 400],
            self::FooterStrip => ['width' => 640, 'height' => 160],
            default => null,
        };
    }

    public function requiresMobile(): bool
    {
        return $this->mobileSize() !== null;
    }

    /** The most adverts the public site shows at once, or null for no cap. */
    public function maxLive(): ?int
    {
        return $this === self::HomepageBanner ? 5 : null;
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $placement) => $placement->value, self::cases());
    }

    /**
     * The whole specification, as served to the admin form.
     *
     * @return list<array<string, mixed>>
     */
    public static function specification(): array
    {
        return array_map(fn (self $placement) => [
            'key' => $placement->value,
            'label' => $placement->label(),
            'description' => $placement->description(),
            'desktop' => $placement->desktopSize(),
            'mobile' => $placement->mobileSize(),
            'mobile_required' => $placement->requiresMobile(),
            'max_live' => $placement->maxLive(),
        ], self::cases());
    }
}
