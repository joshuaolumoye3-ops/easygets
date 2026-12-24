<?php

namespace App\Support;

/**
 * Removes supplier names from anything a customer reads.
 *
 * The database keeps the real names for the admin side and for reconciliation.
 * This is applied only when a value is shown to a customer, so older rows are
 * covered without being rewritten.
 */
class PublicText
{
    private const SUPPLIERS = '5\s?sim|sms[\s\-_]?bus|sms[\s\-_]?bower|club\s?konnect|nello\s?byte(?:systems)?|flutter\s?wave|more\s?than\s?panel|5\s?smm|five\s?smm';

    /** A sentence such as a description or an error message. */
    public static function clean(?string $text): string
    {
        if ($text === null || $text === '') {
            return '';
        }

        $text = preg_replace('~https?://\S+~i', '', $text);
        $text = preg_replace('/sms[\s\-_]?bus (number )?rent(al)?/i', 'Number rental', $text);
        $text = preg_replace('/flutterwave cable purchase/i', 'Cable TV purchase', $text);
        $text = preg_replace('/\bprovider\s?([123])\b/i', 'Server $1', $text);
        $text = preg_replace('/\b(?:' . self::SUPPLIERS . ')\b(\.net|\.com|\.ng)?/i', '', $text);

        return trim(preg_replace('/\s{2,}/', ' ', $text));
    }

    /** A "provider" or "channel" field: nothing at all when it names a supplier. */
    public static function label(?string $value): ?string
    {
        if ($value === null || preg_match('/\b(?:' . self::SUPPLIERS . ')/i', $value)) {
            return null;
        }

        return self::clean($value);
    }
}
