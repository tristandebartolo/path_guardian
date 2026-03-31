<?php

declare(strict_types=1);

namespace Drupal\path_guardian\Commands;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\State\StateInterface;
use Drupal\path_guardian\BanProvider\BanProviderInterface;
use Drupal\path_guardian\Logger\ActivityLoggerInterface;
use Drupal\path_guardian\Service\GeoIpResolver;
use Drupal\path_guardian\Service\PatternMatcherInterface;
use Drupal\path_guardian\Utility\IpUtils;
use Drush\Attributes as CLI;
use Drush\Commands\DrushCommands;

/**
 * Drush commands for the Path Guardian module.
 */
class PathGuardianCommands extends DrushCommands {

  /**
   * Constructs PathGuardianCommands.
   */
  public function __construct(
    protected readonly BanProviderInterface $banProvider,
    protected readonly PatternMatcherInterface $patternMatcher,
    protected readonly ConfigFactoryInterface $configFactory,
    protected readonly ActivityLoggerInterface $activityLogger,
    protected readonly StateInterface $state,
    protected readonly GeoIpResolver $geoIpResolver,
    protected readonly TimeInterface $time,
  ) {
    parent::__construct();
  }

  /**
   * Shows Path Guardian status.
   */
  #[CLI\Command(name: 'path-guardian:status', aliases: ['pgrdn:status'])]
  #[CLI\Help(description: 'Display Path Guardian module status.')]
  public function status(): void {
    $config = $this->configFactory->get('path_guardian.settings');
    $enabled = $config->get('enabled') ? 'Yes' : 'No';
    $provider = $config->get('ban_provider') ?? 'internal';
    $threshold = $config->get('threshold') ?? 5;
    $window = $config->get('window') ?? 3600;
    $banDuration = (int) ($config->get('ban_duration') ?? 0);
    $patterns = $this->patternMatcher->getPatterns();
    $banned = $this->banProvider->findAll();

    $this->io()->title('Path Guardian Status');
    $this->io()->listing([
      "Enabled: $enabled",
      "Ban provider: $provider",
      "Threshold: $threshold requests / {$window}s",
      'Ban duration: ' . ($banDuration > 0 ? $this->formatDuration($banDuration) : 'Permanent'),
      'Patterns: ' . count($patterns),
      'Banned IPs: ' . count($banned),
      'GeoIP: ' . ($this->geoIpResolver->isAvailable() ? 'Available' : 'Not configured'),
    ]);
  }

  /**
   * Lists all banned IP addresses.
   */
  #[CLI\Command(name: 'path-guardian:list-banned', aliases: ['pgrdn:list'])]
  #[CLI\Help(description: 'List all IPs banned by Path Guardian.')]
  public function listBanned(): void {
    $banned = $this->banProvider->findAll();

    if (empty($banned)) {
      $this->io()->success('No IPs are currently banned.');
      return;
    }

    $rows = [];
    foreach ($banned as $record) {
      $rows[] = [
        $record['ip'],
        $this->geoIpResolver->format($record['ip']),
        $record['reason'] ?? '-',
        $record['created'] ? date('Y-m-d H:i:s', $record['created']) : '-',
        $record['expires'] !== NULL ? date('Y-m-d H:i:s', $record['expires']) : 'Permanent',
      ];
    }

    $this->io()->table(['IP', 'Location', 'Reason', 'Banned at', 'Expires'], $rows);
    $this->io()->note(count($banned) . ' IP(s) banned.');
  }

  /**
   * Bans an IP address or CIDR range manually.
   */
  #[CLI\Command(name: 'path-guardian:ban', aliases: ['pgrdn:ban'])]
  #[CLI\Help(description: 'Manually ban an IP address or CIDR range.')]
  #[CLI\Argument(name: 'ip', description: 'The IP address or CIDR range to ban (e.g. 192.168.1.0/24).')]
  #[CLI\Option(name: 'duration', description: 'Ban duration in seconds. 0 = permanent (default).')]
  public function ban(string $ip, array $options = ['duration' => 0]): void {
    if (!IpUtils::isValidIpOrCidr($ip)) {
      $this->io()->error("Invalid IP address or CIDR range: $ip");
      return;
    }

    if ($this->banProvider->isBanned($ip)) {
      $this->io()->warning("IP $ip is already banned.");
      return;
    }

    $duration = (int) $options['duration'];
    $expires = $duration > 0
      ? $this->time->getRequestTime() + $duration
      : NULL;

    $this->banProvider->banIp($ip, 'Manual ban via Drush', $expires);
    $this->activityLogger->logManualBan($ip, 'drush');
    $this->logger()->warning('IP @ip manually banned via Drush.', ['@ip' => $ip]);

    $message = "IP $ip has been banned.";
    if ($expires !== NULL) {
      $message .= ' Expires: ' . date('Y-m-d H:i:s', $expires);
    }
    $this->io()->success($message);
  }

  /**
   * Unbans an IP address or CIDR range.
   */
  #[CLI\Command(name: 'path-guardian:unban', aliases: ['pgrdn:unban'])]
  #[CLI\Help(description: 'Unban an IP address or CIDR range.')]
  #[CLI\Argument(name: 'ip', description: 'The IP address or CIDR range to unban.')]
  public function unban(string $ip): void {
    if (!$this->banProvider->isBanned($ip)) {
      $this->io()->warning("IP $ip is not currently banned.");
      return;
    }

    $this->banProvider->unbanIp($ip);
    $this->activityLogger->logUnban($ip);
    $this->logger()->notice('IP @ip manually unbanned via Drush.', ['@ip' => $ip]);
    $this->io()->success("IP $ip has been unbanned.");
  }

  /**
   * Lists all active URL patterns.
   */
  #[CLI\Command(name: 'path-guardian:patterns', aliases: ['pgrdn:patterns'])]
  #[CLI\Help(description: 'List all active URL patterns.')]
  public function patterns(): void {
    $patterns = $this->patternMatcher->getPatterns();

    if (empty($patterns)) {
      $this->io()->warning('No patterns configured.');
      return;
    }

    $rows = [];
    foreach ($patterns as $index => $pattern) {
      $rows[] = [$index + 1, $pattern];
    }

    $this->io()->table(['#', 'Pattern'], $rows);
    $this->io()->note(count($patterns) . ' pattern(s) active.');
  }

  /**
   * Shows ban statistics.
   */
  #[CLI\Command(name: 'path-guardian:stats', aliases: ['pgrdn:stats'])]
  #[CLI\Help(description: 'Show suspicious request statistics from the flood table.')]
  public function stats(): void {
    $banned = $this->banProvider->findAll();
    $patterns = $this->patternMatcher->getPatterns();
    $config = $this->configFactory->get('path_guardian.settings');

    $totalBlocked = (int) $this->state->get('path_guardian.total_blocked', 0);
    $totalBanned = (int) $this->state->get('path_guardian.total_banned', 0);
    $logStats = $this->activityLogger->getStatistics();

    $this->io()->title('Path Guardian Statistics');
    $this->io()->listing([
      'Active patterns: ' . count($patterns),
      'Banned IPs: ' . count($banned),
      'Threshold: ' . ($config->get('threshold') ?? 5),
      'Window: ' . ($config->get('window') ?? 3600) . 's',
      'Total blocked (all time): ' . $totalBlocked,
      'Total banned (all time): ' . $totalBanned,
      'Log events today: ' . $logStats['today'],
      'Log events this week: ' . $logStats['this_week'],
    ]);

    if (!empty($banned)) {
      $this->io()->section('Recently banned IPs');
      $rows = [];
      foreach (array_slice($banned, 0, 10) as $record) {
        $rows[] = [
          $record['ip'],
          $this->geoIpResolver->format($record['ip']),
          $record['reason'] ?? '-',
          $record['created'] ? date('Y-m-d H:i:s', $record['created']) : '-',
          $record['expires'] !== NULL ? date('Y-m-d H:i:s', $record['expires']) : 'Permanent',
        ];
      }
      $this->io()->table(['IP', 'Location', 'Reason', 'Banned at', 'Expires'], $rows);
    }
  }

  /**
   * Formats a duration in seconds to a human-readable string.
   */
  protected function formatDuration(int $seconds): string {
    if ($seconds < 60) {
      return $seconds . 's';
    }
    if ($seconds < 3600) {
      return round($seconds / 60) . 'min';
    }
    if ($seconds < 86400) {
      return round($seconds / 3600, 1) . 'h';
    }
    return round($seconds / 86400, 1) . 'd';
  }

}
