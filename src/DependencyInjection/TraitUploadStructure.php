<?php

declare(strict_types=1);

namespace DevUtils\DependencyInjection;

trait TraitUploadStructure
{
    private static function leafValues(mixed $value): array
    {
        $values = [$value];
        $leaves = [];
        array_walk_recursive($values, function (mixed $leaf) use (&$leaves): void {
            $leaves[] = $leaf;
        });

        return $leaves;
    }

    private static function invalidNameStructure(array $file, ?string $message): array
    {
        foreach ((array) ($file['name'] ?? []) as $name) {
            if ($name !== null && !is_string($name)) {
                return [$message ?: 'Estrutura de envio de arquivo inválida!'];
            }
        }

        return [];
    }
}
