<?php

declare(strict_types=1);

namespace DevUtils\Test;

use DevUtils\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class RuleNoInjectionTest extends TestCase
{
    private const string CUSTOM_MESSAGE = 'Conteudo recusado';
    private const string FIELD = 'field';
    private const string HIDDEN_INJECTION = "1<x' OR 1=1 --";
    private const string INJECTION = "x' OR '1'='1";
    private const string OPTIONAL_RULE = 'optional|max:100|noInjection';
    private const array DEFAULT_ERROR = [self::FIELD => 'O campo field contém conteúdo potencialmente malicioso!'];

    private function validate(array $data, array $rules): array
    {
        $validator = new Validator();
        $validator->set($data, $rules);

        return $validator->getErros();
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function ruleFormatProvider(): array
    {
        return [
            'json' => ['{"required":true,"noInjection":true}'],
            'optional pipe' => [self::OPTIONAL_RULE],
            'required pipe' => ['required|noInjection'],
            'single rule' => ['noInjection'],
            'type' => ['type:noInjection'],
        ];
    }

    #[DataProvider('ruleFormatProvider')]
    public function testReportsDefaultMessageInEveryRuleFormat(string $rule): void
    {
        $errors = $this->validate([self::FIELD => self::INJECTION], [self::FIELD => $rule]);

        self::assertSame(self::DEFAULT_ERROR, $errors);
    }

    #[DataProvider('ruleFormatProvider')]
    public function testReportsInjectionHiddenByTagRemoval(string $rule): void
    {
        $errors = $this->validate([self::FIELD => self::HIDDEN_INJECTION], [self::FIELD => $rule]);

        self::assertSame(self::DEFAULT_ERROR, $errors);
    }

    #[DataProvider('ruleFormatProvider')]
    public function testAcceptsLegitimateText(string $rule): void
    {
        self::assertSame([], $this->validate([self::FIELD => "Olho d'Água -- <b>centro</b>"], [self::FIELD => $rule]));
    }

    public function testReportsHiddenInjectionWhenSanitizedValueIsEmpty(): void
    {
        $errors = $this->validate([self::FIELD => "<x' OR 1=1 --"], [self::FIELD => self::OPTIONAL_RULE]);

        self::assertSame(self::DEFAULT_ERROR, $errors);
    }

    public function testHiddenInjectionUsesCustomMessage(): void
    {
        $errors = $this->validate(
            [self::FIELD => self::HIDDEN_INJECTION],
            [self::FIELD => 'optional|noInjection,' . self::CUSTOM_MESSAGE],
        );

        self::assertSame([self::FIELD => self::CUSTOM_MESSAGE], $errors);
    }

    public function testHiddenInjectionKeepsPreviousError(): void
    {
        $errors = $this->validate([self::FIELD => self::HIDDEN_INJECTION], [self::FIELD => 'min:5|noInjection']);

        self::assertSame([self::FIELD => 'O campo field precisa conter no mínimo 5 caracteres!'], $errors);
    }

    public function testReportsHiddenInjectionInNestedField(): void
    {
        $errors = $this->validate(
            ['parent' => [self::FIELD => self::HIDDEN_INJECTION]],
            ['parent' => [self::FIELD => self::OPTIONAL_RULE]],
        );

        self::assertSame(self::DEFAULT_ERROR, $errors);
    }

    public function testReportsHiddenInjectionInNestedJsonText(): void
    {
        $errors = $this->validate(
            ['parent' => json_encode([self::FIELD => self::HIDDEN_INJECTION], JSON_THROW_ON_ERROR)],
            ['parent' => [self::FIELD => self::OPTIONAL_RULE]],
        );

        self::assertSame(self::DEFAULT_ERROR, $errors);
    }

    public function testReportsHiddenInjectionInListOfRecords(): void
    {
        $errors = $this->validate(
            [[self::FIELD => 'ok'], [self::FIELD => self::HIDDEN_INJECTION]],
            [self::FIELD => self::OPTIONAL_RULE],
        );

        self::assertSame(self::DEFAULT_ERROR, $errors);
    }

    public function testReportsInjectionReplacedByKeyWithSpaces(): void
    {
        $errors = $this->validate(
            [self::FIELD => self::INJECTION, self::FIELD . ' ' => 'ok'],
            [self::FIELD => self::OPTIONAL_RULE],
        );

        self::assertSame(self::DEFAULT_ERROR, $errors);
    }

    public function testOnlyFieldsWithTheRuleAreChecked(): void
    {
        $errors = $this->validate(
            [self::FIELD => 'ok', 'other' => self::HIDDEN_INJECTION],
            [self::FIELD => 'noInjection', 'other' => 'required|max:100'],
        );

        self::assertSame([], $errors);
    }

    /**
     * @return array<string, array{0: mixed}>
     */
    public static function ignoredValueProvider(): array
    {
        return [
            'empty' => [''],
            'integer' => [10],
            'null' => [null],
        ];
    }

    #[DataProvider('ignoredValueProvider')]
    public function testAcceptsValuesWithoutText(mixed $value): void
    {
        self::assertSame([], $this->validate([self::FIELD => $value], [self::FIELD => self::OPTIONAL_RULE]));
    }

    public function testMissingOptionalFieldIsAccepted(): void
    {
        self::assertSame([], $this->validate(['other' => 'x'], [self::FIELD => self::OPTIONAL_RULE]));
    }

    public function testMissingRequiredFieldKeepsMissingMessage(): void
    {
        self::assertSame(
            [self::FIELD => 'O campo obrigatório field não foi encontrado nos dados de entrada!'],
            $this->validate(['other' => 'x'], [self::FIELD => 'required|noInjection']),
        );
    }

    public function testArrayValueIsRejectedAsInvalidType(): void
    {
        self::assertSame(
            [self::FIELD => 'O campo field contém um valor de tipo inválido!'],
            $this->validate([self::FIELD => ['a' => 'b']], [self::FIELD => 'noInjection']),
        );
    }
}
