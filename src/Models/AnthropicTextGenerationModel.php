<?php

declare(strict_types=1);

namespace WordPress\AnthropicAiProvider\Models;

use WordPress\AiClient\Common\Exception\InvalidArgumentException;
use WordPress\AiClient\Common\Exception\RuntimeException;
use WordPress\AiClient\Common\Exception\TokenLimitReachedException;
use WordPress\AiClient\Messages\DTO\Message;
use WordPress\AiClient\Messages\DTO\MessagePart;
use WordPress\AiClient\Messages\Enums\MessagePartChannelEnum;
use WordPress\AiClient\Messages\Enums\MessageRoleEnum;
use WordPress\AiClient\Providers\ApiBasedImplementation\AbstractApiBasedModel;
use WordPress\AiClient\Providers\Http\Contracts\RequestAuthenticationInterface;
use WordPress\AiClient\Providers\Http\DTO\ApiKeyRequestAuthentication;
use WordPress\AiClient\Providers\Http\DTO\Request;
use WordPress\AiClient\Providers\Http\DTO\Response;
use WordPress\AiClient\Providers\Http\Enums\HttpMethodEnum;
use WordPress\AiClient\Providers\Http\Exception\ResponseException;
use WordPress\AiClient\Providers\Http\Util\ResponseUtil;
use WordPress\AiClient\Providers\Models\TextGeneration\Contracts\TextGenerationModelInterface;
use WordPress\AiClient\Results\DTO\Candidate;
use WordPress\AiClient\Results\DTO\GenerativeAiResult;
use WordPress\AiClient\Results\DTO\TokenUsage;
use WordPress\AiClient\Results\Enums\FinishReasonEnum;
use WordPress\AiClient\Tools\DTO\FunctionCall;
use WordPress\AiClient\Tools\DTO\FunctionDeclaration;
use WordPress\AiClient\Tools\DTO\WebSearch;
use WordPress\AnthropicAiProvider\Authentication\AnthropicApiKeyRequestAuthentication;
use WordPress\AnthropicAiProvider\Metadata\AnthropicModelMetadata;
use WordPress\AnthropicAiProvider\Provider\AnthropicProvider;

/**
 * Class for an Anthropic text generation model.
 *
 * @since 1.0.0
 *
 * @phpstan-type OutputTokenDetailsData array{thinking_tokens?: int}
 * @phpstan-type UsageData array{
 *     input_tokens?: int,
 *     output_tokens?: int,
 *     cache_creation_input_tokens?: int,
 *     cache_read_input_tokens?: int,
 *     output_tokens_details?: OutputTokenDetailsData,
 *     server_tool_use?: array<string, int>
 * }
 * @phpstan-type ResponseData array{
 *     id?: string,
 *     role?: string,
 *     content?: list<array<string, mixed>>,
 *     container?: array{id?: string},
 *     stop_reason?: string,
 *     usage?: UsageData
 * }
 */
class AnthropicTextGenerationModel extends AbstractApiBasedModel implements TextGenerationModelInterface
{
    public const MAX_TOOL_CONTINUATIONS = 5;

    /**
     * Fallback maximum number of tokens for text generation.
     *
     * The Anthropic API requires `max_tokens` to always be present in the request. When no limit
     * is configured and the model's own output limit is unknown, this value is used, since it is
     * accepted by every Claude model, including Claude 3 models that cap output at 4096 tokens.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const DEFAULT_MAX_TOKENS = 4096;

    /**
     * Recommended maximum number of tokens for text generation.
     *
     * When no limit is configured, models that support more output tokens than this get this
     * value as their default. It is Anthropic's recommended default for non-streaming requests;
     * larger values make long generations more likely to run into HTTP timeouts.
     *
     * @since 1.0.6
     *
     * @var int
     */
    public const RECOMMENDED_MAX_TOKENS = 16000;

    /**
     * {@inheritDoc}
     *
     * @since 1.0.0
     */
    public function getRequestAuthentication(): RequestAuthenticationInterface
    {
        /*
         * Since we're calling the Anthropic API here, we need to use the Anthropic specific
         * API key authentication class.
         */
        $requestAuthentication = parent::getRequestAuthentication();
        if (!$requestAuthentication instanceof ApiKeyRequestAuthentication) {
            return $requestAuthentication;
        }
        return new AnthropicApiKeyRequestAuthentication($requestAuthentication->getApiKey());
    }

    /**
     * {@inheritDoc}
     *
     * @since 1.0.0
     */
    final public function generateTextResult(array $prompt): GenerativeAiResult
    {
        $httpTransporter = $this->getHttpTransporter();

        $params = $this->prepareGenerateTextParams($prompt);

        $headers = ['Content-Type' => 'application/json'];

        // Add beta header for structured outputs if JSON schema output is requested.
        $config = $this->getConfig();
        if ('application/json' === $config->getOutputMimeType() && $config->getOutputSchema()) {
            $headers['anthropic-beta'] = 'structured-outputs-2025-11-13';
        }

        /*
         * When a server-side tool (such as web search) makes a turn run long, the API returns
         * it with `stop_reason: "pause_turn"` and expects the same conversation to be sent
         * again, with the paused assistant turn appended and the identical tools, so that
         * the model can continue where it left off. Without that, the caller is handed a
         * turn that looks finished but only contains the first fragment of the answer.
         *
         * The content and token usage of every leg are accumulated so the caller receives one
         * complete result. The number of continuations is bounded to avoid an endless loop.
         */
        $accumulatedContent = [];
        $accumulatedUsage = [
            'input_tokens' => 0,
            'output_tokens' => 0,
            'cache_creation_input_tokens' => 0,
            'cache_read_input_tokens' => 0,
        ];
        $accumulatedThinkingTokens = null;
        $accumulatedServerToolUse = null;
        $lastResponseData = null;

        /** @var list<array<string, mixed>> $messagesParam */
        $messagesParam = isset($params['messages']) && is_array($params['messages'])
            ? $params['messages']
            : [];

        for ($i = 0; $i <= self::MAX_TOOL_CONTINUATIONS; $i++) {
            $params['messages'] = $messagesParam;

            $request = new Request(
                HttpMethodEnum::POST(),
                AnthropicProvider::url('messages'),
                $headers,
                $params,
                $this->getRequestOptions()
            );

            // Add authentication credentials to the request.
            $request = $this->getRequestAuthentication()->authenticateRequest($request);

            // Send and process the request.
            $response = $httpTransporter->send($request);
            ResponseUtil::throwIfNotSuccessful($response);

            /** @var ResponseData $responseData */
            $responseData = $response->getData();
            $lastResponseData = $responseData;

            if (isset($responseData['content']) && is_array($responseData['content'])) {
                foreach ($responseData['content'] as $contentPart) {
                    $accumulatedContent[] = $contentPart;
                }
            }

            if (isset($responseData['usage']) && is_array($responseData['usage'])) {
                $usage = $responseData['usage'];
                $accumulatedUsage['input_tokens'] += ($usage['input_tokens'] ?? 0);
                $accumulatedUsage['output_tokens'] += ($usage['output_tokens'] ?? 0);
                $accumulatedUsage['cache_creation_input_tokens'] += ($usage['cache_creation_input_tokens'] ?? 0);
                $accumulatedUsage['cache_read_input_tokens'] += ($usage['cache_read_input_tokens'] ?? 0);
                $outputTokenDetails = $usage['output_tokens_details'] ?? null;
                if (is_array($outputTokenDetails) && isset($outputTokenDetails['thinking_tokens'])) {
                    $accumulatedThinkingTokens = ($accumulatedThinkingTokens ?? 0)
                        + $outputTokenDetails['thinking_tokens'];
                }

                // Server tool request counts (such as `web_search_requests`) are billed per leg.
                $serverToolUse = $usage['server_tool_use'] ?? null;
                if (is_array($serverToolUse)) {
                    $accumulatedServerToolUse = $accumulatedServerToolUse ?? [];
                    foreach ($serverToolUse as $key => $count) {
                        if (is_int($count)) {
                            $accumulatedServerToolUse[$key] = ($accumulatedServerToolUse[$key] ?? 0) + $count;
                        }
                    }
                }
            }

            $stopReason = $responseData['stop_reason'] ?? null;
            if ('pause_turn' !== $stopReason || $i >= self::MAX_TOOL_CONTINUATIONS) {
                break;
            }

            // Preserve state for server tools backed by a container, such as code execution.
            $container = $responseData['container'] ?? null;
            if (
                is_array($container) &&
                isset($container['id']) &&
                is_string($container['id'])
            ) {
                // Keep any other container settings, such as the Agent Skills to load.
                if (isset($params['container']) && is_array($params['container'])) {
                    $params['container']['id'] = $container['id'];
                } else {
                    $params['container'] = $container['id'];
                }
            }
            // Append assistant response to messages parameter for continuation.
            $role = isset($responseData['role']) && is_string($responseData['role'])
                ? $responseData['role']
                : 'assistant';
            $content = isset($responseData['content']) && is_array($responseData['content'])
                ? $responseData['content']
                : [];
            $messagesParam[] = [
                'role' => $role,
                'content' => $content,
            ];
        }

        if (!$lastResponseData) {
            throw new RuntimeException('No response received from API.');
        }

        $lastResponseData['content'] = $this->mergeTextBlocks($accumulatedContent);
        if ($accumulatedThinkingTokens !== null) {
            $accumulatedUsage['output_tokens_details'] = [
                'thinking_tokens' => $accumulatedThinkingTokens,
            ];
        }
        $lastResponseData['usage'] = $accumulatedUsage;
        if ($accumulatedServerToolUse !== null) {
            $lastResponseData['usage']['server_tool_use'] = $accumulatedServerToolUse;
        }

        return $this->parseResponseDataToGenerativeAiResult($lastResponseData);
    }

    /**
     * Merges the text slices of an assistant turn into a single text block.
     *
     * A turn that uses a server-side tool (such as web search) carries its answer as several
     * text blocks: the model emits a slice of text, then a `server_tool_use` /
     * `web_search_tool_result` pair, then the next slice, and so on — within a single response
     * as well as across the legs of a turn that paused with `pause_turn`. Consumers read the
     * answer from the first content text part of the message — GenerativeAiResult::toText()
     * returns that part and stops — so leaving the slices apart would surface only the first
     * fragment and silently discard the rest of an answer that was fully generated and paid
     * for. The slices belong to a single assistant turn, so they are joined into the first
     * text block; non-text blocks and turns with a single text block pass through unchanged.
     *
     * @since 1.0.5
     *
     * @param list<array<string, mixed>> $content The accumulated content blocks.
     * @return list<array<string, mixed>> The content blocks with the text slices joined.
     */
    protected function mergeTextBlocks(array $content): array
    {
        $merged = [];
        $textIndex = null;

        foreach ($content as $block) {
            $text = $block['text'] ?? null;

            if (($block['type'] ?? null) === 'text' && is_string($text)) {
                if ($textIndex !== null) {
                    $previous = $merged[$textIndex]['text'];
                    $merged[$textIndex]['text'] = (is_string($previous) ? $previous : '') . $text;
                    continue;
                }

                $textIndex = count($merged);
            }

            $merged[] = $block;
        }

        return $merged;
    }

    /**
     * Prepares the given prompt and the model configuration into parameters for the API request.
     *
     * @since 1.0.0
     *
     * @param list<Message> $prompt The prompt to generate text for. Either a single message or a list of messages
     *                              from a chat.
     * @return array<string, mixed> The parameters for the API request.
     */
    protected function prepareGenerateTextParams(array $prompt): array
    {
        $config = $this->getConfig();

        $params = [
            'model' => $this->metadata()->getId(),
            'messages' => $this->prepareMessagesParam($prompt),
        ];

        $systemInstruction = $config->getSystemInstruction();
        if ($systemInstruction) {
            $params['system'] = $systemInstruction;
        }

        // The 'max_tokens' parameter is required in the Anthropic API, so it is always set.
        $params['max_tokens'] = $this->getMaxTokensParam();

        $temperature = $config->getTemperature();
        if ($temperature !== null) {
            $params['temperature'] = $temperature;
        }

        $topP = $config->getTopP();
        if ($topP !== null) {
            $params['top_p'] = $topP;
        }

        $topK = $config->getTopK();
        if ($topK !== null) {
            $params['top_k'] = $topK;
        }

        $stopSequences = $config->getStopSequences();
        if (is_array($stopSequences)) {
            $params['stop_sequences'] = $stopSequences;
        }

        $outputMimeType = $config->getOutputMimeType();
        $outputSchema = $config->getOutputSchema();
        if ($outputMimeType === 'application/json' && $outputSchema) {
            $params['output_format'] = [
                'type' => 'json_schema',
                'schema' => $outputSchema,
            ];
        }

        $functionDeclarations = $config->getFunctionDeclarations();
        $webSearch = $config->getWebSearch();
        if (is_array($functionDeclarations) || $webSearch) {
            $params['tools'] = $this->prepareToolsParam($functionDeclarations, $webSearch);
        }

        $customOptions = $config->getCustomOptions();

        /*
         * Any custom options are added to the parameters as well.
         * This allows developers to pass other options that may be more niche or not yet supported by the SDK.
         */
        foreach ($customOptions as $key => $value) {
            /*
             * Extra tools (such as the code execution tool needed by Agent Skills) are added
             * alongside the function declarations and web search tool rather than replacing them.
             */
            if (
                'tools' === $key &&
                is_array($value) &&
                array_values($value) === $value &&
                isset($params['tools']) &&
                is_array($params['tools'])
            ) {
                $params['tools'] = array_merge($params['tools'], $value);
                continue;
            }
            if (isset($params[$key])) {
                throw new InvalidArgumentException(
                    sprintf(
                        'The custom option "%s" conflicts with an existing parameter.',
                        $key
                    )
                );
            }
            $params[$key] = $value;
        }

        /*
         * Prompt caching is opt-in, through the API's own top-level `cache_control` parameter passed as a
         * custom option. On its own, that parameter only places a breakpoint on the last block of the
         * request, which includes the per-request user input, so the tools and system instruction shared
         * across requests would never be read back. Explicit breakpoints are therefore added at the end
         * of those, with the same cache control so that their TTLs stay consistent. This runs after the
         * custom options so that extra tools merged from them are covered too.
         */
        $cacheControl = $customOptions['cache_control'] ?? null;
        if (is_array($cacheControl) && $cacheControl !== []) {
            $params = $this->addPromptCacheBreakpoints($params, $cacheControl);
        }

        return $params;
    }

    /**
     * Returns the value for the `max_tokens` parameter of the API request.
     *
     * An explicitly configured limit is always used as is. Otherwise, a default that fits the
     * model is used.
     *
     * @since 1.0.6
     *
     * @return int The value for the `max_tokens` parameter.
     */
    protected function getMaxTokensParam(): int
    {
        return $this->getConfig()->getMaxTokens() ?? $this->getDefaultMaxTokens();
    }

    /**
     * Returns the default value for the `max_tokens` parameter when no limit is configured.
     *
     * If the Anthropic Models API reported the model's output limit, that limit is used, capped
     * at RECOMMENDED_MAX_TOKENS since requests are not streamed. If the limit is unknown, Claude 4
     * and later models (which all support at least 32K output tokens) get RECOMMENDED_MAX_TOKENS,
     * and any other model, such as a Claude 3 model, gets the safe DEFAULT_MAX_TOKENS.
     *
     * @since 1.0.6
     *
     * @return int The default value for the `max_tokens` parameter.
     */
    protected function getDefaultMaxTokens(): int
    {
        $metadata = $this->metadata();

        if ($metadata instanceof AnthropicModelMetadata) {
            $maxOutputTokens = $metadata->getMaxOutputTokens();
            if ($maxOutputTokens !== null) {
                return min($maxOutputTokens, self::RECOMMENDED_MAX_TOKENS);
            }
        }

        // Model IDs in the 'claude-{family}-{major}' format were introduced with Claude 4.
        if (preg_match('/^claude-[a-z]+-(\d+)/', $metadata->getId(), $matches) && (int) $matches[1] >= 4) {
            return self::RECOMMENDED_MAX_TOKENS;
        }

        return self::DEFAULT_MAX_TOKENS;
    }

    /**
     * Adds prompt cache breakpoints at the end of the tools and of the system instruction.
     *
     * The API renders a request as `tools`, then `system`, then `messages`, and a cache entry covers
     * everything up to its breakpoint. A breakpoint on the last tool keeps the tool definitions cached
     * even when the system instruction varies, and one on the system instruction covers both. Together
     * with the top-level breakpoint for the conversation, this uses three of the four allowed slots.
     *
     * The system instruction is only turned into a content block array here, so that requests without
     * prompt caching keep sending it as a plain string.
     *
     * @since n.e.x.t
     *
     * @param array<string, mixed> $params       The parameters for the API request.
     * @param array<mixed>         $cacheControl The cache control, e.g. `['type' => 'ephemeral']`.
     * @return array<string, mixed> The parameters with the cache breakpoints added.
     */
    protected function addPromptCacheBreakpoints(array $params, array $cacheControl): array
    {
        if (isset($params['tools']) && is_array($params['tools']) && $params['tools'] !== []) {
            $lastToolIndex = array_key_last($params['tools']);
            if (is_array($params['tools'][$lastToolIndex])) {
                $params['tools'][$lastToolIndex]['cache_control'] = $cacheControl;
            }
        }

        if (isset($params['system']) && is_string($params['system'])) {
            $params['system'] = [
                [
                    'type' => 'text',
                    'text' => $params['system'],
                    'cache_control' => $cacheControl,
                ],
            ];
        }

        return $params;
    }

    /**
     * Prepares the messages parameter for the API request.
     *
     * @since 1.0.0
     *
     * @param list<Message> $messages The messages to prepare.
     * @return list<array<string, mixed>> The prepared messages parameter.
     */
    protected function prepareMessagesParam(array $messages): array
    {
        $messagesParam = [];
        foreach ($messages as $message) {
            $content = array_values(array_filter(array_map(
                [$this, 'getMessagePartData'],
                $message->getParts()
            )));

            // A message whose only content was unsigned thinking would be sent empty, which the
            // API rejects. Leave it out; the API merges the consecutive same-role turns around it.
            if ($content === [] && $this->hasThoughtPart($message)) {
                continue;
            }

            $messagesParam[] = [
                'role' => $this->getMessageRoleString($message->getRole()),
                'content' => $content,
            ];
        }

        return $messagesParam;
    }

    /**
     * Checks whether a message contains a thought part.
     *
     * @since n.e.x.t
     *
     * @param Message $message The message to check.
     * @return bool True if the message contains a thought part, false otherwise.
     */
    protected function hasThoughtPart(Message $message): bool
    {
        foreach ($message->getParts() as $part) {
            if ($part->getChannel()->isThought()) {
                return true;
            }
        }

        return false;
    }

    /**
     * Removes thinking blocks that carry no signature from a message's content.
     *
     * The API rejects any `thinking` block that is sent without its signature, so a block
     * whose signature was lost (for example in conversation history that was persisted
     * before the signature was preserved) would fail the whole request. Since thinking
     * blocks only have to be echoed back for the assistant turn they belong to, dropping
     * such a block is preferable to sending one that is guaranteed to be rejected. The
     * block is kept if it is the only content left, so that a message never ends up empty.
     *
     * @since 1.0.5
     * @deprecated n.e.x.t No longer called: getMessagePartData() omits thought parts without a signature.
     *
     * @param list<array<string, mixed>> $content The prepared content blocks.
     * @return list<array<string, mixed>> The content blocks to send.
     */
    protected function removeUnsignedThinkingBlocks(array $content): array
    {
        $filtered = array_values(array_filter(
            $content,
            static function (array $block): bool {
                return ($block['type'] ?? null) !== 'thinking' || isset($block['signature']);
            }
        ));

        return $filtered !== [] ? $filtered : $content;
    }

    /**
     * Returns the Anthropic API specific role string for the given message role.
     *
     * @since 1.0.0
     *
     * @param MessageRoleEnum $role The message role.
     * @return string The role for the API request.
     */
    protected function getMessageRoleString(MessageRoleEnum $role): string
    {
        if ($role === MessageRoleEnum::model()) {
            return 'assistant';
        }
        return 'user';
    }

    /**
     * Returns the Anthropic API specific data for a message part.
     *
     * @since 1.0.0
     *
     * @param MessagePart $part The message part to get the data for.
     * @return ?array<string, mixed> The data for the message part, or null if not applicable.
     * @throws InvalidArgumentException If the message part type or data is unsupported.
     */
    protected function getMessagePartData(MessagePart $part): ?array
    {
        $type = $part->getType();
        if ($type->isText()) {
            if ($part->getChannel()->isThought()) {
                // Anthropic requires the opaque `signature` whenever a thinking
                // block is echoed back. Unsigned thought parts must be omitted —
                // sending thinking without signature yields 400.
                $signature = $this->getMessagePartThoughtSignature($part);
                if ($signature === null) {
                    return null;
                }
                return [
                    'type' => 'thinking',
                    'thinking' => $part->getText() ?? '',
                    'signature' => $signature,
                ];
            }
            return [
                'type' => 'text',
                'text' => $part->getText(),
            ];
        }
        if ($type->isFile()) {
            $file = $part->getFile();
            if (!$file) {
                // This should be impossible due to class internals, but still needs to be checked.
                throw new RuntimeException(
                    'The file typed message part must contain a file.'
                );
            }
            if ($file->isRemote()) {
                $fileUrl = $file->getUrl();
                if (!$fileUrl) {
                    throw new RuntimeException(
                        'The remote file must contain a URL.'
                    );
                }
                if ($file->isDocument()) {
                    return [
                        'type' => 'document',
                        'source' => [
                            'type' => 'url',
                            'url' => $fileUrl,
                        ],
                    ];
                }
                throw new InvalidArgumentException(
                    'Unsupported file type: The API only supports inline files for non-document types.'
                );
            }
            // Else, it is an inline file.
            $fileBase64Data = $file->getBase64Data();
            if (!$fileBase64Data) {
                // This should be impossible due to class internals, but still needs to be checked.
                throw new RuntimeException(
                    'The inline file must contain base64 data.'
                );
            }
            if ($file->isImage()) {
                return [
                    'type' => 'image',
                    'source' => array(
                        'type' => 'base64',
                        'media_type' => $file->getMimeType(),
                        'data' => $fileBase64Data,
                    ),
                ];
            }
            if ($file->isDocument()) {
                return [
                    'type' => 'document',
                    'source' => [
                        'type' => 'base64',
                        'media_type' => $file->getMimeType(),
                        'data' => $fileBase64Data,
                    ],
                ];
            }
            throw new InvalidArgumentException(
                sprintf(
                    'Unsupported MIME type "%s" for inline file message part.',
                    $file->getMimeType()
                )
            );
        }
        if ($type->isFunctionCall()) {
            $functionCall = $part->getFunctionCall();
            if (!$functionCall) {
                // This should be impossible due to class internals, but still needs to be checked.
                throw new RuntimeException(
                    'The function_call typed message part must contain a function call.'
                );
            }
            // Ensure null or empty array becomes empty object for Anthropic's API which expects an object.
            // PHP json_encode([]) produces "[]" (array), but Anthropic requires "{}" (object) for tool_use.input.
            $input = $functionCall->getArgs();
            if ($input === null || (is_array($input) && count($input) === 0)) {
                $input = new \stdClass();
            }
            return [
                'type' => 'tool_use',
                'id' => $functionCall->getId(),
                'name' => $functionCall->getName(),
                'input' => $input,
            ];
        }
        if ($type->isFunctionResponse()) {
            $functionResponse = $part->getFunctionResponse();
            if (!$functionResponse) {
                // This should be impossible due to class internals, but still needs to be checked.
                throw new RuntimeException(
                    'The function_response typed message part must contain a function response.'
                );
            }
            return [
                'type' => 'tool_result',
                'tool_use_id' => $functionResponse->getId(),
                'content' => json_encode($functionResponse->getResponse()),
            ];
        }
        throw new InvalidArgumentException(
            sprintf(
                'Unsupported message part type "%s".',
                $type
            )
        );
    }

    /**
     * Returns the thought signature stored on a message part, if any.
     *
     * @since 1.0.5
     *
     * @param MessagePart $part The message part to get the thought signature for.
     * @return string|null The thought signature, or null if there is none.
     */
    protected function getMessagePartThoughtSignature(MessagePart $part): ?string
    {
        $thoughtSignature = $part->getThoughtSignature();

        return $thoughtSignature !== null && $thoughtSignature !== '' ? $thoughtSignature : null;
    }

    /**
     * Prepares the tools parameter for the API request.
     *
     * @since 1.0.0
     *
     * @param list<FunctionDeclaration>|null $functionDeclarations The function declarations, or null if none.
     * @param WebSearch|null $webSearch The web search config, or null if none.
     * @return list<array<string, mixed>> The prepared tools parameter.
     */
    protected function prepareToolsParam(?array $functionDeclarations, ?WebSearch $webSearch): array
    {
        $tools = [];

        if (is_array($functionDeclarations)) {
            foreach ($functionDeclarations as $functionDeclaration) {
                /*
                 * Route the schema through the SDK hook so subclasses can adjust it
                 * (for example based on the declaration annotations) before it is sent.
                 * The hook was added in PHP AI Client 1.5.1, while this plugin still
                 * supports ^1.3.1, so fall back to the raw parameters on older versions.
                 * The guard can be dropped once the minimum is raised to 1.5.1.
                 */
                /** @var array<string, mixed>|null $inputSchema */
                $inputSchema = method_exists($this, 'prepareFunctionParametersForRequest')
                    ? $this->prepareFunctionParametersForRequest($functionDeclaration)
                    : $functionDeclaration->getParameters();
                if ($inputSchema === null) {
                    /*
                     * Anthropic requires input_schema to always be present, even for
                     * functions with no parameters. Use an empty object schema in that case.
                     */
                    $inputSchema = [
                        'type' => 'object',
                        'properties' => new \stdClass(),
                    ];
                } else {
                    // The API refuses a combinator at the top level of input_schema.
                    $inputSchema = $this->flattenTopLevelSchemaCombinators($inputSchema);
                }

                $tools[] = array_filter([
                    'name' => $functionDeclaration->getName(),
                    'description' => $functionDeclaration->getDescription(),
                    'input_schema' => $inputSchema,
                ]);
            }
        }

        if ($webSearch) {
            $tools[] = array_filter([
                'type' => 'web_search_20250305',
                'name' => 'web_search',
                'max_uses' => 1,
                'allowed_domains' => $webSearch->getAllowedDomains(),
                'blocked_domains' => $webSearch->getDisallowedDomains(),
            ]);
        }

        return $tools;
    }

    /**
     * Flattens top-level JSON Schema combinators in a tool input schema.
     *
     * The API rejects any tool whose `input_schema` declares `oneOf`, `anyOf` or `allOf`
     * at the top level ("input_schema does not support oneOf, allOf, or anyOf at the top
     * level"). Since the tool list is sent with every request, a single such tool fails
     * the whole request rather than just that tool.
     *
     * The branches are merged into one permissive object schema. This relaxes what the
     * model is told, not what the caller accepts: the caller must still validate tool
     * arguments against the original schema, so the merged schema must never exclude
     * input the original allows. Only the top level is rewritten; nested combinators
     * are valid and are left untouched.
     *
     * Each branch is flattened first, so a combinator nested inside a branch never
     * resurfaces at the root and the result is stable when flattened again.
     *
     * Fragment `$ref`s resolve against the document root, so references to root
     * definitions (`#/$defs/X`) keep working. References that point into a combinator
     * branch (e.g. `#/oneOf/0/...`) do not resolve after flattening.
     *
     * @since 1.0.6
     *
     * @param array<mixed> $schema The tool input schema.
     * @return array<mixed> The schema without top-level combinators.
     */
    protected function flattenTopLevelSchemaCombinators(array $schema): array
    {
        $flattened = false;

        foreach (['oneOf', 'anyOf', 'allOf'] as $combinator) {
            if (!isset($schema[$combinator]) || !is_array($schema[$combinator])) {
                continue;
            }

            $branches = array_map(
                function ($branch) {
                    return is_array($branch) ? $this->flattenTopLevelSchemaCombinators($branch) : $branch;
                },
                $schema[$combinator]
            );
            unset($schema[$combinator]);

            // `allOf` is a conjunction, so every branch's required fields apply at once.
            // `oneOf` / `anyOf` are disjunctions, where only the fields required by every
            // branch are certainly required.
            $schema = $this->mergeSchemaBranches($schema, $branches, $combinator === 'allOf');
            $flattened = true;
        }

        if ($flattened) {
            // The API also requires the top level to be an object schema.
            $schema['type'] = 'object';
        }

        return $schema;
    }

    /**
     * Merges JSON Schema combinator branches into their parent schema.
     *
     * - `properties`: a property the parent already declares is combined with the
     *   branches' schemas via `allOf` (parent AND branches), so it is never wider than
     *   the parent's own declaration. Properties only the branches declare are added.
     * - `required`: the branches' fields are unioned (`allOf`) or intersected
     *   (`oneOf` / `anyOf`), then added to the parent's own.
     * - `title` and `description` are lifted from the branches, only if the parent
     *   lacks them.
     *
     * No other branch keyword is lifted. `not`, `$ref`, `if` / `then` / `else`,
     * `minProperties` and the like describe one branch, not the merged schema, so
     * lifting them to the root would change its meaning.
     *
     * @since 1.0.6
     *
     * @param array<mixed> $schema      The parent schema.
     * @param array<mixed> $branches    The combinator branches.
     * @param bool         $conjunction Whether required fields add up (`allOf`)
     *                                  rather than being intersected
     *                                  (`oneOf` / `anyOf`).
     * @return array<mixed> The merged schema.
     */
    protected function mergeSchemaBranches(array $schema, array $branches, bool $conjunction): array
    {
        $requiredSets = [];
        $alternatives = [];

        foreach ($branches as $branch) {
            // A `true` branch accepts anything, so it requires nothing.
            if ($branch === true) {
                $branch = [];
            }
            if (!is_array($branch)) {
                continue;
            }

            $requiredSets[] = isset($branch['required']) && is_array($branch['required'])
                ? array_values(array_filter($branch['required'], 'is_string'))
                : [];

            foreach (['title', 'description'] as $annotation) {
                if (isset($branch[$annotation]) && !array_key_exists($annotation, $schema)) {
                    $schema[$annotation] = $branch[$annotation];
                }
            }

            if (isset($branch['properties']) && is_array($branch['properties'])) {
                foreach ($branch['properties'] as $name => $propertySchema) {
                    $alternatives[$name][] = $propertySchema;
                }
            }
        }

        if ($alternatives !== []) {
            $properties = isset($schema['properties']) && is_array($schema['properties'])
                ? $schema['properties']
                : [];
            $schema['properties'] = $this->mergeSchemaProperties($properties, $alternatives, $conjunction);
        }

        if ($requiredSets === []) {
            return $schema;
        }

        $required = array_shift($requiredSets);
        foreach ($requiredSets as $set) {
            $required = $conjunction ? array_merge($required, $set) : array_intersect($required, $set);
        }

        /** @var array<int, string> $existing */
        $existing = isset($schema['required']) && is_array($schema['required']) ? $schema['required'] : [];
        $required = array_values(array_unique(array_merge($existing, $required)));

        if ($required === []) {
            unset($schema['required']);
        } else {
            $schema['required'] = $required;
        }

        return $schema;
    }

    /**
     * Merges the branches' property schemas into the properties merged so far.
     *
     * A property declared by several branches keeps every branch's schema, using a
     * property-level combinator (which the API accepts): `anyOf` for `oneOf` / `anyOf`
     * branches, `allOf` for `allOf` branches. Identical schemas are deduplicated and a
     * single remaining schema is used as is. For disjunctions, a branch that leaves the
     * property unconstrained makes the merged property unconstrained; for conjunctions
     * such a branch adds nothing. Keeping every alternative matters for discriminator
     * properties (`const` or single-value `enum` per branch), which would otherwise
     * collapse to the first branch's value.
     *
     * For disjunctions, only the branches that declare a property contribute to its
     * merged schema. A branch that omits the property technically allows any value for
     * it, but treating that as unconstrained would erase the schema of every property
     * that only some branches declare. This is an intentional trade-off.
     *
     * When the parent already declares the property, its schema is combined with the
     * branches' as `allOf`, so neither side silently wins.
     *
     * @since 1.0.6
     *
     * @param array<mixed>         $properties   The properties merged so far.
     * @param array<array<mixed>>  $alternatives The branches' schemas, per property name.
     * @param bool                 $conjunction  Whether the branches are combined with
     *                                           `allOf` rather than `anyOf`.
     * @return array<mixed> The merged properties.
     */
    protected function mergeSchemaProperties(array $properties, array $alternatives, bool $conjunction): array
    {
        foreach ($alternatives as $name => $schemas) {
            $merged = $this->combineSchemas($schemas, $conjunction);

            if (array_key_exists($name, $properties)) {
                $merged = $this->combineSchemas([$properties[$name], $merged], true);
            }

            $properties[$name] = $merged;
        }

        return $properties;
    }

    /**
     * Combines schemas for a single property with `anyOf` or `allOf`.
     *
     * @since 1.0.6
     *
     * @param array<mixed> $schemas     The schemas to combine.
     * @param bool         $conjunction Whether to require all (`allOf`) or any (`anyOf`).
     * @return mixed The combined schema; an empty object when it is unconstrained.
     */
    protected function combineSchemas(array $schemas, bool $conjunction)
    {
        $distinct = [];

        foreach ($schemas as $schema) {
            if ($schema === true || $schema === [] || ($schema instanceof \stdClass && (array) $schema === [])) {
                if ($conjunction) {
                    continue;
                }
                return new \stdClass();
            }

            if (!in_array($schema, $distinct, true)) {
                $distinct[] = $schema;
            }
        }

        if ($distinct === []) {
            return new \stdClass();
        }

        return count($distinct) === 1 ? $distinct[0] : [($conjunction ? 'allOf' : 'anyOf') => $distinct];
    }

    /**
     * Parses the response from the API endpoint to a generative AI result.
     *
     * @since 1.0.0
     *
     * @param Response $response The response from the API endpoint.
     * @return GenerativeAiResult The parsed generative AI result.
     */
    protected function parseResponseToGenerativeAiResult(Response $response): GenerativeAiResult
    {
        /** @var ResponseData $responseData */
        $responseData = $response->getData();
        return $this->parseResponseDataToGenerativeAiResult($responseData);
    }

    /**
     * Parses the response data from the API endpoint to a generative AI result.
     *
     * @since 1.0.5
     *
     * @param ResponseData $responseData The response data from the API endpoint.
     * @return GenerativeAiResult The parsed generative AI result.
     */
    protected function parseResponseDataToGenerativeAiResult(array $responseData): GenerativeAiResult
    {
        if (!isset($responseData['content']) || !$responseData['content']) {
            throw ResponseException::fromMissingData($this->providerMetadata()->getName(), 'content');
        }
        if (!is_array($responseData['content']) || !array_is_list($responseData['content'])) {
            throw ResponseException::fromInvalidData(
                $this->providerMetadata()->getName(),
                'content',
                'The value must be an indexed array.'
            );
        }

        $role = isset($responseData['role']) && 'user' === $responseData['role']
            ? MessageRoleEnum::user()
            : MessageRoleEnum::model();

        $parts = [];
        foreach ($responseData['content'] as $partIndex => $messagePartData) {
            try {
                $newPart = $this->parseResponseContentMessagePart($messagePartData);
                if ($newPart) {
                    $parts[] = $newPart;
                }
            } catch (InvalidArgumentException $e) {
                throw ResponseException::fromInvalidData(
                    $this->providerMetadata()->getName(),
                    "content[{$partIndex}]",
                    $e->getMessage()
                );
            }
        }

        if (!isset($responseData['stop_reason'])) {
            throw ResponseException::fromMissingData(
                $this->providerMetadata()->getName(),
                'stop_reason'
            );
        }

        switch ($responseData['stop_reason']) {
            /*
             * A paused turn is normally continued in generateTextResult() before the response
             * reaches this point, so `pause_turn` only survives when the continuation limit was
             * exhausted. The turn is treated as finished in that case; the raw stop reason is
             * kept in the result metadata below so callers can still tell the two apart.
             */
            case 'pause_turn':
            case 'end_turn':
            case 'stop_sequence':
                $finishReason = FinishReasonEnum::stop();
                break;
            case 'max_tokens':
            case 'model_context_window_exceeded':
                $maxTokens = $this->getMaxTokensParam();
                throw new TokenLimitReachedException(
                    sprintf(
                        'Generation stopped due to token limit (%d) with stop reason "%s".',
                        $maxTokens,
                        $responseData['stop_reason']
                    ),
                    $maxTokens
                );
            case 'refusal':
                $finishReason = FinishReasonEnum::contentFilter();
                break;
            case 'tool_use':
                $finishReason = FinishReasonEnum::toolCalls();
                break;
            default:
                throw ResponseException::fromInvalidData(
                    $this->providerMetadata()->getName(),
                    'stop_reason',
                    sprintf('Invalid stop reason "%s".', $responseData['stop_reason'])
                );
        }

        $candidates = [new Candidate(
            new Message($role, $parts),
            $finishReason
        )];

        $id = isset($responseData['id']) && is_string($responseData['id']) ? $responseData['id'] : '';

        if (isset($responseData['usage']) && is_array($responseData['usage'])) {
            $usage = $responseData['usage'];
            $inputTokens = ($usage['input_tokens'] ?? 0) +
                ($usage['cache_creation_input_tokens'] ?? 0) +
                ($usage['cache_read_input_tokens'] ?? 0);
            $outputTokens = $usage['output_tokens'] ?? 0;
            $thoughtTokens = null;
            $outputTokenDetails = $usage['output_tokens_details'] ?? null;
            if (is_array($outputTokenDetails) && isset($outputTokenDetails['thinking_tokens'])) {
                $thoughtTokens = $outputTokenDetails['thinking_tokens'];
            }

            $tokenUsage = new TokenUsage(
                $inputTokens,
                $outputTokens,
                $inputTokens + $outputTokens,
                $thoughtTokens
            );
        } else {
            $tokenUsage = new TokenUsage(0, 0, 0);
        }

        /*
         * Use any other data from the response as provider-specific response metadata. The raw
         * `stop_reason` is kept: several Anthropic stop reasons map onto the same
         * FinishReasonEnum value, so dropping it would leave callers unable to distinguish, for
         * example, a turn that ended normally from one that is still paused.
         *
         * Server tool usage is not token data, so it is kept here rather than dropped with the
         * rest of `usage`: Anthropic bills web search per request, and callers have no other
         * way to know whether a search ran.
         *
         * The raw `usage` is kept as well: TokenUsage folds cache writes and reads into the prompt
         * tokens, while they are billed at different rates, so callers need the breakdown
         * (`cache_creation_input_tokens`, `cache_read_input_tokens`) to account for prompt caching.
         */
        $additionalData = $responseData;
        unset(
            $additionalData['id'],
            $additionalData['role'],
            $additionalData['content']
        );
        $serverToolUse = $responseData['usage']['server_tool_use'] ?? null;
        if (is_array($serverToolUse)) {
            $additionalData['server_tool_use'] = $serverToolUse;
        }

        return new GenerativeAiResult(
            $id,
            $candidates,
            $tokenUsage,
            $this->providerMetadata(),
            $this->metadata(),
            $additionalData
        );
    }

    /**
     * Parses a message part from the content in the API response.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $partData The message part data from the API response.
     * @return MessagePart|null The parsed message part, or null to ignore.
     */
    protected function parseResponseContentMessagePart(array $partData): ?MessagePart
    {
        if (!isset($partData['type'])) {
            throw new InvalidArgumentException('Part is missing a type field.');
        }

        switch ($partData['type']) {
            case 'text':
                if (!isset($partData['text']) || !is_string($partData['text'])) {
                    throw new InvalidArgumentException('Part has an invalid text shape.');
                }
                return new MessagePart($partData['text']);
            case 'thinking':
                if (!isset($partData['thinking']) || !is_string($partData['thinking'])) {
                    throw new InvalidArgumentException('Part has an invalid thinking shape.');
                }
                /*
                 * The API requires every thinking block to be echoed back unchanged on all
                 * following turns of the same conversation, including its opaque signature.
                 * Without it, the next request fails with
                 * "messages.N.content.0.thinking.signature: Field required".
                 */
                $signature = isset($partData['signature']) && is_string($partData['signature'])
                    ? $partData['signature']
                    : null;
                if ($signature !== null && $signature !== '') {
                    return new MessagePart(
                        $partData['thinking'],
                        MessagePartChannelEnum::thought(),
                        $signature
                    );
                }
                return new MessagePart($partData['thinking'], MessagePartChannelEnum::thought());
            case 'tool_use':
                if (
                    !isset($partData['id']) ||
                    !is_string($partData['id']) ||
                    !isset($partData['name']) ||
                    !is_string($partData['name']) ||
                    !isset($partData['input'])
                ) {
                    throw new InvalidArgumentException('Part has an invalid tool_use shape.');
                }
                /*
                 * Normalize empty object/array to null.
                 * Anthropic returns `input: {}` for functions with no arguments,
                 * which becomes an empty array after json_decode. Semantically,
                 * an empty object means "no arguments".
                 */
                $args = $partData['input'];
                if (is_array($args) && count($args) === 0) {
                    $args = null;
                }
                return new MessagePart(
                    new FunctionCall(
                        $partData['id'],
                        $partData['name'],
                        $args
                    )
                );
            case 'redacted_thinking':
            case 'server_tool_use':
            case 'web_search_tool_result':
            case 'code_execution_tool_result':
            case 'bash_code_execution_tool_result':
            case 'text_editor_code_execution_tool_result':
                // No special handling for now. These can be ignored for now.
                return null;
        }

        throw new InvalidArgumentException('Part has an unexpected type.');
    }
}
