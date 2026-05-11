<?php

namespace HazemHammad\PostmanClone\Services\Assertions;

use Opis\JsonSchema\Errors\ErrorFormatter;
use Opis\JsonSchema\Validator;

class JsonSchemaEvaluator
{
    /**
     * Validate $body (JSON string) against $schema (JSON string).
     * Returns [ok, reasonOnFail].
     *
     * @return array{0: bool, 1: ?string}
     */
    public static function validate(string $body, string $schema): array
    {
        $decodedBody = json_decode($body);
        if (json_last_error() !== JSON_ERROR_NONE) {
            return [false, 'response body is not valid JSON: '.json_last_error_msg()];
        }

        $decodedSchema = json_decode($schema);
        if (json_last_error() !== JSON_ERROR_NONE) {
            return [false, 'schema is not valid JSON: '.json_last_error_msg()];
        }

        $validator = new Validator;
        $result = $validator->validate($decodedBody, $decodedSchema);

        if ($result->isValid()) {
            return [true, null];
        }

        $error = $result->error();
        if ($error === null) {
            return [false, 'schema mismatch'];
        }

        $formatter = new ErrorFormatter;
        // format() returns array<dataPath, string[]> when multiple=true.
        $errors = $formatter->format($error, true);

        if ($errors === []) {
            // Fall back to the top-level error message with its data path.
            $path = $formatter->formatErrorKey($error);
            $path = $path === '' ? '/' : $path;
            $msg = $formatter->formatErrorMessage($error);

            return [false, $path.': '.$msg];
        }

        // Pick the first entry — keys are data paths like "/email", values are
        // arrays of formatted message strings for that path.
        $firstPath = (string) array_key_first($errors);
        $firstMessages = $errors[$firstPath];
        $firstMsg = is_array($firstMessages)
            ? (string) reset($firstMessages)
            : (string) $firstMessages;

        $path = $firstPath === '' ? '/' : $firstPath;

        // Collapse newlines so the reason stays single-line.
        $firstMsg = trim(preg_replace('/\s+/', ' ', $firstMsg) ?? $firstMsg);

        return [false, $path.': '.$firstMsg];
    }
}
