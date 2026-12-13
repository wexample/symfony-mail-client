<?php

namespace Wexample\SymfonyMailClient\Helper;

use Wexample\SymfonyMailClient\Entity\MailRule;

/**
 * Whether a mail meets a rule's conditions, its fields read as Thunderbird
 * reads them: `from` is the sender as written (`Name <address>`), `all
 * addresses` the sender and every recipient, `to or cc` the recipients,
 * `body` its text. Compared without case. A field or an operator not read
 * here — a custom header, an address book —, or a value left empty, never
 * holds.
 */
final class MailRuleHelper
{
    /**
     * @param array{subject: ?string, from: ?array, to: list<array>, cc: list<array>, text: ?string} $mail
     * @param list<array{field: string, operator: string, value: string}> $conditions
     */
    public static function matches(string $match, array $conditions, array $mail): bool
    {
        if ([] === $conditions) {
            return MailRule::MATCH_ALL === $match;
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

        $haystack = match ($condition['field']) {
            'from' => $addresses($from),
            'to' => $addresses($mail['to']),
            'cc' => $addresses($mail['cc']),
            'to or cc' => $addresses(array_merge($mail['to'], $mail['cc'])),
            'all addresses' => $addresses(array_merge($from, $mail['to'], $mail['cc'])),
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

        return match ($condition['operator']) {
            'contains' => str_contains($haystack, $value),
            "doesn't contain" => ! str_contains($haystack, $value),
            'is' => $haystack === $value,
            "isn't" => $haystack !== $value,
            'begins with' => str_starts_with($haystack, $value),
            'ends with' => str_ends_with($haystack, $value),
            default => false,
        };
    }
}
