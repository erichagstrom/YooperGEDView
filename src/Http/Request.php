<?php

declare(strict_types=1);

namespace YooperGEDView\Http;

/**
 * What a visitor sent: the one place the program reads it from. A value is given out only if all of it matches
 * a pattern the caller names, so that a page says what it expects of every value it takes.
 *
 * PhpGedView read PHP's own arrays wherever a value was wanted, and most often the merged one that, depending
 * on the server's settings, lets a cookie stand in for a form's field.
 */
final readonly class Request
{
    /**
     * @param array<array-key, mixed> $query   as PHP gives it in $_GET
     * @param array<array-key, mixed> $form    as PHP gives it in $_POST
     * @param array<array-key, mixed> $cookies as PHP gives it in $_COOKIE
     */
    public function __construct(private array $query, private array $form, private array $cookies) {}

    public function has(Source $from, string $name): bool
    {
        return array_key_exists($name, $this->values($from, $name));
    }

    /**
     * The value exactly as it was sent, checked against nothing; null if it was not sent. For free text, such
     * as a name or a note in a record, where every character is allowed, and for the inherited pages that
     * checked nothing: the caller must treat it as anything at all. Everything else is read with matching().
     */
    public function unchecked(Source $from, string $name): mixed
    {
        return $this->values($from, $name)[$name] ?? null;
    }

    /**
     * Everything that was sent in one place, by name and exactly as it was sent, checked against nothing. For
     * the few inherited pages that walk through all of it; see unchecked().
     *
     * @return array<array-key, mixed>
     */
    public function allUnchecked(Source $from): array
    {
        return match ($from) {
            Source::Query => $this->query,
            Source::Form => $this->form,
            Source::Cookie => $this->cookies,
            Source::FormOrQuery => array_replace($this->query, $this->form),
        };
    }

    /**
     * The value as it was sent, with spaces around it removed, if all of it matches the pattern; a list of
     * values (name[]=a&name[]=b) is given out if every one of them does. Otherwise the default.
     *
     * @param string $pattern a regular expression without delimiters or anchors: the whole value must match it
     *
     * @return mixed a text, a list as it was sent, or the default
     */
    public function matching(Source $from, string $name, string $pattern, mixed $default = null): mixed
    {
        $values = $this->values($from, $name);
        if (!array_key_exists($name, $values)) {
            return $default;
        }
        $expression = '~^' . addcslashes($pattern, '~') . '$~';
        if (!self::allMatch($expression, $values[$name])) {
            return $default;
        }

        return self::trimmed($values[$name]);
    }

    /**
     * As matching(), for a value that must be one of a few: each is a pattern, as in ['yes', 'no'].
     *
     * @param list<string> $patterns
     */
    public function oneOf(Source $from, string $name, array $patterns, mixed $default = null): mixed
    {
        return $this->matching($from, $name, '(?:' . implode('|', $patterns) . ')', $default);
    }

    /**
     * A whole number, brought within the limits; the default (also brought within them) if none was sent or
     * what was sent is not one.
     */
    public function integer(Source $from, string $name, int $min, int $max, int $default): int
    {
        $sent = $this->matching($from, $name, '-?\d{1,18}');

        return min(max(is_string($sent) ? (int) $sent : $default, $min), $max);
    }

    /**
     * @return array<array-key, mixed>
     */
    private function values(Source $from, string $name): array
    {
        return match ($from) {
            Source::Query => $this->query,
            Source::Form => $this->form,
            Source::Cookie => $this->cookies,
            Source::FormOrQuery => array_key_exists($name, $this->form) ? $this->form : $this->query,
        };
    }

    private static function allMatch(string $expression, mixed $value): bool
    {
        if (is_scalar($value)) {
            // PHP sends texts only; an inherited page may have put a number in their place.
            return preg_match($expression, (string) $value) === 1;
        }
        if (!is_array($value)) {
            return false;
        }
        foreach ($value as $item) {
            if (!self::allMatch($expression, $item)) {
                return false;
            }
        }

        return true;
    }

    private static function trimmed(mixed $value): mixed
    {
        if (is_scalar($value)) {
            return trim((string) $value);
        }
        if (is_array($value)) {
            return array_map(self::trimmed(...), $value);
        }

        return $value;
    }
}
