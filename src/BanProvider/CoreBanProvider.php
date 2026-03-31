<?php

declare(strict_types=1);

namespace Drupal\path_guardian\BanProvider;

use Drupal\ban\BanIpManagerInterface;

/**
 * Ban provider that delegates to Drupal core's Ban module.
 *
 * Note: The Ban module is deprecated in Drupal 11 and will be moved to contrib.
 */
class CoreBanProvider implements BanProviderInterface {

  /**
   * Constructs a CoreBanProvider.
   *
   * @param \Drupal\ban\BanIpManagerInterface $banIpManager
   *   The core ban IP manager.
   */
  public function __construct(
    protected readonly BanIpManagerInterface $banIpManager,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function isBanned(string $ip): bool {
    return $this->banIpManager->isBanned($ip);
  }

  /**
   * {@inheritdoc}
   */
  public function banIp(string $ip, ?string $reason = NULL, ?int $expires = NULL): void {
    $this->banIpManager->banIp($ip);
  }

  /**
   * {@inheritdoc}
   */
  public function unbanIp(string $ip): void {
    $this->banIpManager->unbanIp($ip);
  }

  /**
   * {@inheritdoc}
   */
  public function findAll(): array {
    $results = [];
    $rows = $this->banIpManager->findAll();
    foreach ($rows as $row) {
      $results[] = [
        'ip' => $row->ip,
        'reason' => NULL,
        'created' => 0,
        'expires' => NULL,
      ];
    }
    return $results;
  }

  /**
   * {@inheritdoc}
   */
  public function isAvailable(): bool {
    return TRUE;
  }

}
