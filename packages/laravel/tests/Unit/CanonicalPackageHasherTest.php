<?php

namespace AlignEx\Laravel\Tests\Unit;

use AlignEx\Laravel\Services\CanonicalPackageHasher;
use AlignEx\Laravel\Tests\TestCase;

class CanonicalPackageHasherTest extends TestCase
{
    public function test_object_key_order_does_not_change_hash_and_array_order_does(): void
    {
        $hasher = new CanonicalPackageHasher;
        $first = [
            'contract_version' => 'alignex.exam-package.v1',
            'exam' => ['title' => 'Math', 'external_id' => 'exam-1'],
            'candidates' => [['external_id' => 'candidate-1'], ['external_id' => 'candidate-2']],
        ];
        $reorderedKeys = [
            'candidates' => [['external_id' => 'candidate-1'], ['external_id' => 'candidate-2']],
            'exam' => ['external_id' => 'exam-1', 'title' => 'Math'],
            'contract_version' => 'alignex.exam-package.v1',
        ];
        $reorderedList = $first;
        $reorderedList['candidates'] = array_reverse($reorderedList['candidates']);

        $this->assertSame($hasher->hash($first), $hasher->hash($reorderedKeys));
        $this->assertNotSame($hasher->hash($first), $hasher->hash($reorderedList));
    }

    public function test_hash_field_is_omitted_from_content_hash(): void
    {
        $hasher = new CanonicalPackageHasher;
        $package = ['package_id' => 'package-1', 'revision' => 1];

        $this->assertSame(
            $hasher->hash($package),
            $hasher->hash($package + ['package_hash' => str_repeat('a', 64)]),
        );
    }
}
