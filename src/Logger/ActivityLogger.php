<?php

declare(strict_types=1);

namespace Drupal\path_guardian\Logger;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Database\Connection;
use Drupal\Core\Pager\PagerManagerInterface;

/**
 * Activity logger service for Path Guardian.
 *
 * Inserts events into the path_guardian_log table.
 */
class ActivityLogger implements ActivityLoggerInterface {

  /**
   * The database table name.
   */
  protected const TABLE = 'path_guardian_log';

  /**
   * Constructs an ActivityLogger.
   *
   * @param \Drupal\Core\Database\Connection $database
   *   The database connection.
   * @param \Drupal\Component\Datetime\TimeInterface $time
   *   The time service.
   * @param \Drupal\Core\Pager\PagerManagerInterface $pagerManager
   *   The pager manager.
   */
  public function __construct(
    protected readonly Connection $database,
    protected readonly TimeInterface $time,
    protected readonly PagerManagerInterface $pagerManager,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function logSuspicious(string $ip, string $path, ?string $pattern = NULL, ?string $userAgent = NULL): void {
    $this->insertEvent('suspicious', $ip, $path, $pattern, $userAgent);
  }

  /**
   * {@inheritdoc}
   */
  public function logBan(string $ip, string $path, ?string $pattern = NULL): void {
    $this->insertEvent('ban', $ip, $path, $pattern);
  }

  /**
   * {@inheritdoc}
   */
  public function logUnban(string $ip): void {
    $this->insertEvent('unban', $ip, '');
  }

  /**
   * {@inheritdoc}
   */
  public function logManualBan(string $ip, string $source = 'admin'): void {
    $this->insertEvent('manual_ban', $ip, '', "Manual ban via $source");
  }

  /**
   * {@inheritdoc}
   */
  public function getEvents(int $limit = 50, array $filters = []): array {
    $query = $this->database->select(self::TABLE, 'l')
      ->fields('l')
      ->orderBy('created', 'DESC');

    $count_query = $this->database->select(self::TABLE, 'l')
      ->fields('l', ['lid']);

    // Apply filters.
    if (!empty($filters['ip'])) {
      $query->condition('ip', '%' . $this->database->escapeLike($filters['ip']) . '%', 'LIKE');
      $count_query->condition('ip', '%' . $this->database->escapeLike($filters['ip']) . '%', 'LIKE');
    }

    if (!empty($filters['event_type'])) {
      $query->condition('event_type', $filters['event_type']);
      $count_query->condition('event_type', $filters['event_type']);
    }

    if (!empty($filters['date_from'])) {
      $query->condition('created', (int) $filters['date_from'], '>=');
      $count_query->condition('created', (int) $filters['date_from'], '>=');
    }

    if (!empty($filters['date_to'])) {
      $query->condition('created', (int) $filters['date_to'], '<=');
      $count_query->condition('created', (int) $filters['date_to'], '<=');
    }

    $total = (int) $count_query->countQuery()->execute()->fetchField();

    // Set up pager.
    $this->pagerManager->createPager($total, $limit);
    $page = $this->pagerManager->getPager()->getCurrentPage();
    $query->range($page * $limit, $limit);

    $rows = [];
    $result = $query->execute();
    foreach ($result as $row) {
      $rows[] = [
        'lid' => (int) $row->lid,
        'ip' => $row->ip,
        'path' => $row->path,
        'pattern' => $row->pattern,
        'event_type' => $row->event_type,
        'user_agent' => $row->user_agent,
        'created' => (int) $row->created,
      ];
    }

    return [
      'rows' => $rows,
      'total' => $total,
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function getStatistics(): array {
    $now = $this->time->getRequestTime();
    $today_start = strtotime('today', $now);
    $week_start = strtotime('monday this week', $now);
    $month_start = strtotime('first day of this month', $now);

    $total = (int) $this->database->select(self::TABLE, 'l')
      ->countQuery()
      ->execute()
      ->fetchField();

    $today = (int) $this->database->select(self::TABLE, 'l')
      ->condition('created', $today_start, '>=')
      ->countQuery()
      ->execute()
      ->fetchField();

    $this_week = (int) $this->database->select(self::TABLE, 'l')
      ->condition('created', $week_start, '>=')
      ->countQuery()
      ->execute()
      ->fetchField();

    $this_month = (int) $this->database->select(self::TABLE, 'l')
      ->condition('created', $month_start, '>=')
      ->countQuery()
      ->execute()
      ->fetchField();

    // Count by event type.
    $by_type = [];
    $type_query = $this->database->select(self::TABLE, 'l')
      ->fields('l', ['event_type'])
      ->groupBy('event_type');
    $type_query->addExpression('COUNT(*)', 'count');
    $type_result = $type_query->execute();

    foreach ($type_result as $row) {
      $by_type[$row->event_type] = (int) $row->count;
    }

    return [
      'total_events' => $total,
      'today' => $today,
      'this_week' => $this_week,
      'this_month' => $this_month,
      'by_type' => $by_type,
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function deleteEvents(array $lids): int {
    if (empty($lids)) {
      return 0;
    }

    return (int) $this->database->delete(self::TABLE)
      ->condition('lid', $lids, 'IN')
      ->execute();
  }

  /**
   * {@inheritdoc}
   */
  public function deleteAll(): int {
    return (int) $this->database->truncate(self::TABLE)->execute();
  }

  /**
   * {@inheritdoc}
   */
  public function cleanup(int $maxAge = 2592000): int {
    $cutoff = $this->time->getRequestTime() - $maxAge;

    return (int) $this->database->delete(self::TABLE)
      ->condition('created', $cutoff, '<')
      ->execute();
  }

  /**
   * Inserts an event into the log table.
   *
   * @param string $eventType
   *   The event type.
   * @param string $ip
   *   The IP address.
   * @param string $path
   *   The requested path.
   * @param string|null $pattern
   *   The matched pattern.
   * @param string|null $userAgent
   *   The User-Agent header.
   */
  protected function insertEvent(string $eventType, string $ip, string $path, ?string $pattern = NULL, ?string $userAgent = NULL): void {
    $this->database->insert(self::TABLE)
      ->fields([
        'ip' => $ip,
        'path' => mb_substr($path, 0, 2048),
        'pattern' => $pattern !== NULL ? mb_substr($pattern, 0, 255) : NULL,
        'event_type' => $eventType,
        'user_agent' => $userAgent !== NULL ? mb_substr($userAgent, 0, 512) : NULL,
        'created' => $this->time->getRequestTime(),
      ])
      ->execute();
  }

}
