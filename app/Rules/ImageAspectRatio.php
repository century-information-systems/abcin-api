<?php

declare(strict_types=1);

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;

/**
 * An image must have the target aspect ratio (within a small tolerance, as
 * Laravel's own `dimensions:ratio=` is too strict for real design exports)
 * and be at least as wide as the target so it stays sharp.
 */
class ImageAspectRatio implements ValidationRule
{
    public function __construct(
        private readonly int $width,
        private readonly int $height,
        private readonly string $subject,
        private readonly float $tolerance = 0.02,
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! $value instanceof UploadedFile) {
            return; // the `file` / `mimes` rules report a bad upload
        }

        $size = @getimagesize($value->getRealPath());

        if ($size === false) {
            $fail('The :attribute must be a valid image.');

            return;
        }

        [$width, $height] = $size;
        $target = $this->width / $this->height;
        $actual = $width / max($height, 1);

        if (abs($actual - $target) / $target > $this->tolerance) {
            $fail("{$this->subject} must be {$this->ratioLabel()}, e.g. {$this->width} × {$this->height} px (this image is {$width} × {$height} px).");

            return;
        }

        if ($width < $this->width) {
            $fail("{$this->subject} must be at least {$this->width} px wide (this image is {$width} px wide).");
        }
    }

    private function ratioLabel(): string
    {
        $divisor = $this->gcd($this->width, $this->height);

        return ($this->width / $divisor).':'.($this->height / $divisor);
    }

    private function gcd(int $a, int $b): int
    {
        return $b === 0 ? $a : $this->gcd($b, $a % $b);
    }
}
