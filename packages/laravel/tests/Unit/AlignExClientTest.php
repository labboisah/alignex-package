<?php

namespace AlignEx\Laravel\Tests\Unit;

use AlignEx\Laravel\Exceptions\AlignExApiException;
use AlignEx\Laravel\Services\AlignExClient;
use AlignEx\Laravel\Tests\TestCase;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class AlignExClientTest extends TestCase
{
    public function test_me_uses_bearer_token_and_live_endpoint(): void
    {
        Http::fake([
            'alignex.example.test/api/integrations/v1/me' => Http::response([
                'integration' => ['client_id' => 'client-123'],
                'contract_version' => 'alignex.exam-package.v1',
            ]),
        ]);

        $response = app(AlignExClient::class)->me();

        $this->assertSame('client-123', data_get($response, 'integration.client_id'));
        Http::assertSent(fn (Request $request): bool =>
            $request->method() === 'GET'
            && $request->url() === 'https://alignex.example.test/api/integrations/v1/me'
            && $request->hasHeader('Authorization', 'Bearer client-id.client-secret')
        );
    }

    public function test_package_publish_computes_hash_and_sends_live_contract(): void
    {
        Http::fake([
            'alignex.example.test/api/integrations/v1/exam-packages' => Http::response([
                'status' => 'accepted',
                'package_id' => 'pkg-1',
                'revision' => 1,
                'package_hash' => str_repeat('0', 64),
            ], 201),
        ]);

        $result = app(AlignExClient::class)->publishExamPackage($this->validPackage());

        $this->assertSame('accepted', $result['status']);
        Http::assertSent(fn (Request $request): bool =>
            $request->method() === 'POST'
            && $request->url() === 'https://alignex.example.test/api/integrations/v1/exam-packages'
            && preg_match('/^[a-f0-9]{64}$/', (string) $request['package_hash']) === 1
            && $request['contract_version'] === 'alignex.exam-package.v1'
        );
    }

    public function test_publish_rejects_an_invalid_paper_before_calling_alignex(): void
    {
        Http::fake();
        $package = $this->validPackage();
        $package['candidates'][0]['paper'][0]['question_external_id'] = 'missing-question';

        try {
            app(AlignExClient::class)->publishExamPackage($package);
            $this->fail('Expected validation to reject the package.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('candidates.0.paper', $exception->errors());
        }

        Http::assertNothingSent();
    }

    public function test_publish_rejects_unsupported_fields_instead_of_silently_dropping_them(): void
    {
        Http::fake();
        $package = $this->validPackage();
        $package['exam']['extra_time_minutes'] = 10;

        $this->expectException(ValidationException::class);
        app(AlignExClient::class)->publishExamPackage($package);
    }

    public function test_api_failures_preserve_status_and_structured_body(): void
    {
        Http::fake([
            'alignex.example.test/api/integrations/v1/me' => Http::response([
                'message' => 'Integration entitlement is inactive.',
                'code' => 'entitlement_required',
            ], 403),
        ]);

        try {
            app(AlignExClient::class)->me();
            $this->fail('Expected AlignEx API exception.');
        } catch (AlignExApiException $exception) {
            $this->assertSame(403, $exception->status);
            $this->assertSame('entitlement_required', $exception->responseBody['code']);
        }
    }

    public function test_invalid_token_and_url_are_rejected_at_construction(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new AlignExClient(app(Factory::class), 'file:///tmp', 'token');
    }

    /**
     * @return array<string, mixed>
     */
    private function validPackage(): array
    {
        return [
            'contract_version' => 'alignex.exam-package.v1',
            'package_id' => 'pkg-1',
            'revision' => 1,
            'exam' => [
                'external_id' => 'exam-1',
                'title' => 'Sample exam',
                'category' => 'assessment',
                'delivery_mode' => 'online',
                'starts_at' => '2030-01-01T09:00:00Z',
                'ends_at' => '2030-01-01T10:00:00Z',
                'duration_minutes' => 45,
                'attempt_limit' => 1,
                'pass_mark' => '1.00',
                'timezone' => 'UTC',
            ],
            'candidates' => [[
                'external_id' => 'candidate-1',
                'candidate_number' => 'C-001',
                'first_name' => 'Ada',
                'last_name' => 'Lovelace',
                'paper' => [[
                    'question_external_id' => 'question-1',
                    'question_order' => 1,
                    'option_order' => ['option-a', 'option-b'],
                ]],
            ]],
            'questions' => [[
                'external_id' => 'question-1',
                'question_type' => 'single_choice',
                'prompt' => 'One plus one?',
                'marks' => '2.00',
                'options' => [
                    ['external_id' => 'option-a', 'text' => '2', 'is_correct' => true],
                    ['external_id' => 'option-b', 'text' => '3', 'is_correct' => false],
                ],
            ]],
        ];
    }
}
