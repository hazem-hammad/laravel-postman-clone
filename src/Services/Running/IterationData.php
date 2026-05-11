<?php

namespace HazemHammad\PostmanClone\Services\Running;

/**
 * v0.4.7 — parse CSV or JSON data files into iteration rows for the runner.
 *
 * Each row becomes the variable map injected as transient env overrides for
 * one iteration. Matches Newman's `--iteration-data` semantics: a CSV with a
 * header line ("username,password"), or a JSON array of objects ([{...}, ...]).
 *
 * No assumption about the runner's vars shape lives here — the runner adapts
 * `array<string, mixed>` rows into `array<string, array{value, is_secret, source}>`
 * at injection time.
 */
class IterationData
{
    /**
     * Parse CSV text into rows. First non-empty line is the header. Empty
     * rows are skipped without erroring (matches Newman's tolerant behavior).
     *
     * @return array<int, array<string, string>>
     */
    public static function fromCsv(string $csv): array
    {
        [$rows] = self::fromCsvWithWarnings($csv);
        return $rows;
    }

    /**
     * Same as {@see fromCsv} but also returns a list of warnings (skipped
     * rows, column-count mismatches). Useful for the CLI to surface "we
     * silently dropped row 5" without failing the whole run.
     *
     * @return array{0: array<int, array<string, string>>, 1: array<int, string>}
     */
    public static function fromCsvWithWarnings(string $csv): array
    {
        // Normalize line endings (CRLF / CR) before splitting so a file
        // saved on Windows doesn't end up with stray \r in every value.
        $csv = str_replace(["\r\n", "\r"], "\n", $csv);
        $lines = explode("\n", $csv);

        $header = null;
        $rows = [];
        $warnings = [];

        foreach ($lines as $i => $line) {
            $lineNumber = $i + 1; // 1-based for human-readable warnings

            if ($line === '') {
                if ($header !== null) {
                    $warnings[] = "Skipped empty row at line {$lineNumber}";
                }
                continue;
            }

            $fields = str_getcsv($line);

            // A row consisting entirely of empty fields (e.g. `,,`) is also
            // treated as empty — common when spreadsheets export trailing
            // blank rows.
            $allBlank = true;
            foreach ($fields as $f) {
                if ($f !== null && $f !== '') {
                    $allBlank = false;
                    break;
                }
            }

            if ($header === null) {
                if ($allBlank) {
                    // Leading blank lines before the header are silently ignored.
                    continue;
                }
                $header = array_map(static fn ($h) => (string) $h, $fields);
                continue;
            }

            if ($allBlank) {
                $warnings[] = "Skipped empty row at line {$lineNumber}";
                continue;
            }

            // Pad / truncate so column count matches the header exactly.
            $count = count($header);
            if (count($fields) < $count) {
                $fields = array_pad($fields, $count, '');
            } elseif (count($fields) > $count) {
                $warnings[] = "Row at line {$lineNumber} has more columns than header; extra values dropped";
                $fields = array_slice($fields, 0, $count);
            }

            $row = [];
            foreach ($header as $idx => $col) {
                $row[$col] = (string) ($fields[$idx] ?? '');
            }
            $rows[] = $row;
        }

        return [$rows, $warnings];
    }

    /**
     * Parse a JSON array of objects. Throws on malformed JSON or a non-array
     * root with a clear message — callers surface those as infra errors.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function fromJson(string $json): array
    {
        try {
            $decoded = json_decode($json, associative: true, flags: JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new \InvalidArgumentException('Iteration data: invalid JSON — ' . $e->getMessage(), 0, $e);
        }

        if (! is_array($decoded) || ! array_is_list($decoded)) {
            throw new \InvalidArgumentException('Iteration data: JSON root must be an array of objects.');
        }

        $rows = [];
        foreach ($decoded as $i => $entry) {
            if (! is_array($entry) || array_is_list($entry)) {
                throw new \InvalidArgumentException("Iteration data: entry at index {$i} must be a JSON object.");
            }
            /** @var array<string, mixed> $entry */
            $rows[] = $entry;
        }
        return $rows;
    }

    /**
     * Dispatch on file extension. `.csv` → {@see fromCsv}; `.json` → {@see fromJson}.
     * Anything else throws so we don't silently misinterpret a typo.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function fromFile(string $path): array
    {
        if (! is_file($path)) {
            throw new \InvalidArgumentException("Iteration data file not found: {$path}");
        }
        $contents = @file_get_contents($path);
        if ($contents === false) {
            throw new \InvalidArgumentException("Iteration data file not readable: {$path}");
        }

        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        return match ($ext) {
            'csv' => self::fromCsv($contents),
            'json' => self::fromJson($contents),
            default => throw new \InvalidArgumentException(
                "Iteration data: unsupported extension '.{$ext}'. Use .csv or .json."
            ),
        };
    }
}
