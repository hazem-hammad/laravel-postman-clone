<?php

namespace HazemHammad\PostmanClone\Services\Chains;

/**
 * A single step in a chain. Discriminated by $type.
 *
 * $config holds the raw decoded step body (already schema-validated) so each
 * step runner can read its own fields without a per-type subclass hierarchy.
 *
 * Convenience accessors return null when the field is absent or when the
 * step type doesn't have that field.
 */
class ChainStep
{
    public const TYPE_REQUEST = 'request';

    public const TYPE_EXTRACT = 'extract';

    public const TYPE_SET = 'set';

    public const TYPE_ASSERT = 'assert';

    public const TYPE_DELAY = 'delay';

    public const ALL_TYPES = [
        self::TYPE_REQUEST,
        self::TYPE_EXTRACT,
        self::TYPE_SET,
        self::TYPE_ASSERT,
        self::TYPE_DELAY,
    ];

    /**
     * @param  array<string, mixed>  $config  Raw step body, already validated against the JSON Schema.
     */
    public function __construct(
        public readonly string $type,
        public readonly string $name,
        public readonly array $config,
    ) {}

    /**
     * Build a step from a decoded array. Caller is responsible for schema validation;
     * this constructor does not re-validate.
     *
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $type = isset($data['type']) && is_string($data['type']) ? $data['type'] : '';
        $name = isset($data['name']) && is_string($data['name']) ? $data['name'] : '';

        return new self($type, $name, $data);
    }

    public function isRequest(): bool
    {
        return $this->type === self::TYPE_REQUEST;
    }

    public function isExtract(): bool
    {
        return $this->type === self::TYPE_EXTRACT;
    }

    public function isSet(): bool
    {
        return $this->type === self::TYPE_SET;
    }

    public function isAssert(): bool
    {
        return $this->type === self::TYPE_ASSERT;
    }

    public function isDelay(): bool
    {
        return $this->type === self::TYPE_DELAY;
    }

    public function requestId(): ?string
    {
        $value = $this->config['request_id'] ?? null;

        return is_string($value) ? $value : null;
    }

    public function captureResponseAs(): ?string
    {
        $value = $this->config['capture_response_as'] ?? null;

        return is_string($value) ? $value : null;
    }

    public function source(): ?string
    {
        $value = $this->config['source'] ?? null;

        return is_string($value) ? $value : null;
    }

    public function jsonpath(): ?string
    {
        $value = $this->config['jsonpath'] ?? null;

        return is_string($value) ? $value : null;
    }

    public function as(): ?string
    {
        $value = $this->config['as'] ?? null;

        return is_string($value) ? $value : null;
    }

    public function value(): mixed
    {
        if (! array_key_exists('value', $this->config)) {
            return null;
        }

        return $this->config['value'];
    }

    public function hasValue(): bool
    {
        return array_key_exists('value', $this->config);
    }

    public function ref(): ?string
    {
        $value = $this->config['ref'] ?? null;

        return is_string($value) ? $value : null;
    }

    /**
     * @return array<int, array<string, mixed>>|null
     */
    public function matchers(): ?array
    {
        $matchers = $this->config['matchers'] ?? null;
        if (! is_array($matchers)) {
            return null;
        }

        $clean = [];
        foreach ($matchers as $matcher) {
            if (is_array($matcher)) {
                $clean[] = $matcher;
            }
        }

        return $clean;
    }

    public function ms(): ?int
    {
        $value = $this->config['ms'] ?? null;

        return is_int($value) ? $value : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function onFail(): ?array
    {
        $value = $this->config['on_fail'] ?? null;

        return is_array($value) ? $value : null;
    }
}
