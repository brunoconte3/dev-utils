<?php

declare(strict_types=1);

namespace DevUtils\Test;

use DevUtils\conf\Conf;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

class ConfTest extends TestCase
{
    private const ALLOWED_HOST = 'dev-utils.local';
    private const HOST_WITH_PORT = 'dev-utils.local:8080';

    private mixed $httpHost = null;
    private mixed $requestUri = null;

    protected function setUp(): void
    {
        $this->httpHost = $_SERVER['HTTP_HOST'] ?? null;
        $this->requestUri = $_SERVER['REQUEST_URI'] ?? null;
    }

    protected function tearDown(): void
    {
        unset($_SERVER['HTTP_HOST'], $_SERVER['REQUEST_URI']);

        if ($this->httpHost !== null) {
            $_SERVER['HTTP_HOST'] = $this->httpHost;
        }
        if ($this->requestUri === null) {
            return;
        }

        $_SERVER['REQUEST_URI'] = $this->requestUri;
    }

    public function testHostReturnsHttpHostWithPort(): void
    {
        $_SERVER['HTTP_HOST'] = self::HOST_WITH_PORT;

        self::assertSame(self::HOST_WITH_PORT, Conf::host());
    }

    public function testHostRemovesCharactersInvalidInUrl(): void
    {
        $_SERVER['HTTP_HOST'] = "dev utils\n.local";

        self::assertSame('devutils.local', Conf::host());
    }

    public function testHostReturnsEmptyStringWhenHeaderIsAbsent(): void
    {
        unset($_SERVER['HTTP_HOST']);

        self::assertSame('', Conf::host());
    }

    public function testHostReturnsEmptyStringWhenHeaderIsNotAString(): void
    {
        $_SERVER['HTTP_HOST'] = ['dev-utils.local'];

        self::assertSame('', Conf::host());
    }

    public static function malformedHostProvider(): array
    {
        return [
            'credentials' => ['user@evil.example'],
            'fragment' => ['evil.example#'],
            'path' => ['evil.example/reset'],
            'port that is not a number' => ['dev-utils.local:abc'],
            'query' => ['evil.example?x=1'],
        ];
    }

    #[DataProvider('malformedHostProvider')]
    public function testHostRejectsMalformedValues(string $header): void
    {
        $_SERVER['HTTP_HOST'] = $header;

        self::assertSame('', Conf::host());
    }

    public function testHostAcceptsBracketedIpv6(): void
    {
        $_SERVER['HTTP_HOST'] = '[::1]:8080';

        self::assertSame('[::1]:8080', Conf::host());
    }

    public function testHostReturnsListedHostIgnoringCase(): void
    {
        $_SERVER['HTTP_HOST'] = 'Dev-Utils.Local';

        self::assertSame('Dev-Utils.Local', Conf::host([self::ALLOWED_HOST]));
    }

    public static function unlistedHostProvider(): array
    {
        return [
            'another domain' => ['evil.example'],
            'listed domain as prefix' => ['dev-utils.local.evil.example'],
            'listed domain with another port' => [self::HOST_WITH_PORT],
        ];
    }

    #[DataProvider('unlistedHostProvider')]
    public function testHostReturnsEmptyStringForUnlistedHost(string $header): void
    {
        $_SERVER['HTTP_HOST'] = $header;

        self::assertSame('', Conf::host([self::ALLOWED_HOST]));
    }

    #[RunInSeparateProcess]
    public function testConstructorLeavesUrlEmptyForUnlistedHost(): void
    {
        $_SERVER['HTTP_HOST'] = 'evil.example';
        $_SERVER['REQUEST_URI'] = '//evil.example/status';

        $conf = new Conf([self::ALLOWED_HOST]);

        self::assertInstanceOf(Conf::class, $conf);
        self::assertSame('', URL_HOST);
        self::assertSame('', URL);
    }

    public function testRequestUriKeepsPathAndQueryString(): void
    {
        $_SERVER['REQUEST_URI'] = '/api/users?page=1&limit=10';

        self::assertSame('/api/users?page=1&limit=10', Conf::requestUri());
    }

    public function testRequestUriReturnsEmptyStringWhenAbsent(): void
    {
        unset($_SERVER['REQUEST_URI']);

        self::assertSame('', Conf::requestUri());
    }

    public function testRequestUriReturnsEmptyStringWhenNotAString(): void
    {
        $_SERVER['REQUEST_URI'] = 10;

        self::assertSame('', Conf::requestUri());
    }

    public function testPathProjectPointsToRepositoryRoot(): void
    {
        self::assertSame(dirname(__DIR__), Conf::pathProject());
        self::assertDirectoryExists(Conf::pathProject() . DIRECTORY_SEPARATOR . 'conf');
    }

    public function testConstructorDefinesGlobalConstants(): void
    {
        $_SERVER['HTTP_HOST'] = 'dev-utils.local';
        $_SERVER['REQUEST_URI'] = '/status';

        $conf = new Conf();

        self::assertInstanceOf(Conf::class, $conf);
        self::assertSame('dev-utils.local', URL_HOST);
        self::assertSame('dev-utils.local/status', URL);
        self::assertSame(dirname(__DIR__), PATH_PROJECT);
    }

    public function testConstructorDoesNotRedefineExistingConstants(): void
    {
        $_SERVER['HTTP_HOST'] = 'dev-utils.local';
        $_SERVER['REQUEST_URI'] = '/status';
        $first = new Conf();

        $_SERVER['HTTP_HOST'] = 'outro-host.local';
        $_SERVER['REQUEST_URI'] = '/outro';
        $second = new Conf();

        self::assertNotSame($first, $second);
        self::assertSame('dev-utils.local', URL_HOST);
        self::assertSame('dev-utils.local/status', URL);
    }
}
