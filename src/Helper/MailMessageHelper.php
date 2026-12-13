<?php

namespace Wexample\SymfonyMailClient\Helper;

/**
 * What is read of a mail before it is stored: what recognizes it, and text
 * a database takes.
 */
final class MailMessageHelper
{
    /** A fingerprint longer than its column is hashed. */
    private const int FINGERPRINT_MAX = 255;

    /**
     * What recognizes a mail wherever it is found: its Message-ID, or the hash
     * of its source when it has none.
     */
    public static function fingerprint(?string $messageId, string $raw): string
    {
        if (null !== $messageId && '' !== $messageId) {
            $fingerprint = 'mid:'.mb_strtolower($messageId);

            return strlen($fingerprint) <= self::FINGERPRINT_MAX ? $fingerprint : 'mid-sha256:'.hash('sha256', mb_strtolower($messageId));
        }

        return 'sha256:'.hash('sha256', $raw);
    }

    /** A Message-ID without its angle brackets and spaces; empty, none. */
    public static function normalizeMessageId(?string $messageId): ?string
    {
        $messageId = trim((string) $messageId, " \t\r\n<>");

        return '' === $messageId ? null : $messageId;
    }

    /**
     * The Message-IDs a header lists — In-Reply-To, References —, in order,
     * without their angle brackets.
     *
     * @return list<string>
     */
    public static function extractMessageIds(?string $header): array
    {
        preg_match_all('/<([^<>\s]+)>/', (string) $header, $matches);

        return array_values(array_unique($matches[1]));
    }

    /** Text PostgreSQL takes: valid UTF-8, no NUL byte. */
    public static function sanitizeText(?string $text): ?string
    {
        if (null === $text) {
            return null;
        }

        return str_replace("\0", '', mb_scrub($text, 'UTF-8'));
    }
}
