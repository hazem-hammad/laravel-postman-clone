<?php

namespace HazemHammad\PostmanClone\Services\Chains;

/**
 * An ordered, typed sequence of chain steps. Constructed by ChainLoader after
 * the source file has been schema-validated.
 */
class Chain
{
    /**
     * @param  array<int, ChainStep>  $steps
     */
    public function __construct(
        public readonly string $id,
        public readonly string $name,
        public readonly array $steps,
        public readonly ?string $defaultEnvironment = null,
    ) {}

    /**
     * Build a Chain from a schema-validated array. Caller is responsible for
     * validation; this method assumes the shape is correct.
     *
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $id = isset($data['id']) && is_string($data['id']) ? $data['id'] : '';
        $name = isset($data['name']) && is_string($data['name']) ? $data['name'] : '';

        $defaultEnvironment = null;
        if (isset($data['default_environment']) && is_string($data['default_environment'])) {
            $defaultEnvironment = $data['default_environment'];
        }

        $steps = [];
        $rawSteps = $data['steps'] ?? [];
        if (is_array($rawSteps)) {
            foreach ($rawSteps as $rawStep) {
                if (is_array($rawStep)) {
                    $steps[] = ChainStep::fromArray($rawStep);
                }
            }
        }

        return new self($id, $name, $steps, $defaultEnvironment);
    }

    /**
     * Canonical array representation (round-trip-safe with the schema).
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $out = [
            'id' => $this->id,
            'name' => $this->name,
        ];

        if ($this->defaultEnvironment !== null) {
            $out['default_environment'] = $this->defaultEnvironment;
        }

        $out['steps'] = array_map(static fn (ChainStep $step): array => $step->config, $this->steps);

        return $out;
    }
}
