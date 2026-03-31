<?php

declare(strict_types=1);

namespace Drupal\path_guardian\BanProvider;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Database\Connection;
use Drupal\path_guardian\Utility\IpUtils;

/**
 * Ban provider using the path_guardian_ban custom table.
 *
 * This provider is independent of the Drupal core Ban module and stores
 * banned IPs in its own dedicated table with reason, timestamp, and
 * expiration metadata. Supports CIDR range banning.
 */
class InternalBanProvider implements BanProviderInterface {

  /**
   * The database table name.
   */
  protected const TABLE = 'path_guardian_ban';

  /**
   * Constructs an InternalBanProvider.
   *
   * @param \Drupal\Core\Database\Connection $database
   *   The database connection.
   * @param \Drupal\Component\Datetime\TimeInterface $time
   *   The time service.
   */
  public function __construct(
    protected readonly Connection $database,
    protected readonly TimeInterface $time,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function isBanned(string $ip): bool {
    $now = $this->time->getRequestTime();

    // Check exact IP match with expiration filter.
    $exact = $this->database->select(self::TABLE, 'b')
      ->fields('b', ['iid'])
      ->condition('ip', $ip);
    $group = $exact->orConditionGroup()
      ->isNull('expires')
      ->condition('expires', $now, '>');
    $exact->condition($group);

    if ($exact->execute()->fetchField()) {
      return TRUE;
    }

    // Check CIDR ranges.
    $cidr_query = $this->database->select(self::TABLE, 'b')
      ->fields('b', ['ip'])
      ->condition('ip', '%/%', 'LIKE');
    $cidr_group = $cidr_query->orConditionGroup()
      ->isNull('expires')
      ->condition('expires', $now, '>');
    $cidr_query->condition($cidr_group);

    $cidrs = $cidr_query->execute()->fetchCol();
    foreach ($cidrs as $cidr) {
      if (IpUtils::matchesCidr($ip, $cidr)) {
        return TRUE;
      }
    }

    return FALSE;
  }

  /**
   * {@inheritdoc}
   */
  public function banIp(string $ip, ?string $reason = NULL, ?int $expires = NULL): void {
    $this->database->merge(self::TABLE)
      ->key('ip', $ip)
      ->fields([
        'ip' => $ip,
        'reason' => $reason,
        'created' => $this->time->getRequestTime(),
        'expires' => $expires,
      ])
      ->execute();
  }

  /**
   * {@inheritdoc}
   */
  public function unbanIp(string $ip): void {
    $this->database->delete(self::TABLE)
      ->condition('ip', $ip)
      ->execute();
  }

  /**
   * {@inheritdoc}
   */
  public function findAll(): array {
    $now = $this->time->getRequestTime();
    $results = [];

    $query = $this->database->select(self::TABLE, 'b')
      ->fields('b', ['ip', 'reason', 'created', 'expires'])
      ->orderBy('created', 'DESC');

    // Only return active bans.
    $group = $query->orConditionGroup()
      ->isNull('expires')
      ->condition('expires', $now, '>');
    $query->condition($group);

    $rows = $query->execute();
    foreach ($rows as $row) {
      $results[] = [
        'ip' => $row->ip,
        'reason' => $row->reason,
        'created' => (int) $row->created,
        'expires' => $row->expires !== NULL ? (int) $row->expires : NULL,
      ];
    }

    return $results;
  }

  /**
   * {@inheritdoc}
   */
  public function isAvailable(): bool {
    return $this->database->schema()->tableExists(self::TABLE);
  }

  /**
   * Removes expired bans from the database.
   *
   * @return int
   *   Number of expired bans removed.
   */
  public function cleanupExpired(): int {
    return (int) $this->database->delete(self::TABLE)
      ->isNotNull('expires')
      ->condition('expires', $this->time->getRequestTime(), '<=')
      ->execute();
  }

}
