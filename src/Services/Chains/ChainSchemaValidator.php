<?php

namespace HazemHammad\PostmanClone\Services\Chains;

use Opis\JsonSchema\Errors\ErrorFormatter;
use Opis\JsonSchema\Validator;
use RuntimeException;

/**
 * Validates a decoded chain document against resources/chain-schema.json.
 *
 * Returns [true, null] on success, [false, $firstErrorMessage] on failure.
 * The error message includes the JSON pointer path so callers can blame the
 * offending field.
 */
class ChainSchemaValidator
{
    private const SCHEMA_RELATIVE_PATH = '/../../../resources/chain-schema.json';

    /**
     * @param  array<string, mixed>  $data
     * @return array{0: bool, 1: ?string}
     */
    public static function validate(array $data): array
    {
        $schemaJson = self::loadSchema();
        $decodedSchema = json_decode($schemaJson);
        if (! is_object($decodedSchema)) {
            return [false, 'chain schema file is not a valid JSON object'];
        }

        // Re-encode the data through json so opis sees stdClass nodes for objects.
        $encoded = json_encode($data);
        if (! is_string($encoded)) {
            return [false, 'chain data is not encodable as JSON'];
        }
        $decodedData = json_decode($encoded);

        $validator = new Validator;
        $result = $validator->validate($decodedData, $decodedSchema);

        if ($result->isValid()) {
            return [true, null];
        }

        $error = $result->error();
        if ($error === null) {
            return [false, 'chain schema mismatch'];
        }

        $formatter = new ErrorFormatter;
        $errors = $formatter->format($error, true);

        if ($errors === []) {
            $path = $formatter->formatErrorKey($error);
            $path = $path === '' ? '/' : $path;
            $msg = $formatter->formatErrorMessage($error);

            return [false, $path.': '.self::collapse($msg)];
        }

        $firstPath = (string) array_key_first($errors);
        $firstMessages = $errors[$firstPath];
        $firstMsg = is_array($firstMessages)
            ? (string) reset($firstMessages)
            : (string) $firstMessages;

        $path = $firstPath === '' ? '/' : $firstPath;

        return [false, $path.': '.self::collapse($firstMsg)];
    }

    private static function loadSchema(): string
    {
        $path = __DIR__.self::SCHEMA_RELATIVE_PATH;
        $resolved = realpath($path);
        if ($resolved === false || ! is_file($resolved)) {
            throw new RuntimeException("Chain schema not found at {$path}");
        }

        $contents = file_get_contents($resolved);
        if ($contents === false) {
            throw new RuntimeException("Failed to read chain schema at {$resolved}");
        }

        return $contents;
    }

    private static function collapse(string $msg): string
    {
        $collapsed = preg_replace('/\s+/', ' ', $msg);

        return trim($collapsed ?? $msg);
    }
}
