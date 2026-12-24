<?php

namespace AlignEx\Laravel\Services;

use AlignEx\Laravel\Models\Candidate;
use AlignEx\Laravel\Models\Exam;
use AlignEx\Laravel\Models\ExamAssignment;
use AlignEx\Laravel\Models\ExamPackagePublication;
use UnexpectedValueException;

class CandidateLaunchService
{
    public function __construct(private readonly AlignExClient $client) {}

    public function launch(Exam $exam, Candidate $candidate, string $tenantKey): string
    {
        $exam = Exam::query()->forTenant($tenantKey)->whereKey($exam->id)->firstOrFail();
        $candidate = Candidate::query()->forTenant($tenantKey)->whereKey($candidate->id)->firstOrFail();
        abort_unless($candidate->status === 'active', 409, 'An archived candidate cannot receive a new launch link.');

        $assigned = ExamAssignment::query()
            ->forTenant($tenantKey)
            ->where('exam_id', $exam->id)
            ->where('candidate_id', $candidate->id)
            ->exists();
        abort_unless($assigned, 404);

        $publication = ExamPackagePublication::query()
            ->forTenant($tenantKey)
            ->where('exam_id', $exam->id)
            ->where('status', 'accepted')
            ->orderByDesc('revision')
            ->firstOrFail();
        $response = $this->client->createCandidateLaunch(
            $publication->package_id,
            $publication->revision,
            $candidate->external_id,
        );
        $expiresAt = $response['expires_at'] ?? null;
        if (($response['package_id'] ?? null) !== $publication->package_id
            || ($response['revision'] ?? null) !== $publication->revision
            || ($response['external_candidate_id'] ?? null) !== $candidate->external_id
            || ! is_string($expiresAt)
            || ($expiryTimestamp = strtotime($expiresAt)) === false
            || $expiryTimestamp <= now()->timestamp) {
            throw new UnexpectedValueException('AlignEx returned launch details for a different or expired candidate assignment.');
        }

        $launchUrl = $response['launch_url'] ?? null;
        $base = parse_url((string) config('alignex.base_url'));
        $launch = is_string($launchUrl) ? parse_url($launchUrl) : false;

        if (! is_string($launchUrl) || filter_var($launchUrl, FILTER_VALIDATE_URL) === false
            || ! is_array($base) || ! is_array($launch)
            || ($base['scheme'] ?? null) !== ($launch['scheme'] ?? null)
            || strcasecmp((string) ($base['host'] ?? ''), (string) ($launch['host'] ?? '')) !== 0
            || ($base['port'] ?? null) !== ($launch['port'] ?? null)
            || ($launch['path'] ?? null) !== '/exam/login'
            || isset($launch['user'])
            || isset($launch['pass'])
            || isset($launch['query'])
            || preg_match('/\Alaunch_token=[A-Za-z0-9]+\z/D', (string) ($launch['fragment'] ?? '')) !== 1) {
            throw new UnexpectedValueException('AlignEx returned an invalid or unexpected candidate launch URL.');
        }

        return $launchUrl;
    }
}
