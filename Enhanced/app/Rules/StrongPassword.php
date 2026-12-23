<?php

namespace App\Rules;

use App\Models\User;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/** Our own password policy. It looks for what makes a password easy to guess, not only for its length. */
class StrongPassword implements ValidationRule
{
    /** @param string[] $personal words the password may not contain, such as the name and email */
    public function __construct(private array $personal = [])
    {
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        foreach (is_string($value) ? $this->problems($value) : ['The password must be text.'] as $problem) {
            $fail($problem);
        }
    }

    /** @return string[] */
    public function problems(string $password): array
    {
        $problems = [];
        $min = config('security.password.min');
        if (mb_strlen($password) < $min) {
            $problems[] = "The password must be at least $min characters.";
        }
        // bcrypt silently ignores everything after 72 bytes.
        if (strlen($password) > config('security.password.max_bytes')) {
            $problems[] = 'The password is too long.';
        }
        $kinds = 0;
        foreach (['/\p{Ll}/u', '/\p{Lu}/u', '/\d/', '/[^\p{L}\d]/u'] as $pattern) {
            $kinds += (int) preg_match($pattern, $password);
        }
        if ($kinds < 3) {
            $problems[] = 'Use at least 3 of these: small letters, capital letters, numbers, symbols.';
        }
        if (preg_match('/(.)\1{3,}/u', $password) || self::hasSequence($password)) {
            $problems[] = 'The password cannot contain runs like "aaaa", "1234" or "abcd".';
        }

        $lower = mb_strtolower($password);
        $plain = self::undoSwaps($lower);
        if ($this->isCommon($lower) || $this->isCommon($plain)) {
            $problems[] = 'The password is based on a very common password.';
        }
        if ($this->isPersonal($lower) || $this->isPersonal($plain)) {
            $problems[] = 'The password cannot contain your name or email.';
        }
        return $problems;
    }

    /** True if this password is the current one or one of the last few. */
    public static function wasUsedBefore(User $user, string $password): bool
    {
        $old = DB::table('password_histories')->where('user_id', $user->id)
            ->orderByDesc('id')->limit(config('security.password.history'))->pluck('password')
            ->push($user->getAuthPassword());
        return $old->unique()->contains(fn ($hash) => Hash::check($password, $hash));
    }

    /** Refused if little is left once the common word is taken out, for example "P@ssw0rd2024!". */
    private function isCommon(string $text): bool
    {
        foreach (config('security.common_passwords') as $word) {
            if (str_contains($text, $word) && mb_strlen(str_replace($word, '', $text)) < 8) {
                return true;
            }
        }
        return false;
    }

    private function isPersonal(string $text): bool
    {
        foreach (preg_split('/[^\p{L}\d]+/u', mb_strtolower(implode(' ', $this->personal))) as $word) {
            if (mb_strlen($word) >= 4 && str_contains($text, $word)) {
                return true;
            }
        }
        return false;
    }

    private static function undoSwaps(string $text): string
    {
        return strtr($text, ['0' => 'o', '1' => 'i', '3' => 'e', '4' => 'a', '5' => 's', '7' => 't', '@' => 'a', '$' => 's', '!' => 'i']);
    }

    private static function hasSequence(string $text): bool
    {
        $text = strtolower($text);
        for ($i = 0, $up = $down = 1; $i < strlen($text) - 1; $i++) {
            $step = ctype_alnum($text[$i]) && ctype_alnum($text[$i + 1]) ? ord($text[$i + 1]) - ord($text[$i]) : 0;
            $up = $step === 1 ? $up + 1 : 1;
            $down = $step === -1 ? $down + 1 : 1;
            if (max($up, $down) >= 4) {
                return true;
            }
        }
        return false;
    }
}
