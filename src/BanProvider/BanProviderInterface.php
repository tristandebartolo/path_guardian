<?php

declare(strict_types=1);

namespace Drupal\path_guardian\BanProvider;

/**
 * Interface for ban providers.
 *
 * Abstracts the IP banning mechanism so that different backends can be used
 * (e.g. Drupal core Ban module, custom database table, AdvancedBan, etc.).
 */
interface BanProviderInterface {

  /**
   * Checks if an IP address is banned.
   *
   * @param string $ip
   *   The IP address to check.
   *
   * @return bool
   *   TRUE if the IP is banned.
   */
  public function isBanned(string $ip): bool;

  /**
   * Bans an IP address.
   *
   * @param string $ip
   *   The IP address to ban.
   * @param string|null $reason
   *   Optional reason for the ban.
   * @param int|null $expires
   *   Optional unix timestamp when ban expires. NULL = permanent.
   */
  public function banIp(string $ip, ?string $reason = NULL, ?int $expires = NULL): void;

  /**
   * Removes the ban on an IP address.
   *
   * @param string $ip
   *   The IP address to unban.
   */
  public function unbanIp(string $ip): void;

  /**
   * Returns all banned IP records.
   *
   * @return array<int, array{ip: string, reason: string|null, created: int, expires: int|null}>
   *   Array of banned IP records.
   */
  public function findAll(): array;

  /**
   * Checks if this ban provider is available and functional.
   *
   * @return bool
   *   TRUE if the provider can be used.
   */
  public function isAvailable(): bool;

}
