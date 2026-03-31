<?php

declare(strict_types=1);

namespace Drupal\Tests\path_guardian\Unit;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\ImmutableConfig;
use Drupal\Core\Flood\FloodInterface;
use Drupal\Core\State\StateInterface;
use Drupal\path_guardian\BanProvider\BanProviderInterface;
use Drupal\path_guardian\Logger\ActivityLoggerInterface;
use Drupal\path_guardian\Middleware\PathGuardianMiddleware;
use Drupal\path_guardian\Service\PatternMatcherInterface;
use Drupal\Tests\UnitTestCase;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\HttpKernelInterface;

/**
 * Tests the PathGuardianMiddleware.
 *
 * @coversDefaultClass \Drupal\path_guardian\Middleware\PathGuardianMiddleware
 * @group path_guardian
 */
class PathGuardianMiddlewareTest extends UnitTestCase {

  protected HttpKernelInterface $kernel;
  protected ImmutableConfig $config;
  protected FloodInterface $flood;
  protected BanProviderInterface $banProvider;
  protected PatternMatcherInterface $patternMatcher;
  protected LoggerInterface $logger;
  protected ActivityLoggerInterface $activityLogger;
  protected StateInterface $state;
  protected TimeInterface $time;
  protected PathGuardianMiddleware $middleware;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->kernel = $this->createMock(HttpKernelInterface::class);
    $this->kernel->method('handle')->willReturn(new Response('OK', 200));

    $this->config = $this->createMock(ImmutableConfig::class);

    $configFactory = $this->createMock(ConfigFactoryInterface::class);
    $configFactory->method('get')
      ->with('path_guardian.settings')
      ->willReturn($this->config);

    $this->flood = $this->createMock(FloodInterface::class);
    $this->banProvider = $this->createMock(BanProviderInterface::class);
    $this->patternMatcher = $this->createMock(PatternMatcherInterface::class);
    $this->logger = $this->createMock(LoggerInterface::class);
    $this->activityLogger = $this->createMock(ActivityLoggerInterface::class);
    $this->state = $this->createMock(StateInterface::class);
    $this->state->method('get')->willReturn(0);
    $this->time = $this->createMock(TimeInterface::class);
    $this->time->method('getRequestTime')->willReturn(1700000000);

    $this->middleware = new PathGuardianMiddleware(
      $this->kernel,
      $configFactory,
      $this->flood,
      $this->banProvider,
      $this->patternMatcher,
      $this->logger,
      $this->activityLogger,
      $this->state,
      $this->time,
    );
  }

  /**
   * Helper to configure the mock config.
   */
  protected function setConfig(array $values): void {
    $defaults = [
      'enabled' => TRUE,
      'threshold' => 5,
      'window' => 3600,
      'ip_whitelist' => "127.0.0.1\n::1",
      'ban_message' => 'Banned',
      'block_message' => 'Blocked',
      'ban_duration' => 0,
    ];
    $merged = array_merge($defaults, $values);

    $this->config->method('get')
      ->willReturnCallback(fn($key) => $merged[$key] ?? NULL);
  }

  /**
   * Tests that sub-requests pass through.
   */
  public function testSubRequestPassesThrough(): void {
    $request = Request::create('/wp-admin');
    $response = $this->middleware->handle($request, HttpKernelInterface::SUB_REQUEST);
    $this->assertSame(200, $response->getStatusCode());
  }

  /**
   * Tests that disabled module passes through.
   */
  public function testDisabledModulePassesThrough(): void {
    $this->setConfig(['enabled' => FALSE]);
    $request = Request::create('/wp-admin');
    $response = $this->middleware->handle($request);
    $this->assertSame(200, $response->getStatusCode());
  }

  /**
   * Tests that whitelisted IP passes through.
   */
  public function testWhitelistedIpPassesThrough(): void {
    $this->setConfig(['ip_whitelist' => '127.0.0.1']);
    $request = Request::create('/wp-admin', 'GET', [], [], [], ['REMOTE_ADDR' => '127.0.0.1']);
    $response = $this->middleware->handle($request);
    $this->assertSame(200, $response->getStatusCode());
  }

  /**
   * Tests that normal paths pass through.
   */
  public function testNormalPathPassesThrough(): void {
    $this->setConfig([]);
    $this->patternMatcher->method('findMatch')->willReturn(NULL);
    $this->banProvider->method('isBanned')->willReturn(FALSE);

    $request = Request::create('/node/1', 'GET', [], [], [], ['REMOTE_ADDR' => '203.0.113.1']);
    $response = $this->middleware->handle($request);
    $this->assertSame(200, $response->getStatusCode());
  }

  /**
   * Tests that a suspicious path returns 403 before ban.
   */
  public function testSuspiciousPathReturns403(): void {
    $this->setConfig([]);
    $this->patternMatcher->method('findMatch')->willReturn('wp-admin');
    $this->banProvider->method('isBanned')->willReturn(FALSE);
    $this->flood->method('isAllowed')->willReturn(TRUE);

    $request = Request::create('/wp-admin', 'GET', [], [], [], ['REMOTE_ADDR' => '203.0.113.1']);
    $response = $this->middleware->handle($request);
    $this->assertSame(403, $response->getStatusCode());
    $this->assertStringContainsString('Blocked', $response->getContent());
  }

  /**
   * Tests that flood register is called on pattern match.
   */
  public function testFloodRegisterCalled(): void {
    $this->setConfig([]);
    $this->patternMatcher->method('findMatch')->willReturn('wp-admin');
    $this->banProvider->method('isBanned')->willReturn(FALSE);
    $this->flood->method('isAllowed')->willReturn(TRUE);

    $this->flood->expects($this->once())
      ->method('register')
      ->with('path_guardian.suspicious_request', 3600, '203.0.113.1');

    $request = Request::create('/wp-admin', 'GET', [], [], [], ['REMOTE_ADDR' => '203.0.113.1']);
    $this->middleware->handle($request);
  }

  /**
   * Tests that ban is triggered when threshold exceeded.
   */
  public function testBanTriggeredOnThresholdExceeded(): void {
    $this->setConfig([]);
    $this->patternMatcher->method('findMatch')->willReturn('wp-admin');
    $this->banProvider->method('isBanned')->willReturn(FALSE);
    $this->flood->method('isAllowed')->willReturn(FALSE);

    $this->banProvider->expects($this->once())
      ->method('banIp')
      ->with('203.0.113.1', '/wp-admin', NULL);

    $this->flood->expects($this->once())
      ->method('clear')
      ->with('path_guardian.suspicious_request', '203.0.113.1');

    $request = Request::create('/wp-admin', 'GET', [], [], [], ['REMOTE_ADDR' => '203.0.113.1']);
    $response = $this->middleware->handle($request);
    $this->assertSame(403, $response->getStatusCode());
    $this->assertStringContainsString('Banned', $response->getContent());
  }

  /**
   * Tests that ban with duration computes expiration.
   */
  public function testBanWithDurationComputesExpiration(): void {
    $this->setConfig(['ban_duration' => 86400]);
    $this->patternMatcher->method('findMatch')->willReturn('wp-admin');
    $this->banProvider->method('isBanned')->willReturn(FALSE);
    $this->flood->method('isAllowed')->willReturn(FALSE);

    $expectedExpires = 1700000000 + 86400;

    $this->banProvider->expects($this->once())
      ->method('banIp')
      ->with('203.0.113.1', '/wp-admin', $expectedExpires);

    $request = Request::create('/wp-admin', 'GET', [], [], [], ['REMOTE_ADDR' => '203.0.113.1']);
    $this->middleware->handle($request);
  }

  /**
   * Tests that already banned IP gets 403 immediately.
   */
  public function testAlreadyBannedIpGets403(): void {
    $this->setConfig([]);
    $this->banProvider->method('isBanned')->willReturn(TRUE);

    $this->kernel->expects($this->never())->method('handle');

    $request = Request::create('/any-path', 'GET', [], [], [], ['REMOTE_ADDR' => '203.0.113.1']);
    $response = $this->middleware->handle($request);
    $this->assertSame(403, $response->getStatusCode());
    $this->assertStringContainsString('Banned', $response->getContent());
  }

  /**
   * Tests CIDR whitelist works.
   */
  public function testCidrWhitelist(): void {
    $this->setConfig(['ip_whitelist' => '10.0.0.0/8']);
    $this->patternMatcher->method('findMatch')->willReturn('wp-admin');

    $request = Request::create('/wp-admin', 'GET', [], [], [], ['REMOTE_ADDR' => '10.1.2.3']);
    $response = $this->middleware->handle($request);
    $this->assertSame(200, $response->getStatusCode());
  }

  /**
   * Tests that logger is called with warning on ban.
   */
  public function testLoggerWarningOnBan(): void {
    $this->setConfig([]);
    $this->patternMatcher->method('findMatch')->willReturn('wp-admin');
    $this->banProvider->method('isBanned')->willReturn(FALSE);
    $this->flood->method('isAllowed')->willReturn(FALSE);

    $this->logger->expects($this->once())
      ->method('warning')
      ->with(
        $this->stringContains('Banned IP'),
        $this->anything(),
      );

    $request = Request::create('/wp-admin', 'GET', [], [], [], ['REMOTE_ADDR' => '203.0.113.1']);
    $this->middleware->handle($request);
  }

  /**
   * Tests that logger notice is called on suspicious request (under threshold).
   */
  public function testLoggerNoticeOnSuspiciousRequest(): void {
    $this->setConfig([]);
    $this->patternMatcher->method('findMatch')->willReturn('wp-admin');
    $this->banProvider->method('isBanned')->willReturn(FALSE);
    $this->flood->method('isAllowed')->willReturn(TRUE);

    $this->logger->expects($this->once())
      ->method('notice')
      ->with(
        $this->stringContains('Suspicious request'),
        $this->anything(),
      );

    $request = Request::create('/wp-admin', 'GET', [], [], [], ['REMOTE_ADDR' => '203.0.113.1']);
    $this->middleware->handle($request);
  }

  /**
   * Tests that activity logger records suspicious requests.
   */
  public function testActivityLoggerSuspiciousCalled(): void {
    $this->setConfig([]);
    $this->patternMatcher->method('findMatch')->willReturn('wp-admin');
    $this->banProvider->method('isBanned')->willReturn(FALSE);
    $this->flood->method('isAllowed')->willReturn(TRUE);

    $this->activityLogger->expects($this->once())
      ->method('logSuspicious')
      ->with('203.0.113.1', '/wp-admin', 'wp-admin', $this->anything());

    $request = Request::create('/wp-admin', 'GET', [], [], [], ['REMOTE_ADDR' => '203.0.113.1']);
    $this->middleware->handle($request);
  }

  /**
   * Tests that activity logger records ban events.
   */
  public function testActivityLoggerBanCalled(): void {
    $this->setConfig([]);
    $this->patternMatcher->method('findMatch')->willReturn('wp-admin');
    $this->banProvider->method('isBanned')->willReturn(FALSE);
    $this->flood->method('isAllowed')->willReturn(FALSE);

    $this->activityLogger->expects($this->once())
      ->method('logSuspicious');

    $this->activityLogger->expects($this->once())
      ->method('logBan')
      ->with('203.0.113.1', '/wp-admin', 'wp-admin');

    $request = Request::create('/wp-admin', 'GET', [], [], [], ['REMOTE_ADDR' => '203.0.113.1']);
    $this->middleware->handle($request);
  }

  /**
   * Tests that State counters are incremented on suspicious request.
   */
  public function testStateCounterBlockedOnSuspicious(): void {
    $this->setConfig([]);
    $this->patternMatcher->method('findMatch')->willReturn('wp-admin');
    $this->banProvider->method('isBanned')->willReturn(FALSE);
    $this->flood->method('isAllowed')->willReturn(TRUE);

    $this->state->expects($this->once())
      ->method('set')
      ->with('path_guardian.total_blocked', 1);

    $request = Request::create('/wp-admin', 'GET', [], [], [], ['REMOTE_ADDR' => '203.0.113.1']);
    $this->middleware->handle($request);
  }

  /**
   * Tests that State counters are incremented on ban.
   */
  public function testStateCountersOnBan(): void {
    $this->setConfig([]);
    $this->patternMatcher->method('findMatch')->willReturn('wp-admin');
    $this->banProvider->method('isBanned')->willReturn(FALSE);
    $this->flood->method('isAllowed')->willReturn(FALSE);

    // Expects two set calls: total_banned + total_blocked.
    $this->state->expects($this->exactly(2))
      ->method('set');

    $request = Request::create('/wp-admin', 'GET', [], [], [], ['REMOTE_ADDR' => '203.0.113.1']);
    $this->middleware->handle($request);
  }

  /**
   * Tests that State counter is incremented for already banned IP.
   */
  public function testStateCounterBlockedOnAlreadyBanned(): void {
    $this->setConfig([]);
    $this->banProvider->method('isBanned')->willReturn(TRUE);

    $this->state->expects($this->once())
      ->method('set')
      ->with('path_guardian.total_blocked', 1);

    $request = Request::create('/any-path', 'GET', [], [], [], ['REMOTE_ADDR' => '203.0.113.1']);
    $this->middleware->handle($request);
  }

}
