<?php

declare(strict_types=1);

namespace Drupal\Tests\path_guardian\Functional;

use Drupal\Tests\BrowserTestBase;

/**
 * Tests permissions, navigation tabs, and ban/unban forms.
 *
 * @group path_guardian
 */
class PathGuardianNavigationTest extends BrowserTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['path_guardian'];

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * Tests that all routes are accessible with correct permissions.
   */
  public function testAllRoutesAccessible(): void {
    $admin = $this->drupalCreateUser([
      'administer path_guardian',
      'manage path_guardian bans',
      'view path_guardian reports',
    ]);
    $this->drupalLogin($admin);

    $this->drupalGet('/admin/config/system/path-guardian');
    $this->assertSession()->statusCodeEquals(200);

    $this->drupalGet('/admin/config/system/path-guardian/banned');
    $this->assertSession()->statusCodeEquals(200);

    $this->drupalGet('/admin/config/system/path-guardian/activity');
    $this->assertSession()->statusCodeEquals(200);

    $this->drupalGet('/admin/config/system/path-guardian/banned/add');
    $this->assertSession()->statusCodeEquals(200);
  }

  /**
   * Tests permission: manage path_guardian bans.
   */
  public function testManageBansPermission(): void {
    // User with only 'manage bans' can access banned list but not settings.
    $banManager = $this->drupalCreateUser(['manage path_guardian bans']);
    $this->drupalLogin($banManager);

    $this->drupalGet('/admin/config/system/path-guardian/banned');
    $this->assertSession()->statusCodeEquals(200);

    $this->drupalGet('/admin/config/system/path-guardian/banned/add');
    $this->assertSession()->statusCodeEquals(200);

    $this->drupalGet('/admin/config/system/path-guardian');
    $this->assertSession()->statusCodeEquals(403);
  }

  /**
   * Tests permission: view path_guardian reports.
   */
  public function testViewReportsPermission(): void {
    $reporter = $this->drupalCreateUser(['view path_guardian reports']);
    $this->drupalLogin($reporter);

    $this->drupalGet('/admin/config/system/path-guardian/activity');
    $this->assertSession()->statusCodeEquals(200);

    $this->drupalGet('/admin/config/system/path-guardian/banned');
    $this->assertSession()->statusCodeEquals(403);
  }

  /**
   * Tests anonymous user cannot access any path_guardian route.
   */
  public function testAnonymousAccess(): void {
    $this->drupalGet('/admin/config/system/path-guardian');
    $this->assertSession()->statusCodeEquals(403);

    $this->drupalGet('/admin/config/system/path-guardian/banned');
    $this->assertSession()->statusCodeEquals(403);

    $this->drupalGet('/admin/config/system/path-guardian/activity');
    $this->assertSession()->statusCodeEquals(403);
  }

  /**
   * Tests that the BanIpForm bans an IP successfully.
   */
  public function testBanIpForm(): void {
    $admin = $this->drupalCreateUser(['manage path_guardian bans']);
    $this->drupalLogin($admin);

    $this->drupalGet('/admin/config/system/path-guardian/banned/add');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->fieldExists('ip');
    $this->assertSession()->fieldExists('reason');

    // Submit the form to ban an IP.
    $this->submitForm([
      'ip' => '203.0.113.42',
      'reason' => 'Test ban from UI',
    ], 'Ban this IP');

    // Verify the IP was banned.
    /** @var \Drupal\path_guardian\BanProvider\BanProviderInterface $banProvider */
    $banProvider = \Drupal::service('path_guardian.ban_provider');
    $this->assertTrue($banProvider->isBanned('203.0.113.42'));

    // Verify it shows up in the banned list.
    $this->drupalGet('/admin/config/system/path-guardian/banned');
    $this->assertSession()->pageTextContains('203.0.113.42');
    $this->assertSession()->pageTextContains('Test ban from UI');
  }

  /**
   * Tests that the unban confirm form works.
   */
  public function testUnbanConfirmForm(): void {
    /** @var \Drupal\path_guardian\BanProvider\BanProviderInterface $banProvider */
    $banProvider = \Drupal::service('path_guardian.ban_provider');
    $banProvider->banIp('203.0.113.99', 'Test');

    $admin = $this->drupalCreateUser(['manage path_guardian bans']);
    $this->drupalLogin($admin);

    $this->drupalGet('/admin/config/system/path-guardian/banned/203.0.113.99/unban');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->pageTextContains('203.0.113.99');

    // Confirm the unban.
    $this->submitForm([], 'Unban');

    // Verify the IP was unbanned.
    $this->assertFalse($banProvider->isBanned('203.0.113.99'));
  }

  /**
   * Tests BanIpForm validation rejects invalid IPs.
   */
  public function testBanIpFormValidation(): void {
    $admin = $this->drupalCreateUser(['manage path_guardian bans']);
    $this->drupalLogin($admin);

    $this->drupalGet('/admin/config/system/path-guardian/banned/add');
    $this->submitForm(['ip' => 'not-an-ip'], 'Ban this IP');
    $this->assertSession()->pageTextContains('valid IP address');
  }

  /**
   * Tests BanIpForm accepts CIDR ranges.
   */
  public function testBanIpFormAcceptsCidr(): void {
    $admin = $this->drupalCreateUser(['manage path_guardian bans']);
    $this->drupalLogin($admin);

    $this->drupalGet('/admin/config/system/path-guardian/banned/add');
    $this->submitForm([
      'ip' => '192.168.1.0/24',
      'reason' => 'CIDR range ban test',
    ], 'Ban this IP');

    /** @var \Drupal\path_guardian\BanProvider\BanProviderInterface $banProvider */
    $banProvider = \Drupal::service('path_guardian.ban_provider');
    $this->assertTrue($banProvider->isBanned('192.168.1.50'));
    $this->assertFalse($banProvider->isBanned('192.168.2.1'));
  }

  /**
   * Tests the banned list shows empty message when no IPs are banned.
   */
  public function testEmptyBannedList(): void {
    $admin = $this->drupalCreateUser(['manage path_guardian bans']);
    $this->drupalLogin($admin);

    $this->drupalGet('/admin/config/system/path-guardian/banned');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->pageTextContains('No IPs are currently banned');
  }

}
