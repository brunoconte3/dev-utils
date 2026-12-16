<?php

declare(strict_types=1);

namespace DevUtils\DependencyInjection;

use DevUtils\ValidateInjection;

trait TraitRuleSecurity
{
    protected function validateNoInjection(string $field = '', string $value = '', ?string $message = ''): void
    {
        if (!ValidateInjection::hasInjection($value)) {
            return;
        }

        $this->setError($field, $message, "O campo $field contém conteúdo potencialmente malicioso!");
    }

    protected function validateRawInjection(array $rawData, array $rules, bool $isList): void
    {
        if (!str_contains((string) json_encode($rules), Rules::RULE_NO_INJECTION)) {
            return;
        }

        $decoded = $this->decodeRawData($rawData);
        foreach ($isList ? $decoded : [$decoded] as $record) {
            $this->validateRawLevel((array) $record, $rules);
        }
    }

    private function decodeRawData(array $rawData): array
    {
        return array_map(function (mixed $value): mixed {
            $decoded = is_string($value) ? json_decode($value, true) : $value;

            return is_array($decoded) ? $this->decodeRawData($decoded) : $value;
        }, $rawData);
    }

    private function validateRawLevel(array $rawData, array $rules): void
    {
        foreach ($rules as $field => $rule) {
            $value = $rawData[$field] ?? null;

            if (is_array($value) && is_array($rule)) {
                $this->validateRawLevel($value, $rule);
            } elseif (is_string($value) && is_string($rule) && empty($this->errors[$field])) {
                $this->validateRawField($field, $value, $rule);
            }
        }
    }

    private function validateRawField(string|int $field, string $value, string $rule): void
    {
        $parsedRules = $this->extractRulesArray($rule, $value);
        $hasRule = array_key_exists(Rules::RULE_NO_INJECTION, $parsedRules)
            || ($parsedRules['type'] ?? null) === Rules::RULE_NO_INJECTION;

        if (!$hasRule) {
            return;
        }

        $message = $parsedRules['message'] ?? null;
        $this->validateNoInjection((string) $field, $value, is_string($message) ? $message : null);
    }
}
