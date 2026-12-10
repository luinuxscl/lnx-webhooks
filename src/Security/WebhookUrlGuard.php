<?php

namespace Luinuxscl\LnxWebhooks\Security;

/**
 * The SSRF guard every webhook send must pass.
 *
 * Destinations must be `https://` — `http://` is only tolerated in the local
 * environment — and a host that resolves to a private, loopback, link-local or
 * reserved address is rejected unless `lnx-webhooks.allow_private` is set for
 * installations delivering to their own network. The check runs before every
 * send: a URL validated on save can still repoint at an internal address
 * through a later DNS change.
 */
class WebhookUrlGuard
{
    /**
     * Validate a destination URL; reject it by throwing.
     *
     * Returns the cURL options that pin the connection to the addresses that
     * were just validated, so the HTTP client cannot resolve the name again
     * and land on a different (DNS rebinding) address. The list is empty when
     * there is nothing to pin: an IP literal, or `allow_private` set.
     *
     * @return array<int, mixed>
     *
     * @throws WebhookUrlRejected
     */
    public function ensure(string $url): array
    {
        $scheme = parse_url($url, PHP_URL_SCHEME);
        $host = parse_url($url, PHP_URL_HOST);

        if (! is_string($scheme) || ! is_string($host) || $host === '') {
            throw new WebhookUrlRejected("The webhook URL is not valid: {$url}");
        }

        if ($scheme === 'http') {
            if (! app()->environment('local')) {
                throw new WebhookUrlRejected('Plain http webhook destinations are only allowed in the local environment.');
            }
        } elseif ($scheme !== 'https') {
            throw new WebhookUrlRejected("Webhook destinations must be https, got '{$scheme}'.");
        }

        if ((bool) config('lnx-webhooks.allow_private')) {
            // The instance opted out of the destination checks to deliver to
            // its own network: hostnames there may not resolve publicly
            // either, so the whole destination check is skipped.
            return [];
        }

        $addresses = $this->resolve($host);

        foreach ($addresses as $ip) {
            if ($this->isPrivate($ip)) {
                throw new WebhookUrlRejected("Webhook destination {$host} resolves to the private address {$ip}.");
            }
        }

        if (filter_var(trim($host, '[]'), FILTER_VALIDATE_IP) !== false) {
            return [];
        }

        $port = parse_url($url, PHP_URL_PORT);
        $port = is_int($port) ? $port : ($scheme === 'http' ? 80 : 443);

        $pinned = implode(',', array_map(
            fn (string $ip): string => str_contains($ip, ':') ? "[{$ip}]" : $ip,
            $addresses
        ));

        return [CURLOPT_RESOLVE => ["{$host}:{$port}:{$pinned}"]];
    }

    /**
     * Resolve a hostname to all its address literals, IPv4 (A) and IPv6
     * (AAAA). An IP literal, bracketed IPv6 included, is checked as is.
     *
     * @return list<string>
     *
     * @throws WebhookUrlRejected
     */
    protected function resolve(string $host): array
    {
        $literal = trim($host, '[]');

        if (filter_var($literal, FILTER_VALIDATE_IP) !== false) {
            return [$literal];
        }

        $addresses = @gethostbynamel($host) ?: [];
        $records = @dns_get_record($host, DNS_AAAA) ?: [];

        foreach ($records as $record) {
            if (isset($record['ipv6']) && is_string($record['ipv6'])) {
                $addresses[] = $record['ipv6'];
            }
        }

        if ($addresses === []) {
            throw new WebhookUrlRejected("Webhook destination {$host} does not resolve.");
        }

        return array_values(array_unique($addresses));
    }

    /**
     * Whether an address is private, loopback, link-local, reserved,
     * multicast or otherwise not a public unicast destination.
     */
    private function isPrivate(string $ip): bool
    {
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
            return true; // invalid, private (10/8, 172.16/12, 192.168/16, fc00::/7) or reserved (0/8, 127/8, 169.254/16, 240/4, ::1, ::, fe80::/10, ::ffff:0:0/96)
        }

        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
            [$first, $second, $third] = array_map('intval', explode('.', $ip));

            return ($first === 100 && $second >= 64 && $second <= 127) // 100.64/10 shared CGNAT
                || ($first === 192 && $second === 0 && $third === 0)    // 192.0.0/24 IETF protocol assignments
                || ($first === 198 && ($second === 18 || $second === 19)) // 198.18/15 benchmarking
                || ($first >= 224);                                     // multicast and above
        }

        $packed = (string) inet_pton($ip);
        $firstByte = ord($packed[0]);

        return $firstByte === 0xFF                                      // ff00::/8 multicast
            || str_starts_with($packed, "\x00\x64\xff\x9b")            // 64:ff9b::/96 NAT64
            || str_starts_with($packed, "\x20\x02");                    // 2002::/16 6to4
    }
}
