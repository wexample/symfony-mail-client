<?php

namespace Wexample\SymfonyMailClient\Helper;

use Wexample\SymfonyMailClient\Entity\MailRule;

/**
 * Whether a mail meets a rule's conditions, its fields read as Thunderbird
 * reads them: `from` is the sender as written (`Name <address>`), `all
 * addresses` the sender and every recipient, `to or cc` the recipients,
 * `body` its text. Compared without case; what an address `is`, `begins
 * with` or `ends with` is asked of its name and of its address, each on its
 * own. A field or an operator not read here — a custom header, an address
 * book —, a value left empty, or a rule left with no condition, never holds.
 */
final class MailRuleHelper
{
    /**
     * @param array{subject: ?string, from: ?array, to: list<array>, cc: list<array>, text: ?string} $mail
     * @param list<array{field: string, operator: string, value: string}> $conditions
     */
    public static function matches(string $match, array $conditions, array $mail): bool
    {
        // A rule left with no condition asks nothing: asking all of none, it would hold for every mail.
        if ([] === $conditions) {
            return false;
        }

        foreach ($conditions as $condition) {
            $holds = self::holds($condition, $mail);

            if (MailRule::MATCH_ANY === $match && $holds) {
                return true;
            }

            if (MailRule::MATCH_ALL === $match && ! $holds) {
                return false;
            }
        }

        return MailRule::MATCH_ALL === $match;
    }

    /**
     * @param array{field: string, operator: string, value: string} $condition
     * @param array{subject: ?string, from: ?array, to: list<array>, cc: list<array>, text: ?string} $mail
     */
    public static function holds(array $condition, array $mail): bool
    {
        $addresses = static fn (array $list): string => mb_strtolower(implode(', ', array_map(
            static fn (array $address): string => trim(($address['name'] ?? '').' <'.($address['email'] ?? '').'>'),
            $list,
        )));
        $from = null === $mail['from'] ? [] : [$mail['from']];

        // The addresses an address field holds; null, the field is a text.
        $list = match ($condition['field']) {
            'from' => $from,
            'to' => $mail['to'],
            'cc' => $mail['cc'],
            'to or cc' => array_merge($mail['to'], $mail['cc']),
            'all addresses' => array_merge($from, $mail['to'], $mail['cc']),
            default => null,
        };

        $haystack = match ($condition['field']) {
            'from', 'to', 'cc', 'to or cc', 'all addresses' => $addresses($list),
            'subject' => mb_strtolower((string) $mail['subject']),
            'body' => mb_strtolower((string) $mail['text']),
            default => null,
        };

        if (null === $haystack) {
            return false;
        }

        $value = mb_strtolower($condition['value']);

        // An empty value asks nothing: it would hold for every mail.
        if ('' === trim($value)) {
            return false;
        }

        // What `is`, `begins with` and `ends with` are asked of: a text whole, an address by its name
        // and by its address — written `name <address>`, it would be neither.
        $parts = null === $list ? [$haystack] : self::parts($list);

        return match ($condition['operator']) {
            'contains' => str_contains($haystack, $value),
            "doesn't contain" => ! str_contains($haystack, $value),
            'is' => in_array($value, $parts, true),
            "isn't" => ! in_array($value, $parts, true),
            'begins with' => array_any($parts, static fn (string $part): bool => str_starts_with($part, $value)),
            'ends with' => array_any($parts, static fn (string $part): bool => str_ends_with($part, $value)),
            default => false,
        };
    }

    /**
     * @param list<array> $list
     *
     * @return list<string> Their names and their addresses, each on its own, in lower case
     */
    private static function parts(array $list): array
    {
        $parts = [];

        foreach ($list as $address) {
            foreach ([$address['name'] ?? '', $address['email'] ?? ''] as $part) {
                if ('' !== (string) $part) {
                    $parts[] = mb_strtolower((string) $part);
                }
            }
        }

        return $parts;
    }
}
