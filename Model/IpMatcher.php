<?php
declare(strict_types=1);

namespace Mconnect\GuestCartGuard\Model;

/**
 * Matches an IP address against exact addresses and CIDR ranges, IPv4 and IPv6.
 */
class IpMatcher
{
    /**
     * @param string[] $entries
     */
    public function matches(string $ip, array $entries): bool
    {
        if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
            return false;
        }
        $ipBin = inet_pton($ip);
        if ($ipBin === false) {
            return false;
        }
        foreach ($entries as $entry) {
            if ($this->matchesEntry($ipBin, $entry)) {
                return true;
            }
        }
        return false;
    }

    private function matchesEntry(string $ipBin, string $entry): bool
    {
        $bits = null;
        if (strpos($entry, '/') !== false) {
            $parts = explode('/', $entry, 2);
            $entry = $parts[0];
            if (!ctype_digit($parts[1])) {
                return false;
            }
            $bits = (int)$parts[1];
        }
        if (filter_var($entry, FILTER_VALIDATE_IP) === false) {
            return false;
        }
        $netBin = inet_pton($entry);
        if ($netBin === false || strlen($netBin) !== strlen($ipBin)) {
            return false;
        }
        $maxBits = strlen($netBin) * 8;
        if ($bits === null) {
            return $netBin === $ipBin;
        }
        if ($bits > $maxBits) {
            return false;
        }
        $fullBytes = intdiv($bits, 8);
        if ($fullBytes > 0 && substr($ipBin, 0, $fullBytes) !== substr($netBin, 0, $fullBytes)) {
            return false;
        }
        $remaining = $bits % 8;
        if ($remaining === 0) {
            return true;
        }
        $mask = (0xFF << (8 - $remaining)) & 0xFF;
        return (ord($ipBin[$fullBytes]) & $mask) === (ord($netBin[$fullBytes]) & $mask);
    }
}
