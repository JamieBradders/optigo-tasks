<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Translation\PotentiallyTranslatedString;

class DoesNotEmbedImages implements ValidationRule
{
    /**
     * The ways Markdown can carry an image as a data URL: an inline destination, a reference definition, and an HTML image's src or
     * srcset. The inline pattern matches any destination, not only an image's, so alt text with brackets in it cannot slip past.
     *
     * @var list<string>
     */
    private const array EMBEDDED_IMAGE_PATTERNS = [
        '/\]\(\s*<?\s*data:/i',
        '/^ {0,3}\[[^\]]+\]:\s*<?\s*data:/im',
        '/<img\b[^>]*\bsrc(?:set)?\s*=\s*["\']?\s*data:/i',
    ];

    /**
     * Refuse Markdown that embeds an image as a base64 data URL. Images are uploaded and referenced by URL (ADR 0002), which keeps rich text
     * small and keeps each image behind its Project's access rules.
     *
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            return;
        }

        foreach (self::EMBEDDED_IMAGE_PATTERNS as $pattern) {
            if (preg_match($pattern, $value) === 1) {
                $fail('Images in the :attribute must be uploaded, not embedded.');

                return;
            }
        }
    }
}
