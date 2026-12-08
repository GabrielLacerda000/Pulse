<?php

namespace App\Services;

use Closure;

/**
 * Guards requests to addresses typed in by a User, so they cannot be used to
 * reach this server or its private network (SSRF).
 */
class PublicUrlGuard
{
    /**
     * HTTPS, a domain name or dotted IPv4, an optional port and a plain path:
     * no credentials, query string or alternative address notations.
     */
    private const URL_PATTERN = '#^https://(?<host>(?:[a-z0-9-]+\.)+(?:[a-z]{2,}|xn--[a-z0-9-]+)|(?:\d{1,3}\.){3}\d{1,3})(?::(?<port>\d{1,5}))?(?:/[a-z0-9._~/-]*)?$#iD';

    /**
     * @param  (Closure(string): list<string>)|null  $resolver  host name to IPv4 addresses
     */
    public function __construct(private readonly ?Closure $resolver = null) {}

    /**
     * The CURLOPT_RESOLVE entry that pins a request to the addresses checked
     * here (so DNS cannot change in between), or null when the URL is not
     * allowed.
     */
    public function resolveEntry(string $url): ?string
    {
        if (preg_match(self::URL_PATTERN, $url, $parts) !== 1) {
            return null;
        }

        $host = $parts['host'];
        $addresses = filter_var($host, FILTER_VALIDATE_IP) !== false ? [$host] : $this->lookUp($host);

        if ($addresses === []) {
            return null;
        }

        foreach ($addresses as $address) {
            if (filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_GLOBAL_RANGE) === false) {
                return null;
            }
        }

        $port = ($parts['port'] ?? '') !== '' ? $parts['port'] : '443';

        return $host.':'.$port.':'.implode(',', $addresses);
    }

    /**
     * @return list<string>
     */
    private function lookUp(string $host): array
    {
        if ($this->resolver !== null) {
            return ($this->resolver)($host);
        }

        return gethostbynamel($host) ?: [];
    }
}
