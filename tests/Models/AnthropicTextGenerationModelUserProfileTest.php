<?php

declare(strict_types=1);

namespace WordPress\AnthropicAiProvider\Tests\Models;

use PHPUnit\Framework\TestCase;
use WordPress\AiClient\Common\Exception\InvalidArgumentException;
use WordPress\AiClient\Messages\DTO\MessagePart;
use WordPress\AiClient\Messages\DTO\UserMessage;
use WordPress\AiClient\Providers\Http\Contracts\HttpTransporterInterface;
use WordPress\AiClient\Providers\Http\DTO\ApiKeyRequestAuthentication;
use WordPress\AiClient\Providers\Http\DTO\Request;
use WordPress\AiClient\Providers\Http\DTO\RequestOptions;
use WordPress\AiClient\Providers\Http\DTO\Response;
use WordPress\AiClient\Providers\Models\DTO\ModelConfig;
use WordPress\AiClient\Providers\Models\DTO\ModelMetadata;
use WordPress\AiClient\Results\DTO\GenerativeAiResult;
use WordPress\AnthropicAiProvider\Models\AnthropicTextGenerationModel;
use WordPress\AnthropicAiProvider\Provider\AnthropicProvider;

/**
 * Tests for sending the Anthropic user profile ID header.
 *
 * @covers \WordPress\AnthropicAiProvider\Models\AnthropicTextGenerationModel
 */
class AnthropicTextGenerationModelUserProfileTest extends TestCase
{
    /**
     * Requests sent by the model under test.
     *
     * @var list<Request>
     */
    private array $sentRequests = [];

    /**
     * Tests that user_profile_id is sent as a header and omitted from the request body.
     *
     * @since n.e.x.t
     */
    public function testUserProfileIdIsSentAsHeaderAndOmittedFromBody(): void
    {
        $config = new ModelConfig();
        $config->setCustomOption('user_profile_id', 'uprof_0123456789');

        $this->generate($config, [$this->responseData('end_turn')]);

        $this->assertCount(1, $this->sentRequests);
        $this->assertSame(
            'uprof_0123456789',
            $this->sentRequests[0]->getHeaderAsString('anthropic-user-profile-id')
        );
        $this->assertArrayNotHasKey('user_profile_id', $this->sentRequests[0]->getData() ?? []);
    }

    /**
     * Tests that the header is absent when user_profile_id is not configured.
     *
     * @since n.e.x.t
     */
    public function testUserProfileIdHeaderIsAbsentWhenNotConfigured(): void
    {
        $this->generate(new ModelConfig(), [$this->responseData('end_turn')]);

        $this->assertCount(1, $this->sentRequests);
        $this->assertNull($this->sentRequests[0]->getHeaderAsString('anthropic-user-profile-id'));
    }

    /**
     * Tests that the header is preserved on pause_turn continuation requests.
     *
     * @since n.e.x.t
     */
    public function testUserProfileIdHeaderIsSentOnPausedTurnContinuations(): void
    {
        $config = new ModelConfig();
        $config->setCustomOption('user_profile_id', 'uprof_0123456789');

        $this->generate($config, [
            $this->responseData('pause_turn'),
            $this->responseData('end_turn'),
        ]);

        $this->assertCount(2, $this->sentRequests);
        foreach ($this->sentRequests as $index => $request) {
            $this->assertSame(
                'uprof_0123456789',
                $request->getHeaderAsString('anthropic-user-profile-id'),
                sprintf('Expected user profile header on request %d.', $index)
            );
            $this->assertArrayNotHasKey(
                'user_profile_id',
                $request->getData() ?? [],
                sprintf('Expected user_profile_id to be omitted from body on request %d.', $index)
            );
        }
    }

    /**
     * Tests that invalid user_profile_id values throw before sending any request.
     *
     * @since n.e.x.t
     *
     * @dataProvider provideInvalidUserProfileIds
     *
     * @param mixed $value Invalid custom option value.
     */
    public function testInvalidUserProfileIdThrowsBeforeSending($value): void
    {
        $config = new ModelConfig();
        $config->setCustomOption('user_profile_id', $value);

        try {
            $this->generate($config, [$this->responseData('end_turn')]);
            $this->fail('Expected InvalidArgumentException to be thrown.');
        } catch (InvalidArgumentException $e) {
            $this->assertSame(
                'The "user_profile_id" custom option must be a non-empty string.',
                $e->getMessage()
            );
            $this->assertCount(0, $this->sentRequests);
        }
    }

    /**
     * Provides invalid values for the user_profile_id custom option.
     *
     * @return array<string, array{mixed}>
     */
    public static function provideInvalidUserProfileIds(): array
    {
        return [
            'empty string' => [''],
            'whitespace only' => ['   '],
            'null' => [null],
            'integer' => [123],
            'boolean' => [true],
            'array' => [['uprof_0123456789']],
        ];
    }

    /**
     * Tests that user_profile_id coexists with the structured output beta header.
     *
     * @since n.e.x.t
     */
    public function testUserProfileIdCoexistsWithStructuredOutputHeader(): void
    {
        $config = new ModelConfig();
        $config->setOutputMimeType('application/json');
        $config->setOutputSchema(['type' => 'object', 'properties' => []]);
        $config->setCustomOption('user_profile_id', 'uprof_0123456789');

        $this->generate($config, [$this->responseData('end_turn')]);

        $this->assertCount(1, $this->sentRequests);
        $this->assertSame(
            'uprof_0123456789',
            $this->sentRequests[0]->getHeaderAsString('anthropic-user-profile-id')
        );
        $this->assertSame(
            'structured-outputs-2025-11-13',
            $this->sentRequests[0]->getHeaderAsString('anthropic-beta')
        );
        $this->assertArrayNotHasKey('user_profile_id', $this->sentRequests[0]->getData() ?? []);
    }

    /**
     * Runs a text generation against canned API responses, recording each request.
     *
     * @param ModelConfig                $config    The model config.
     * @param list<array<string, mixed>> $responses Response bodies, returned in order.
     * @return GenerativeAiResult The generation result.
     */
    private function generate(ModelConfig $config, array $responses): GenerativeAiResult
    {
        $model = new AnthropicTextGenerationModel(
            new ModelMetadata('claude-test', 'Claude Test', [], []),
            AnthropicProvider::metadata()
        );
        $model->setConfig($config);
        $model->setRequestAuthentication(new ApiKeyRequestAuthentication('test-key'));

        $sentRequests = &$this->sentRequests;
        $model->setHttpTransporter(
            new class ($responses, $sentRequests) implements HttpTransporterInterface {
                /** @var list<array<string, mixed>> */
                private array $responses;

                /** @var list<Request> */
                private array $sentRequests;

                /**
                 * @param list<array<string, mixed>> $responses    Response bodies, returned in order.
                 * @param list<Request>              $sentRequests Receives the sent requests.
                 */
                public function __construct(array $responses, array &$sentRequests)
                {
                    $this->responses = $responses;
                    $this->sentRequests = &$sentRequests;
                }

                public function send(Request $request, ?RequestOptions $options = null): Response
                {
                    $this->sentRequests[] = $request;
                    $body = array_shift($this->responses);
                    if ($body === null) {
                        throw new \RuntimeException('Unexpected extra request.');
                    }
                    return new Response(200, [], (string) json_encode($body));
                }
            }
        );

        return $model->generateTextResult([new UserMessage([new MessagePart('Hello')])]);
    }

    /**
     * Builds a Messages API response body.
     *
     * @param string $stopReason The stop reason.
     * @return array<string, mixed> The response body.
     */
    private function responseData(string $stopReason): array
    {
        return [
            'id' => 'msg_test',
            'type' => 'message',
            'role' => 'assistant',
            'content' => [['type' => 'text', 'text' => 'Hi']],
            'stop_reason' => $stopReason,
            'usage' => ['input_tokens' => 10, 'output_tokens' => 5],
        ];
    }
}
