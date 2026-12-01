<?php

declare(strict_types=1);

namespace YooperGEDView\Tree;

/**
 * Reads a tree's settings file as PhpGedView kept it (index/<tree>_conf.php, and config_gedcom.php, the copy the
 * program ships with the defaults), without running it. The file is PHP that the old settings page wrote from
 * what a form sent. It is taken apart into PHP's own tokens and must hold nothing but what that page wrote:
 * settings, one a line, each a name and a plain value,
 *
 *     $LANGUAGE = "english";
 *     $SHOW_COUNTER = true;
 *     $SHOW_NO_WATERMARK = $PRIV_USER;
 *
 * and the few fixed lines around them. Anything else, such as a function call, means it is not what PhpGedView
 * wrote, and the file is refused.
 */
final class LegacyTreeSettingsFile
{
    private const array IGNORED = [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT, T_OPEN_TAG, T_CLOSE_TAG];

    /**
     * What such a file starts with, so that it does nothing when asked for directly: the guard PhpGedView 4.3.0
     * writes, and the one of releases of about 2009, which a file kept through upgrades since then still has.
     */
    private const array GUARDS = [
        'if ( ! word:defined ( text ) ) { word:header ( text ) ; exit ; } ',
        'if ( word:stristr ( $_SERVER [ text ] , text . word:basename ( __FILE__ ) ) !== word:false ) { print text ; exit ; } ',
    ];

    /**
     * The lines of the file that are not settings. They are passed over; what they did is done by the program
     * when it hands the settings out (the folder for protected media, the slash at the end of the theme's
     * folder, the time limit).
     */
    private const array FIXED_LINES = [
        '/^global \$\w+(?: , \$\w+)*$/',
        '/^if \( ! \$MEDIA_FIREWALL_ROOTDIR \) \$MEDIA_FIREWALL_ROOTDIR = \$INDEX_DIRECTORY$/',
        '/^if \( word:substr \( \$THEME_DIR , - number \) != text \) \$THEME_DIR = \$THEME_DIR \. text$/',
        '/^@ word:set_time_limit \( \$TIME_LIMIT \)$/',
    ];

    /** The four levels of who is shown something, by the names both kinds of file use for them. */
    private const array LEVELS = ['PRIV_HIDE' => -1, 'PRIV_NONE' => 0, 'PRIV_USER' => 1, 'PRIV_PUBLIC' => 2];

    /**
     * @return array<string, bool|int|string> the settings in the file, by name, as they are written there
     *
     * @throws UnreadableTreeSettings
     */
    public function read(string $php): array
    {
        $settings = [];
        foreach ($this->statements($php) as [$line, $kinds, $sources]) {
            $shape = implode(' ', $kinds);
            foreach (self::FIXED_LINES as $fixed) {
                if (preg_match($fixed, $shape) === 1) {
                    continue 2;
                }
            }
            if (count($kinds) !== 3 || $kinds[0][0] !== '$' || $kinds[1] !== '=') {
                throw new UnreadableTreeSettings('Line ' . $line . ' is not a setting as PhpGedView writes one.');
            }
            $settings[substr($kinds[0], 1)] = $this->value($kinds[2], $sources[2], $line);
        }

        return $settings;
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
                    T_IF => 'if',
                    T_EXIT => 'exit',
                    T_GLOBAL => 'global',
                    T_FILE => '__FILE__',
                    T_IS_NOT_IDENTICAL => '!==',
                    T_IS_NOT_EQUAL => '!=',
                    T_PRINT => 'print',
                    default => throw new UnreadableTreeSettings('Line ' . $line . ' holds "' . trim($source) . '", which PhpGedView does not write in a settings file.'),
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
            throw new UnreadableTreeSettings('The file ends in the middle of a statement.');
        }

        return $statements;
    }

    /**
     * What the right-hand side of a setting stands for: a text, a number, on or off, or a level.
     */
    private function value(string $kind, string $source, int $line): bool|int|string
    {
        $name = strtoupper(ltrim($source, '$'));
        $name = str_starts_with($name, 'PGV_') ? substr($name, 4) : $name;
        // A level is written as a constant (PGV_PRIV_USER) or, in older files, as a variable ($PRIV_USER).
        if (($kind === 'word:' . $source || $kind === $source) && isset(self::LEVELS[$name])) {
            return self::LEVELS[$name];
        }

        return match (true) {
            $kind === 'word:' . $source && $name === 'TRUE' => true,
            $kind === 'word:' . $source && $name === 'FALSE' => false,
            $kind === 'number' => (int) $source,
            $kind === 'text' => $this->text($source, $line),
            default => throw new UnreadableTreeSettings('Line ' . $line . ' gives a setting a value that PhpGedView does not write.'),
        };
    }

    /**
     * What a quoted text in the file stands for. PHP's tokens already tell a plain text from one PHP would put
     * a variable into, which never gets here; what is left to do is what PHP does with a backslash.
     */
    private function text(string $source, int $line): string
    {
        $inner = substr($source, 1, -1);
        if ($source[0] === "'") {
            return str_replace(['\\\\', "\\'"], ['\\', "'"], $inner);
        }
        // Between double quotes: the escapes a settings page can have written. A numbered one (\x41, \101,
        // \u{41}) is a way to hide a text and is refused; any other backslash stays as it is, as in PHP.
        if (preg_match('/(?<!\\\\)(?:\\\\\\\\)*\\\\(?:[0-7xu])/', $inner) === 1) {
            throw new UnreadableTreeSettings('Line ' . $line . ' has a text with a numbered escape in it.');
        }

        return (string) preg_replace_callback(
            '/\\\\([\\\\"$nrtvef])/',
            static fn(array $match): string => ['\\' => '\\', '"' => '"', '$' => '$', 'n' => "\n", 'r' => "\r", 't' => "\t", 'v' => "\v", 'e' => "\e", 'f' => "\f"][$match[1]],
            $inner,
        );
    }
}
