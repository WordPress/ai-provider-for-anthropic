<?php

declare(strict_types=1);

namespace WordPress\AnthropicAiProvider\Tests\Models;

use PHPUnit\Framework\TestCase;
use WordPress\AiClient\Messages\DTO\Message;
use WordPress\AiClient\Messages\DTO\MessagePart;
use WordPress\AiClient\Messages\DTO\ModelMessage;
use WordPress\AiClient\Messages\DTO\UserMessage;
use WordPress\AiClient\Messages\Enums\MessagePartChannelEnum;
use WordPress\AiClient\Providers\Http\Contracts\HttpTransporterInterface;
use WordPress\AiClient\Providers\Http\DTO\ApiKeyRequestAuthentication;
use WordPress\AiClient\Providers\Http\DTO\Request;
use WordPress\AiClient\Providers\Http\DTO\RequestOptions;
use WordPress\AiClient\Providers\Http\DTO\Response;
use WordPress\AiClient\Providers\Models\DTO\ModelMetadata;
use WordPress\AnthropicAiProvider\Models\AnthropicTextGenerationModel;
use WordPress\AnthropicAiProvider\Provider\AnthropicProvider;

/**
 * Tests for replaying thinking blocks in conversation history.
 *
 * @covers \WordPress\AnthropicAiProvider\Models\AnthropicTextGenerationModel
 */
class AnthropicTextGenerationModelThinkingTest extends TestCase
{
    /**
     * Tests that a thought part without a signature is not sent back.
     *
     * @since n.e.x.t
     */
    public function testUnsignedThoughtPartIsOmitted(): void
    {
        $message = new ModelMessage([
            new MessagePart('Reasoning.', MessagePartChannelEnum::thought()),
            new MessagePart('Answer.'),
        ]);

        $this->assertSame([['type' => 'text', 'text' => 'Answer.']], $this->sentContent($message));
    }

    /**
     * Tests that a signed thought part is sent back with its signature, also after rehydration.
     *
     * @since n.e.x.t
     */
    public function testSignedThoughtPartIsSentWithSignature(): void
    {
        $message = Message::fromArray(
            (new ModelMessage([
                new MessagePart('Reasoning.', MessagePartChannelEnum::thought(), 'sig'),
                new MessagePart('Answer.'),
            ]))->toArray()
        );

        $this->assertSame(
            [
                ['type' => 'thinking', 'thinking' => 'Reasoning.', 'signature' => 'sig'],
                ['type' => 'text', 'text' => 'Answer.'],
            ],
            $this->sentContent($message)
        );
    }

    /**
     * Sends a conversation with the given model message as history, and returns the content
     * blocks the request carried for that message.
     *
     * @param Message $message The model message to replay.
     * @return mixed The content blocks sent for the message.
     */
    private function sentContent(Message $message)
    {
        $model = new AnthropicTextGenerationModel(
            new ModelMetadata('claude-test', 'Claude Test', [], []),
            AnthropicProvider::metadata()
        );
        $model->setRequestAuthentication(new ApiKeyRequestAuthentication('test-key'));

        $sentRequests = [];
        $model->setHttpTransporter(
            new class ($sentRequests) implements HttpTransporterInterface {
                /** @var list<array<string, mixed>> */
                private array $sentRequests;

                /**
                 * @param list<array<string, mixed>> $sentRequests Receives the request bodies.
                 */
                public function __construct(array &$sentRequests)
                {
                    $this->sentRequests = &$sentRequests;
                }

                public function send(Request $request, ?RequestOptions $options = null): Response
                {
                    $this->sentRequests[] = $request->getData() ?? [];
                    return new Response(200, [], (string) json_encode([
                        'id' => 'msg_test',
                        'type' => 'message',
                        'role' => 'assistant',
                        'content' => [['type' => 'text', 'text' => 'Hi']],
                        'stop_reason' => 'end_turn',
                        'usage' => ['input_tokens' => 10, 'output_tokens' => 5],
                    ]));
                }
            }
        );

        $model->generateTextResult([
            new UserMessage([new MessagePart('Question.')]),
            $message,
            new UserMessage([new MessagePart('Follow-up.')]),
        ]);

        $this->assertCount(1, $sentRequests);
        return $sentRequests[0]['messages'][1]['content'] ?? null;
    }
}
