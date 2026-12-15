<?php

namespace HHK\House\Report;

/**
 * ReportInput.php
 *
 * Where report filters read their selections from.  Normally that is the posted form (INPUT_POST),
 * but a scheduled job (EmailReportJob) builds reports inside using(), so the stored job filters
 * are read instead and nothing from the current request leaks in.
 *
 * Read report filter selections only through this class, never INPUT_POST or $_POST directly.
 *
 * @author    Will Ireland <wireland@nonprofitsoftwarecorp.org>
 * @copyright 2010-2026 <nonprofitsoftwarecorp.org>
 * @license   MIT
 * @link      https://github.com/NPSC/HHK
 */
final class ReportInput {

    /** @var array<string, mixed>|null replaces INPUT_POST while set */
    private static ?array $override = null;

    /**
     * Run $fn with $input standing in for the posted form, then restore the previous input.
     *
     * @template T
     * @param array<string, mixed> $input name => value, as the form would post it (names without "[]")
     * @param callable(): T $fn
     * @return T
     */
    public static function using(array $input, callable $fn): mixed {
        $previous = self::$override;
        self::$override = $input;

        try {
            return $fn();
        } finally {
            self::$override = $previous;
        }
    }

    /**
     * Like filter_has_var(INPUT_POST, $key).
     */
    public static function has(string $key): bool {
        return (self::$override === null ? filter_has_var(INPUT_POST, $key) : array_key_exists($key, self::$override));
    }

    /**
     * Like filter_input(INPUT_POST, $key, $filter, $options): null when missing.
     *
     * @param array|int $options flags or options, as filter_input() takes them
     */
    public static function get(string $key, int $filter = FILTER_DEFAULT, array|int $options = 0): mixed {
        if (self::$override === null) {
            return filter_input(INPUT_POST, $key, $filter, $options);
        }

        return (array_key_exists($key, self::$override) ? filter_var(self::$override[$key], $filter, $options) : null);
    }

    /**
     * The unfiltered value, like $_POST[$key] ?? null.  The caller must clean it.
     */
    public static function raw(string $key): mixed {
        return (self::$override === null ? ($_POST[$key] ?? null) : (self::$override[$key] ?? null));
    }
}
