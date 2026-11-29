<?php

declare(strict_types=1);

namespace YooperGEDView\Privacy;

use InvalidArgumentException;

/**
 * Reads a tree's privacy file as PhpGedView kept it (index/<tree>_priv.php), without running it. The file is PHP
 * that the old settings page wrote from what a form sent. It is taken apart into PHP's own tokens and must hold
 * nothing but what that page wrote:
 *
 *     $SHOW_LIVING_NAMES = PGV_PRIV_USER;
 *     $MAX_ALIVE_AGE = "120";
 *     $PRIVACY_BY_YEAR = false;
 *     $person_privacy = array();
 *     $person_privacy['I12'] = PGV_PRIV_NONE;
 *     $user_privacy['name']['I12'] = PGV_PRIV_PUBLIC;
 *
 * Anything else, such as a function call, means it is not what PhpGedView wrote, and the file is refused.
 */
final class LegacyPrivacyFile
{
    private const array IGNORED = [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT, T_OPEN_TAG, T_CLOSE_TAG];

    /**
     * What such a file starts with, so that it does nothing when asked for directly. The first is what PhpGedView
     * 4.3.0 writes. The second is from releases of about 2009, and is still at the top of a file that has been
     * kept through upgrades since then: the settings page only ever rewrote the lines below it.
     *
     *     if (!defined('PGV_PHPGEDVIEW')) { header('HTTP/1.0 403 Forbidden'); exit; }
     *     if (stristr($_SERVER["SCRIPT_NAME"], "/".basename(__FILE__))!==false) { print "Naughty, Naughty, Naughty!"; exit; }
     *
     * Only these exact shapes are passed over, and nothing in them is run or used.
     */
    private const array GUARDS = [
        'if ( ! word:defined ( text ) ) { word:header ( text ) ; exit ; } ',
        'if ( word:stristr ( $_SERVER [ text ] , text . word:basename ( __FILE__ ) ) !== word:false ) { print text ; exit ; } ',
    ];

    private const array LISTS = ['person_privacy', 'user_privacy', 'global_facts', 'person_facts'];

    /**
     * @throws UnreadableSettings
     */
    public function read(string $php): PrivacySettings
    {
        $data = [];
        foreach ($this->statements($php) as [$line, $kinds, $sources]) {
            $name = substr($kinds[0], 1);
            $shape = implode(' ', array_slice($kinds, 1));
            if ($kinds[0] === 'global' && preg_match('/^\$\w+( , \$\w+)*$/', $shape) === 1) {
                continue;
            }
            if ($kinds[0][0] !== '$') {
                throw new UnreadableSettings('Line ' . $line . ' is not something PhpGedView writes in a privacy file.');
            }
            if ($name === 'PRIVACY_VERSION' && $shape === '= text') {
                continue;
            }
            if (in_array($name, self::LISTS, true)) {
                if ($shape === '= array ( )') {
                    $data[$name] = [];
                } elseif (preg_match('/^((?:\[ text \] ){1,3})= (\S+)$/', $shape, $match) === 1) {
                    $keys = [];
                    for ($index = 2; $index < count($kinds) - 2; $index += 3) {
                        $keys[] = $this->text($sources[$index], $line);
                    }
                    $level = $this->value($kinds[count($kinds) - 1], $sources[count($sources) - 1], $line);
                    $data[$name] = $this->withRule(is_array($data[$name] ?? null) ? $data[$name] : [], $keys, $level);
                } else {
                    throw new UnreadableSettings('Line ' . $line . ' is not a rule as PhpGedView writes one.');
                }

                continue;
            }
            if (count($kinds) !== 3 || $kinds[1] !== '=') {
                throw new UnreadableSettings('Line ' . $line . ' is not a setting as PhpGedView writes one.');
            }
            $data[$name] = $this->value($kinds[2], $sources[2], $line);
        }
        // The ages are written as text, and as a number in the file PhpGedView ships.
        foreach (['MAX_ALIVE_AGE', 'MAX_RELATION_PATH_LENGTH'] as $number) {
            if (is_string($data[$number] ?? null) && ctype_digit($data[$number])) {
                $data[$number] = (int) $data[$number];
            }
        }
        try {
            return PrivacySettings::fromArray($data);
        } catch (InvalidArgumentException $exception) {
            throw new UnreadableSettings($exception->getMessage(), 0, $exception);
        }
    }

    /**
     * The file's statements after its opening guard: the line each starts on, the kind of each token and its
     * source text.
     *
     * @return list<array{int, non-empty-list<string>, non-empty-list<string>}>
     */
    private function statements(string $php): array
    {
        $lines = [];
        $kinds = [];
        $sources = [];
        $line = 1;
        foreach (token_get_all($php) as $token) {
            if (is_array($token)) {
                [$id, $source, $line] = $token;
                if (in_array($id, self::IGNORED, true)) {
                    continue;
                }
                $kinds[] = match ($id) {
                    T_VARIABLE => $source,
                    T_CONSTANT_ENCAPSED_STRING => 'text',
                    T_LNUMBER => 'number',
                    T_STRING => 'word:' . $source,
                    T_ARRAY => 'array',
                    T_IF => 'if',
                    T_EXIT => 'exit',
                    T_GLOBAL => 'global',
                    T_FILE => '__FILE__',
                    T_IS_NOT_IDENTICAL => '!==',
                    T_PRINT => 'print',
                    default => throw new UnreadableSettings('Line ' . $line . ' holds "' . trim($source) . '", which PhpGedView does not write in a privacy file.'),
                };
            } else {
                $source = $token;
                $kinds[] = $token;
            }
            $sources[] = $source;
            $lines[] = $line;
        }
        $start = 0;
        foreach (self::GUARDS as $guard) {
            if (str_starts_with(implode(' ', $kinds) . ' ', $guard)) {
                $start = substr_count($guard, ' ');
            }
        }

        $statements = [];
        $from = $start;
        foreach ($kinds as $index => $kind) {
            if ($index < $start || $kind !== ';') {
                continue;
            }
            $statementKinds = array_slice($kinds, $from, $index - $from);
            $statementSources = array_slice($sources, $from, $index - $from);
            if ($statementKinds !== [] && $statementSources !== []) {
                $statements[] = [$lines[$from], $statementKinds, $statementSources];
            }
            $from = $index + 1;
        }
        if ($from < count($kinds)) {
            throw new UnreadableSettings('The file ends in the middle of a statement.');
        }

        return $statements;
    }

    /**
     * What the right-hand side of a setting stands for: a level, on or off, a number, or a text.
     */
    private function value(string $kind, string $source, int $line): bool|int|string
    {
        $name = strtoupper(ltrim($source, '$'));
        if ($kind === 'word:' . $source && isset(PrivacySettings::LEVELS[$name])) {
            return PrivacySettings::LEVELS[$name];
        }
        // Older files name the levels by the variables $PRIV_PUBLIC and so on.
        if ($kind === $source && isset(PrivacySettings::LEVELS['PGV_' . $name])) {
            return PrivacySettings::LEVELS['PGV_' . $name];
        }

        return match (true) {
            $kind === 'word:' . $source && $name === 'TRUE' => true,
            $kind === 'word:' . $source && $name === 'FALSE' => false,
            $kind === 'number' => (int) $source,
            $kind === 'text' => $this->text($source, $line),
            default => throw new UnreadableSettings('Line ' . $line . ' gives a setting a value that PhpGedView does not write.'),
        };
    }

    /**
     * What a quoted text in the file stands for.
     */
    private function text(string $source, int $line): string
    {
        $inner = substr($source, 1, -1);
        // PHP would act on "$" between double quotes and on "\" between either: PhpGedView writes plain names.
        if (strpbrk($inner, '$\\') !== false) {
            throw new UnreadableSettings('Line ' . $line . ' has a text that PHP would work on, not a plain one.');
        }

        return $inner;
    }

    /**
     * @param array<array-key, mixed> $rules
     * @param list<string> $keys
     *
     * @return array<array-key, mixed>
     */
    private function withRule(array $rules, array $keys, bool|int|string $level): array
    {
        $key = array_shift($keys);
        if ($key === null) {
            return $rules;
        }
        if ($keys === []) {
            $rules[$key] = $level;
        } else {
            $rules[$key] = $this->withRule(is_array($rules[$key] ?? null) ? $rules[$key] : [], $keys, $level);
        }

        return $rules;
    }
}
