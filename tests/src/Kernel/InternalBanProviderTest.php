<?php

declare(strict_types=1);

namespace Drupal\Tests\path_guardian\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\path_guardian\BanProvider\InternalBanProvider;

/**
 * Tests the InternalBanProvider.
 *
 * @coversDefaultClass \Drupal\path_guardian\BanProvider\InternalBanProvider
 * @group path_guardian
 */
class InternalBanProviderTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['path_guardian'];

  /**
   * The ban provider under test.
   */
  protected InternalBanProvider $provider;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installSchema('path_guardian', ['path_guardian_ban']);
    $this->provider = new InternalBanProvider(
      $this->container->get('database'),
      $this->container->get('datetime.time'),
    );
  }

  /**
   * Tests that the provider reports as available.
   */
  public function testIsAvailable(): void {
    $this->assertTrue($this->provider->isAvailable());
  }

  /**
   * Tests banning and checking an IP.
   */
  public function testBanAndIsBanned(): void {
    $ip = '203.0.113.42';
    $this->assertFalse($this->provider->isBanned($ip));

    $this->provider->banIp($ip, 'wp-admin scan');
    $this->assertTrue($this->provider->isBanned($ip));
  }

  /**
   * Tests unbanning an IP.
   */
  public function testUnban(): void {
    $ip = '198.51.100.1';
    $this->provider->banIp($ip);
    $this->assertTrue($this->provider->isBanned($ip));

    $this->provider->unbanIp($ip);
    $this->assertFalse($this->provider->isBanned($ip));
  }

  /**
   * Tests that banning the same IP twice does not create duplicates.
   */
  public function testBanIdempotent(): void {
    $ip = '192.0.2.10';
    $this->provider->banIp($ip, 'first reason');
    $this->provider->banIp($ip, 'second reason');

    $all = $this->provider->findAll();
    $matchingIps = array_filter($all, fn($r) => $r['ip'] === $ip);
    $this->assertCount(1, $matchingIps);
  }

  /**
   * Tests findAll returns correct data structure.
   */
  public function testFindAll(): void {
    $this->provider->banIp('10.0.0.1', 'test reason');
    $this->provider->banIp('10.0.0.2');

    $all = $this->provider->findAll();
    $this->assertCount(2, $all);

    $this->assertArrayHasKey('ip', $all[0]);
    $this->assertArrayHasKey('reason', $all[0]);
    $this->assertArrayHasKey('created', $all[0]);
    $this->assertArrayHasKey('expires', $all[0]);
    $this->assertIsInt($all[0]['created']);
  }

  /**
   * Tests that reason is stored correctly.
   */
  public function testReasonStored(): void {
    $this->provider->banIp('10.0.0.5', 'wp-login probe');
    $all = $this->provider->findAll();
    $this->assertSame('wp-login probe', $all[0]['reason']);
  }

  /**
   * Tests unbanning a non-existent IP does not error.
   */
  public function testUnbanNonExistent(): void {
    $this->provider->unbanIp('255.255.255.255');
    $this->assertFalse($this->provider->isBanned('255.255.255.255'));
  }

  /**
   * Tests ban with future expiration is active.
   */
  public function testBanWithFutureExpiration(): void {
    $ip = '203.0.113.50';
    $expires = \Drupal::time()->getRequestTime() + 86400;
    $this->provider->banIp($ip, 'test', $expires);

    $this->assertTrue($this->provider->isBanned($ip));

    $all = $this->provider->findAll();
    $this->assertCount(1, $all);
    $this->assertSame($expires, $all[0]['expires']);
  }

  /**
   * Tests ban with past expiration is not active.
   */
  public function testBanWithPastExpiration(): void {
    $ip = '203.0.113.51';
    $expires = \Drupal::time()->getRequestTime() - 1;
    $this->provider->banIp($ip, 'test', $expires);

    $this->assertFalse($this->provider->isBanned($ip));

    $all = $this->provider->findAll();
    $this->assertCount(0, $all);
  }

  /**
   * Tests permanent ban (expires = NULL) is always active.
   */
  public function testPermanentBan(): void {
    $ip = '203.0.113.52';
    $this->provider->banIp($ip, 'permanent');

    $this->assertTrue($this->provider->isBanned($ip));

    $all = $this->provider->findAll();
    $this->assertNull($all[0]['expires']);
  }

  /**
   * Tests CIDR ban detects IPs in range.
   */
  public function testCidrBan(): void {
    $this->provider->banIp('192.168.1.0/24', 'CIDR range ban');

    $this->assertTrue($this->provider->isBanned('192.168.1.1'));
    $this->assertTrue($this->provider->isBanned('192.168.1.255'));
    $this->assertFalse($this->provider->isBanned('192.168.2.1'));
  }

  /**
   * Tests CIDR ban with expiration.
   */
  public function testCidrBanWithExpiration(): void {
    $expires = \Drupal::time()->getRequestTime() + 86400;
    $this->provider->banIp('10.0.0.0/8', 'Range ban', $expires);

    $this->assertTrue($this->provider->isBanned('10.1.2.3'));
    $this->assertFalse($this->provider->isBanned('11.0.0.1'));
  }

  /**
   * Tests expired CIDR ban is not active.
   */
  public function testExpiredCidrBan(): void {
    $expires = \Drupal::time()->getRequestTime() - 1;
    $this->provider->banIp('10.0.0.0/8', 'Expired range', $expires);

    $this->assertFalse($this->provider->isBanned('10.1.2.3'));
  }

  /**
   * Tests cleanupExpired removes expired bans.
   */
  public function testCleanupExpired(): void {
    $now = \Drupal::time()->getRequestTime();

    $this->provider->banIp('203.0.113.60', 'expired', $now - 3600);
    $this->provider->banIp('203.0.113.61', 'active', $now + 3600);
    $this->provider->banIp('203.0.113.62', 'permanent');

    $deleted = $this->provider->cleanupExpired();
    $this->assertSame(1, $deleted);

    $all = $this->provider->findAll();
    $this->assertCount(2, $all);

    $ips = array_column($all, 'ip');
    $this->assertContains('203.0.113.61', $ips);
    $this->assertContains('203.0.113.62', $ips);
    $this->assertNotContains('203.0.113.60', $ips);
  }

}
