<?php

declare(strict_types=1);

namespace DevUtils\Test;

use DevUtils\ValidateCpf;
use PHPUnit\Framework\TestCase;

final class ValidateCpfTest extends TestCase
{
    private const CPF_VALID_RAW = '11144477735';
    private const CPF_ROOT = '123456789';
    private const CPF_ROOT_LEADING_ZEROS = '001002003';

    private static function calculateVerificationDigits(string $cpfRoot): array
    {
        $firstDigitSum = 0;
        for ($position = 0, $multiplier = 10; $position < 9; $position++, $multiplier--) {
            $firstDigitSum += (int) $cpfRoot[$position] * $multiplier;
        }
        $firstRemainder = $firstDigitSum % 11;
        $firstVerificationDigit = $firstRemainder < 2 ? 0 : 11 - $firstRemainder;

        $secondDigitSum = 0;
        for ($position = 0, $multiplier = 11; $position < 9; $position++, $multiplier--) {
            $secondDigitSum += (int) $cpfRoot[$position] * $multiplier;
        }
        $secondDigitSum += $firstVerificationDigit * 2;
        $secondRemainder = $secondDigitSum % 11;
        $secondVerificationDigit = $secondRemainder < 2 ? 0 : 11 - $secondRemainder;

        return [$firstVerificationDigit, $secondVerificationDigit];
    }

    private static function generateRawCpf(string $cpfRoot): string
    {
        [$firstDigit, $secondDigit] = self::calculateVerificationDigits($cpfRoot);
        return $cpfRoot . (string) $firstDigit . (string) $secondDigit;
    }

    private static function formatCpfWithMask(string $rawCpf): string
    {
        return sprintf(
            '%s.%s.%s-%s',
            substr($rawCpf, 0, 3),
            substr($rawCpf, 3, 3),
            substr($rawCpf, 6, 3),
            substr($rawCpf, 9, 2),
        );
    }

    public function testValidNumericExamples(): void
    {
        self::assertTrue(ValidateCpf::validateCpf('257.877.760-89'));
        self::assertFalse(ValidateCpf::validateCpf('257.877.700-88'));
        self::assertTrue(ValidateCpf::validateCpf('111.444.777-35'));
        self::assertFalse(ValidateCpf::validateCpf('111.444.777-36'));
        self::assertTrue(ValidateCpf::validateCpf(self::CPF_VALID_RAW));
        self::assertFalse(ValidateCpf::validateCpf('11144477736'));
    }

    public function testRejectEmptyAndWhitespace(): void
    {
        self::assertFalse(ValidateCpf::validateCpf(''));
        self::assertFalse(ValidateCpf::validateCpf('   '));
    }

    public function testValidMaskedAndRaw(): void
    {
        $cpfRoots = [self::CPF_ROOT, '987654321', '111222333', '456789012'];

        foreach ($cpfRoots as $cpfRoot) {
            $rawCpf = self::generateRawCpf($cpfRoot);
            $maskedCpf = self::formatCpfWithMask($rawCpf);
            self::assertTrue(ValidateCpf::validateCpf($rawCpf));
            self::assertTrue(ValidateCpf::validateCpf($maskedCpf));
        }
    }

    public function testRejectWithWrongDv(): void
    {
        $cpfRoot = self::CPF_ROOT;
        $rawCpf = self::generateRawCpf($cpfRoot);
        $tamperedFirstDigit = substr($rawCpf, 0, 10) . ((int)$rawCpf[10] ^ 1);
        self::assertFalse(ValidateCpf::validateCpf($tamperedFirstDigit));

        $tamperedSecondDigit = substr($rawCpf, 0, 9) . ((int)$rawCpf[9] ^ 1) . $rawCpf[10];
        self::assertFalse(ValidateCpf::validateCpf($tamperedSecondDigit));
    }

    public function testAcceptMaskedFormat(): void
    {
        $cpfRoot = self::CPF_ROOT;
        $rawCpf = self::generateRawCpf($cpfRoot);
        $maskedCpf = self::formatCpfWithMask($rawCpf);

        self::assertTrue(ValidateCpf::validateCpf($rawCpf));
        self::assertTrue(ValidateCpf::validateCpf($maskedCpf));

        $cpfWithSpaces = '  ' . $maskedCpf . '  ';
        self::assertTrue(ValidateCpf::validateCpf(trim($cpfWithSpaces)));
    }

    public function testRejectWrongLengthAfterSanitize(): void
    {
        self::assertFalse(ValidateCpf::validateCpf('123.456'));
        self::assertFalse(ValidateCpf::validateCpf('123456789012'));
        self::assertFalse(ValidateCpf::validateCpf('12345678'));
    }

    public function testRejectNumericSequences(): void
    {
        self::assertFalse(ValidateCpf::validateCpf('000.000.000-00'));
        self::assertFalse(ValidateCpf::validateCpf('111.111.111-11'));
        self::assertFalse(ValidateCpf::validateCpf('222.222.222-22'));
        self::assertFalse(ValidateCpf::validateCpf('333.333.333-33'));
        self::assertFalse(ValidateCpf::validateCpf('444.444.444-44'));
        self::assertFalse(ValidateCpf::validateCpf('555.555.555-55'));
        self::assertFalse(ValidateCpf::validateCpf('666.666.666-66'));
        self::assertFalse(ValidateCpf::validateCpf('777.777.777-77'));
        self::assertFalse(ValidateCpf::validateCpf('888.888.888-88'));
        self::assertFalse(ValidateCpf::validateCpf('999.999.999-99'));
    }

    public function testRejectSequencesWithoutMask(): void
    {
        self::assertFalse(ValidateCpf::validateCpf('00000000000'));
        self::assertFalse(ValidateCpf::validateCpf('11111111111'));
        self::assertFalse(ValidateCpf::validateCpf('22222222222'));
        self::assertFalse(ValidateCpf::validateCpf('33333333333'));
        self::assertFalse(ValidateCpf::validateCpf('44444444444'));
        self::assertFalse(ValidateCpf::validateCpf('55555555555'));
        self::assertFalse(ValidateCpf::validateCpf('66666666666'));
        self::assertFalse(ValidateCpf::validateCpf('77777777777'));
        self::assertFalse(ValidateCpf::validateCpf('88888888888'));
        self::assertFalse(ValidateCpf::validateCpf('99999999999'));
    }

    public function testValidCpfsWithSpecialCases(): void
    {
        $validCpfList = [
            '12345678909',
            self::CPF_VALID_RAW,
            '25787776089',
        ];

        foreach ($validCpfList as $cpf) {
            self::assertTrue(ValidateCpf::validateCpf($cpf), "CPF $cpf deveria ser válido");
        }
    }

    public function testHandleLeadingZeros(): void
    {
        $cpfRoot = '012345678';
        $rawCpf = self::generateRawCpf($cpfRoot);
        $maskedCpf = self::formatCpfWithMask($rawCpf);

        self::assertTrue(ValidateCpf::validateCpf($rawCpf));
        self::assertTrue(ValidateCpf::validateCpf($maskedCpf));
    }

    public function testRejectInvalidFormats(): void
    {
        self::assertFalse(ValidateCpf::validateCpf('abc.def.ghi-jk'));
        self::assertFalse(ValidateCpf::validateCpf('###.###.###-##'));
        self::assertFalse(ValidateCpf::validateCpf('...---'));
    }

    public function testAcceptStandardFormats(): void
    {
        $cpfRoot = self::CPF_ROOT;
        $rawCpf = self::generateRawCpf($cpfRoot);

        self::assertTrue(ValidateCpf::validateCpf($rawCpf));

        $maskedCpf = self::formatCpfWithMask($rawCpf);
        self::assertTrue(ValidateCpf::validateCpf($maskedCpf));

        self::assertFalse(ValidateCpf::validateCpf(''));
    }

    public function testEdgeCases(): void
    {
        self::assertFalse(ValidateCpf::validateCpf('0'));
        self::assertFalse(ValidateCpf::validateCpf('123'));
        self::assertFalse(ValidateCpf::validateCpf('12345678901234567890'));
    }

    public function testValidCpfGeneratedByAlgorithm(): void
    {
        $testCpfRoots = [
            '100200300',
            '200300400',
            '300400500',
            '400500600',
            '500600700',
        ];

        foreach ($testCpfRoots as $cpfRoot) {
            $generatedCpf = self::generateRawCpf($cpfRoot);
            self::assertTrue(ValidateCpf::validateCpf($generatedCpf), "CPF gerado $generatedCpf deveria ser válido");

            $formattedCpf = self::formatCpfWithMask($generatedCpf);
            self::assertTrue(ValidateCpf::validateCpf($formattedCpf), "CPF mascarado $formattedCpf deveria ser válido");
        }
    }

    public function testCpfWithSpecialCharactersOnly(): void
    {
        self::assertFalse(ValidateCpf::validateCpf('...-'));
        self::assertFalse(ValidateCpf::validateCpf('@#$%^&*()'));
    }

    public function testCpfWithMixedValidAndInvalidChars(): void
    {
        $cpfRoot = self::CPF_ROOT;
        $rawCpf = self::generateRawCpf($cpfRoot);
        $cpfWithNoise = str_split($rawCpf);
        $noisyCpf = implode('@', $cpfWithNoise);
        self::assertTrue(ValidateCpf::validateCpf($noisyCpf));
    }

    public function testValidCpfWithOnlyNumbers(): void
    {
        self::assertTrue(ValidateCpf::validateCpf('52998224725'));
        self::assertTrue(ValidateCpf::validateCpf(self::CPF_VALID_RAW));
    }

    public function testValidCpfWithMask(): void
    {
        self::assertTrue(ValidateCpf::validateCpf('529.982.247-25'));
        self::assertTrue(ValidateCpf::validateCpf('111.444.777-35'));
    }

    public function testInvalidCpfWithWrongFirstDigit(): void
    {
        self::assertFalse(ValidateCpf::validateCpf('52998224715'));
        self::assertFalse(ValidateCpf::validateCpf('52998224735'));
    }

    public function testInvalidCpfWithWrongSecondDigit(): void
    {
        self::assertFalse(ValidateCpf::validateCpf('52998224726'));
        self::assertFalse(ValidateCpf::validateCpf('52998224724'));
    }

    public function testCpfTooLong(): void
    {
        self::assertFalse(ValidateCpf::validateCpf('123456789012'));
        self::assertFalse(ValidateCpf::validateCpf('1234567890123'));
    }

    public function testCpfWithOnlyLetters(): void
    {
        self::assertFalse(ValidateCpf::validateCpf('ABCDEFGHIJK'));
    }

    public function testCpfStartingWithZero(): void
    {
        $cpfRoot = self::CPF_ROOT_LEADING_ZEROS;
        $rawCpf = self::generateRawCpf($cpfRoot);
        self::assertTrue(ValidateCpf::validateCpf($rawCpf));
    }

    public function testShortInputIsPaddedWithLeadingZeros(): void
    {
        foreach ([self::CPF_ROOT_LEADING_ZEROS, '012345678', '000000012'] as $cpfRoot) {
            $rawCpf = self::generateRawCpf($cpfRoot);
            $withoutLeadingZeros = ltrim($rawCpf, '0');

            self::assertLessThan(11, strlen($withoutLeadingZeros));
            self::assertTrue(
                ValidateCpf::validateCpf($withoutLeadingZeros),
                "CPF $withoutLeadingZeros deveria ser completado com zeros à esquerda",
            );
        }
    }

    public function testShortInputWithMaskIsPaddedWithLeadingZeros(): void
    {
        $rawCpf = self::generateRawCpf(self::CPF_ROOT_LEADING_ZEROS);
        $maskedCpf = self::formatCpfWithMask($rawCpf);
        $maskedWithoutLeadingZeros = ltrim($maskedCpf, '0');

        self::assertTrue(ValidateCpf::validateCpf($maskedWithoutLeadingZeros));
    }

    public function testShortInputWithWrongDigitsIsRejectedAfterPadding(): void
    {
        $rawCpf = self::generateRawCpf(self::CPF_ROOT_LEADING_ZEROS);
        $tampered = ltrim(substr($rawCpf, 0, 10) . ((int) $rawCpf[10] ^ 1), '0');

        self::assertFalse(ValidateCpf::validateCpf($tampered));
    }

    public function testElevenDigitsWithMaskAndExtraDigitIsRejected(): void
    {
        self::assertFalse(ValidateCpf::validateCpf('111.444.777-355'));
        self::assertFalse(ValidateCpf::validateCpf('0' . self::CPF_VALID_RAW));
    }

    public function testSurroundingWhitespaceAndNonAsciiNoiseAreIgnored(): void
    {
        self::assertTrue(ValidateCpf::validateCpf('  111.444.777-35  '));
        self::assertTrue(ValidateCpf::validateCpf("111é444é777é35"));
        self::assertTrue(ValidateCpf::validateCpf("\t111444777\n35"));
    }

    public function testSequenceWithMaskNoiseIsRejected(): void
    {
        self::assertFalse(ValidateCpf::validateCpf(' 111 111 111 11 '));
        self::assertFalse(ValidateCpf::validateCpf('1'));
        self::assertFalse(ValidateCpf::validateCpf('00'));
    }
}
