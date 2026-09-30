<?php

namespace App\Domain\Project;

use App\Domain\Sequence\Exceptions\UnparsableOrigin;
use Stringable;

/**
 * The project key a repository origin normalizes to: `host/path`, lower case, with scheme, user,
 * port and `.git` removed (FR-008). A key is itself a valid input and maps to itself (FR-008a),
 * so clients may send either the origin or a key they stored earlier.
 */
final readonly class ProjectKey implements Stringable
{
    private const SCHEMES = ['ssh', 'git', 'http', 'https', 'git+ssh', 'ssh+git'];

    private const HOST = '/^[a-z0-9](?:[a-z0-9-]*[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9-]*[a-z0-9])?)*$/';

    private const SEGMENT = '/^[\p{L}\p{N}._~-]+$/u';

    private const MAX_LENGTH = 255;

    private function __construct(public string $value) {}

    /**
     * @throws UnparsableOrigin
     */
    public static function fromOrigin(string $origin): self
    {
        $input = trim($origin);

        if ($input === '') {
            throw UnparsableOrigin::because($origin, 'empty string');
        }

        [$host, $path] = self::split($origin, $input);

        $host = strtolower($host);
        if ($host === '') {
            throw UnparsableOrigin::because($origin, 'no host');
        }
        if (preg_match(self::HOST, $host) !== 1) {
            throw UnparsableOrigin::because($origin, "invalid host \"{$host}\"");
        }

        $key = $host.'/'.implode('/', self::segments($origin, $path));
        // projects.key holds 255 characters; a longer key would fail the insert instead of being refused here.
        if (mb_strlen($key) > self::MAX_LENGTH) {
            throw UnparsableOrigin::because($origin, 'the key is longer than '.self::MAX_LENGTH.' characters');
        }

        return new self($key);
    }

    public function __toString(): string
    {
        return $this->value;
    }

    /**
     * @return array{string, string} host with user and port removed, and the raw path
     */
    private static function split(string $origin, string $input): array
    {
        if (preg_match('~^([a-z][a-z0-9+.-]*)://(.*)$~i', $input, $url) === 1) {
            $scheme = strtolower($url[1]);
            if (! in_array($scheme, self::SCHEMES, true)) {
                throw UnparsableOrigin::because($origin, "scheme \"{$scheme}\" is not supported");
            }

            [$authority, $path] = array_pad(explode('/', $url[2], 2), 2, '');
            $at = strrpos($authority, '@');
            $hostAndPort = $at === false ? $authority : substr($authority, $at + 1);

            return [preg_replace('/:\d*$/', '', $hostAndPort) ?? $hostAndPort, $path];
        }

        // git's own rule: a colon before the first slash makes it scp syntax, `[user@]host:path`, with no port.
        if (preg_match('~^(?:[^@/]+@)?([^/:]+):(.*)$~', $input, $scp) === 1) {
            return [$scp[1], $scp[2]];
        }

        return array_pad(explode('/', $input, 2), 2, '');
    }

    /**
     * @return non-empty-list<string>
     */
    private static function segments(string $origin, string $path): array
    {
        $segments = array_values(array_filter(
            explode('/', mb_strtolower($path, 'UTF-8')),
            static fn (string $segment): bool => $segment !== '',
        ));

        if ($segments !== []) {
            $last = array_key_last($segments);
            $segments[$last] = preg_replace('/\.git$/', '', $segments[$last]) ?? $segments[$last];
        }

        if ($segments === [] || end($segments) === '') {
            throw UnparsableOrigin::because($origin, 'no repository path');
        }

        foreach ($segments as $segment) {
            if ($segment === '.' || $segment === '..' || preg_match(self::SEGMENT, $segment) !== 1) {
                throw UnparsableOrigin::because($origin, "invalid path segment \"{$segment}\"");
            }
        }

        return $segments;
    }
}
