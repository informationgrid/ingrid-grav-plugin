<?php

namespace Grav\Plugin;

class UrlPlaceholderHelper
{

    /**
     * Replaces placeholders in a configured URL. Every key of $values can be written
     * in the URL as "$key" or "{key}" (the latter needs no escaping in docker-compose).
     *
     * If the URL contains no placeholder for $appendKey, its value is appended to the
     * URL (behaviour of URLs configured before placeholders were supported).
     *
     * Returns null if the URL is empty or a value needed by the URL is missing.
     */
    public static function resolve(?string $url, array $values, string $appendKey): ?string
    {
        if (empty($url)) {
            return null;
        }

        $hasAppendPlaceholder = false;
        foreach ($values as $key => $value) {
            $placeholders = ['{' . $key . '}', '$' . $key];
            if (!self::containsAny($url, $placeholders)) {
                continue;
            }
            if ($value === null || $value === '') {
                return null;
            }
            if ($key === $appendKey) {
                $hasAppendPlaceholder = true;
            }
            $url = str_replace($placeholders, rawurlencode($value), $url);
        }

        if (!$hasAppendPlaceholder) {
            $appendValue = $values[$appendKey] ?? null;
            if ($appendValue === null || $appendValue === '') {
                return null;
            }
            $url .= rawurlencode($appendValue);
        }

        return $url;
    }

    public static function hasPlaceholder(?string $url, string $key): bool
    {
        return !empty($url) && self::containsAny($url, ['{' . $key . '}', '$' . $key]);
    }

    private static function containsAny(string $text, array $needles): bool
    {
        foreach ($needles as $needle) {
            if (str_contains($text, $needle)) {
                return true;
            }
        }
        return false;
    }
}
