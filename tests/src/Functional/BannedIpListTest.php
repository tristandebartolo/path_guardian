<?php

declare(strict_types=1);

namespace Drupal\Tests\path_guardian\Functional;

use Drupal\Tests\BrowserTestBase;

/**
 * Tests the banned IP list form with tableselect and bulk unban.
 *
 * @group path_guardian
 */
class BannedIpListTest extends BrowserTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['path_guardian'];

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * The ban provider service.
   *
   * @var \Drupal\path_guardian\BanProvider\BanProviderInterface
   */
  protected $banProvider;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->banProvider = \Drupal::service('path_guardian.ban_provider');
  }

  /**
   * Tests that the banned list page shows a tableselect with banned IPs.
   */
  public function testBannedListTableselect(): void {
    $this->banProvider->banIp('203.0.113.1', 'Automated scan');
    $this->banProvider->banIp('203.0.113.2', 'Manual ban');
    $this->banProvider->banIp('203.0.113.3', 'Brute force attempt');

    $admin = $this->drupalCreateUser(['manage path_guardian bans']);
    $this->drupalLogin($admin);

    $this->drupalGet('/admin/config/system/path-guardian/banned');
    $this->assertSession()->statusCodeEquals(200);

    // Verify summary count.
    $this->assertSession()->pageTextContains('3 IP(s) currently banned');

    // Verify all IPs are listed.
    $this->assertSession()->pageTextContains('203.0.113.1');
    $this->assertSession()->pageTextContains('203.0.113.2');
    $this->assertSession()->pageTextContains('203.0.113.3');

    // Verify reasons.
    $this->assertSession()->pageTextContains('Automated scan');
    $this->assertSession()->pageTextContains('Manual ban');
    $this->assertSession()->pageTextContains('Brute force attempt');

    // Verify tableselect checkboxes exist.
    $this->assertSession()->fieldExists('banned[203.0.113.1]');
    $this->assertSession()->fieldExists('banned[203.0.113.2]');
    $this->assertSession()->fieldExists('banned[203.0.113.3]');

    // Verify the bulk unban button.
    $this->assertSession()->buttonExists('Unban selected');
  }

  /**
   * Tests bulk unban of multiple IPs.
   */
  public function testBulkUnban(): void {
    $this->banProvider->banIp('203.0.113.10', 'Scan 1');
    $this->banProvider->banIp('203.0.113.11', 'Scan 2');
    $this->banProvider->banIp('203.0.113.12', 'Scan 3');

    $admin = $this->drupalCreateUser(['manage path_guardian bans']);
    $this->drupalLogin($admin);

    $this->drupalGet('/admin/config/system/path-guardian/banned');

    // Select two IPs for bulk unban.
    $this->submitForm([
      'banned[203.0.113.10]' => '203.0.113.10',
      'banned[203.0.113.11]' => '203.0.113.11',
    ], 'Unban selected');

    // Verify success message.
    $this->assertSession()->pageTextContains('2 IPs have been unbanned');

    // Verify the two IPs are no longer banned.
    $this->assertFalse($this->banProvider->isBanned('203.0.113.10'));
    $this->assertFalse($this->banProvider->isBanned('203.0.113.11'));

    // Verify the third IP is still banned.
    $this->assertTrue($this->banProvider->isBanned('203.0.113.12'));

    // Verify updated count on page.
    $this->assertSession()->pageTextContains('1 IP(s) currently banned');
    $this->assertSession()->pageTextContains('203.0.113.12');
  }

  /**
   * Tests bulk unban of a single IP uses singular form.
   */
  public function testBulkUnbanSingle(): void {
    $this->banProvider->banIp('203.0.113.20', 'Scan');
    $this->banProvider->banIp('203.0.113.21', 'Scan');

    $admin = $this->drupalCreateUser(['manage path_guardian bans']);
    $this->drupalLogin($admin);

    $this->drupalGet('/admin/config/system/path-guardian/banned');

    $this->submitForm([
      'banned[203.0.113.20]' => '203.0.113.20',
    ], 'Unban selected');

    $this->assertSession()->pageTextContains('1 IP has been unbanned');
    $this->assertFalse($this->banProvider->isBanned('203.0.113.20'));
    $this->assertTrue($this->banProvider->isBanned('203.0.113.21'));
  }

  /**
   * Tests validation when no IPs are selected for bulk unban.
   */
  public function testBulkUnbanValidation(): void {
    $this->banProvider->banIp('203.0.113.30', 'Test');

    $admin = $this->drupalCreateUser(['manage path_guardian bans']);
    $this->drupalLogin($admin);

    $this->drupalGet('/admin/config/system/path-guardian/banned');

    // Submit without selecting any IP.
    $this->submitForm([], 'Unban selected');

    $this->assertSession()->pageTextContains('Please select at least one IP to unban');

    // IP should still be banned.
    $this->assertTrue($this->banProvider->isBanned('203.0.113.30'));
  }

  /**
   * Tests that the empty list shows appropriate message and no table.
   */
  public function testEmptyList(): void {
    $admin = $this->drupalCreateUser(['manage path_guardian bans']);
    $this->drupalLogin($admin);

    $this->drupalGet('/admin/config/system/path-guardian/banned');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->pageTextContains('0 IP(s) currently banned');
    $this->assertSession()->pageTextContains('No IPs are currently banned');

    // The bulk unban button should not be present on an empty list.
    $this->assertSession()->buttonNotExists('Unban selected');
  }

  /**
   * Tests that the operations column has an Unban link per row.
   */
  public function testOperationsUnbanLink(): void {
    $this->banProvider->banIp('203.0.113.50', 'Link test');

    $admin = $this->drupalCreateUser(['manage path_guardian bans']);
    $this->drupalLogin($admin);

    $this->drupalGet('/admin/config/system/path-guardian/banned');

    // The Unban operation link should point to the confirm form.
    $this->assertSession()->linkExists('Unban');
  }

  /**
   * Tests the reason column truncates long reasons.
   */
  public function testReasonTruncation(): void {
    $long_reason = str_repeat('A', 100);
    $this->banProvider->banIp('203.0.113.60', $long_reason);

    $admin = $this->drupalCreateUser(['manage path_guardian bans']);
    $this->drupalLogin($admin);

    $this->drupalGet('/admin/config/system/path-guardian/banned');

    // Should show truncated reason (80 chars + ...).
    $truncated = str_repeat('A', 80) . '...';
    $this->assertSession()->pageTextContains($truncated);

    // Full reason should NOT be on the page.
    $this->assertSession()->pageTextNotContains($long_reason);
  }

  /**
   * Tests that the settings form displays the status summary.
   */
  public function testSettingsSummaryBanner(): void {
    $this->banProvider->banIp('203.0.113.70', 'Summary test 1');
    $this->banProvider->banIp('203.0.113.71', 'Summary test 2');

    $admin = $this->drupalCreateUser(['administer path_guardian']);
    $this->drupalLogin($admin);

    $this->drupalGet('/admin/config/system/path-guardian');
    $this->assertSession()->statusCodeEquals(200);

    // Should display the banned count.
    $this->assertSession()->pageTextContains('2 IP(s) currently banned');
    // Should display the link to banned IPs.
    $this->assertSession()->pageTextContains('View banned IPs');
    // Should display pattern count.
    $this->assertSession()->pageTextContains('pattern(s) active');
    // Should display enabled status.
    $this->assertSession()->pageTextContains('Path Guardian is');
  }

  /**
   * Tests that the Expires column shows correct values.
   */
  public function testExpiresColumn(): void {
    $now = \Drupal::time()->getRequestTime();
    // One permanent ban.
    $this->banProvider->banIp('203.0.113.80', 'Permanent ban');
    // One timed ban.
    $this->banProvider->banIp('203.0.113.81', 'Timed ban', $now + 86400);

    $admin = $this->drupalCreateUser(['manage path_guardian bans']);
    $this->drupalLogin($admin);

    $this->drupalGet('/admin/config/system/path-guardian/banned');
    $this->assertSession()->pageTextContains('Permanent');
    // The expiring ban should show a date, not "Permanent".
    $this->assertSession()->pageTextContains('203.0.113.81');
  }

  /**
   * Tests that permission is enforced on the banned list page.
   */
  public function testAccessDeniedWithoutPermission(): void {
    $user = $this->drupalCreateUser(['view path_guardian reports']);
    $this->drupalLogin($user);

    $this->drupalGet('/admin/config/system/path-guardian/banned');
    $this->assertSession()->statusCodeEquals(403);
  }

}
