<?php

declare(strict_types=1);

namespace Drupal\path_guardian\Logger;

/**
 * Interface for the Path Guardian activity logging service.
 *
 * Records events (suspicious requests, bans, unbans) in the
 * path_guardian_log table for the admin activity report.
 */
interface ActivityLoggerInterface {

  /**
   * Logs a suspicious request detected by the middleware.
   *
   * @param string $ip
   *   The source IP address.
   * @param string $path
   *   The requested HTTP path.
   * @param string|null $pattern
   *   The pattern that matched.
   * @param string|null $userAgent
   *   The User-Agent header of the request.
   */
  public function logSuspicious(string $ip, string $path, ?string $pattern = NULL, ?string $userAgent = NULL): void;

  /**
   * Logs an automatic ban event.
   *
   * @param string $ip
   *   The banned IP address.
   * @param string $path
   *   The last path that triggered the ban.
   * @param string|null $pattern
   *   The pattern that matched.
   */
  public function logBan(string $ip, string $path, ?string $pattern = NULL): void;

  /**
   * Logs an unban event.
   *
   * @param string $ip
   *   The unbanned IP address.
   */
  public function logUnban(string $ip): void;

  /**
   * Logs a manual ban (via Drush or admin UI).
   *
   * @param string $ip
   *   The banned IP address.
   * @param string $source
   *   The source of the ban ('drush' or 'admin').
   */
  public function logManualBan(string $ip, string $source = 'admin'): void;

  /**
   * Returns paginated events for the activity report.
   *
   * @param int $limit
   *   Number of events per page.
   * @param array<string, mixed> $filters
   *   Optional filters: 'ip', 'event_type', 'date_from', 'date_to'.
   *
   * @return array{rows: array<int, array<string, mixed>>, total: int}
   *   Array with event rows and total count for pagination.
   */
  public function getEvents(int $limit = 50, array $filters = []): array;

  /**
   * Returns aggregated statistics.
   *
   * @return array{
   *   total_events: int,
   *     today: int,
   *     this_week: int,
   *     this_month: int,
   *     by_type: array<string, int>,
   *   }
   *   Aggregated statistics array.
   */
  public function getStatistics(): array;

  /**
   * Deletes specific log entries by their IDs.
   *
   * @param array<int> $lids
   *   Array of log entry IDs to delete.
   *
   * @return int
   *   Number of entries deleted.
   */
  public function deleteEvents(array $lids): int;

  /**
   * Deletes all log entries.
   *
   * @return int
   *   Number of entries deleted.
   */
  public function deleteAll(): int;

  /**
   * Deletes log entries older than the given max age.
   *
   * @param int $maxAge
   *   Maximum age in seconds (default: 2592000 = 30 days).
   *
   * @return int
   *   Number of entries deleted.
   */
  public function cleanup(int $maxAge = 2592000): int;

}
