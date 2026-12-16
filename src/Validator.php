<?php

declare(strict_types=1);

namespace DevUtils;

use DevUtils\DependencyInjection\Rules;

class Validator extends Rules
{
    private function isNumericArrayOfArrays(array $data): bool
    {
        if (empty($data)) {
            return false;
        }

        return count(array_filter(array_keys($data), 'is_numeric')) === count($data)
            && count(array_filter(array_values($data), 'is_array')) === count($data);
    }

    public function set(array $data, array $rules): bool
    {
        $rawData = $data;
        $data = (array) json_decode((string) $this->levelSubLevelsArrayReturnJson($data), true);

        if (empty($data)) {
            $this->errors['erro'] = 'informe os dados!';
            return false;
        }

        $isList = $this->isNumericArrayOfArrays($data);

        if ($isList) {
            foreach ($data as $val) {
                $this->validateSubLevelData((array) $val, $rules);
            }
        } else {
            $this->validateSubLevelData($data, $rules);
        }

        $this->validateRawInjection($rawData, $rules, $isList);

        return true;
    }

    public function getErros(): array
    {
        return $this->errors;
    }
}
