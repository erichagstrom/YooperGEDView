<?php

declare(strict_types=1);

namespace YooperGEDView\Security;

use JsonException;

/**
 * Codes to keep on paper, for the second step of signing in when the phone with the authenticator app is lost
 * or broken. A user is given ten when turning two-step sign-in on; each is ten digits and is good once.
 *
 * The site keeps only the first 20 hex digits of a SHA-256 hash of each. The codes are random, so the hash
 * cannot be guessed back the way a password's can, and a wrong one counts as a failed sign-in like any other.
 * A code holds about 33 bits of chance, so 80 bits of its hash give away nothing the whole hash would not, and
 * ten of them fit the 255 characters of a user's setting. Codes kept with the whole hash, as they were at first,
 * are still good.
 */
final readonly class RecoveryCodes
{
    private const int COUNT = 10;
    private const int DIGITS = 10;
    private const int KEPT_HEX = 20;

    /**
     * New codes, as the user is shown them: two groups of five digits.
     *
     * @return list<string>
     */
    public function newCodes(): array
    {
        $codes = [];
        while (count($codes) < self::COUNT) {
            $digits = '';
            for ($i = 0; $i < self::DIGITS; $i++) {
                $digits .= random_int(0, 9);
            }
            $code = substr($digits, 0, 5) . ' ' . substr($digits, 5);
            if (!in_array($code, $codes, true)) {
                $codes[] = $code;
            }
        }

        return $codes;
    }

    /**
     * What the site keeps of the codes.
     *
     * @param list<string> $codes
     */
    public function toKeep(array $codes): string
    {
        return json_encode(array_map(fn(string $code): string => substr($this->hash($code), 0, self::KEPT_HEX), $codes), JSON_THROW_ON_ERROR);
    }

    /**
     * How many of the kept codes have not been used.
     */
    public function left(string $kept): int
    {
        return count($this->hashes($kept));
    }

    /**
     * What to keep from now on when the typed code is one of the kept ones: the same without that one. Null
     * when it is not one of them.
     */
    public function spend(string $kept, string $typed): ?string
    {
        $digits = preg_replace('/\s+/', '', $typed);
        if (!is_string($digits) || preg_match('/^[0-9]{' . self::DIGITS . '}$/', $digits) !== 1) {
            return null;
        }
        $typedHash = $this->hash($digits);
        $found = false;
        $rest = [];
        // Every kept code is compared, so that the time taken does not say which one matched.
        foreach ($this->hashes($kept) as $hash) {
            if (hash_equals($hash, substr($typedHash, 0, strlen($hash))) && !$found) {
                $found = true;
            } else {
                $rest[] = $hash;
            }
        }

        return $found ? json_encode($rest, JSON_THROW_ON_ERROR) : null;
    }

    private function hash(string $code): string
    {
        return hash('sha256', (string) preg_replace('/\s+/', '', $code));
    }

    /**
     * @return list<string>
     */
    private function hashes(string $kept): array
    {
        try {
            $hashes = json_decode($kept, true, 2, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return [];
        }
        if (!is_array($hashes)) {
            return [];
        }

        return array_values(array_filter($hashes, static fn(mixed $hash): bool => is_string($hash) && preg_match('/^[0-9a-f]{' . self::KEPT_HEX . '}(?:[0-9a-f]{44})?$/', $hash) === 1));
    }
}
