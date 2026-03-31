<?php

declare(strict_types=1);

namespace Drupal\Tests\path_guardian\Unit;

use Drupal\path_guardian\Utility\IpUtils;
use Drupal\Tests\UnitTestCase;

/**
 * Tests the IpUtils utility class.
 *
 * @coversDefaultClass \Drupal\path_guardian\Utility\IpUtils
 * @group path_guardian
 */
class IpUtilsTest extends UnitTestCase {

  /**
   * Tests exact IP match via matchesCidr.
   */
  public function testExactIpMatch(): void {
    $this->assertTrue(IpUtils::matchesCidr('192.168.1.1', '192.168.1.1'));
    $this->assertFalse(IpUtils::matchesCidr('192.168.1.1', '192.168.1.2'));
  }

  /**
   * Tests CIDR /24 matching.
   */
  public function testCidr24Match(): void {
    $this->assertTrue(IpUtils::matchesCidr('192.168.1.50', '192.168.1.0/24'));
    $this->assertTrue(IpUtils::matchesCidr('192.168.1.255', '192.168.1.0/24'));
    $this->assertFalse(IpUtils::matchesCidr('192.168.2.1', '192.168.1.0/24'));
  }

  /**
   * Tests CIDR /16 matching.
   */
  public function testCidr16Match(): void {
    $this->assertTrue(IpUtils::matchesCidr('10.0.5.1', '10.0.0.0/16'));
    $this->assertFalse(IpUtils::matchesCidr('10.1.0.1', '10.0.0.0/16'));
  }

  /**
   * Tests CIDR /8 matching.
   */
  public function testCidr8Match(): void {
    $this->assertTrue(IpUtils::matchesCidr('10.1.2.3', '10.0.0.0/8'));
    $this->assertFalse(IpUtils::matchesCidr('11.0.0.1', '10.0.0.0/8'));
  }

  /**
   * Tests CIDR /32 (single IP).
   */
  public function testCidr32SingleIp(): void {
    $this->assertTrue(IpUtils::matchesCidr('192.168.1.1', '192.168.1.1/32'));
    $this->assertFalse(IpUtils::matchesCidr('192.168.1.2', '192.168.1.1/32'));
  }

  /**
   * Tests invalid CIDR bits.
   */
  public function testInvalidCidrBits(): void {
    $this->assertFalse(IpUtils::matchesCidr('192.168.1.1', '192.168.1.0/33'));
    $this->assertFalse(IpUtils::matchesCidr('192.168.1.1', '192.168.1.0/-1'));
  }

  /**
   * Tests non-matching CIDR without slash.
   */
  public function testNonCidrNonExactMatch(): void {
    $this->assertFalse(IpUtils::matchesCidr('192.168.1.1', '192.168.1.2'));
  }

  /**
   * Tests isValidIpOrCidr with valid IPs.
   */
  public function testIsValidIpOrCidrWithValidIps(): void {
    $this->assertTrue(IpUtils::isValidIpOrCidr('192.168.1.1'));
    $this->assertTrue(IpUtils::isValidIpOrCidr('10.0.0.1'));
    $this->assertTrue(IpUtils::isValidIpOrCidr('::1'));
    $this->assertTrue(IpUtils::isValidIpOrCidr('2001:db8::1'));
  }

  /**
   * Tests isValidIpOrCidr with valid CIDR ranges.
   */
  public function testIsValidIpOrCidrWithValidCidr(): void {
    $this->assertTrue(IpUtils::isValidIpOrCidr('192.168.1.0/24'));
    $this->assertTrue(IpUtils::isValidIpOrCidr('10.0.0.0/8'));
    $this->assertTrue(IpUtils::isValidIpOrCidr('192.168.1.1/32'));
    $this->assertTrue(IpUtils::isValidIpOrCidr('0.0.0.0/0'));
  }

  /**
   * Tests isValidIpOrCidr with invalid inputs.
   */
  public function testIsValidIpOrCidrWithInvalidInputs(): void {
    $this->assertFalse(IpUtils::isValidIpOrCidr('not-an-ip'));
    $this->assertFalse(IpUtils::isValidIpOrCidr('999.999.999.999'));
    $this->assertFalse(IpUtils::isValidIpOrCidr('192.168.1.0/33'));
    $this->assertFalse(IpUtils::isValidIpOrCidr('192.168.1.0/abc'));
    $this->assertFalse(IpUtils::isValidIpOrCidr(''));
    $this->assertFalse(IpUtils::isValidIpOrCidr('/24'));
  }

}
