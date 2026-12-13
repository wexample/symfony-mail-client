<?php

namespace Wexample\SymfonyMailClient\Helper;

use Wexample\SymfonyMailClient\Entity\MailFilter;

/**
 * Reads Thunderbird's `msgFilterRules.dat`: `key="value"` lines, a rule
 * opening on its `name`, its actions each an `action` and maybe an
 * `actionValue`, its `condition` a run of `AND (field,operator,value)` or
 * `OR (…)` — or `ALL`.
 */
final class ThunderbirdFilterHelper
{
    /**
     * @return list<array{name: string, enabled: bool, match: string, conditions: list<array{field: string, operator: string, value: string}>, actions: list<array{type: string, value: ?string, folder: ?string}>, raw: string}>
     */
    public static function parse(string $content): array
    {
        $rules = [];
        $rule = null;

        foreach (preg_split('/\R/', $content) as $line) {
            if (! preg_match('/^([A-Za-z]+)="(.*)"$/', $line, $match)) {
                continue;
            }

            [$key, $value] = [$match[1], self::unescape($match[2])];

            if ('name' === $key) {
                if (null !== $rule) {
                    $rules[] = $rule;
                }

                $rule = ['name' => $value, 'enabled' => true, 'match' => MailFilter::MATCH_ANY, 'conditions' => [], 'actions' => [], 'raw' => ''];
            }

            if (null === $rule) {
                // version, logging: the file's own.
                continue;
            }

            $rule['raw'] .= $line."\n";

            match ($key) {
                'enabled' => $rule['enabled'] = 'yes' === $value,
                'action' => $rule['actions'][] = ['type' => $value, 'value' => null, 'folder' => null],
                'actionValue' => self::setLastActionValue($rule['actions'], $value),
                'condition' => [$rule['match'], $rule['conditions']] = self::parseCondition($value),
                default => null,
            };
        }

        if (null !== $rule) {
            $rules[] = $rule;
        }

        return $rules;
    }

    /**
     * @return array{0: string, 1: list<array{field: string, operator: string, value: string}>}
     */
    public static function parseCondition(string $condition): array
    {
        if ('ALL' === trim($condition)) {
            return [MailFilter::MATCH_ALL, []];
        }

        preg_match_all(
            '/(AND|OR) \(((?:"[^"]*"|[^,]+)),([^,]+),("(?:[^"\\\\]|\\\\.)*"|.*?)\)(?= (?:AND|OR) \(|$)/',
            trim($condition),
            $matches,
            PREG_SET_ORDER,
        );

        $conditions = array_map(static fn (array $match): array => [
            'field' => trim($match[2], '"'),
            'operator' => $match[3],
            'value' => str_starts_with($match[4], '"') ? self::unescape(substr($match[4], 1, -1)) : $match[4],
        ], $matches);

        return [
            'AND' === ($matches[0][1] ?? 'OR') ? MailFilter::MATCH_ALL : MailFilter::MATCH_ANY,
            $conditions,
        ];
    }

    /**
     * The address each account directory of a profile reads, from its
     * `prefs.js`: `ImapMail/imap.gmail.com` → `ada@gmail.com`. Local Folders,
     * read by no account, are left out.
     *
     * @return array<string, string>
     */
    public static function readAccountDirectories(string $prefs): array
    {
        preg_match_all('/^user_pref\("mail\.server\.(server\d+)\.(directory-rel|userName|type)",\s*"([^"]*)"\);/m', $prefs, $matches, PREG_SET_ORDER);
        $servers = [];

        foreach ($matches as [, $server, $key, $value]) {
            $servers[$server][$key] = $value;
        }

        $directories = [];

        foreach ($servers as $server) {
            if (isset($server['directory-rel'], $server['userName']) && 'none' !== ($server['type'] ?? null)) {
                $directories[str_replace('[ProfD]', '', $server['directory-rel'])] = $server['userName'];
            }
        }

        return $directories;
    }

    /** The folder a folder's URI names: `mailbox://nobody@Local%20Folders/PERSO/LOGEMENT` → `PERSO/LOGEMENT`. */
    public static function folderOfUri(string $uri): ?string
    {
        if (! preg_match('~^[a-z]+://[^/]+/(.+)$~', $uri, $match)) {
            return null;
        }

        return rawurldecode($match[1]);
    }

    /** Thunderbird escapes a quote and a backslash, nothing else. */
    private static function unescape(string $value): string
    {
        return strtr($value, ['\\"' => '"', '\\\\' => '\\']);
    }

    /**
     * @param list<array{type: string, value: ?string, folder: ?string}> $actions
     */
    private static function setLastActionValue(array &$actions, string $value): void
    {
        if ([] === $actions) {
            return;
        }

        $last = array_key_last($actions);
        $actions[$last]['value'] = $value;
        $actions[$last]['folder'] = self::folderOfUri($value);
    }
}
