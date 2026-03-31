<?php

declare(strict_types=1);

namespace Drupal\Tests\path_guardian\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\path_guardian\Logger\ActivityLoggerInterface;

/**
 * Kernel tests for the ActivityLogger service.
 *
 * @group path_guardian
 */
class ActivityLoggerKernelTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['path_guardian'];

  /**
   * The activity logger service.
   */
  protected ActivityLoggerInterface $activityLogger;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installSchema('path_guardian', ['path_guardian_ban', 'path_guardian_log']);
    $this->installConfig(['path_guardian']);
    $this->activityLogger = \Drupal::service('path_guardian.activity_logger');
  }

  /**
   * Tests that the log table exists after install.
   */
  public function testLogTableExists(): void {
    $this->assertTrue(
      \Drupal::database()->schema()->tableExists('path_guardian_log'),
    );
  }

  /**
   * Tests logging a suspicious request.
   */
  public function testLogSuspicious(): void {
    $this->activityLogger->logSuspicious(
      '203.0.113.1',
      '/wp-admin',
      'wp-admin',
      'Mozilla/5.0',
    );

    $result = \Drupal::database()->select('path_guardian_log', 'l')
      ->fields('l')
      ->execute()
      ->fetchAll();

    $this->assertCount(1, $result);
    $this->assertEquals('203.0.113.1', $result[0]->ip);
    $this->assertEquals('/wp-admin', $result[0]->path);
    $this->assertEquals('wp-admin', $result[0]->pattern);
    $this->assertEquals('suspicious', $result[0]->event_type);
    $this->assertEquals('Mozilla/5.0', $result[0]->user_agent);
    $this->assertGreaterThan(0, (int) $result[0]->created);
  }

  /**
   * Tests logging a ban event.
   */
  public function testLogBan(): void {
    $this->activityLogger->logBan('203.0.113.2', '/wp-login.php', 'wp-login');

    $result = \Drupal::database()->select('path_guardian_log', 'l')
      ->fields('l')
      ->condition('event_type', 'ban')
      ->execute()
      ->fetchAll();

    $this->assertCount(1, $result);
    $this->assertEquals('203.0.113.2', $result[0]->ip);
    $this->assertEquals('ban', $result[0]->event_type);
  }

  /**
   * Tests logging an unban event.
   */
  public function testLogUnban(): void {
    $this->activityLogger->logUnban('203.0.113.3');

    $result = \Drupal::database()->select('path_guardian_log', 'l')
      ->fields('l')
      ->condition('event_type', 'unban')
      ->execute()
      ->fetchAll();

    $this->assertCount(1, $result);
    $this->assertEquals('203.0.113.3', $result[0]->ip);
    $this->assertEquals('unban', $result[0]->event_type);
    $this->assertEquals('', $result[0]->path);
  }

  /**
   * Tests logging a manual ban.
   */
  public function testLogManualBan(): void {
    $this->activityLogger->logManualBan('203.0.113.4', 'drush');

    $result = \Drupal::database()->select('path_guardian_log', 'l')
      ->fields('l')
      ->condition('event_type', 'manual_ban')
      ->execute()
      ->fetchAll();

    $this->assertCount(1, $result);
    $this->assertEquals('203.0.113.4', $result[0]->ip);
    $this->assertEquals('manual_ban', $result[0]->event_type);
    $this->assertStringContainsString('drush', $result[0]->pattern);
  }

  /**
   * Tests getEvents returns paginated results.
   */
  public function testGetEvents(): void {
    $this->activityLogger->logSuspicious('203.0.113.10', '/wp-admin', 'wp-admin');
    $this->activityLogger->logBan('203.0.113.10', '/wp-admin', 'wp-admin');
    $this->activityLogger->logSuspicious('203.0.113.11', '/xmlrpc.php', 'xmlrpc');

    $result = $this->activityLogger->getEvents(50);

    $this->assertEquals(3, $result['total']);
    $this->assertCount(3, $result['rows']);

    foreach ($result['rows'] as $row) {
      $this->assertArrayHasKey('lid', $row);
      $this->assertArrayHasKey('ip', $row);
      $this->assertArrayHasKey('event_type', $row);
    }
  }

  /**
   * Tests getEvents with IP filter.
   */
  public function testGetEventsFilterByIp(): void {
    $this->activityLogger->logSuspicious('203.0.113.10', '/wp-admin', 'wp-admin');
    $this->activityLogger->logSuspicious('203.0.113.11', '/xmlrpc.php', 'xmlrpc');

    $result = $this->activityLogger->getEvents(50, ['ip' => '203.0.113.10']);

    $this->assertEquals(1, $result['total']);
    $this->assertCount(1, $result['rows']);
    $this->assertEquals('203.0.113.10', $result['rows'][0]['ip']);
  }

  /**
   * Tests getEvents with event_type filter.
   */
  public function testGetEventsFilterByType(): void {
    $this->activityLogger->logSuspicious('203.0.113.10', '/wp-admin', 'wp-admin');
    $this->activityLogger->logBan('203.0.113.10', '/wp-admin', 'wp-admin');

    $result = $this->activityLogger->getEvents(50, ['event_type' => 'ban']);

    $this->assertEquals(1, $result['total']);
    $this->assertEquals('ban', $result['rows'][0]['event_type']);
  }

  /**
   * Tests getStatistics returns aggregated data.
   */
  public function testGetStatistics(): void {
    $this->activityLogger->logSuspicious('203.0.113.10', '/wp-admin', 'wp-admin');
    $this->activityLogger->logSuspicious('203.0.113.10', '/wp-login.php', 'wp-login');
    $this->activityLogger->logBan('203.0.113.10', '/wp-admin', 'wp-admin');
    $this->activityLogger->logUnban('203.0.113.10');

    $stats = $this->activityLogger->getStatistics();

    $this->assertEquals(4, $stats['total_events']);
    $this->assertGreaterThanOrEqual(4, $stats['today']);
    $this->assertArrayHasKey('by_type', $stats);
    $this->assertEquals(2, $stats['by_type']['suspicious']);
    $this->assertEquals(1, $stats['by_type']['ban']);
    $this->assertEquals(1, $stats['by_type']['unban']);
  }

  /**
   * Tests cleanup removes old entries.
   */
  public function testCleanup(): void {
    $this->activityLogger->logSuspicious('203.0.113.10', '/wp-admin', 'wp-admin');

    \Drupal::database()->update('path_guardian_log')
      ->fields(['created' => \Drupal::time()->getRequestTime() - 3600000])
      ->execute();

    $this->activityLogger->logSuspicious('203.0.113.11', '/xmlrpc.php', 'xmlrpc');

    $deleted = $this->activityLogger->cleanup(2592000);

    $this->assertEquals(1, $deleted);

    $remaining = \Drupal::database()->select('path_guardian_log', 'l')
      ->countQuery()
      ->execute()
      ->fetchField();

    $this->assertEquals(1, (int) $remaining);
  }

  /**
   * Tests deleteEvents removes specific log entries.
   */
  public function testDeleteEvents(): void {
    $this->activityLogger->logSuspicious('203.0.113.10', '/wp-admin', 'wp-admin');
    $this->activityLogger->logSuspicious('203.0.113.11', '/wp-login.php', 'wp-login');
    $this->activityLogger->logSuspicious('203.0.113.12', '/xmlrpc.php', 'xmlrpc');

    $rows = \Drupal::database()->select('path_guardian_log', 'l')
      ->fields('l', ['lid'])
      ->execute()
      ->fetchCol();

    // Delete first two.
    $deleted = $this->activityLogger->deleteEvents([(int) $rows[0], (int) $rows[1]]);
    $this->assertSame(2, $deleted);

    $remaining = \Drupal::database()->select('path_guardian_log', 'l')
      ->countQuery()
      ->execute()
      ->fetchField();
    $this->assertEquals(1, (int) $remaining);
  }

  /**
   * Tests deleteEvents with empty array returns 0.
   */
  public function testDeleteEventsEmpty(): void {
    $this->assertSame(0, $this->activityLogger->deleteEvents([]));
  }

  /**
   * Tests deleteAll removes all log entries.
   */
  public function testDeleteAll(): void {
    $this->activityLogger->logSuspicious('203.0.113.10', '/wp-admin', 'wp-admin');
    $this->activityLogger->logBan('203.0.113.10', '/wp-admin', 'wp-admin');
    $this->activityLogger->logSuspicious('203.0.113.11', '/xmlrpc.php', 'xmlrpc');

    $deleted = $this->activityLogger->deleteAll();
    // truncate returns 0 on some DBs, so just verify the table is empty.
    $remaining = \Drupal::database()->select('path_guardian_log', 'l')
      ->countQuery()
      ->execute()
      ->fetchField();
    $this->assertEquals(0, (int) $remaining);
  }

}
