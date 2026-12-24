<?php

namespace AlignEx\Laravel\Services;

use AlignEx\Laravel\Exceptions\AlignExApiException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use InvalidArgumentException;
use UnexpectedValueException;

class AlignExClient
{
    public function __construct(
        private readonly Factory $http,
        private readonly string $baseUrl,
        private readonly string $clientToken,
        private readonly int $timeout = 10,
        private readonly int $connectTimeout = 3,
    ) {
        if (filter_var($baseUrl, FILTER_VALIDATE_URL) === false || ! in_array(parse_url($baseUrl, PHP_URL_SCHEME), ['http', 'https'], true)) {
            throw new InvalidArgumentException('ALIGNEX_BASE_URL must be a valid HTTP or HTTPS URL.');
        }
        if (trim($clientToken) === '') {
            throw new InvalidArgumentException('ALIGNEX_CLIENT_TOKEN is required for AlignEx API requests.');
        }
        if ($timeout < 1 || $connectTimeout < 1 || $connectTimeout > $timeout) {
            throw new InvalidArgumentException('AlignEx HTTP timeouts must be positive, with connect timeout no greater than total timeout.');
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function me(): array
    {
        return $this->decode($this->request()->get('api/integrations/v1/me'));
    }

    /**
     * @param  array<string, mixed>  $package
     * @return array<string, mixed>
     */
    public function publishExamPackage(array $package): array
    {
        $validator = app(ExamPackageValidator::class);
        $validator->validate($package);
        $hasher = app(CanonicalPackageHasher::class);
        $computedHash = $hasher->hash($package);
        $providedHash = $package['package_hash'] ?? null;

        if ($providedHash !== null && (! is_string($providedHash) || ! hash_equals($computedHash, $providedHash))) {
            throw new InvalidArgumentException('The supplied package_hash does not match canonical package content.');
        }

        $package['package_hash'] = $computedHash;

        return $this->decode($this->request()->post('api/integrations/v1/exam-packages', $package));
    }

    /**
     * @return array<string, mixed>
     */
    public function examPackageStatus(string $packageId, int $revision): array
    {
        if ($revision < 1) {
            throw new InvalidArgumentException('Package revision must be at least 1.');
        }

        return $this->decode($this->request()->get(
            'api/integrations/v1/exam-packages/'.rawurlencode($packageId).'/'.$revision,
        ));
    }

    /**
     * @return array<string, mixed>
     */
    public function createCandidateLaunch(string $packageId, int $revision, string $externalCandidateId): array
    {
        if ($revision < 1 || $packageId === '' || $externalCandidateId === '') {
            throw new InvalidArgumentException('Package ID, positive revision, and candidate ID are required.');
        }

        return $this->decode($this->request()->post('api/integrations/v1/candidate-launches', [
            'package_id' => $packageId,
            'revision' => $revision,
            'external_candidate_id' => $externalCandidateId,
        ]));
    }

    /**
     * @return array<string, mixed>
     */
    public function acknowledgeResultDelivery(string $eventId): array
    {
        if ($eventId === '') {
            throw new InvalidArgumentException('Result event ID is required.');
        }

        return $this->decode($this->request()->post(
            'api/integrations/v1/result-deliveries/'.rawurlencode($eventId).'/acknowledge',
        ));
    }

    private function request(): PendingRequest
    {
        return $this->http
            ->baseUrl(rtrim($this->baseUrl, '/').'/')
            ->withToken($this->clientToken)
            ->acceptJson()
            ->asJson()
            ->connectTimeout($this->connectTimeout)
            ->timeout($this->timeout)
            ->withOptions(['allow_redirects' => false]);
    }

    /**
     * @return array<string, mixed>
     */
    private function decode(Response $response): array
    {
        if (! $response->successful()) {
            $body = $response->json();

            throw new AlignExApiException(
                $response->status(),
                is_array($body) ? $body : $response->body(),
            );
        }

        $body = $response->json();
        if (! is_array($body)) {
            throw new UnexpectedValueException('AlignEx returned a successful response that was not a JSON object.');
        }

        return $body;
    }
}
