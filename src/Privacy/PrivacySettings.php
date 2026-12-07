<?php

declare(strict_types=1);

namespace YooperGEDView\Privacy;

use InvalidArgumentException;

/**
 * One tree's privacy settings: who is shown the dead, the living and their names, and the rules for single
 * people, users and kinds of fact. Every value is checked when the object is made, so what is kept and what the
 * inherited code is handed is always a set of settings and nothing else.
 *
 * A level says who is shown something: everyone, signed-in members, administrators, or nobody.
 */
final readonly class PrivacySettings
{
    /** The levels by the names the inherited code and its settings page use for them. */
    public const array LEVELS = ['PGV_PRIV_HIDE' => -1, 'PGV_PRIV_NONE' => 0, 'PGV_PRIV_USER' => 1, 'PGV_PRIV_PUBLIC' => 2];

    /** The settings that are a level, with the level PhpGedView ships each at. */
    private const array LEVEL_DEFAULTS = [
        'SHOW_DEAD_PEOPLE' => 2,
        'SHOW_LIVING_NAMES' => 2,
        'SHOW_SOURCES' => 2,
        'SHOW_RESEARCH_ASSISTANT' => 1,
        'ENABLE_CLIPPINGS_CART' => 2,
        'SHOW_MULTISITE_SEARCH' => 0,
    ];

    /** The settings that are on or off. */
    private const array SWITCH_DEFAULTS = [
        'USE_RELATIONSHIP_PRIVACY' => false,
        'CHECK_MARRIAGE_RELATIONS' => true,
        'PRIVACY_BY_YEAR' => false,
        'PRIVACY_BY_RESN' => false,
        'SHOW_PRIVATE_RELATIONSHIPS' => false,
    ];

    /** The settings that are a whole number, each with its default and the range it may be in. */
    private const array NUMBER_DEFAULTS = [
        'MAX_ALIVE_AGE' => [120, 1, 999],
        'MAX_RELATION_PATH_LENGTH' => [3, 1, 99],
    ];

    private const string RECORD_ID = '/^[A-Za-z0-9:_-]{1,20}$/';
    private const string USER_NAME = '/^[^<>"\'\\\\\\x00-\\x1f]{1,32}$/';
    private const string FACT = '/^[A-Za-z0-9_]{1,15}$/';

    /**
     * @param array<string, int> $levels by setting name
     * @param array<string, bool> $switches by setting name
     * @param array<string, int> $numbers by setting name
     * @param array<string, int> $recordRules record id => level: who is shown that person or family
     * @param array<string, array<string, int>> $userRules user name => record id, or "all" => level
     * @param array<string, array<string, int>> $factRules kind of fact => "show" or "details" => level
     * @param array<string, array<string, array<string, int>>> $recordFactRules record id => kind of fact => "show" or "details" => level
     */
    private function __construct(
        private array $levels,
        private array $switches,
        private array $numbers,
        private array $recordRules,
        private array $userRules,
        private array $factRules,
        private array $recordFactRules,
    ) {}

    /**
     * The settings as PhpGedView ships them (privacy.php in the program's folder).
     */
    public static function defaults(): self
    {
        return self::fromArray([]);
    }

    /**
     * The settings a tree made in this program starts with: the ones PhpGedView ships, but with the names of
     * the living for signed-in members. PhpGedView shows every visitor who is alive and how they are related,
     * and hides only their dates. A tree that was there before keeps what it had.
     */
    public static function forNewTree(): self
    {
        return self::fromArray(['SHOW_LIVING_NAMES' => self::LEVELS['PGV_PRIV_USER']]);
    }

    /**
     * Settings under which only administrators are shown anything. For a tree whose own settings cannot be read:
     * showing too little is put right by an administrator, showing too much is not put right at all.
     */
    public static function closed(): self
    {
        return self::fromArray(array_fill_keys(array_keys(self::LEVEL_DEFAULTS), 0));
    }

    /**
     * Settings from their stored form, or from what a form sent. A setting that is left out has its default;
     * one that is there and is not what it should be is refused, as is a name that is not a setting.
     *
     * @param array<array-key, mixed> $data
     *
     * @throws InvalidArgumentException
     */
    public static function fromArray(array $data): self
    {
        $levels = [];
        foreach (self::LEVEL_DEFAULTS as $name => $default) {
            $levels[$name] = self::level($data[$name] ?? $default, $name);
        }
        $switches = [];
        foreach (self::SWITCH_DEFAULTS as $name => $default) {
            $value = $data[$name] ?? $default;
            if (!is_bool($value)) {
                throw new InvalidArgumentException($name . ' must be true or false.');
            }
            $switches[$name] = $value;
        }
        $numbers = [];
        foreach (self::NUMBER_DEFAULTS as $name => [$default, $least, $most]) {
            $value = $data[$name] ?? $default;
            if (!is_int($value) || $value < $least || $value > $most) {
                throw new InvalidArgumentException($name . ' must be a whole number from ' . $least . ' to ' . $most . '.');
            }
            $numbers[$name] = $value;
        }

        $recordRules = [];
        foreach (self::listOf($data, 'person_privacy') as $id => $level) {
            $recordRules[self::key($id, self::RECORD_ID, 'person_privacy')] = self::level($level, 'person_privacy');
        }
        $userRules = [];
        foreach (self::listOf($data, 'user_privacy') as $user => $rules) {
            foreach (self::listOf([$rules], 0, 'user_privacy') as $id => $level) {
                $userRules[self::key($user, self::USER_NAME, 'user_privacy')][self::key($id, self::RECORD_ID, 'user_privacy')] = self::level($level, 'user_privacy');
            }
        }
        // PhpGedView ships one rule for a kind of fact: social security numbers are for administrators.
        $factRules = [];
        foreach (self::listOf($data + ['global_facts' => ['SSN' => ['show' => 0, 'details' => 0]]], 'global_facts') as $fact => $rules) {
            foreach (self::listOf([$rules], 0, 'global_facts') as $part => $level) {
                $factRules[self::key($fact, self::FACT, 'global_facts')][self::part($part, 'global_facts')] = self::level($level, 'global_facts');
            }
        }
        $recordFactRules = [];
        foreach (self::listOf($data, 'person_facts') as $id => $facts) {
            foreach (self::listOf([$facts], 0, 'person_facts') as $fact => $rules) {
                foreach (self::listOf([$rules], 0, 'person_facts') as $part => $level) {
                    $recordFactRules[self::key($id, self::RECORD_ID, 'person_facts')][self::key($fact, self::FACT, 'person_facts')][self::part($part, 'person_facts')] = self::level($level, 'person_facts');
                }
            }
        }

        $known = array_merge(
            array_keys(self::LEVEL_DEFAULTS),
            array_keys(self::SWITCH_DEFAULTS),
            array_keys(self::NUMBER_DEFAULTS),
            ['person_privacy', 'user_privacy', 'global_facts', 'person_facts'],
        );
        $unknown = array_diff(array_keys($data), $known);
        if ($unknown !== []) {
            throw new InvalidArgumentException('"' . implode('", "', $unknown) . '" is not a privacy setting.');
        }

        return new self($levels, $switches, $numbers, $recordRules, $userRules, $factRules, $recordFactRules);
    }

    /**
     * The settings in the form they are stored in, which fromArray() takes back.
     *
     * @return array<string, bool|int|array<string, int|array<string, int|array<string, int>>>>
     */
    public function toArray(): array
    {
        return $this->levels + $this->switches + $this->numbers + [
            'person_privacy' => $this->recordRules,
            'user_privacy' => $this->userRules,
            'global_facts' => $this->factRules,
            'person_facts' => $this->recordFactRules,
        ];
    }

    /**
     * The settings as the inherited code expects to find them: by the names of its global variables, the age as
     * the text it has always been there.
     *
     * @return array<string, bool|int|string|array<string, int|array<string, int|array<string, int>>>>
     */
    public function forInheritedCode(): array
    {
        return ['MAX_ALIVE_AGE' => (string) $this->numbers['MAX_ALIVE_AGE']] + $this->toArray();
    }

    public function maxAliveAge(): int
    {
        return $this->numbers['MAX_ALIVE_AGE'];
    }

    /** The most steps between two people for them to count as related, where members are shown only relatives. */
    public function maxRelationPath(): int
    {
        return $this->numbers['MAX_RELATION_PATH_LENGTH'];
    }

    /**
     * Who is shown what a setting covers, as one of LEVELS.
     *
     * @throws InvalidArgumentException
     */
    public function levelOf(string $setting): int
    {
        return $this->levels[$setting] ?? throw new InvalidArgumentException('"' . $setting . '" is not a level.');
    }

    /**
     * Whether a setting that is on or off is on.
     *
     * @throws InvalidArgumentException
     */
    public function isOn(string $setting): bool
    {
        return $this->switches[$setting] ?? throw new InvalidArgumentException('"' . $setting . '" is not on or off.');
    }

    /** Who is shown one person or family, where the tree has a rule for that record; null where it has none. */
    public function ruleForRecord(string $id): ?int
    {
        return $this->recordRules[$id] ?? null;
    }

    /** What one user is shown of a record, or of every record ("all"), where the tree has such a rule. */
    public function ruleForUser(string $user, string $id): ?int
    {
        return $this->userRules[$user][$id] ?? null;
    }

    /**
     * Who is shown a kind of fact ("show") or what it says ("details"), in every record, where the tree has
     * such a rule.
     */
    public function ruleForFact(string $fact, string $part): ?int
    {
        return $this->factRules[$fact][$part] ?? null;
    }

    /**
     * The kinds of fact the tree has a rule for in every record.
     *
     * @return list<string>
     */
    public function factsWithRules(): array
    {
        return array_map(strval(...), array_keys($this->factRules));
    }

    /** Whether the tree has a rule for any kind of fact in one record. */
    public function hasFactRulesFor(string $id): bool
    {
        return isset($this->recordFactRules[$id]);
    }

    /** The same for a kind of fact in one record. */
    public function ruleForFactOf(string $id, string $fact, string $part): ?int
    {
        return $this->recordFactRules[$id][$fact][$part] ?? null;
    }

    private static function level(mixed $value, string $setting): int
    {
        if (!is_int($value) || !in_array($value, self::LEVELS, true)) {
            throw new InvalidArgumentException($setting . ' must be one of the four levels.');
        }

        return $value;
    }

    private static function key(mixed $value, string $pattern, string $setting): string
    {
        $text = is_int($value) ? (string) $value : $value;
        if (!is_string($text) || preg_match($pattern, $text) !== 1) {
            throw new InvalidArgumentException($setting . ' has a name in it that cannot be one.');
        }

        return $text;
    }

    private static function part(mixed $value, string $setting): string
    {
        if ($value !== 'show' && $value !== 'details') {
            throw new InvalidArgumentException($setting . ' has rules for "show" and "details" only.');
        }

        return $value;
    }

    /**
     * @param array<array-key, mixed> $data
     *
     * @return array<array-key, mixed>
     */
    private static function listOf(array $data, int|string $name, ?string $setting = null): array
    {
        $value = $data[$name] ?? [];
        if (!is_array($value)) {
            throw new InvalidArgumentException(($setting ?? (string) $name) . ' must be a list of rules.');
        }

        return $value;
    }
}
