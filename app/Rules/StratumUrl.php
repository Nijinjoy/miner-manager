<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Accepts only stratum+tcp://host:port or stratum+ssl://host:port.
 *
 * Why not just str_starts_with()? Because "stratum+tcp://evil.com@x" or a
 * value with spaces/newlines would pass a prefix check. We parse the URL and
 * check every part.
 */
class StratumUrl implements ValidationRule
{
    private const SCHEMES = ['stratum+tcp', 'stratum+ssl'];

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $message = 'The :attribute must look like stratum+tcp://host:port or stratum+ssl://host:port.';

        if (! is_string($value) || strlen($value) > 255 || preg_match('/\s/', $value)) {
            $fail($message);

            return;
        }

        $parts = parse_url($value);

        if ($parts === false
            || ! in_array(strtolower($parts['scheme'] ?? ''), self::SCHEMES, true)
            || empty($parts['host'])
            || empty($parts['port'])
            || isset($parts['user']) || isset($parts['pass'])      // no credentials in URL
            || isset($parts['query']) || isset($parts['fragment'])
            || (isset($parts['path']) && $parts['path'] !== '' && $parts['path'] !== '/')
        ) {
            $fail($message);

            return;
        }

        $host = trim($parts['host'], '[]'); // allow [IPv6]
        $validHost = filter_var($host, FILTER_VALIDATE_IP) !== false
            || filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) !== false && str_contains($host, '.');

        if (! $validHost || $parts['port'] < 1 || $parts['port'] > 65535) {
            $fail($message);
        }
    }
}
