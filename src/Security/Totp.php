<?php

declare(strict_types=1);

namespace YooperGEDView\Security;

use InvalidArgumentException;

/**
 * One-time codes for the second step of signing in (TOTP, RFC 6238): six digits that change every thirty
 * seconds, worked out from a key the site and the user's authenticator app both hold, with HMAC-SHA-1, which is
 * what every such app understands.
 *
 * A code is good for the half minute it belongs to and the one before and after, for clocks that differ a
 * little. It is good once: the caller keeps the number of the half minute last used and hands it back, and a
 * code for that half minute or an earlier one is refused.
 */
final readonly class Totp
{
    private const int PERIOD = 30;
    private const int DIGITS = 6;
    private const int KEY_BYTES = 20;
    private const string ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    /**
     * A new key, as the 32 letters and digits (base32) an authenticator app takes.
     */
    public function newKey(): string
    {
        return $this->encode(random_bytes(self::KEY_BYTES));
    }

    public function isKey(string $key): bool
    {
        return preg_match('/^[A-Z2-7]{32}$/', $key) === 1;
    }

    /**
     * The half minute a typed code belongs to, when it is the right code for a half minute near now that is
     * later than the last one used. Null for any other code.
     *
     * @param string $typed    what the user typed: six digits, spaces allowed
     * @param int    $lastUsed the number of the half minute of the last code accepted for this key, or 0
     */
    public function accept(string $key, string $typed, int $now, int $lastUsed = 0): ?int
    {
        $code = preg_replace('/\s+/', '', $typed);
        if (!is_string($code) || preg_match('/^[0-9]{' . self::DIGITS . '}$/', $code) !== 1) {
            return null;
        }
        $accepted = null;
        $current = intdiv($now, self::PERIOD);
        // Every candidate is compared, so that the time taken does not say which one matched.
        foreach ([$current - 1, $current, $current + 1] as $step) {
            if (hash_equals($this->codeForStep($key, $step), $code) && $step > $lastUsed && $accepted === null) {
                $accepted = $step;
            }
        }

        return $accepted;
    }

    /**
     * The code for a moment: what an authenticator app shows then.
     */
    public function codeAt(string $key, int $time): string
    {
        return $this->codeForStep($key, intdiv($time, self::PERIOD));
    }

    /**
     * The address an authenticator app reads from a QR code to take the key.
     *
     * @param string $site    the name the app shows for the site
     * @param string $account the user's name on the site
     */
    public function setupAddress(string $key, string $site, string $account): string
    {
        $this->requireKey($key);
        $site = str_replace(':', ' ', $site);

        return 'otpauth://totp/' . rawurlencode($site . ':' . str_replace(':', ' ', $account))
            . '?secret=' . $key . '&issuer=' . rawurlencode($site) . '&algorithm=SHA1&digits=' . self::DIGITS . '&period=' . self::PERIOD;
    }

    private function codeForStep(string $key, int $step): string
    {
        $hash = hash_hmac('sha1', pack('J', max(0, $step)), $this->decode($key), true);
        $offset = ord($hash[19]) & 0x0F;
        $number = ((ord($hash[$offset]) & 0x7F) << 24)
            | (ord($hash[$offset + 1]) << 16)
            | (ord($hash[$offset + 2]) << 8)
            | ord($hash[$offset + 3]);

        return str_pad((string) ($number % 10 ** self::DIGITS), self::DIGITS, '0', STR_PAD_LEFT);
    }

    private function requireKey(string $key): void
    {
        if (!$this->isKey($key)) {
            throw new InvalidArgumentException('A key is 32 of the letters A to Z and the digits 2 to 7.');
        }
    }

    private function encode(string $bytes): string
    {
        $bits = '';
        foreach (str_split($bytes) as $byte) {
            $bits .= str_pad(decbin(ord($byte)), 8, '0', STR_PAD_LEFT);
        }
        $text = '';
        foreach (str_split($bits, 5) as $five) {
            $text .= self::ALPHABET[(int) bindec(str_pad($five, 5, '0'))];
        }

        return $text;
    }

    private function decode(string $key): string
    {
        $this->requireKey($key);
        $bits = '';
        foreach (str_split($key) as $letter) {
            $bits .= str_pad(decbin((int) strpos(self::ALPHABET, $letter)), 5, '0', STR_PAD_LEFT);
        }
        $bytes = '';
        foreach (str_split($bits, 8) as $eight) {
            if (strlen($eight) === 8) {
                $bytes .= chr((int) bindec($eight));
            }
        }

        return $bytes;
    }
}
