<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** Normal text only: no HTML tags, no script links, no invisible or control characters. "< 30 minutes" is still fine. */
class SafeText implements ValidationRule
{
    public function __construct(private int $min, private int $max, private bool $multiline = false)
    {
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (!is_string($value) || !mb_check_encoding($value, 'UTF-8')) {
            $fail('The :attribute must be normal text.');
            return;
        }
        $length = mb_strlen(trim($value));
        if ($length < $this->min || $length > $this->max) {
            $fail("The :attribute must be {$this->min} to {$this->max} characters.");
        }
        if (self::hasMarkup($value)) {
            $fail('The :attribute cannot contain HTML or script code.');
        }
        // Control characters, zero width characters and direction switches (used to disguise text).
        $check = $this->multiline ? str_replace(["\r", "\n", "\t"], '', $value) : $value;
        if (preg_match('/[\p{Cc}\x{200B}\x{200E}\x{200F}\x{202A}-\x{202E}\x{2066}-\x{2069}\x{FEFF}]/u', $check)) {
            $fail('The :attribute contains hidden characters.');
        }
    }

    public static function hasMarkup(string $value): bool
    {
        // Decode twice, so &lt;script&gt; and &amp;lt;script&amp;gt; are found too.
        $decoded = html_entity_decode(html_entity_decode($value, ENT_QUOTES | ENT_HTML5), ENT_QUOTES | ENT_HTML5);
        return (bool) preg_match('~<\s*[a-z!/?]|(javascript|vbscript)\s*:|data\s*:\s*text/html~i', $decoded);
    }
}
