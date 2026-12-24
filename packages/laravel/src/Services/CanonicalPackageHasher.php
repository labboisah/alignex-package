<?php

namespace AlignEx\Laravel\Services;

use JsonException;

class CanonicalPackageHasher
{
    /**
     * Hash package content using the AlignEx v1 canonical JSON contract.
     *
     * @param  array<string, mixed>  $package
     *
     * @throws JsonException
     */
    public function hash(array $package): string
    {
        unset($package['package_hash']);

        return hash('sha256', json_encode(
            $this->canonicalize($package),
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
        ));
    }

    /**
     * @param  array<string|int, mixed>  $value
     * @return array<string|int, mixed>
     */
    private function canonicalize(array $value): array
    {
        if (array_is_list($value)) {
            return array_map(
                fn (mixed $item): mixed => is_array($item) ? $this->canonicalize($item) : $item,
                $value,
            );
        }

        ksort($value, SORT_STRING);
        foreach ($value as $key => $item) {
            if (is_array($item)) {
                $value[$key] = $this->canonicalize($item);
            }
        }

        return $value;
    }
}
