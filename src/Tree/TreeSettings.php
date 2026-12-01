<?php

declare(strict_types=1);

namespace YooperGEDView\Tree;

use InvalidArgumentException;

/**
 * One tree's settings: its language, its theme, what its pages show, who may do what. Each is a text, on or off,
 * or a whole number, under a name the program knows. Which names there are, and what kind each is, comes from
 * the defaults the program ships (config_gedcom.php), so that a setting added there is a setting here.
 *
 * Every value is checked when the object is made, so what is kept and what the inherited code is handed is
 * always a set of settings and nothing else.
 */
final readonly class TreeSettings
{
    /** No text among a tree's settings is longer than this; the longest is the welcome text an owner writes. */
    private const int LONGEST_TEXT = 60000;

    /**
     * @param array<string, bool|int|string> $values every setting, by name
     */
    private function __construct(private array $values) {}

    /**
     * Settings from their stored form, or from what a form sent. A setting that is left out has its default.
     * One that is there must be of the kind its default is. A name that has no default is not a setting any
     * more, or never was, and is left out: the program drops settings between releases.
     *
     * @param array<array-key, mixed> $data
     * @param array<string, bool|int|string> $defaults the settings the program ships, which say what kind each is
     *
     * @throws InvalidArgumentException
     */
    public static function fromArray(array $data, array $defaults): self
    {
        $values = [];
        foreach ($defaults as $name => $default) {
            $value = $data[$name] ?? $default;
            if (gettype($value) !== gettype($default)) {
                throw new InvalidArgumentException($name . ' must be ' . self::kind($default) . '.');
            }
            if (is_string($value) && (strlen($value) > self::LONGEST_TEXT || str_contains($value, "\0"))) {
                throw new InvalidArgumentException($name . ' is too long, or has a character in it that no text has.');
            }
            /** @var bool|int|string $value */
            $values[$name] = $value;
        }

        return new self($values);
    }

    /**
     * Settings from a file PhpGedView wrote, where the same setting is at times a number and at times a text
     * holding that number, and the text may be in the older character set.
     *
     * @param array<string, bool|int|string> $written the settings as the file has them
     * @param array<string, bool|int|string> $defaults
     *
     * @throws InvalidArgumentException
     */
    public static function fromLegacyFile(array $written, array $defaults): self
    {
        $data = [];
        foreach ($written as $name => $value) {
            $default = $defaults[$name] ?? null;
            if (is_string($value) && !mb_check_encoding($value, 'UTF-8')) {
                $value = mb_convert_encoding($value, 'UTF-8', 'ISO-8859-1');
            }
            $data[$name] = match (true) {
                is_string($default) && is_int($value) => (string) $value,
                is_int($default) && is_string($value) && preg_match('/^-?\d{1,9}$/', $value) === 1 => (int) $value,
                is_bool($default) && in_array($value, [1, '1', 'true', 'yes'], true) => true,
                is_bool($default) && in_array($value, [0, '0', 'false', 'no', ''], true) => false,
                default => $value,
            };
        }

        return self::fromArray($data, $defaults);
    }

    /**
     * The same settings with everything behind a sign-in. For a tree whose own settings cannot be read: showing
     * too little is put right by an administrator, showing too much is not put right at all.
     *
     * @param array<string, bool|int|string> $defaults
     */
    public static function closed(array $defaults): self
    {
        return self::fromArray(['REQUIRE_AUTHENTICATION' => true], $defaults);
    }

    /**
     * Every setting by name: the form they are stored in, and the names of the inherited code's variables.
     *
     * @return array<string, bool|int|string>
     */
    public function toArray(): array
    {
        return $this->values;
    }

    private static function kind(bool|int|string $default): string
    {
        return match (true) {
            is_bool($default) => 'on or off',
            is_int($default) => 'a whole number',
            default => 'a text',
        };
    }
}
