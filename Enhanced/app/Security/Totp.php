<?php

namespace App\Security;

/**
 * Time based one time passwords (RFC 6238), written from scratch without a package.
 * Works with Google Authenticator, Microsoft Authenticator, Authy and so on.
 */
class Totp
{
    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    private const PERIOD = 30;

    public static function newSecret(): string
    {
        $secret = '';
        foreach (str_split(random_bytes(32)) as $byte) {
            $secret .= self::ALPHABET[ord($byte) & 31];
        }
        return $secret;
    }

    /** The 6 digit code for one 30 second step. */
    public static function code(string $secret, int $step): string
    {
        $hash = hash_hmac('sha1', pack('J', $step), self::base32Decode($secret), true);
        $offset = ord($hash[19]) & 15;
        $number = unpack('N', substr($hash, $offset, 4))[1] & 0x7fffffff;
        return str_pad((string) ($number % 1000000), 6, '0', STR_PAD_LEFT);
    }

    public static function currentStep(): int
    {
        return intdiv(now()->timestamp, self::PERIOD);
    }

    /**
     * Returns the matching step, or null. One step before/after is allowed for clock differences.
     * Steps up to $lastUsedStep are refused, so a code that was already used cannot be used again.
     */
    public static function matchingStep(string $secret, string $code, int $lastUsedStep = 0): ?int
    {
        $now = self::currentStep();
        foreach ([$now - 1, $now, $now + 1] as $step) {
            if ($step > $lastUsedStep && hash_equals(self::code($secret, $step), $code)) {
                return $step;
            }
        }
        return null;
    }

    private static function base32Decode(string $text): string
    {
        $bits = '';
        foreach (str_split($text) as $char) {
            $bits .= str_pad(decbin(strpos(self::ALPHABET, $char)), 5, '0', STR_PAD_LEFT);
        }
        $bytes = '';
        foreach (str_split($bits, 8) as $chunk) {
            if (strlen($chunk) === 8) {
                $bytes .= chr(bindec($chunk));
            }
        }
        return $bytes;
    }
}
