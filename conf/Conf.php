<?php

declare(strict_types=1);

namespace DevUtils\conf;

final class Conf
{
    private const HOST_PATTERN = '/^(\[[0-9a-fA-F:.]+\]|[a-zA-Z0-9._-]+)(:\d{1,5})?$/D';

    public function __construct(array $allowedHosts = [])
    {
        $host = self::host($allowedHosts);
        $isRejected = $host === '' && $allowedHosts !== [];

        self::defineOnce('URL_HOST', $host);
        self::defineOnce('URL', $isRejected ? '' : $host . self::requestUri());
        self::defineOnce('PATH_PROJECT', self::pathProject());
    }

    private static function sanitizeUrl(mixed $value): string
    {
        return is_string($value) ? (string) filter_var($value, FILTER_SANITIZE_URL) : '';
    }

    private static function defineOnce(string $name, string $value): void
    {
        if (defined($name)) {
            return;
        }

        define($name, $value);
    }

    private static function isAllowedHost(string $host, array $allowedHosts): bool
    {
        foreach ($allowedHosts as $allowedHost) {
            if (is_string($allowedHost) && strcasecmp($allowedHost, $host) === 0) {
                return true;
            }
        }

        return false;
    }

    public static function host(array $allowedHosts = []): string
    {
        $host = self::sanitizeUrl($_SERVER['HTTP_HOST'] ?? null);
        if (preg_match(self::HOST_PATTERN, $host) !== 1) {
            return '';
        }

        return $allowedHosts === [] || self::isAllowedHost($host, $allowedHosts) ? $host : '';
    }

    public static function requestUri(): string
    {
        return self::sanitizeUrl($_SERVER['REQUEST_URI'] ?? null);
    }

    public static function pathProject(): string
    {
        return dirname(__DIR__);
    }
}
