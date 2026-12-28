<?php

declare(strict_types=1);

namespace DevUtils;

use DevUtils\DependencyInjection\TraitUploadStructure;

class ValidateFile
{
    use TraitUploadStructure;

    private const PHP_FILE_ERRORS = [
        UPLOAD_ERR_CANT_WRITE => 'Falha ao gravar arquivo no disco!',
        UPLOAD_ERR_EXTENSION => 'Uma extensão PHP interrompeu o upload do arquivo!',
        UPLOAD_ERR_FORM_SIZE => 'O arquivo excede o limite definido em MAX_FILE_SIZE, no fomulário HTML!',
        UPLOAD_ERR_INI_SIZE => 'O arquivo enviado excede o limite definido na diretiva '
            . 'UPLOAD_MAX_FILESIZE do php.ini!',
        UPLOAD_ERR_NO_FILE => 'Nenhum arquivo foi enviado!',
        UPLOAD_ERR_NO_TMP_DIR => 'Pasta temporária ausênte!',
        UPLOAD_ERR_OK => 'Arquivo enviado com sucesso!',
        UPLOAD_ERR_PARTIAL => 'O upload do arquivo, foi realizado parcialmente!',
    ];

    private static function validateFileTransformSingleToMultiple(array &$file): void
    {
        if (!isset($file['name']) || is_array($file['name'])) {
            return;
        }

        foreach ($file as $paramFile => $value) {
            $file[$paramFile] = [$value];
        }
    }

    private static function validateFileCount(array $file): int
    {
        if (!isset($file['name'])) {
            return 0;
        }

        return count(array_filter(
            self::leafValues($file['name']),
            fn(mixed $name): bool => $name !== '' && $name !== null,
        ));
    }

    private static function validateFileSize(
        array $file,
        ?int $rule,
        ?string $message,
        callable $condition,
        string $type
    ): array {
        $arrayFileError = [];

        if (self::validateFileCount($file) === 0) {
            return $arrayFileError;
        }

        self::validateFileTransformSingleToMultiple($file);
        $structureError = self::invalidNameStructure($file, $message);
        if ($structureError !== []) {
            return $structureError;
        }

        if (!isset($file['size']) || !is_array($file['size'])) {
            return $arrayFileError;
        }

        foreach ($file['size'] as $key => $size) {
            if (!$condition($size, $rule)) {
                continue;
            }

            $fileName = is_array($file['name']) && isset($file['name'][$key])
                ? strip_tags((string) $file['name'][$key]) : 'arquivo';
            $defaultMsg = "O arquivo {$fileName} deve conter, no {$type} {$rule} bytes!";
            $msg = $message ?: $defaultMsg;
            $arrayFileError[] = $msg;
        }

        return $arrayFileError;
    }

    private static function imageDimensionError(
        string $tmpName,
        string $field,
        ?int $rule,
        ?string $message,
        string $dimension,
        string $type,
        int $imageSizeIndex
    ): ?string {
        $imageSize = getimagesize($tmpName) ?: [0, 0];
        $value = $imageSize[$imageSizeIndex];

        $isInvalid = match ($type) {
            'min' => $value > 0 && $value < $rule,
            'max' => $value > 0 && $value > $rule,
            default => false,
        };

        if (!$isInvalid) {
            return null;
        }

        $dimensionLabel = $dimension === 'width' ? 'comprimento' : 'altura';
        $typeLabel = $type === 'min' ? 'menor' : 'maior';
        $defaultMsg = "O campo {$field} não pode ser {$typeLabel} que {$rule} pexels de {$dimensionLabel}!";

        return $message ?: $defaultMsg;
    }

    private static function validateImageDimension(
        string $field,
        ?int $rule,
        array $file,
        ?string $message,
        string $dimension,
        string $type,
        int $imageSizeIndex
    ): array {
        $arrayFileError = [];

        if (self::validateFileCount($file) === 0) {
            return $arrayFileError;
        }

        self::validateFileTransformSingleToMultiple($file);
        $structureError = self::invalidNameStructure($file, $message);
        if ($structureError !== []) {
            return $structureError;
        }

        if (!isset($file['tmp_name']) || !is_array($file['tmp_name'])) {
            return $arrayFileError;
        }

        foreach ($file['tmp_name'] as $tmpName) {
            if (!is_string($tmpName)) {
                continue;
            }

            $msg = self::imageDimensionError($tmpName, $field, $rule, $message, $dimension, $type, $imageSizeIndex);
            if ($msg === null) {
                continue;
            }

            $arrayFileError[] = $msg;
        }

        return $arrayFileError;
    }

    private static function phpFileErrorMessage(
        array $file,
        int | string $key,
        mixed $codeError,
        string $message,
    ): ?string {
        if (!is_int($codeError) || $codeError <= 0 || !array_key_exists($codeError, self::PHP_FILE_ERRORS)) {
            return null;
        }

        $fileName = is_array($file['name']) && isset($file['name'][$key]) ? $file['name'][$key] : '';
        $nameFile = $fileName ? '[' . strip_tags((string) $fileName) . '] - ' : '';

        return $message ? $nameFile . $message : $nameFile . self::PHP_FILE_ERRORS[$codeError];
    }

    public static function validateFileErrorPhp(array &$file, string $message = ''): array
    {
        self::validateFileTransformSingleToMultiple($file);

        if (!isset($file['error']) || !is_array($file['error'])) {
            return [];
        }

        $arrayFileError = [];
        foreach ($file['error'] as $key => $codeError) {
            $errorMessage = self::phpFileErrorMessage($file, $key, $codeError, $message);
            if ($errorMessage === null) {
                continue;
            }

            $arrayFileError[] = $errorMessage;
        }

        return $arrayFileError;
    }

    public static function validateMaxUploadSize(
        int $rule = 0,
        array $file = [],
        ?string $message = '',
    ): array {
        return self::validateFileSize($file, $rule, $message, fn($size, $rule) => $size > $rule, 'máximo');
    }

    public static function validateMinUploadSize(
        ?int $rule = 0,
        array $file = [],
        ?string $message = '',
    ): array {
        return self::validateFileSize($file, $rule, $message, fn($size, $rule) => $size < $rule, 'mínimo');
    }

    public static function validateMinWidth(
        string $field,
        ?int $rule,
        array $file,
        ?string $message = '',
    ): array {
        return self::validateImageDimension($field, $rule, $file, $message, 'width', 'min', 0);
    }

    public static function validateMinHeight(
        string $field,
        ?int $rule,
        array $file,
        ?string $message = '',
    ): array {
        return self::validateImageDimension($field, $rule, $file, $message, 'height', 'min', 1);
    }

    public static function validateMaxWidth(
        string $field,
        ?int $rule,
        array $file,
        ?string $message = '',
    ): array {
        return self::validateImageDimension($field, $rule, $file, $message, 'width', 'max', 0);
    }

    public static function validateMaxHeight(
        string $field,
        ?int $rule,
        array $file,
        ?string $message = '',
    ): array {
        return self::validateImageDimension($field, $rule, $file, $message, 'height', 'max', 1);
    }

    public static function validateFileName(array $file = []): array
    {
        if (self::validateFileCount($file) === 0) {
            return [];
        }

        self::validateFileTransformSingleToMultiple($file);
        if (!isset($file['name']) || !is_array($file['name'])) {
            return [];
        }

        foreach ($file['name'] as $key => $fileName) {
            if (!is_string($fileName)) {
                continue;
            }
            $noSpecialCharacter = Format::removeSpecialCharacters($fileName) ?? '';
            $file['name'][$key] = explode('.', strtolower(trim(
                str_replace(' ', '', $noSpecialCharacter),
            )));
        }

        return [];
    }

    private static function mimeTypeError(string $fileName, string | array $rule, ?string $message): ?string
    {
        $ext = explode('.', $fileName);
        $extension = strtolower(end($ext));
        $displayName = strip_tags($fileName);
        $messageMimeType = $message ?: "O arquivo {$displayName}, contém uma extensão inválida!";

        if (is_string($rule) && $extension !== strtolower($rule)) {
            return $messageMimeType;
        }

        if (is_array($rule) && !in_array($extension, $rule, true)) {
            return $messageMimeType;
        }

        return null;
    }

    public static function validateMimeType(
        string | array $rule = '',
        array $file = [],
        ?string $message = '',
    ): array {
        if (self::validateFileCount($file) === 0) {
            return [];
        }

        self::validateFileTransformSingleToMultiple($file);
        if (is_array($rule)) {
            $rule = array_map(fn($v) => is_string($v) ? trim($v) : $v, $rule);
        } else {
            $rule = trim($rule);
        }

        $structureError = self::invalidNameStructure($file, $message);
        if ($structureError !== []) {
            return $structureError;
        }

        if (!isset($file['name']) || !is_array($file['name'])) {
            return [];
        }

        $arrayFileError = [];
        foreach ($file['name'] as $fileName) {
            if (!is_string($fileName)) {
                continue;
            }

            $msg = self::mimeTypeError($fileName, $rule, $message);
            if ($msg === null) {
                continue;
            }

            $arrayFileError[] = $msg;
        }

        return $arrayFileError;
    }

    public static function validateFileUploadMandatory(
        string $field = '',
        array $file = [],
        ?string $message = '',
    ): array {
        $message = $message ?: "O campo {$field} é obrigatório!";

        $errorCodes = self::leafValues($file['error'] ?? []);
        $nothingSent = $errorCodes !== []
            && array_filter($errorCodes, fn(mixed $code): bool => $code !== UPLOAD_ERR_NO_FILE) === [];
        $firstSlotEmpty = is_array($file['error'] ?? null) && ($file['error'][0] ?? null) === UPLOAD_ERR_NO_FILE;

        return $nothingSent || $firstSlotEmpty ? [$message] : [];
    }

    public static function validateMaximumFileNumbers(
        int | string $rule = 0,
        int | string $field = '',
        array $file = [],
        ?string $message = '',
    ): array {
        $message = $message ?: "O campo {$field} deve conter, no máximo {$rule} arquivo(s)!";
        return self::validateFileCount($file) > $rule ? [$message] : [];
    }

    public static function validateMinimumFileNumbers(
        int | string $rule = 0,
        int | string $field = '',
        array $file = [],
        ?string $message = '',
    ): array {
        $message = $message ?: "O campo {$field} deve conter, no mínimo {$rule} arquivo(s)!";
        return self::validateFileCount($file) < $rule ? [$message] : [];
    }
}
