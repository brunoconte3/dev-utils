<?php

declare(strict_types=1);

namespace DevUtils\DependencyInjection;

use InvalidArgumentException;
use TypeError;

class Rules
{
    use TraitRule;
    use TraitRuleArray;
    use TraitRuleConditional;
    use TraitRuleDate;
    use TraitRuleInteger;
    use TraitRuleField;
    use TraitRuleFile;
    use TraitRuleSecurity;
    use TraitRuleString;

    protected array $errors = [];
    public const RULES_WITHOUT_FUNCS = ['convert'];
    public const string RULE_NO_INJECTION = 'noInjection';
    public const string RULE_REQUIRED_IF = 'requiredIf';
    private const string CALL_WITHOUT_RULE = 'withoutRule';
    private const string CALL_WITH_RULE = 'withRule';
    private const string CALL_WITH_DATA = 'withData';
    private const array UPLOAD_REQUIRED_KEYS = ['name', 'type', 'tmp_name', 'error', 'size'];
    private const array UPLOAD_KEYS = ['name', 'full_path', 'type', 'tmp_name', 'error', 'size'];

    protected function setError(string|int $field, ?string $message, string $defaultMessage): string
    {
        return $this->errors[$field] = !empty($message) ? $message : $defaultMessage;
    }

    private function invalidRule(string|int $field = ''): void
    {
        $this->errors[$field] = "Uma regra inválida está sendo aplicada no campo $field!";
    }

    private function callValidationMethod(
        string $rule,
        mixed $val,
        string|int $field,
        mixed $value,
        ?string $msgCustomized,
        array $data = []
    ): void {
        $definition = self::ruleDefinitions()[trim($rule)] ?? null;
        if ($definition === null) {
            $this->invalidRule($field);
            return;
        }

        [$method, $callType] = $definition;
        $arguments = match ($callType) {
            self::CALL_WITHOUT_RULE => [$field, $value, $msgCustomized],
            self::CALL_WITH_DATA => [$val, $field, $value, $msgCustomized, $data],
            self::CALL_WITH_RULE => [$val, $field, $value, $msgCustomized],
        };

        /** @var callable $call */
        $call = [$this, $method];

        try {
            call_user_func_array($call, $arguments);
        } catch (InvalidArgumentException | TypeError) {
            $this->setError($field, $msgCustomized, "O campo $field contém um valor de tipo inválido!");
        }
    }

    private function isUploadEntry(array $value): bool
    {
        foreach (self::UPLOAD_REQUIRED_KEYS as $key) {
            if (!array_key_exists($key, $value)) {
                return false;
            }
        }

        return is_int($value['error']) || is_array($value['error']);
    }

    private function keepUploadValue(mixed $value): mixed
    {
        if (is_array($value)) {
            return array_map($this->keepUploadValue(...), $value);
        }

        if (!is_string($value) || mb_check_encoding($value, 'UTF-8')) {
            return $value;
        }

        return mb_convert_encoding($value, 'UTF-8', 'ISO-8859-1');
    }

    private function decodeJsonString(mixed $value): mixed
    {
        if (!is_string($value) || empty($value)) {
            return $value;
        }
        $decoded = json_decode($value, true);

        return is_array($decoded) && json_last_error() === JSON_ERROR_NONE ? $decoded : $value;
    }

    protected function validateHandleErrorsInArray(array $errorList = [], string $field = ''): void
    {
        if (empty($errorList)) {
            return;
        }

        if (array_key_exists($field, $this->errors)) {
            $currentErrors = $this->errors[$field];
            if (is_array($currentErrors)) {
                foreach ($errorList as $error) {
                    $currentErrors[] = $error;
                }
                $this->errors[$field] = array_unique($currentErrors, SORT_REGULAR);
            }
        } else {
            $this->errors[$field] = $errorList;
        }
    }

    protected function prepareCharset(string $string = '', string $convert = 'UTF-8', bool $bom = false): string
    {
        $bomchar = pack('H*', 'EFBBBF');
        $regex = preg_replace("/^$bomchar/", '', $string) ?? '';
        $string = trim($regex);
        static $enclist = [
            'UTF-8',
            'ASCII',
            'ISO-8859-1',
            'ISO-8859-2',
            'ISO-8859-3',
            'ISO-8859-4',
            'ISO-8859-5',
            'ISO-8859-6',
            'ISO-8859-7',
            'ISO-8859-8',
            'ISO-8859-9',
            'ISO-8859-10',
            'ISO-8859-13',
            'ISO-8859-14',
            'ISO-8859-15',
            'ISO-8859-16',
            'Windows-1251',
            'Windows-1252',
            'Windows-1254',
        ];
        $charsetType = mb_detect_encoding($string);
        if ($charsetType === false) {
            $charsetType = 'UTF-8';
        }
        /** @var array<string> $enclist */
        foreach ($enclist as $item) {
            $converted = iconv($item, $item . '//IGNORE', $string);
            if (is_string($converted) && strcmp($converted, $string) === 0) {
                $charsetType = $item;
                break;
            }
        }
        $convertedString = iconv($charsetType, $convert . '//TRANSLIT', $string);
        if (is_string($convertedString) && strtoupper(trim($charsetType)) != strtoupper(trim($convert))) {
            return ($bom ? $bomchar : '') . $convertedString;
        }
        return ($bom ? $bomchar : '') . $string;
    }

    /**
     * @return array<string, array{0: string, 1: Rules::CALL_*}>
     */
    private static function ruleDefinitions(): array
    {
        $data = self::ruleDefinitionsAtoL();
        $data += self::ruleDefinitionsMtoN();

        return $data + self::ruleDefinitionsOtoZ();
    }

    /**
     * @return array<string, string>
     */
    public static function functionsValidation(): array
    {
        return array_map(static fn(array $definition): string => $definition[0], self::ruleDefinitions());
    }

    protected function validateOptional(): bool
    {
        return true;
    }

    protected function validateFieldMandatory(
        string $field = '',
        mixed $value = null,
        ?string $message = null,
    ): array | string {
        if (is_array($value) && (count($value) <= 0)) {
            return $this->setError($field, $message, "O campo $field é obrigatório!");
        }
        if (
            !isset($value)
            || $value === false
            || (is_string($value) && empty(trim($value))) && (string) $value !== '0'
        ) {
            return $this->setError($field, $message, "O campo $field é obrigatório!");
        }
        return [];
    }

    protected function validateFieldType(
        string $rule = '',
        string $field = '',
        mixed $value = null,
        ?string $message = null,
    ): void {
        if (in_array(trim(strtolower($rule)), self::RULES_WITHOUT_FUNCS)) {
            return;
        }

        //chama há função de validação, de cada parametro json
        $this->callValidationMethod($rule, $rule, $field, $value, $message);
    }

    protected function levelSubLevelsArrayReturnJson(array $data, bool $recursive = false): mixed
    {
        //funcao recurssiva para tratar array e retornar json valido
        //essa função serve para validar dados com json_encode múltiplos, e indices quebrados na estrutura
        $isUpload = $this->isUploadEntry($data);
        foreach ($data as $key => $val) {
            if ($isUpload && in_array($key, self::UPLOAD_KEYS, true)) {
                $data[$key] = $this->keepUploadValue($val);
                continue;
            }
            $key = $this->prepareCharset((string) $key, 'UTF-8');
            $val = $this->decodeJsonString($val);
            if (is_array($val)) {
                $data[$key] = $this->levelSubLevelsArrayReturnJson($val, true);
            } elseif (is_string($val)) {
                $data[$key] = $this->prepareCharset(addslashes(strip_tags($val)), 'UTF-8');
            }
        }
        if ($recursive) {
            return $data;
        }
        // Pré-processa cada valor em $data
        $data = $this->preProcess($data);
        //se for raiz retorna json
        $json = json_encode(
            $data,
            JSON_UNESCAPED_UNICODE,
        ) ?: '';
        // Remove quebras de linha, tabulações
        return str_replace(["\r", "\n", "\t"], '', $json);
    }

    protected function preProcess(mixed $value): mixed
    {
        if (is_array($value)) {
            $isUpload = $this->isUploadEntry($value);
            foreach ($value as $key => $item) {
                if ($isUpload && in_array($key, self::UPLOAD_KEYS, true)) {
                    continue;
                }
                $value[$key] = $this->preProcess($item);
            }
            return $value;
        }

        if (is_string($value)) {
            return preg_replace('/\\\\(?!["\\\\\/bfnrtu])/', '', $value);
        }
        return $value;
    }

    protected function validateSubLevelData(
        array $data,
        array $rules,
    ): array | bool {
        //percorre o array de validação para não rodar recurssivamente atoa
        foreach ($rules as $key => $val) {
            //se for um objeto no primeiro nivel, valida recurssivo
            if ((array_key_exists($key, $data) && is_array($data[$key])) && is_array($val)) {
                $subData = $data[$key];
                $subRules = $rules[$key];
                if (is_array($subRules)) {
                    $this->validateSubLevelData($subData, $subRules);
                }
            }
            //valida campos filhos required, porém não existe no array de dados
            if (empty($data) && is_array($val) && (strpos(trim(strtolower((string) json_encode($val))), 'required'))) {
                $this->errors[$key] = "Não foi encontrado o indice $key, campos filhos são obrigatórios!";
                return false;
            }
            //validação campo a campo
            if (!is_string($val)) {
                continue;
            }

            $this->validateRuleField($key, ($data[$key] ?? null), $val, array_key_exists($key, $data), $data);
        }
        return $rules;
    }

    protected function validateRuleField(
        string|int $field,
        mixed $value,
        mixed $rules,
        bool $valid = false,
        array $data = [],
    ): array {
        //se o campo é valido, ele existe no json de dados, no mesmo nivel que a regra
        if (!$valid) {
            return $this->validateMissingField($field, $rules, $data);
        }

        $rulesArray = $this->extractRulesArray($rules, $value);
        $this->applyFieldRules($field, $value, empty($rulesArray) ? [] : $rulesArray, $data);

        return [];
    }

    protected function validateBoolean(string $field = '', ?string $value = null, ?string $message = null): void
    {
        if (filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) !== null) {
            return;
        }

        $this->setError(
            $field,
            $message,
            "O campo $field só pode conter valores lógicos. (true, false, 1, 0, yes, no, on, off)!",
        );
    }

    protected function validateFloating(string $field = '', ?string $value = null, ?string $message = null): void
    {
        if (filter_var($value, FILTER_VALIDATE_FLOAT) !== false) {
            return;
        }

        $this->setError($field, $message, "O campo $field deve ser do tipo real(flutuante)!");
    }

    protected function validateJson(string $field, mixed $value, ?string $message = null): void
    {
        $value = is_array($value) ? json_encode($value) : $value;
        if (is_string($value)) {
            $arr = json_decode($value, true);
            if (!is_array($arr) || (json_last_error() !== JSON_ERROR_NONE)) {
                $this->setError($field, $message, "O campo $field não contém um json válido!");
            }
        } else {
            $this->setError($field, $message, "O campo $field não contém um json válido!");
        }
    }
}
