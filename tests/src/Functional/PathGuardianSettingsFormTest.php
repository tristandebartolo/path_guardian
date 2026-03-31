<?php

declare(strict_types=1);

namespace Drupal\Tests\path_guardian\Functional;

use Drupal\Tests\BrowserTestBase;

/**
 * Tests the Path Guardian settings form.
 *
 * @group path_guardian
 */
class PathGuardianSettingsFormTest extends BrowserTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['path_guardian'];

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * Tests that default config is installed correctly.
   */
  public function testDefaultConfigInstalled(): void {
    $config = $this->config('path_guardian.settings');
    $this->assertTrue($config->get('enabled'));
    $this->assertEquals('internal', $config->get('ban_provider'));
    $this->assertEquals(5, $config->get('threshold'));
    $this->assertEquals(3600, $config->get('window'));
    $this->assertNotEmpty($config->get('patterns'));
    $this->assertStringContainsString('wp-admin', $config->get('patterns'));
    $this->assertStringContainsString('127.0.0.1', $config->get('ip_whitelist'));
  }

  /**
   * Tests that the database table is created on install.
   */
  public function testTableExists(): void {
    $schema = \Drupal::database()->schema();
    $this->assertTrue($schema->tableExists('path_guardian_ban'));
  }

  /**
   * Tests access control on the settings form.
   */
  public function testAccessDeniedWithoutPermission(): void {
    $user = $this->drupalCreateUser([]);
    $this->drupalLogin($user);
    $this->drupalGet('/admin/config/system/path-guardian');
    $this->assertSession()->statusCodeEquals(403);
  }

  /**
   * Tests that an admin can access and submit the settings form.
   */
  public function testAdminCanAccessAndSubmitForm(): void {
    $admin = $this->drupalCreateUser(['administer path_guardian']);
    $this->drupalLogin($admin);
    $this->drupalGet('/admin/config/system/path-guardian');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->fieldExists('enabled');
    $this->assertSession()->fieldExists('ban_provider');
    $this->assertSession()->fieldExists('threshold');
    $this->assertSession()->fieldExists('window');
    $this->assertSession()->fieldExists('patterns');
    $this->assertSession()->fieldExists('ip_whitelist');
    $this->assertSession()->fieldExists('ban_message');
    $this->assertSession()->fieldExists('block_message');
    $this->assertSession()->fieldExists('ban_duration');
    $this->assertSession()->fieldExists('geoip_database_path');

    // Submit with modified values.
    $this->submitForm([
      'enabled' => TRUE,
      'threshold' => 10,
      'window' => 7200,
    ], 'Save configuration');

    $this->assertSession()->pageTextContains('The configuration options have been saved.');

    // Verify config was saved.
    $config = $this->config('path_guardian.settings');
    $this->assertEquals(10, $config->get('threshold'));
    $this->assertEquals(7200, $config->get('window'));
  }

  /**
   * Tests form validation rejects invalid values.
   */
  public function testFormValidation(): void {
    $admin = $this->drupalCreateUser(['administer path_guardian']);
    $this->drupalLogin($admin);
    $this->drupalGet('/admin/config/system/path-guardian');

    // Threshold below minimum.
    $this->submitForm([
      'threshold' => 0,
      'window' => 3600,
    ], 'Save configuration');
    $this->assertSession()->pageTextNotContains('The configuration options have been saved.');
  }

}
