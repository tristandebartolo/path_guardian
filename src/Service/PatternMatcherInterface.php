<?php

declare(strict_types=1);

namespace Drupal\path_guardian\Service;

/**
 * Interface for the URL pattern matching service.
 */
interface PatternMatcherInterface {

  /**
   * Checks if a request path matches any suspicious pattern.
   *
   * @param string $path
   *   The request path to check (e.g. "/wp-admin").
   *
   * @return bool
   *   TRUE if the path matches at least one suspicious pattern.
   */
  public function matches(string $path): bool;

  /**
   * Returns the first pattern that matches the given path, or NULL.
   *
   * @param string $path
   *   The request path to check.
   *
   * @return string|null
   *   The matched pattern string, or NULL if no match.
   */
  public function findMatch(string $path): ?string;

  /**
   * Returns all active patterns from configuration.
   *
   * @return string[]
   *   Array of lowercase pattern strings, excluding comments and blank lines.
   */
  public function getPatterns(): array;

}
