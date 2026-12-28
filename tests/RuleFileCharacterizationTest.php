<?php

declare(strict_types=1);

namespace DevUtils\Test;

use DevUtils\ValidateFile;
use DevUtils\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;

class RuleFileCharacterizationTest extends TestCase
{
    private const FIELD = 'upload';
    private const MIME_PNG = 'image/png';
    private const MIN_WIDTH_RULE = 'minWidth:100';
    private const MIME_TEXT = 'text/plain';
    private const DISGUISED_NAME = 'a.jpg<.php';
    private const MIME_TYPE_JPG_RULE = 'mimeType:jpg';
    private const SCRIPT_NAME = 'shell.php';
    private const SMALL_SIZE_RULE = 'maxUploadSize:100';
    private const NOT_IMAGE_MESSAGE = 'Para validar minWidth, maxWidth, minHeight e maxHeight '
        . 'o arquivo precisa ser uma imagem!';

    private array $filesBackup = [];

    protected function setUp(): void
    {
        $this->filesBackup = $_FILES;
        $_FILES = [];
    }

    protected function tearDown(): void
    {
        $_FILES = $this->filesBackup;
    }

    private function validate(array $data, array $rules): array
    {
        $validator = new Validator();
        $validator->set($data, $rules);

        return $validator->getErros();
    }

    private function imageFile(): array
    {
        $path = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'public_html' . DIRECTORY_SEPARATOR . 'static'
            . DIRECTORY_SEPARATOR . 'img' . DIRECTORY_SEPARATOR . 'iconTest.png';

        return [
            'error' => 0,
            'name' => 'iconTest.png',
            'size' => 0,
            'tmp_name' => $path,
            'type' => self::MIME_PNG,
        ];
    }

    private function parameterMessage(string $label): string
    {
        return "O parâmetro do validador '$label', deve ser numérico e maior ou igual a zero!";
    }

    private function expectedGuardMessage(): string
    {
        return extension_loaded('gd') ? 'Anexo não foi encontrado!' : 'Biblioteca GD não foi encontrada!';
    }

    private function keyedFile(array $names, int $error = UPLOAD_ERR_OK): array
    {
        $fill = static fn(mixed $value): array => array_map(static fn(): mixed => $value, $names);

        return [
            'error' => $fill($error),
            'name' => $names,
            'size' => $fill(9000),
            'tmp_name' => $fill(''),
            'type' => $fill(self::MIME_TEXT),
        ];
    }

    private function sentFile(string $name): array
    {
        return [
            'error' => UPLOAD_ERR_OK,
            'full_path' => $name,
            'name' => $name,
            'size' => 9000,
            'tmp_name' => '',
            'type' => self::MIME_TEXT,
        ];
    }

    public static function invalidParameterProvider(): array
    {
        return [
            'maxFile text' => ['maxFile:abc', 'maxFile'],
            'maxFile zero' => ['maxFile:0', 'maxFile'],
            'maxUploadSize zero' => ['maxUploadSize:0', 'maxUploadSize'],
            'minFile zero' => ['minFile:0', 'minFile'],
            'minUploadSize text' => ['minUploadSize:abc', 'minUploadSize'],
            'minUploadSize zero' => ['minUploadSize:0', 'minUploadSize'],
        ];
    }

    #[DataProvider('invalidParameterProvider')]
    public function testInvalidRuleParameterReportsValidatorLabelAtIndexZero(string $rule, string $label): void
    {
        $errors = $this->validate([self::FIELD => $this->imageFile()], [self::FIELD => $rule]);

        self::assertArrayHasKey(self::FIELD, $errors);
        self::assertIsArray($errors[self::FIELD]);
        self::assertSame($this->parameterMessage($label), $errors[self::FIELD][0]);
    }

    #[DataProvider('invalidParameterProvider')]
    public function testInvalidRuleParameterReplacesEarlierStringError(string $rule, string $label): void
    {
        $errors = $this->validate(
            [self::FIELD => $this->imageFile(), 'other' => 'x'],
            [self::FIELD => 'equals:other|' . $rule],
        );

        self::assertIsArray($errors[self::FIELD]);
        self::assertSame($this->parameterMessage($label), $errors[self::FIELD][0]);
    }

    public function testInvalidParameterWithoutOtherViolationsReportsOnlyTheParameterMessage(): void
    {
        $errors = $this->validate([self::FIELD => $this->imageFile()], [self::FIELD => 'minUploadSize:0']);

        self::assertSame([self::FIELD => [$this->parameterMessage('minUploadSize')]], $errors);
    }

    public static function skippedUploadProvider(): array
    {
        return [
            'empty slots not counted' => [['a.jpg', ''], 'minFile:2'],
            'file named zero' => [['0' => '0'], self::MIME_TYPE_JPG_RULE],
            'maxFile under non-zero keys' => [['a' => 'a.jpg', 'b' => 'b.jpg'], 'maxFile:1'],
            'maxUploadSize under non-zero key' => [['a' => self::SCRIPT_NAME], self::SMALL_SIZE_RULE],
            'mimeType under non-zero key' => [['a' => self::SCRIPT_NAME], self::MIME_TYPE_JPG_RULE],
            'minUploadSize under non-zero key' => [[1 => self::SCRIPT_NAME], 'minUploadSize:10000'],
            'nested name' => [['a' => ['b' => self::SCRIPT_NAME]], self::MIME_TYPE_JPG_RULE],
            'nested names counted' => [['a' => ['b' => 'a.jpg', 'c' => 'b.jpg']], 'maxFile:1'],
            'nested name with size rule' => [['a' => ['b' => self::SCRIPT_NAME]], 'maxUploadSize:100000'],
        ];
    }

    #[DataProvider('skippedUploadProvider')]
    public function testFileRulesApplyToEveryUploadEntry(array $names, string $rule): void
    {
        $errors = $this->validate([self::FIELD => $this->keyedFile($names)], [self::FIELD => $rule]);

        self::assertArrayHasKey(self::FIELD, $errors);
    }

    public static function disguisedNameProvider(): array
    {
        return [
            'empty after removing tags' => ['<a.php', self::MIME_TYPE_JPG_RULE],
            'empty after removing tags with size rule' => ['<a.php', self::SMALL_SIZE_RULE],
            'extension hidden behind a tag' => [self::DISGUISED_NAME, self::MIME_TYPE_JPG_RULE],
            'name shaped like a json list' => ['["a.jpg"]', self::SMALL_SIZE_RULE],
            'name with only spaces' => ['   ', self::MIME_TYPE_JPG_RULE],
            'trailing space' => ['a.jpg ', self::MIME_TYPE_JPG_RULE],
        ];
    }

    #[DataProvider('disguisedNameProvider')]
    public function testFileRulesSeeTheNameThatWasSent(string $name, string $rule): void
    {
        $errors = $this->validate([self::FIELD => $this->sentFile($name)], [self::FIELD => $rule]);

        self::assertArrayHasKey(self::FIELD, $errors);
    }

    public function testFileRulesSeeTheNameOfNestedAndMultipleUploads(): void
    {
        $multiple = array_map(static fn(mixed $value): array => [$value, $value], $this->sentFile(self::DISGUISED_NAME));

        $errors = $this->validate(
            ['user' => ['avatar' => $this->sentFile(self::DISGUISED_NAME)], 'list' => $multiple],
            ['user' => ['avatar' => self::MIME_TYPE_JPG_RULE], 'list' => self::MIME_TYPE_JPG_RULE],
        );

        self::assertArrayHasKey('avatar', $errors);
        self::assertArrayHasKey('list', $errors);
    }

    public function testFileNameWithAccentsInAnotherCharsetIsAccepted(): void
    {
        $file = $this->sentFile("a\xE7\xE3o.jpg");

        $errors = $this->validate([self::FIELD => $file], [self::FIELD => 'requiredFile|mimeType:jpg']);

        self::assertSame([], $errors);
    }

    public function testErrorMessagesDoNotRepeatTagsFromTheFileName(): void
    {
        $file = $this->sentFile('<img src=x onerror=alert(1)>a.php');

        $errors = $this->validate([self::FIELD => $file], [self::FIELD => 'mimeType:jpg|maxUploadSize:100']);
        $messages = (string) json_encode($errors, JSON_UNESCAPED_UNICODE);

        self::assertStringContainsString('a.php', $messages);
        self::assertStringNotContainsString('<', $messages);
    }

    public function testDimensionRuleRejectsNestedName(): void
    {
        $file = $this->keyedFile(['a' => ['b' => self::SCRIPT_NAME]]);

        self::assertSame(
            ['Estrutura de envio de arquivo inválida!'],
            ValidateFile::validateMinWidth(self::FIELD, 100, $file),
        );
    }

    public function testSingleFileNamedZeroIsNotSkipped(): void
    {
        $file = ['error' => UPLOAD_ERR_OK, 'name' => '0', 'size' => 9000, 'tmp_name' => '', 'type' => ''];

        $errors = $this->validate([self::FIELD => $file], [self::FIELD => self::MIME_TYPE_JPG_RULE]);

        self::assertArrayHasKey(self::FIELD, $errors);
    }

    public function testRequiredFileReportsMissingFileUnderNonZeroKey(): void
    {
        $file = $this->keyedFile(['a' => ''], UPLOAD_ERR_NO_FILE);

        $errors = $this->validate([self::FIELD => $file], [self::FIELD => 'requiredFile']);

        self::assertArrayHasKey(self::FIELD, $errors);
    }

    public function testRequiredFileAcceptsFileSentUnderNonZeroKey(): void
    {
        $file = $this->keyedFile(['a' => '', 'b' => 'b.jpg']);
        $file['error'] = ['a' => UPLOAD_ERR_NO_FILE, 'b' => UPLOAD_ERR_OK];

        $errors = $this->validate([self::FIELD => $file], [self::FIELD => 'requiredFile|maxFile:1']);

        self::assertSame([], $errors);
    }

    public function testFileNameWithEmptyValueReportsDefaultMessage(): void
    {
        $errors = $this->validate([self::FIELD => []], [self::FIELD => 'fileName']);

        self::assertSame([self::FIELD => ['O campo upload não pode ser vazio!']], $errors);
    }

    public function testFileNameWithEmptyValueReportsCustomMessage(): void
    {
        $errors = $this->validate([self::FIELD => []], [self::FIELD => 'fileName,Mensagem customizada']);

        self::assertSame([self::FIELD => ['Mensagem customizada']], $errors);
    }

    public function testFileNameWithEmptyValueReplacesEarlierStringError(): void
    {
        $errors = $this->validate(
            [self::FIELD => [], 'other' => 'x'],
            [self::FIELD => 'equals:other|fileName'],
        );

        self::assertSame([self::FIELD => ['O campo upload não pode ser vazio!']], $errors);
    }

    public static function dimensionRuleProvider(): array
    {
        return [
            'maxHeight' => ['maxHeight:100'],
            'maxWidth' => ['maxWidth:100'],
            'minHeight' => ['minHeight:100'],
            'minWidth' => [self::MIN_WIDTH_RULE],
        ];
    }

    #[DataProvider('dimensionRuleProvider')]
    public function testDimensionRuleWithoutUploadReportsGuardMessage(string $rule): void
    {
        $errors = $this->validate([self::FIELD => $this->imageFile()], [self::FIELD => $rule]);

        self::assertSame([self::FIELD => [$this->expectedGuardMessage()]], $errors);
    }

    #[DataProvider('dimensionRuleProvider')]
    public function testDimensionRuleGuardMessageReplacesEarlierStringError(string $rule): void
    {
        $errors = $this->validate(
            [self::FIELD => $this->imageFile(), 'other' => 'x'],
            [self::FIELD => 'equals:other|' . $rule],
        );

        self::assertSame([self::FIELD => [$this->expectedGuardMessage()]], $errors);
    }

    #[RequiresPhpExtension('gd')]
    public function testDimensionRuleRejectsNonImageType(): void
    {
        $_FILES[self::FIELD] = ['type' => self::MIME_TEXT];

        $errors = $this->validate([self::FIELD => $this->imageFile()], [self::FIELD => self::MIN_WIDTH_RULE]);

        self::assertSame([self::FIELD => [self::NOT_IMAGE_MESSAGE]], $errors);
    }

    #[RequiresPhpExtension('gd')]
    public function testDimensionRuleRejectsListWithNonImageType(): void
    {
        $_FILES[self::FIELD] = ['type' => [self::MIME_PNG, self::MIME_TEXT]];

        $errors = $this->validate([self::FIELD => $this->imageFile()], [self::FIELD => self::MIN_WIDTH_RULE]);

        self::assertSame([self::FIELD => [self::NOT_IMAGE_MESSAGE]], $errors);
    }

    #[RequiresPhpExtension('gd')]
    public function testDimensionRuleAcceptsListOfImageTypesAndValidatesDimension(): void
    {
        $_FILES[self::FIELD] = ['type' => [self::MIME_PNG, '']];

        $errors = $this->validate([self::FIELD => $this->imageFile()], [self::FIELD => 'minWidth:500']);

        self::assertSame(
            [self::FIELD => ['O campo upload não pode ser menor que 500 pexels de comprimento!']],
            $errors,
        );
    }

    #[RequiresPhpExtension('gd')]
    public function testDimensionRuleSkipsTypeCheckWhenUploadEntryIsNotIterable(): void
    {
        $_FILES[self::FIELD] = 'not-iterable';

        $errors = $this->validate([self::FIELD => $this->imageFile()], [self::FIELD => 'minWidth:500']);

        self::assertSame(
            [self::FIELD => ['O campo upload não pode ser menor que 500 pexels de comprimento!']],
            $errors,
        );
    }

    #[RequiresPhpExtension('gd')]
    public function testDimensionRuleWithValidImagePasses(): void
    {
        $_FILES[self::FIELD] = ['type' => self::MIME_PNG];

        $errors = $this->validate([self::FIELD => $this->imageFile()], [self::FIELD => self::MIN_WIDTH_RULE]);

        self::assertSame([], $errors);
    }

    public static function invalidDimensionParameterProvider(): array
    {
        return [
            'maxHeight' => ['maxHeight:0', 'maxHeight', 'maior', 'altura'],
            'maxWidth reports minWidth label' => ['maxWidth:0', 'minWidth', 'maior', 'comprimento'],
            'minHeight' => ['minHeight:0', 'minHeight', '', ''],
            'minWidth' => ['minWidth:0', 'minWidth', '', ''],
        ];
    }

    #[RequiresPhpExtension('gd')]
    #[DataProvider('invalidDimensionParameterProvider')]
    public function testInvalidDimensionParameterReportsLabelAndKeepsDimensionErrors(
        string $rule,
        string $label,
        string $comparison,
        string $dimension,
    ): void {
        $_FILES[self::FIELD] = ['type' => self::MIME_PNG];

        $errors = $this->validate([self::FIELD => $this->imageFile()], [self::FIELD => $rule]);

        $expected = [$this->parameterMessage($label)];
        if ($comparison !== '') {
            $expected[] = "O campo upload não pode ser $comparison que 0 pexels de $dimension!";
        }

        self::assertSame([self::FIELD => $expected], $errors);
    }
}
