<?php

declare(strict_types=1);

namespace Drupal\Tests\path_guardian\Unit;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\ImmutableConfig;
use Drupal\path_guardian\Service\PatternMatcher;
use Drupal\Tests\UnitTestCase;

/**
 * Tests the PatternMatcher service.
 *
 * @coversDefaultClass \Drupal\path_guardian\Service\PatternMatcher
 * @group path_guardian
 */
class PatternMatcherTest extends UnitTestCase {

  /**
   * The pattern matcher under test.
   *
   * @var \Drupal\path_guardian\Service\PatternMatcher
   */
  protected PatternMatcher $matcher;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $patterns = implode("\n", [
      'wp-admin',
      'wp-login',
      'wp-content',
      'wp-includes',
      'xmlrpc.php',
      '.env',
      '.aspx',
      '/administrator/',
      '/phpmyadmin',
      '# This is a comment',
      '',
      '  ',
      '/adminer.php',
    ]);

    $config = $this->createMock(ImmutableConfig::class);
    $config->method('get')
      ->with('patterns')
      ->willReturn($patterns);

    $langConfig = $this->createMock(ImmutableConfig::class);
    $langConfig->method('get')
      ->with('url.prefixes')
      ->willReturn(['fr' => 'fr', 'en' => 'en']);

    $configFactory = $this->createMock(ConfigFactoryInterface::class);
    $configFactory->method('get')
      ->willReturnCallback(fn(string $name) => match ($name) {
        'path_guardian.settings' => $config,
        'language.negotiation' => $langConfig,
        default => $this->createMock(ImmutableConfig::class),
      });

    $this->matcher = new PatternMatcher($configFactory);
  }

  /**
   * Tests that WordPress paths are detected.
   *
   * @dataProvider wordpressPathProvider
   */
  public function testWordpressPaths(string $path): void {
    $this->assertTrue($this->matcher->matches($path));
  }

  /**
   * Data provider for WordPress paths.
   *
   * @return array<string, array{string}>
   *   Test data.
   */
  public static function wordpressPathProvider(): array {
    return [
      'wp-admin' => ['/wp-admin'],
      'wp-admin with subpath' => ['/wp-admin/install.php'],
      'wp-login.php' => ['/wp-login.php'],
      'wp-content' => ['/wp-content/uploads/image.jpg'],
      'wp-includes' => ['/wp-includes/js/jquery.js'],
      'xmlrpc' => ['/xmlrpc.php'],
    ];
  }

  /**
   * Tests that normal Drupal paths are not detected.
   *
   * @dataProvider normalPathProvider
   */
  public function testNormalPaths(string $path): void {
    $this->assertFalse($this->matcher->matches($path));
  }

  /**
   * Data provider for normal Drupal paths.
   *
   * @return array<string, array{string}>
   *   Test data.
   */
  public static function normalPathProvider(): array {
    return [
      'homepage' => ['/'],
      'node page' => ['/node/1'],
      'admin config' => ['/admin/config'],
      'user login' => ['/user/login'],
      'content' => ['/content/my-article'],
      'taxonomy' => ['/taxonomy/term/5'],
    ];
  }

  /**
   * Tests that suspicious file paths are detected.
   *
   * @dataProvider suspiciousFileProvider
   */
  public function testSuspiciousFiles(string $path): void {
    $this->assertTrue($this->matcher->matches($path));
  }

  /**
   * Data provider for suspicious file paths.
   *
   * @return array<string, array{string}>
   *   Test data.
   */
  public static function suspiciousFileProvider(): array {
    return [
      'dotenv' => ['/.env'],
      'aspx' => ['/page.aspx'],
      'phpmyadmin' => ['/phpmyadmin/index.php'],
      'adminer' => ['/adminer.php'],
    ];
  }

  /**
   * Tests case insensitivity.
   */
  public function testCaseInsensitive(): void {
    $this->assertTrue($this->matcher->matches('/WP-ADMIN'));
    $this->assertTrue($this->matcher->matches('/Wp-Admin'));
    $this->assertTrue($this->matcher->matches('/WP-LOGIN.PHP'));
  }

  /**
   * Tests that Joomla administrator path is detected.
   */
  public function testJoomlaAdministrator(): void {
    $this->assertTrue($this->matcher->matches('/administrator/index.php'));
  }

  /**
   * Tests getPatterns returns correct count excluding comments and blanks.
   */
  public function testGetPatternsExcludesCommentsAndBlanks(): void {
    $patterns = $this->matcher->getPatterns();
    // 10 valid patterns (13 lines minus 1 comment minus 2 blank/whitespace).
    $this->assertCount(10, $patterns);
    $this->assertNotContains('# this is a comment', $patterns);
    $this->assertNotContains('', $patterns);
  }

  /**
   * Tests that all patterns are lowercase.
   */
  public function testPatternsAreLowercase(): void {
    foreach ($this->matcher->getPatterns() as $pattern) {
      $this->assertSame(mb_strtolower($pattern), $pattern);
    }
  }

  /**
   * Tests path normalization: double slashes.
   */
  public function testNormalizationDoubleSlashes(): void {
    $this->assertTrue($this->matcher->matches('//wp-admin'));
    $this->assertTrue($this->matcher->matches('///wp-admin'));
    $this->assertTrue($this->matcher->matches('//xmlrpc.php'));
  }

  /**
   * Tests path normalization: language prefixes.
   */
  public function testNormalizationLanguagePrefixes(): void {
    $this->assertTrue($this->matcher->matches('/fr/wp-admin'));
    $this->assertTrue($this->matcher->matches('/en/wp-login.php'));
    $this->assertTrue($this->matcher->matches('/fr/xmlrpc.php'));
  }

  /**
   * Tests path normalization: scanner probe prefixes.
   */
  public function testNormalizationScannerProbePrefixes(): void {
    $this->assertTrue($this->matcher->matches('/blog/wp-admin'));
    $this->assertTrue($this->matcher->matches('/wordpress/wp-includes/file.php'));
    $this->assertTrue($this->matcher->matches('/site/wp-login.php'));
    $this->assertTrue($this->matcher->matches('/web/xmlrpc.php'));
    $this->assertTrue($this->matcher->matches('/cms/.env'));
    $this->assertTrue($this->matcher->matches('/old/wp-admin'));
    $this->assertTrue($this->matcher->matches('/test/wp-admin'));
    $this->assertTrue($this->matcher->matches('/backup/wp-admin'));
  }

  /**
   * Tests combined normalization: language prefix + double slash.
   */
  public function testNormalizationCombined(): void {
    $this->assertTrue($this->matcher->matches('/fr//wp-admin'));
  }

  /**
   * Tests findMatch returns the matched pattern.
   */
  public function testFindMatchReturnsPattern(): void {
    $this->assertSame('wp-admin', $this->matcher->findMatch('/wp-admin'));
    $this->assertSame('wp-admin', $this->matcher->findMatch('/fr/wp-admin'));
    $this->assertSame('xmlrpc.php', $this->matcher->findMatch('//xmlrpc.php'));
    $this->assertNull($this->matcher->findMatch('/node/1'));
  }

}
