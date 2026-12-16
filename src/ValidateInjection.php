<?php

declare(strict_types=1);

namespace DevUtils;

class ValidateInjection
{
    private const array PATTERNS = [
        'catalogQuery' => '~\bselect\b[^;]{1,500}?'
            . '\bfrom (?:dual\b|(?:all|user|dba)_\w|g?v\$|sys\.|information_schema\b)~i',
        'concatenation' => '~\'[ )]*+\|\||\|\|[ (]*+(?:\'|select\b|[\w.$#]++\()~i',
        'databaseFunction' => '~\b(?:utl_(?:http|inaddr|file|smtp|tcp|url)|dbms_\w|ctxsys\.|httpuritype\b'
            . '|(?:extractvalue|sys_context|xmltype) ?\(|chr ?\( ?\d|(?:pg_)?sleep ?\( ?\d|waitfor delay\b)~i',
        'ddl' => '~\b(?:drop|truncate|alter|create(?: or replace)?) (?:table|user|package|procedure|function|view'
            . '|index|sequence|trigger|tablespace|database|schema|role|synonym|directory|session|system) \w~i',
        'delete' => '~\bdelete (?:from )?[\w.$#]++ where\b|\bdelete from [\w.$#]++ ?(?:;|--|$)~i',
        'execution' => '~\bexecute immediate\b|\bxp_\w|\bexec(?:ute)? (?:sp_|master\.)~i',
        'grant' => '~\bgrant (?:all|select|insert|update|delete|execute|dba|connect|resource)\b[^;]{0,200}?\bto \w~i',
        'insert' => '~\binsert into [\w.$#]++ ?(?:\(|values\b|select\b)~i',
        'numericCondition' => '~\b(?:or|and)[ (]++(?:not\b[ (]*+)?([\'"]?)\d++\1[ )]*+'
            . '(?:[=<>]|!=|like\b|between\b|in ?\()~i',
        'quotedClause' => '~\'[ )]*+(?:order by \d|group by\b|having\b)~i',
        'quotedCondition' => '~[\'"][ )]*+(?:or|and)\b[ (]*+(?:not\b[ (]*+)?'
            . '(?:[\w.$#]++\(|(?:exists|select|true|false)\b'
            . '|(?:\'[^\']*+\'|"[^"]*+"|[\w.$#+*/-]++)[ )]*+'
            . '(?:[=<>^]|!=|(?:not )?(?:like|between)\b|(?:not )?in ?\(|is (?:not )?null\b))~i',
        'sameOperandCondition' => '~\b(?:or|and)[ (]++([\'"]?)(\w++)\1 ?= ?\1\2\b~i',
        'subquery' => '~\([ (]*+select\b[^;]{1,500}?\bfrom\b~i',
        'tableQuery' => '~\bselect\b[^;]{1,500}?\bfrom [\w.$#]++(?: where\b| ?(?:--|;|\)|$))~i',
        'union' => '~union\b[ (]*+(?:(?:all|distinct)\b[ (]*+)?select\b~i',
        'update' => '~\bupdate [\w.$#]++ (?:\w++ )?set [\w.$#]++ ?=~i',
    ];
    private const string QUOTED_TERMINATOR = '~\'[ )]*+(?:;|--)~';
    private const array QUOTE_VARIANTS = ["\u{2019}" => "'", "\u{02BC}" => "'", "\u{FF07}" => "'", '\\' => ''];

    private static function normalize(string $text): ?string
    {
        return preg_replace('/[\s\x00]++/', ' ', strtr($text, self::QUOTE_VARIANTS));
    }

    private static function hasBlockComment(string $text): bool
    {
        $start = strpos($text, '/*');

        return $start !== false && strpos($text, '*/', $start + 2) !== false;
    }

    private static function hasUnbalancedTerminator(string $text): bool
    {
        return substr_count($text, "'") % 2 !== 0 && preg_match(self::QUOTED_TERMINATOR, $text) !== 0;
    }

    private static function matchesAnyPattern(string $text): bool
    {
        return array_any(self::PATTERNS, static fn(string $pattern): bool => preg_match($pattern, $text) !== 0);
    }

    public static function hasInjection(string $text): bool
    {
        $normalized = self::normalize($text);

        return $normalized === null
            || self::hasBlockComment($normalized)
            || self::hasUnbalancedTerminator($normalized)
            || self::matchesAnyPattern($normalized);
    }
}
