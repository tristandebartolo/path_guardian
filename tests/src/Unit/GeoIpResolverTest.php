<?php

declare(strict_types=1);

namespace Drupal\Tests\path_guardian\Unit;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\ImmutableConfig;
use Drupal\path_guardian\Service\GeoIpResolver;
use Drupal\Tests\UnitTestCase;

/**
 * Tests the GeoIpResolver service.
 *
 * @coversDefaultClass \Drupal\path_guardian\Service\GeoIpResolver
 * @group path_guardian
 */
class GeoIpResolverTest extends UnitTestCase {

  /**
   * Tests that format returns "-" when no database is configured.
   */
  public function testFormatReturnsHyphenWithoutDatabase(): void {
    $config = $this->createMock(ImmutableConfig::class);
    $config->method('get')
      ->with('geoip_database_path')
      ->willReturn('');

    $configFactory = $this->createMock(ConfigFactoryInterface::class);
    $configFactory->method('get')
      ->with('path_guardian.settings')
      ->willReturn($config);

    $resolver = new GeoIpResolver($configFactory);

    $this->assertSame('-', $resolver->format('203.0.113.1'));
    $this->assertFalse($resolver->isAvailable());
  }

  /**
   * Tests that resolve returns NULL when no database is configured.
   */
  public function testResolveReturnsNullWithoutDatabase(): void {
    $config = $this->createMock(ImmutableConfig::class);
    $config->method('get')
      ->with('geoip_database_path')
      ->willReturn('');

    $configFactory = $this->createMock(ConfigFactoryInterface::class);
    $configFactory->method('get')
      ->with('path_guardian.settings')
      ->willReturn($config);

    $resolver = new GeoIpResolver($configFactory);

    $this->assertNull($resolver->resolve('203.0.113.1'));
  }

  /**
   * Tests that resolve returns NULL for non-existent database path.
   */
  public function testResolveReturnsNullForBadPath(): void {
    $config = $this->createMock(ImmutableConfig::class);
    $config->method('get')
      ->with('geoip_database_path')
      ->willReturn('/nonexistent/path/GeoLite2-City.mmdb');

    $configFactory = $this->createMock(ConfigFactoryInterface::class);
    $configFactory->method('get')
      ->with('path_guardian.settings')
      ->willReturn($config);

    $resolver = new GeoIpResolver($configFactory);

    $this->assertNull($resolver->resolve('203.0.113.1'));
    $this->assertSame('-', $resolver->format('203.0.113.1'));
  }

  /**
   * Tests in-memory cache: same IP returns same result.
   */
  public function testCacheReturnsSameResult(): void {
    $config = $this->createMock(ImmutableConfig::class);
    $config->method('get')
      ->with('geoip_database_path')
      ->willReturn('');

    $configFactory = $this->createMock(ConfigFactoryInterface::class);
    $configFactory->method('get')
      ->with('path_guardian.settings')
      ->willReturn($config);

    $resolver = new GeoIpResolver($configFactory);

    $result1 = $resolver->resolve('203.0.113.1');
    $result2 = $resolver->resolve('203.0.113.1');

    $this->assertSame($result1, $result2);
  }

}
