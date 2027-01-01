<?php

declare(strict_types=1);

namespace AlFalaq\GeomagneticKernel\Tests\Conformance\Support;

/**
 * Shared assertion and process-pipe helpers for conformance tests.
 */
final class ConformanceTestSupport
{
    private function __construct() {}

    /**
     * Sorted string keys of a decoded JSON payload.
     *
     * @param array<array-key, mixed> $payload Decoded payload.
     * @return list<string> Sorted keys.
     */
    public static function sortedKeys(array $payload): array
    {
        $keys = array_map(static fn(int|string $key): string => (string) $key, array_keys($payload));
        sort($keys);

        return $keys;
    }

    /**
     * Recursively find forbidden status/applicability/unavailable keys.
     *
     * @param array<array-key, mixed> $payload Decoded payload.
     * @return list<string> Forbidden keys found.
     */
    public static function findForbiddenKeys(array $payload): array
    {
        $forbidden = ['status', 'applicability_status', 'unavailable'];
        $found = [];

        foreach ($payload as $key => $value) {
            if (is_string($key) && in_array($key, $forbidden, true)) {
                $found[] = $key;
            }
            if (is_array($value)) {
                $found = array_merge($found, self::findForbiddenKeys($value));
            }
        }

        return $found;
    }

    /**
     * Drain stdout and stderr concurrently so a large write on one pipe cannot
     * stall the child while the other pipe is being read.
     *
     * @param resource $stdout Child stdout pipe.
     * @param resource $stderr Child stderr pipe.
     * @return array{stdout: string, stderr: string} Captured stream contents.
     */
    public static function drainStreams($stdout, $stderr): array
    {
        $captured = [1 => '', 2 => ''];
        $open = [1 => $stdout, 2 => $stderr];
        while ($open !== []) {
            $read = $open;
            $write = null;
            $except = null;
            if (stream_select($read, $write, $except, 1) === false) {
                foreach ($open as $stream) {
                    fclose($stream);
                }
                break;
            }
            foreach ($read as $stream) {
                $key = array_search($stream, $open, true);
                if ($key === false) {
                    continue;
                }
                $chunk = fread($stream, 8192);
                if ($chunk === false || $chunk === '') {
                    fclose($stream);
                    unset($open[$key]);
                    continue;
                }
                $captured[$key] .= $chunk;
            }
        }

        return ['stdout' => $captured[1], 'stderr' => $captured[2]];
    }
}
