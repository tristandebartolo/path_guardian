<?php

declare(strict_types=1);

namespace Drupal\path_guardian\Middleware;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Flood\FloodInterface;
use Drupal\Core\State\StateInterface;
use Drupal\path_guardian\BanProvider\BanProviderInterface;
use Drupal\path_guardian\Logger\ActivityLoggerInterface;
use Drupal\path_guardian\Service\PatternMatcherInterface;
use Drupal\path_guardian\Utility\IpUtils;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\HttpKernelInterface;

/**
 * HTTP Middleware that detects foreign CMS scans and bans repeat offenders.
 *
 * Runs at priority 260 (before core BanMiddleware at 250), intercepting
 * requests before Drupal's full bootstrap. Uses the Flood API for threshold
 * counting and a pluggable BanProvider for IP banning.
 */
class PathGuardianMiddleware implements HttpKernelInterface {

  /**
   * Flood event name for suspicious requests.
   */
  private const FLOOD_EVENT = 'path_guardian.suspicious_request';

  /**
   * Constructs the middleware.
   *
   * @param \Symfony\Component\HttpKernel\HttpKernelInterface $httpKernel
   *   The wrapped HTTP kernel.
   * @param \Drupal\Core\Config\ConfigFactoryInterface $configFactory
   *   The config factory.
   * @param \Drupal\Core\Flood\FloodInterface $flood
   *   The flood service.
   * @param \Drupal\path_guardian\BanProvider\BanProviderInterface $banProvider
   *   The active ban provider.
   * @param \Drupal\path_guardian\Service\PatternMatcherInterface $patternMatcher
   *   The URL pattern matcher.
   * @param \Psr\Log\LoggerInterface $logger
   *   The logger.
   * @param \Drupal\path_guardian\Logger\ActivityLoggerInterface $activityLogger
   *   The activity logger.
   * @param \Drupal\Core\State\StateInterface $state
   *   The state service.
   * @param \Drupal\Component\Datetime\TimeInterface $time
   *   The time service.
   */
  public function __construct(
    protected readonly HttpKernelInterface $httpKernel,
    protected readonly ConfigFactoryInterface $configFactory,
    protected readonly FloodInterface $flood,
    protected readonly BanProviderInterface $banProvider,
    protected readonly PatternMatcherInterface $patternMatcher,
    protected readonly LoggerInterface $logger,
    protected readonly ActivityLoggerInterface $activityLogger,
    protected readonly StateInterface $state,
    protected readonly TimeInterface $time,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function handle(
    Request $request,
    int $type = self::MAIN_REQUEST,
    bool $catch = TRUE,
  ): Response {
    // Only process main requests.
    if ($type !== self::MAIN_REQUEST) {
      return $this->httpKernel->handle($request, $type, $catch);
    }

    $config = $this->configFactory->get('path_guardian.settings');

    // Module disabled: pass through.
    if (!$config->get('enabled')) {
      return $this->httpKernel->handle($request, $type, $catch);
    }

    $ip = $request->getClientIp() ?? '0.0.0.0';
    $path = $request->getPathInfo();

    // Whitelisted IP: pass through.
    if ($this->isWhitelisted($ip, $config->get('ip_whitelist') ?? '')) {
      return $this->httpKernel->handle($request, $type, $catch);
    }

    // Already banned: return 403 immediately.
    if ($this->banProvider->isBanned($ip)) {
      $this->incrementState('path_guardian.total_blocked');
      return $this->buildResponse($config->get('ban_message') ?? 'Forbidden');
    }

    // Check for pattern match.
    $matchedPattern = $this->patternMatcher->findMatch($path);

    // No pattern match: pass through.
    if ($matchedPattern === NULL) {
      return $this->httpKernel->handle($request, $type, $catch);
    }

    $userAgent = $request->headers->get('User-Agent');

    // Pattern matched: register attempt via Flood API.
    $threshold = (int) $config->get('threshold');
    $window = (int) $config->get('window');
    $this->flood->register(self::FLOOD_EVENT, $window, $ip);

    // Log the suspicious request.
    $this->activityLogger->logSuspicious($ip, $path, $matchedPattern, $userAgent);

    // Check if threshold exceeded.
    if (!$this->flood->isAllowed(self::FLOOD_EVENT, $threshold, $window, $ip)) {
      // Compute expiration.
      $banDuration = (int) ($config->get('ban_duration') ?? 0);
      $expires = $banDuration > 0
        ? $this->time->getRequestTime() + $banDuration
        : NULL;

      // Ban the IP.
      $this->banProvider->banIp($ip, $path, $expires);
      $this->flood->clear(self::FLOOD_EVENT, $ip);
      $this->activityLogger->logBan($ip, $path, $matchedPattern);
      $this->incrementState('path_guardian.total_banned');
      $this->incrementState('path_guardian.total_blocked');

      $this->logger->warning(
        'Banned IP @ip after @count suspicious requests. Last path: @path',
        ['@ip' => $ip, '@count' => $threshold, '@path' => $path],
      );

      return $this->buildResponse($config->get('ban_message') ?? 'Forbidden');
    }

    // Under threshold: return 403 but do not ban yet.
    $this->incrementState('path_guardian.total_blocked');
    $this->logger->notice(
      'Suspicious request from @ip to @path (attempt registered)',
      ['@ip' => $ip, '@path' => $path],
    );

    return $this->buildResponse($config->get('block_message') ?? 'Forbidden');
  }

  /**
   * Checks if an IP address is in the whitelist.
   *
   * @param string $ip
   *   The IP address to check.
   * @param string $whitelist
   *   The whitelist string (one entry per line, supports CIDR).
   *
   * @return bool
   *   TRUE if the IP is whitelisted.
   */
  protected function isWhitelisted(string $ip, string $whitelist): bool {
    $entries = array_filter(
      array_map('trim', explode("\n", $whitelist)),
      static fn(string $line): bool => $line !== '' && !str_starts_with($line, '#'),
    );

    foreach ($entries as $entry) {
      if (IpUtils::matchesCidr($ip, $entry)) {
        return TRUE;
      }
    }

    return FALSE;
  }

  /**
   * Increments a State API counter.
   *
   * @param string $key
   *   The state key to increment.
   */
  protected function incrementState(string $key): void {
    $current = (int) $this->state->get($key, 0);
    $this->state->set($key, $current + 1);
  }

  /**
   * Builds a 403 Forbidden response.
   *
   * @param string $message
   *   The response body (HTML).
   *
   * @return \Symfony\Component\HttpFoundation\Response
   *   The 403 response.
   */
  protected function buildResponse(string $message): Response {
    return new Response(
      $message,
      403,
      ['Content-Type' => 'text/html; charset=UTF-8'],
    );
  }

}
