<?php

namespace OnePay\Support;

/**
 * Response key casing helper.
 *
 * OnePay responses are already camelCase for account, order and invoice
 * endpoints. This helper guarantees that contract recursively (for example
 * `request_id_res` would become `requestIdRes`) without touching any value.
 *
 * Payloads sent to OnePay are never transformed: they are sent exactly as the
 * REST API documents them (`payment_name`, `currency_id`, `payerPhone`, ...).
 */
final class CaseConverter
{
    private function __construct()
    {
    }

    /**
     * Recursively convert every snake_case / kebab-case key to camelCase.
     */
    public static function toCamelCase($value)
    {
        if (!is_array($value)) {
            return $value;
        }

        $converted = [];
        foreach ($value as $key => $item) {
            $newKey = is_string($key) ? self::keyToCamelCase($key) : $key;
            $converted[$newKey] = self::toCamelCase($item);
        }

        return $converted;
    }

    /**
     * Convert a single key: `base_currency` => `baseCurrency`.
     */
    public static function keyToCamelCase(string $key): string
    {
        if ($key === '' || (strpos($key, '_') === false && strpos($key, '-') === false)) {
            return $key;
        }

        $parts = preg_split('/[_-]+/', $key);

        if (!is_array($parts) || $parts === []) {
            return $key;
        }

        $head = lcfirst((string)array_shift($parts));
        $tail = '';

        foreach ($parts as $part) {
            if ($part === '') {
                continue;
            }
            $tail .= ucfirst($part);
        }

        return $head . $tail;
    }
}
