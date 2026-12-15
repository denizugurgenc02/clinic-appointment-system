<?php

declare(strict_types=1);

namespace App\Repository\Mysql;

use DateTimeImmutable;
use UnexpectedValueException;

/**
 * Sorgu sonucundaki satırlardan (array<string, mixed>) tipli değer okuma ve tarih biçimleme.
 */
final class Row
{
    public const DATETIME = 'Y-m-d H:i:s';
    public const DATE = 'Y-m-d';

    /**
     * @param array<string, mixed> $row
     */
    public static function int(array $row, string $key): int
    {
        return self::nullableInt($row, $key)
            ?? throw new UnexpectedValueException(sprintf('"%s" tamsayı olmalı.', $key));
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function nullableInt(array $row, string $key): ?int
    {
        $value = $row[$key] ?? null;

        return is_int($value) ? $value : null;
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function string(array $row, string $key): string
    {
        return self::nullableString($row, $key)
            ?? throw new UnexpectedValueException(sprintf('"%s" metin olmalı.', $key));
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function nullableString(array $row, string $key): ?string
    {
        $value = $row[$key] ?? null;

        return is_string($value) ? $value : null;
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function date(array $row, string $key): DateTimeImmutable
    {
        return new DateTimeImmutable(self::string($row, $key));
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function nullableDate(array $row, string $key): ?DateTimeImmutable
    {
        $value = self::nullableString($row, $key);

        return $value === null ? null : new DateTimeImmutable($value);
    }

    public static function formatDate(?DateTimeImmutable $date, string $format = self::DATETIME): ?string
    {
        return $date?->format($format);
    }

    /**
     * LIKE araması için "içinde geçer" kalıbı. Kullanıcının yazdığı % ve _ düz karakter sayılır.
     */
    public static function contains(string $term): string
    {
        return '%' . addcslashes($term, '\\%_') . '%';
    }
}
