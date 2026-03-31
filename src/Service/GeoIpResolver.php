<?php

declare(strict_types=1);

namespace Drupal\path_guardian\Service;

use Drupal\Core\Config\ConfigFactoryInterface;
use GeoIp2\Database\Reader;
use GeoIp2\Exception\AddressNotFoundException;
use MaxMind\Db\Reader\InvalidDatabaseException;

/**
 * Resolves IP addresses to geographic locations using MaxMind GeoLite2.
 */
class GeoIpResolver {

  /**
   * In-memory cache for resolved IPs.
   *
   * @var array<string, array{country: string, country_name: string, city: string}|null>
   */
  protected array $cache = [];

  /**
   * The GeoIP2 database reader instance.
   */
  protected ?Reader $reader = NULL;

  /**
   * Whether initialization has been attempted.
   */
  protected bool $initialized = FALSE;

  /**
   * Constructs a GeoIpResolver.
   *
   * @param \Drupal\Core\Config\ConfigFactoryInterface $configFactory
   *   The config factory.
   */
  public function __construct(
    protected readonly ConfigFactoryInterface $configFactory,
  ) {}

  /**
   * Resolves an IP address to a geographic location.
   *
   * @param string $ip
   *   The IP address to resolve.
   *
   * @return array{country: string, country_name: string, city: string}|null
   *   Location data or NULL if unavailable.
   */
  public function resolve(string $ip): ?array {
    if (array_key_exists($ip, $this->cache)) {
      return $this->cache[$ip];
    }

    $reader = $this->getReader();
    if ($reader === NULL) {
      $this->cache[$ip] = NULL;
      return NULL;
    }

    try {
      $record = $reader->city($ip);
      $result = [
        'country' => $record->country->isoCode ?? '',
        'country_name' => $record->country->name ?? '',
        'city' => $record->city->name ?? '',
      ];
      $this->cache[$ip] = $result;
      return $result;
    }
    catch (AddressNotFoundException) {
      $this->cache[$ip] = NULL;
      return NULL;
    }
    catch (\Exception) {
      $this->cache[$ip] = NULL;
      return NULL;
    }
  }

  /**
   * Formats a location for display.
   *
   * @param string $ip
   *   The IP address.
   *
   * @return string
   *   Formatted location string (e.g. "FR - Paris") or "-".
   */
  public function format(string $ip): string {
    $location = $this->resolve($ip);
    if ($location === NULL || $location['country'] === '') {
      return '-';
    }

    if ($location['city'] !== '') {
      return $location['country'] . ' - ' . $location['city'];
    }

    return $location['country'];
  }

  /**
   * Checks if the GeoIP database is available.
   *
   * @return bool
   *   TRUE if the database is configured and readable.
   */
  public function isAvailable(): bool {
    return $this->getReader() !== NULL;
  }

  /**
   * Gets the GeoIP2 database reader, initializing it if needed.
   *
   * @return \GeoIp2\Database\Reader|null
   *   The reader or NULL if unavailable.
   */
  protected function getReader(): ?Reader {
    if ($this->initialized) {
      return $this->reader;
    }

    $this->initialized = TRUE;

    $path = $this->configFactory
      ->get('path_guardian.settings')
      ->get('geoip_database_path') ?? '';

    if ($path === '') {
      return NULL;
    }

    if (!file_exists($path) || !is_readable($path)) {
      return NULL;
    }

    try {
      $this->reader = new Reader($path);
    }
    catch (InvalidDatabaseException) {
      $this->reader = NULL;
    }

    return $this->reader;
  }

}
