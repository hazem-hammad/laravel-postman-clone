<?php

namespace HazemHammad\PostmanClone\Services\Chains;

use InvalidArgumentException;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

/**
 * Reads a chain from disk (YAML or JSON) and returns a validated Chain DTO.
 *
 * - Format is detected by file extension.
 * - The decoded array is validated against resources/chain-schema.json.
 * - Validation failure throws InvalidArgumentException with a message that
 *   includes both the source file and the first schema error.
 */
class ChainLoader
{
    public static function loadFromFile(string $path): Chain
    {
        if (! is_file($path)) {
            throw new InvalidArgumentException("Chain file not found: {$path}");
        }

        $contents = file_get_contents($path);
        if ($contents === false) {
            throw new InvalidArgumentException("Failed to read chain file: {$path}");
        }

        $extension = strtolower((string) pathinfo($path, PATHINFO_EXTENSION));
        $data = self::decode($contents, $extension, $path);

        if (! is_array($data)) {
            throw new InvalidArgumentException(
                "Chain file {$path} did not decode to a JSON object"
            );
        }

        [$ok, $error] = ChainSchemaValidator::validate($data);
        if (! $ok) {
            throw new InvalidArgumentException(
                "Chain file {$path} failed schema validation: {$error}"
            );
        }

        return Chain::fromArray($data);
    }

    /**
     * @return array<string, mixed>|mixed
     */
    private static function decode(string $contents, string $extension, string $path): mixed
    {
        if ($extension === 'json') {
            $decoded = json_decode($contents, true);
            if (json_last_error() !== JSON_ERROR_NONE) {
                throw new InvalidArgumentException(
                    "Chain JSON in {$path} is invalid: ".json_last_error_msg()
                );
            }

            return $decoded;
        }

        if ($extension === 'yml' || $extension === 'yaml') {
            try {
                return Yaml::parse($contents);
            } catch (ParseException $e) {
                throw new InvalidArgumentException(
                    "Chain YAML in {$path} is invalid: ".$e->getMessage(),
                    0,
                    $e
                );
            }
        }

        throw new InvalidArgumentException(
            "Chain file {$path} has unsupported extension '{$extension}' (expected json, yml, or yaml)"
        );
    }
}
