<?php

declare(strict_types=1);

namespace Drupal\path_guardian\Utility;

/**
 * Static utility methods for IP address operations.
 */
final class IpUtils {

  /**
   * Checks if an IP matches a CIDR range or exact IP.
   *
   * @param string $ip
   *   The IP address to check.
   * @param string $cidr
   *   The CIDR notation (e.g. "192.168.1.0/24") or exact IP.
   *
   * @return bool
   *   TRUE if the IP is within the range.
   */
  public static function matchesCidr(string $ip, string $cidr): bool {
    // Exact match.
    if ($ip === $cidr) {
      return TRUE;
    }

    // CIDR notation.
    if (!str_contains($cidr, '/')) {
      return FALSE;
    }

    [$subnet, $bits] = explode('/', $cidr, 2);
    $bits = (int) $bits;

    // IPv4.
    $ipLong = ip2long($ip);
    $subnetLong = ip2long($subnet);

    if ($ipLong === FALSE || $subnetLong === FALSE) {
      return FALSE;
    }

    if ($bits < 0 || $bits > 32) {
      return FALSE;
    }

    $mask = -1 << (32 - $bits);
    return ($ipLong & $mask) === ($subnetLong & $mask);
  }

  /**
   * Validates an IP address or CIDR notation.
   *
   * @param string $input
   *   The input string to validate.
   *
   * @return bool
   *   TRUE if valid IP or CIDR.
   */
  public static function isValidIpOrCidr(string $input): bool {
    // Simple IP.
    if (filter_var($input, FILTER_VALIDATE_IP)) {
      return TRUE;
    }

    // CIDR notation.
    if (!str_contains($input, '/')) {
      return FALSE;
    }

    [$ip, $bits] = explode('/', $input, 2);

    if (!filter_var($ip, FILTER_VALIDATE_IP)) {
      return FALSE;
    }

    if (!ctype_digit($bits)) {
      return FALSE;
    }

    $bits = (int) $bits;

    // IPv4: 0-32, IPv6: 0-128.
    $max = filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) ? 32 : 128;
    return $bits >= 0 && $bits <= $max;
  }

}
