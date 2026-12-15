<?php

declare(strict_types=1);

namespace App\Support;

class ProductAttributeMatcher
{
    /**
     * @param  array<string, mixed>  $productAttributes
     * @param  array<string, mixed>  $required
     */
    public static function matches(array $productAttributes, array $required): bool
    {
        if ($required === []) {
            return true;
        }

        foreach ($required as $key => $expected) {
            if ($key === '') {
                continue;
            }

            if (! self::isFilterableScalar($expected)) {
                continue;
            }

            $actualKey = self::resolveAttributeKey($productAttributes, $key);
            if ($actualKey === null) {
                return false;
            }

            $actual = $productAttributes[$actualKey];

            if (is_array($actual)) {
                $actualValues = array_values(array_filter(
                    array_map(
                        static fn ($value): ?string => self::isFilterableScalar($value)
                            ? strtolower(trim((string) $value))
                            : null,
                        $actual,
                    ),
                ));

                if ($actualValues === []) {
                    return false;
                }

                $expectedValue = strtolower(trim((string) $expected));
                if (! in_array($expectedValue, $actualValues, true)) {
                    return false;
                }

                continue;
            }

            if (! self::isFilterableScalar($actual)) {
                return false;
            }

            if (is_numeric($expected) && is_numeric($actual)) {
                if ((float) $actual !== (float) $expected) {
                    return false;
                }

                continue;
            }

            if (strcasecmp(trim((string) $actual), trim((string) $expected)) !== 0) {
                return false;
            }
        }

        return true;
    }

    private static function isFilterableScalar(mixed $value): bool
    {
        return is_string($value) || is_int($value) || is_float($value);
    }

    /**
     * @param  array<string, mixed>  $productAttributes
     */
    private static function resolveAttributeKey(array $productAttributes, string $key): ?string
    {
        if (array_key_exists($key, $productAttributes)) {
            return $key;
        }

        $needle = strtolower($key);
        foreach (array_keys($productAttributes) as $productKey) {
            if (strtolower((string) $productKey) === $needle) {
                return (string) $productKey;
            }
        }

        return null;
    }
}
