<?php

declare(strict_types=1);

namespace Drupal\Tests\path_guardian\Functional;

use Drupal\Tests\BrowserTestBase;

/**
 * Tests the activity report form page.
 *
 * @group path_guardian
 */
class ActivityReportTest extends BrowserTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['path_guardian'];

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * The activity logger service.
   */
  protected $activityLogger;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->activityLogger = \Drupal::service('path_guardian.activity_logger');
  }

  /**
   * Tests that the activity report page is accessible with permission.
   */
  public function testActivityReportAccess(): void {
    $user = $this->drupalCreateUser(['view path_guardian reports']);
    $this->drupalLogin($user);

    $this->drupalGet('/admin/config/system/path-guardian/activity');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->pageTextContains('No activity recorded yet');
  }

  /**
   * Tests that the activity report is denied without permission.
   */
  public function testActivityReportAccessDenied(): void {
    $user = $this->drupalCreateUser(['manage path_guardian bans']);
    $this->drupalLogin($user);

    $this->drupalGet('/admin/config/system/path-guardian/activity');
    $this->assertSession()->statusCodeEquals(403);
  }

  /**
   * Tests that logged events appear in the report.
   */
  public function testEventsDisplayedInReport(): void {
    $this->activityLogger->logSuspicious(
      '203.0.113.1',
      '/wp-admin',
      'wp-admin',
      'TestBot/1.0',
    );
    $this->activityLogger->logBan(
      '203.0.113.1',
      '/wp-login.php',
      'wp-login',
    );

    $user = $this->drupalCreateUser(['view path_guardian reports']);
    $this->drupalLogin($user);

    $this->drupalGet('/admin/config/system/path-guardian/activity');
    $this->assertSession()->statusCodeEquals(200);

    $this->assertSession()->pageTextContains('203.0.113.1');
    $this->assertSession()->pageTextContains('/wp-admin');
    $this->assertSession()->pageTextContains('wp-admin');
    $this->assertSession()->pageTextContains('Suspicious');
    $this->assertSession()->pageTextContains('Ban');
  }

  /**
   * Tests the statistics summary banner.
   */
  public function testStatisticsSummary(): void {
    $this->activityLogger->logSuspicious('203.0.113.1', '/wp-admin', 'wp-admin');
    $this->activityLogger->logSuspicious('203.0.113.2', '/wp-login.php', 'wp-login');
    $this->activityLogger->logBan('203.0.113.1', '/wp-admin', 'wp-admin');

    \Drupal::state()->set('path_guardian.total_blocked', 42);
    \Drupal::state()->set('path_guardian.total_banned', 5);

    $user = $this->drupalCreateUser(['view path_guardian reports']);
    $this->drupalLogin($user);

    $this->drupalGet('/admin/config/system/path-guardian/activity');

    $this->assertSession()->pageTextContains('Log events: 3');
    $this->assertSession()->pageTextContains('Total blocked: 42');
    $this->assertSession()->pageTextContains('Total banned: 5');
  }

  /**
   * Tests IP filter in the report.
   */
  public function testIpFilter(): void {
    $this->activityLogger->logSuspicious('203.0.113.10', '/wp-admin', 'wp-admin');
    $this->activityLogger->logSuspicious('203.0.113.11', '/xmlrpc.php', 'xmlrpc');

    $user = $this->drupalCreateUser(['view path_guardian reports']);
    $this->drupalLogin($user);

    $this->drupalGet('/admin/config/system/path-guardian/activity', [
      'query' => ['ip' => '203.0.113.10'],
    ]);

    $this->assertSession()->pageTextContains('203.0.113.10');
    $this->assertSession()->pageTextNotContains('203.0.113.11');
  }

  /**
   * Tests event_type filter in the report.
   */
  public function testEventTypeFilter(): void {
    $this->activityLogger->logSuspicious('203.0.113.10', '/wp-admin', 'wp-admin');
    $this->activityLogger->logBan('203.0.113.10', '/wp-admin', 'wp-admin');

    $user = $this->drupalCreateUser(['view path_guardian reports']);
    $this->drupalLogin($user);

    $this->drupalGet('/admin/config/system/path-guardian/activity', [
      'query' => ['event_type' => 'ban'],
    ]);

    $this->assertSession()->pageTextContains('Ban');
    $this->assertSession()->pageTextContains('203.0.113.10');
  }

  /**
   * Tests the User-Agent truncation in the report.
   */
  public function testUserAgentTruncation(): void {
    $long_ua = str_repeat('Bot', 50);
    $this->activityLogger->logSuspicious(
      '203.0.113.1',
      '/wp-admin',
      'wp-admin',
      $long_ua,
    );

    $user = $this->drupalCreateUser(['view path_guardian reports']);
    $this->drupalLogin($user);

    $this->drupalGet('/admin/config/system/path-guardian/activity');

    $this->assertSession()->pageTextNotContains($long_ua);
    $truncated = mb_substr($long_ua, 0, 60) . '...';
    $this->assertSession()->pageTextContains($truncated);
  }

  /**
   * Tests bulk delete of selected log entries.
   */
  public function testBulkDeleteSelected(): void {
    $this->activityLogger->logSuspicious('203.0.113.10', '/wp-admin', 'wp-admin');
    $this->activityLogger->logSuspicious('203.0.113.11', '/xmlrpc.php', 'xmlrpc');
    $this->activityLogger->logSuspicious('203.0.113.12', '/.env', '.env');

    $user = $this->drupalCreateUser(['view path_guardian reports']);
    $this->drupalLogin($user);

    $this->drupalGet('/admin/config/system/path-guardian/activity');

    // Get the lids from the database.
    $lids = \Drupal::database()->select('path_guardian_log', 'l')
      ->fields('l', ['lid'])
      ->execute()
      ->fetchCol();

    // Select first two entries and apply delete.
    $this->submitForm([
      'events[' . $lids[0] . ']' => $lids[0],
      'events[' . $lids[1] . ']' => $lids[1],
    ], 'Apply');

    $this->assertSession()->pageTextContains('2 log entries deleted');

    // Verify only one entry remains.
    $remaining = \Drupal::database()->select('path_guardian_log', 'l')
      ->countQuery()
      ->execute()
      ->fetchField();
    $this->assertEquals(1, (int) $remaining);
  }

  /**
   * Tests clear all logs button.
   */
  public function testClearAllLogs(): void {
    $this->activityLogger->logSuspicious('203.0.113.10', '/wp-admin', 'wp-admin');
    $this->activityLogger->logSuspicious('203.0.113.11', '/xmlrpc.php', 'xmlrpc');

    $user = $this->drupalCreateUser(['view path_guardian reports']);
    $this->drupalLogin($user);

    $this->drupalGet('/admin/config/system/path-guardian/activity');
    $this->assertSession()->buttonExists('Clear all logs');

    $this->submitForm([], 'Clear all logs');

    $this->assertSession()->pageTextContains('log entries have been deleted');

    $remaining = \Drupal::database()->select('path_guardian_log', 'l')
      ->countQuery()
      ->execute()
      ->fetchField();
    $this->assertEquals(0, (int) $remaining);
  }

  /**
   * Tests that the form has sortable column headers.
   */
  public function testSortableColumns(): void {
    $this->activityLogger->logSuspicious('203.0.113.10', '/wp-admin', 'wp-admin');

    $user = $this->drupalCreateUser(['view path_guardian reports']);
    $this->drupalLogin($user);

    $this->drupalGet('/admin/config/system/path-guardian/activity');

    // The Date, IP, and Type columns should be sortable links.
    $this->assertSession()->linkExists('Date');
    $this->assertSession()->linkExists('IP');
    $this->assertSession()->linkExists('Type');
  }

}
