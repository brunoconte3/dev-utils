<?php

declare(strict_types=1);

namespace DevUtils\Test;

use DevUtils\ValidateInjection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ValidateInjectionTest extends TestCase
{
    private const int HOSTILE_LENGTH = 200000;
    private const float MAX_SECONDS = 3.0;

    /**
     * @return array<string, array{0: string}>
     */
    public static function injectionProvider(): array
    {
        return [
            'block comment as space' => ['1/**/OR/**/1=1'],
            'boolean literal' => ["' or true or 'a'='b"],
            'catalog query' => ['1 union select null from dual'],
            'char function' => ['chr(65)||chr(66)'],
            'concatenated subquery' => ["x' || (SELECT banner FROM v\$version) || '"],
            'create user' => ['create user x identified by y'],
            'delete with where' => ['delete usuarios where 1=1'],
            'double quote' => ['x" OR "1"="1'],
            'drop table' => ["x'; DROP TABLE clientes; --"],
            'escaped double quote' => ['x\" OR 1=1'],
            'escaped single quote' => ["x\\' OR 1=1"],
            'execute immediate' => ["BEGIN EXECUTE IMMEDIATE 'x'; END;"],
            'exists' => ["' OR NOT EXISTS (SELECT 1 FROM dual)"],
            'fullwidth quote' => ["x\u{FF07} OR 1=1"],
            'function in condition' => ["' and ascii(substr(user,1,1))>64"],
            'grant' => ['grant dba to scott'],
            'having' => ["' having 1=1"],
            'in list' => ["x' OR 1 IN (1)"],
            'insert' => ['insert into usuarios values (1)'],
            'is not null' => ["x' OR nome IS NOT NULL"],
            'like' => ["' or 'a' like 'a"],
            'line breaks' => ["a'\nUNION\r\n\tSELECT 1 FROM dual"],
            'many parentheses' => ["' OR ((((((((((1=1"],
            'null byte' => ["x'\0OR 1=1"],
            'numeric comparison' => ['1 OR 2>1'],
            'numeric tautology' => ['1 AND 1=1'],
            'oracle package' => ["' AND 1=dbms_pipe.receive_message('a',10)"],
            'order by position' => ["' order by 5"],
            'quoted terminator' => ["admin'--"],
            'same operand' => ['1 or x=x'],
            'select with where' => ['select senha from usuarios where id=1'],
            'stacked delete' => ['1; DELETE FROM contas'],
            'subquery' => ['(select user from tabela x)'],
            'typographic quote' => ["x\u{2019} OR 1=1"],
            'union without space' => ['1union all(select 1 from dual)'],
            'update' => ['update contas set saldo = 1'],
            'xp procedure' => ["exec xp_cmdshell 'dir'"],
        ];
    }

    #[DataProvider('injectionProvider')]
    public function testDetectsInjection(string $text): void
    {
        self::assertTrue(ValidateInjection::hasInjection($text));
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function legitimateProvider(): array
    {
        return [
            'apostrophe followed by or' => ["Hospital D'Or (Rio)"],
            'apostrophe in city' => ["Olho d'Água do Casado"],
            'apostrophe in name' => ["João D'Ávila"],
            'apostrophe with dashes' => ["Posto d'Oeste -- BR 376"],
            'apostrophe with semicolon' => ["Cond. Villa d'Itália; Bl. 2 -- Ap 3"],
            'brand select' => ['Select Comércio de Roupas'],
            'brand union' => ['Western Union'],
            'comparison text' => ['Copa 2026: BRA 2 > 1 ARG'],
            'double pipe' => ['A & B || C'],
            'email' => ['maria.silva+teste@gmail.com'],
            'empty' => [''],
            'english phrase' => ['Please select one from the list'],
            'equals sign' => ['R$ 50,00 = total'],
            'inches with semicolon' => ['TV 42"; cor preta'],
            'invalid utf-8' => ["Jo\xE3o"],
            'portuguese verbs' => ['Execute o serviço amanhã; declare o valor'],
            'quoted word with and' => ["Comprar item 'A' e 'B' and 'C'"],
            'quoted word with dashes' => ["O cliente disse 'ok' -- encerrado"],
            'quoted word with semicolon' => ["Loja 'Bom Preço'; filial 2"],
            'single equality' => ['1=1'],
            'slash and asterisk' => ['nota 10/10 * otimo */'],
            'street with dashes' => ['Rua XV -- casa dos fundos'],
            'typographic apostrophe' => ["D\u{2019}Ávila & Cia"],
            'url' => ['https://site.com/a?b=1&c=2'],
        ];
    }

    #[DataProvider('legitimateProvider')]
    public function testAcceptsLegitimateText(string $text): void
    {
        self::assertFalse(ValidateInjection::hasInjection($text));
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function hostileLengthProvider(): array
    {
        return [
            'comment openings' => ['/*'],
            'open conditions' => ["' or a"],
            'parentheses' => ["' or ("],
            'quotes' => ["'"],
            'selects' => ['( select '],
            'spaces' => [' '],
        ];
    }

    #[DataProvider('hostileLengthProvider')]
    public function testLongHostileTextIsEvaluatedQuickly(string $fragment): void
    {
        $text = str_repeat($fragment, intdiv(self::HOSTILE_LENGTH, strlen($fragment)));
        $start = microtime(true);

        ValidateInjection::hasInjection($text);

        self::assertLessThan(self::MAX_SECONDS, microtime(true) - $start);
    }
}
