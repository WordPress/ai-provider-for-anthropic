<?php

declare(strict_types=1);

namespace WordPress\AnthropicAiProvider\Tests\Models;

use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use stdClass;
use WordPress\AiClient\Providers\Models\DTO\ModelMetadata;
use WordPress\AiClient\Tools\DTO\FunctionDeclaration;
use WordPress\AnthropicAiProvider\Models\AnthropicTextGenerationModel;
use WordPress\AnthropicAiProvider\Provider\AnthropicProvider;

/**
 * Tests for how tool input schemas are prepared for the Anthropic API.
 *
 * @since 1.0.6
 */
class AnthropicTextGenerationModelToolSchemaTest extends TestCase
{
    /**
     * Creates a model instance.
     *
     * @since 1.0.6
     */
    private function createModel(): AnthropicTextGenerationModel
    {
        return new AnthropicTextGenerationModel(
            new ModelMetadata('claude-test', 'Claude Test', [], []),
            AnthropicProvider::metadata()
        );
    }

    /**
     * Flattens a schema through the protected helper.
     *
     * @since 1.0.6
     *
     * @param array<string, mixed> $schema The schema.
     * @return array<string, mixed>
     */
    private function flatten(array $schema): array
    {
        $method = new ReflectionMethod(AnthropicTextGenerationModel::class, 'flattenTopLevelSchemaCombinators');
        $method->setAccessible(true);

        /** @var array<string, mixed> $result */
        $result = $method->invoke($this->createModel(), $schema);

        return $result;
    }

    /**
     * Prepares tools through the protected method.
     *
     * @since 1.0.6
     *
     * @param FunctionDeclaration $declaration The declaration.
     * @return array<int, array<string, mixed>>
     */
    private function prepareTools(FunctionDeclaration $declaration): array
    {
        $method = new ReflectionMethod(AnthropicTextGenerationModel::class, 'prepareToolsParam');
        $method->setAccessible(true);

        /** @var array<int, array<string, mixed>> $result */
        $result = $method->invoke($this->createModel(), [$declaration], null);

        return $result;
    }

    /**
     * Prepares tools on a subclass that overrides the SDK schema hook.
     *
     * The hook exists in PHP AI Client 1.5.1 and later; on older versions the
     * subclass simply defines the method itself, which prepareToolsParam()
     * still picks up through its method_exists() guard.
     *
     * @since n.e.x.t
     *
     * @param FunctionDeclaration       $declaration    The declaration.
     * @param array<string, mixed>|null $adjustedSchema The schema the hook returns.
     * @return array<int, array<string, mixed>>
     */
    private function prepareToolsWithHookOverride(
        FunctionDeclaration $declaration,
        ?array $adjustedSchema
    ): array {
        $model = new class (
            new ModelMetadata('claude-test', 'Claude Test', [], []),
            AnthropicProvider::metadata()
        ) extends AnthropicTextGenerationModel {
            /**
             * The schema the hook returns.
             *
             * @var array<string, mixed>|null
             */
            public ?array $adjustedSchema = null;

            protected function prepareFunctionParametersForRequest(
                FunctionDeclaration $functionDeclaration
            ): ?array {
                return $this->adjustedSchema;
            }
        };
        $model->adjustedSchema = $adjustedSchema;

        $method = new ReflectionMethod(AnthropicTextGenerationModel::class, 'prepareToolsParam');
        $method->setAccessible(true);

        /** @var array<int, array<string, mixed>> $result */
        $result = $method->invoke($model, [$declaration], null);

        return $result;
    }

    /**
     * Asserts the flattened schema has no root combinator and is stable.
     *
     * @since 1.0.6
     *
     * @param array<string, mixed> $input  The original schema.
     * @param array<string, mixed> $result The flattened schema.
     */
    private function assertValidFlattened(array $input, array $result): void
    {
        foreach (['oneOf', 'anyOf', 'allOf'] as $combinator) {
            $this->assertArrayNotHasKey($combinator, $result);
        }
        $this->assertSame('object', $result['type']);
        $this->assertEquals($result, $this->flatten($result), 'Flattening must be idempotent.');
        $this->assertEquals($result, $this->flatten($input));
    }

    /**
     * Builds an object schema with string properties.
     *
     * @since 1.0.6
     *
     * @return array<string, mixed>
     */
    private function obj(string ...$names): array
    {
        $properties = [];
        foreach ($names as $name) {
            $properties[$name] = ['type' => 'string'];
        }

        return ['type' => 'object', 'properties' => $properties];
    }

    /**
     * @since 1.0.6
     */
    public function testOneOfBranchesAreUnionedWithRequiredIntersected(): void
    {
        $input = [
            'oneOf' => [
                ['properties' => ['a' => ['type' => 'string'], 'b' => ['type' => 'string']], 'required' => ['a', 'b']],
                ['properties' => ['a' => ['type' => 'string'], 'c' => ['type' => 'string']], 'required' => ['a', 'c']],
            ],
        ];

        $result = $this->flatten($input);

        $this->assertValidFlattened($input, $result);
        $this->assertSame(['a', 'b', 'c'], array_keys($result['properties']));
        $this->assertSame(['a'], $result['required']);
    }

    /**
     * @since 1.0.6
     */
    public function testAnyOfBranchesAreFlattened(): void
    {
        $input = ['anyOf' => [$this->obj('a'), $this->obj('b')]];

        $result = $this->flatten($input);

        $this->assertValidFlattened($input, $result);
        $this->assertSame(['a', 'b'], array_keys($result['properties']));
        $this->assertArrayNotHasKey('required', $result);
    }

    /**
     * @since 1.0.6
     */
    public function testAllOfRequiredIsUnioned(): void
    {
        $input = [
            'allOf' => [
                ['properties' => ['a' => ['type' => 'string']], 'required' => ['a']],
                ['properties' => ['b' => ['type' => 'string']], 'required' => ['b']],
            ],
        ];

        $result = $this->flatten($input);

        $this->assertValidFlattened($input, $result);
        $this->assertSame(['a', 'b'], $result['required']);
    }

    /**
     * @since 1.0.6
     */
    public function testNestedCombinatorsInPropertiesAreUntouched(): void
    {
        $nested = ['oneOf' => [['type' => 'string'], ['type' => 'integer']]];
        $input = [
            'type' => 'object',
            'properties' => ['value' => $nested],
            'oneOf' => [$this->obj('a'), $this->obj('b')],
        ];

        $result = $this->flatten($input);

        $this->assertValidFlattened($input, $result);
        $this->assertSame($nested, $result['properties']['value']);
    }

    /**
     * @since 1.0.6
     */
    public function testSchemaWithoutTopLevelCombinatorIsUnchanged(): void
    {
        $input = [
            'type' => 'object',
            'properties' => ['a' => ['anyOf' => [['type' => 'string'], ['type' => 'null']]]],
            'required' => ['a'],
        ];

        $this->assertSame($input, $this->flatten($input));
    }

    /**
     * @since 1.0.6
     */
    public function testNullParametersYieldEmptyObjectSchema(): void
    {
        $tools = $this->prepareTools(new FunctionDeclaration('noop', 'Does nothing.', null));

        $this->assertEquals(
            ['type' => 'object', 'properties' => new stdClass()],
            $tools[0]['input_schema']
        );
    }

    /**
     * @since 1.0.6
     */
    public function testPrepareToolsParamFlattensTopLevelCombinator(): void
    {
        $tools = $this->prepareTools(new FunctionDeclaration('tool', 'A tool.', [
            'oneOf' => [$this->obj('a'), $this->obj('b')],
        ]));

        $schema = $tools[0]['input_schema'];
        $this->assertArrayNotHasKey('oneOf', $schema);
        $this->assertSame('object', $schema['type']);
        $this->assertSame(['a', 'b'], array_keys($schema['properties']));
    }

    /**
     * @since 1.0.6
     */
    public function testAllOfContainingOneOfNeverReachesRoot(): void
    {
        $input = [
            'allOf' => [
                ['oneOf' => [$this->obj('a'), $this->obj('b')]],
                ['properties' => ['c' => ['type' => 'string']]],
            ],
        ];

        $result = $this->flatten($input);

        $this->assertValidFlattened($input, $result);
        $this->assertSame(['a', 'b', 'c'], array_keys($result['properties']));
    }

    /**
     * @since 1.0.6
     */
    public function testAllOfContainingTwoOneOfsKeepsAllProperties(): void
    {
        $input = [
            'allOf' => [
                ['oneOf' => [$this->obj('a'), $this->obj('b')]],
                ['oneOf' => [$this->obj('c'), $this->obj('d')]],
            ],
        ];

        $result = $this->flatten($input);

        $this->assertValidFlattened($input, $result);
        $this->assertSame(['a', 'b', 'c', 'd'], array_keys($result['properties']));
    }

    /**
     * @since 1.0.6
     */
    public function testNestedCombinatorsThroughPrepareToolsParam(): void
    {
        $tools = $this->prepareTools(new FunctionDeclaration('tool', 'A tool.', [
            'allOf' => [
                ['oneOf' => [$this->obj('a'), $this->obj('b')]],
                ['oneOf' => [$this->obj('c'), $this->obj('d')]],
            ],
        ]));

        $schema = $tools[0]['input_schema'];
        $this->assertArrayNotHasKey('oneOf', $schema);
        $this->assertArrayNotHasKey('allOf', $schema);
        $this->assertSame(['a', 'b', 'c', 'd'], array_keys($schema['properties']));
    }

    /**
     * @since 1.0.6
     */
    public function testConstDiscriminatorsKeepEveryAlternative(): void
    {
        $input = [
            'oneOf' => [
                ['properties' => ['kind' => ['const' => 'a']]],
                ['properties' => ['kind' => ['const' => 'b']]],
            ],
        ];

        $result = $this->flatten($input);

        $this->assertValidFlattened($input, $result);
        $this->assertSame(
            ['anyOf' => [['const' => 'a'], ['const' => 'b']]],
            $result['properties']['kind']
        );
    }

    /**
     * @since 1.0.6
     */
    public function testDifferentTypesForSamePropertyAreBothKept(): void
    {
        $input = [
            'anyOf' => [
                ['properties' => ['value' => ['type' => 'string']]],
                ['properties' => ['value' => ['type' => 'integer']]],
            ],
        ];

        $result = $this->flatten($input);

        $this->assertValidFlattened($input, $result);
        $this->assertSame(
            ['anyOf' => [['type' => 'string'], ['type' => 'integer']]],
            $result['properties']['value']
        );
    }

    /**
     * @since 1.0.6
     */
    public function testIdenticalPropertySchemasAreDeduplicated(): void
    {
        $input = [
            'oneOf' => [
                ['properties' => ['id' => ['type' => 'integer']]],
                ['properties' => ['id' => ['type' => 'integer']]],
            ],
        ];

        $this->assertSame(['type' => 'integer'], $this->flatten($input)['properties']['id']);
    }

    /**
     * @since 1.0.6
     */
    public function testUnconstrainedBranchKeepsPropertyUnconstrained(): void
    {
        $input = [
            'oneOf' => [
                ['properties' => ['value' => ['type' => 'string']]],
                ['properties' => ['value' => []]],
                ['properties' => ['value' => ['type' => 'integer']]],
            ],
        ];

        $result = $this->flatten($input);

        $this->assertValidFlattened($input, $result);
        $this->assertSame('{}', json_encode($result['properties']['value']));
    }

    /**
     * @since 1.0.6
     */
    public function testAllOfCombinesPropertySchemasWithAllOf(): void
    {
        $input = [
            'allOf' => [
                ['properties' => ['n' => ['type' => 'integer']]],
                ['properties' => ['n' => ['minimum' => 1]]],
            ],
        ];

        $result = $this->flatten($input);

        $this->assertValidFlattened($input, $result);
        $this->assertSame(
            ['allOf' => [['type' => 'integer'], ['minimum' => 1]]],
            $result['properties']['n']
        );
    }

    /**
     * @since 1.0.6
     */
    public function testParentPropertyIsCombinedWithBranchAlternatives(): void
    {
        $input = [
            'type' => 'object',
            'properties' => ['kind' => ['type' => 'string']],
            'oneOf' => [
                ['properties' => ['kind' => ['const' => 'a']]],
                ['properties' => ['kind' => ['const' => 'b']]],
            ],
        ];

        $result = $this->flatten($input);

        $this->assertValidFlattened($input, $result);
        $this->assertSame(
            [
                'allOf' => [
                    ['type' => 'string'],
                    ['anyOf' => [['const' => 'a'], ['const' => 'b']]],
                ],
            ],
            $result['properties']['kind']
        );
    }

    /**
     * Enum values are no longer unioned, so loosely-equal but distinct values survive.
     *
     * @since 1.0.6
     */
    public function testMixedTypeEnumsKeepAllDistinctValues(): void
    {
        $input = [
            'oneOf' => [
                ['properties' => ['status' => ['enum' => [true]], 'n' => ['enum' => [0]]]],
                ['properties' => ['status' => ['enum' => ['1', 'draft']], 'n' => ['enum' => ['0']]]],
            ],
        ];

        $result = $this->flatten($input);

        $this->assertValidFlattened($input, $result);
        $this->assertSame(
            ['anyOf' => [['enum' => [true]], ['enum' => ['1', 'draft']]]],
            $result['properties']['status']
        );
        $this->assertSame(
            ['anyOf' => [['enum' => [0]], ['enum' => ['0']]]],
            $result['properties']['n']
        );
    }

    /**
     * @since 1.0.6
     */
    public function testDisjunctionBranchKeywordsAreNotLiftedToRoot(): void
    {
        $input = [
            'oneOf' => [
                [
                    '$ref' => '#/$defs/A',
                    'not' => ['required' => ['x']],
                    'minProperties' => 1,
                    'if' => ['required' => ['a']],
                    'then' => ['required' => ['b']],
                    'dependentRequired' => ['a' => ['b']],
                    'title' => 'Branch A',
                    'properties' => ['a' => ['type' => 'string']],
                ],
                ['$ref' => '#/$defs/B'],
            ],
        ];

        $result = $this->flatten($input);

        $this->assertValidFlattened($input, $result);
        foreach (['$ref', 'not', 'minProperties', 'if', 'then', 'dependentRequired'] as $key) {
            $this->assertArrayNotHasKey($key, $result);
        }
        $this->assertSame('Branch A', $result['title']);
        $this->assertSame(['a'], array_keys($result['properties']));
    }

    /**
     * @since 1.0.6
     */
    public function testWooCommerceStyleDiscriminatorKeepsEveryProductType(): void
    {
        $input = [
            'type' => 'object',
            'oneOf' => [
                [
                    'properties' => [
                        'product_type_alias' => ['type' => 'string', 'enum' => ['simple']],
                        'regular_price' => ['type' => 'string'],
                    ],
                    'required' => ['product_type_alias'],
                ],
                [
                    'properties' => [
                        'product_type_alias' => ['type' => 'string', 'enum' => ['variable']],
                        'attributes' => ['type' => 'array'],
                    ],
                    'required' => ['product_type_alias'],
                ],
                [
                    'properties' => [
                        'product_type_alias' => ['type' => 'string', 'enum' => ['grouped']],
                    ],
                    'required' => ['product_type_alias'],
                ],
            ],
        ];

        $tools = $this->prepareTools(new FunctionDeclaration('woocommerce-create-product', 'Create.', $input));
        $schema = $tools[0]['input_schema'];

        $this->assertArrayNotHasKey('oneOf', $schema);
        $this->assertSame(['product_type_alias'], $schema['required']);
        $this->assertSame(
            [
                'anyOf' => [
                    ['type' => 'string', 'enum' => ['simple']],
                    ['type' => 'string', 'enum' => ['variable']],
                    ['type' => 'string', 'enum' => ['grouped']],
                ],
            ],
            $schema['properties']['product_type_alias']
        );
        $this->assertArrayHasKey('regular_price', $schema['properties']);
        $this->assertArrayHasKey('attributes', $schema['properties']);
    }

    /**
     * @since n.e.x.t
     */
    public function testHookAdjustedSchemaReachesInputSchema(): void
    {
        $adjusted = $this->obj('adjusted');
        $tools = $this->prepareToolsWithHookOverride(
            new FunctionDeclaration('tool', 'A tool.', $this->obj('original')),
            $adjusted
        );

        $this->assertSame($adjusted, $tools[0]['input_schema']);
    }

    /**
     * @since n.e.x.t
     */
    public function testHookReturningNullYieldsEmptyObjectSchema(): void
    {
        $tools = $this->prepareToolsWithHookOverride(
            new FunctionDeclaration('tool', 'A tool.', $this->obj('original')),
            null
        );

        $this->assertEquals(
            ['type' => 'object', 'properties' => new stdClass()],
            $tools[0]['input_schema']
        );
    }

    /**
     * @since n.e.x.t
     */
    public function testHookSchemaStillGetsTopLevelCombinatorsFlattened(): void
    {
        $tools = $this->prepareToolsWithHookOverride(
            new FunctionDeclaration('tool', 'A tool.', $this->obj('original')),
            ['oneOf' => [$this->obj('a'), $this->obj('b')]]
        );

        $schema = $tools[0]['input_schema'];
        $this->assertArrayNotHasKey('oneOf', $schema);
        $this->assertSame('object', $schema['type']);
        $this->assertSame(['a', 'b'], array_keys($schema['properties']));
    }
}
