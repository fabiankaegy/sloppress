<?php

declare (strict_types=1);
namespace WordPress\AiClient\Providers\OpenAiCompatibleImplementation;

/**
 * Prepares the schema of an answer in the format of OpenAI, which is the same in both of its interfaces.
 *
 * @since n.e.x.t
 */
trait OutputSchemaTrait
{
    /**
     * Puts a schema into the envelope with its name.
     *
     * With `strict`, the answer always follows the schema, but OpenAI refuses a schema with optional or unknown
     * properties. So only a closed one is strict.
     *
     * @since n.e.x.t
     *
     * @param array<string, mixed> $schema The schema.
     * @return array<string, mixed> The envelope.
     */
    private function wrapOutputSchema(array $schema): array
    {
        return ['name' => 'response_schema', 'schema' => $schema, 'strict' => self::isClosedSchema($schema)];
    }
    /**
     * Checks whether all objects in a schema have all of their properties, and no others.
     *
     * @since n.e.x.t
     *
     * @param array<array-key, mixed> $schema The schema, or a part of it.
     * @return bool Whether it is closed.
     */
    private static function isClosedSchema(array $schema): bool
    {
        if (isset($schema['properties']) || in_array('object', (array) ($schema['type'] ?? []), \true)) {
            $names = array_keys((array) ($schema['properties'] ?? []));
            if (($schema['additionalProperties'] ?? null) !== \false || array_diff($names, (array) ($schema['required'] ?? [])) !== []) {
                return \false;
            }
        }
        foreach ($schema as $part) {
            if (is_array($part) && !self::isClosedSchema($part)) {
                return \false;
            }
        }
        return \true;
    }
}
