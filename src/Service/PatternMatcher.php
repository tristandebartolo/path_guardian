<?php

declare(strict_types=1);

namespace Drupal\path_guardian\Service;

use Drupal\Core\Config\ConfigFactoryInterface;

/**
 * Matches request paths against configured suspicious URL patterns.
 */
class PatternMatcher implements PatternMatcherInterface {

  /**
   * Constructs a PatternMatcher.
   *
   * @param \Drupal\Core\Config\ConfigFactoryInterface $configFactory
   *   The config factory.
   */
  public function __construct(
    protected readonly ConfigFactoryInterface $configFactory,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function matches(string $path): bool {
    return $this->findMatch($path) !== NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function findMatch(string $path): ?string {
    $patterns = $this->getPatterns();
    $normalizedPath = $this->normalizePath($path);
    $pathLower = mb_strtolower($normalizedPath);

    foreach ($patterns as $pattern) {
      if (str_contains($pathLower, $pattern)) {
        return $pattern;
      }
    }

    return NULL;
  }

  /**
   * Normalizes a path by removing language prefixes, double slashes,
   * and common scanner probe prefixes.
   *
   * @param string $path
   *   The raw request path.
   *
   * @return string
   *   The normalized path.
   */
  protected function normalizePath(string $path): string {
    // Remove multiple consecutive slashes.
    $path = preg_replace('#/{2,}#', '/', $path);

    // Remove language prefixes (e.g. /fr/, /en/).
    $prefixes = $this->getLanguagePrefixes();
    if ($prefixes) {
      $escaped = array_map('preg_quote', $prefixes);
      $path = preg_replace('#^/(' . implode('|', $escaped) . ')/#', '/', $path);
    }

    // Remove common scanner probe prefixes.
    $path = preg_replace('#^/(blog|web|wordpress|site|cms|new|old|test|temp|backup)/#i', '/', $path);

    return $path;
  }

  /**
   * Gets configured language URL prefixes.
   *
   * @return string[]
   *   Array of language prefixes (e.g. ['fr', 'en']).
   */
  protected function getLanguagePrefixes(): array {
    $prefixes = $this->configFactory
      ->get('language.negotiation')
      ->get('url.prefixes') ?? [];

    return array_filter(array_values($prefixes));
  }

  /**
   * {@inheritdoc}
   */
  public function getPatterns(): array {
    $raw = $this->configFactory
      ->get('path_guardian.settings')
      ->get('patterns') ?? '';

    return array_values(array_filter(
      array_map(
        static fn(string $line): string => mb_strtolower(trim($line)),
        explode("\n", $raw),
      ),
      static fn(string $line): bool => $line !== '' && !str_starts_with($line, '#'),
    ));
  }

}
