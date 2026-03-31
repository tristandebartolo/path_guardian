<?php

declare(strict_types=1);

namespace Drupal\path_guardian;

use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Core\DependencyInjection\ServiceProviderBase;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\Yaml\Yaml;

/**
 * Dynamically resolves the active ban provider based on configuration.
 *
 * Reads the ban_provider setting directly from the YAML config file on disk,
 * since the Drupal config system is not yet available during container
 * compilation.
 */
class PathGuardianServiceProvider extends ServiceProviderBase {

  /**
   * {@inheritdoc}
   */
  public function alter(ContainerBuilder $container): void {
    $provider = $this->resolveProvider($container);
    $definition = $container->getDefinition('path_guardian.ban_provider');

    if ($provider === 'core_ban' && $container->has('ban.ip_manager')) {
      $definition->setClass('Drupal\path_guardian\BanProvider\CoreBanProvider');
      $definition->setArguments([new Reference('ban.ip_manager')]);
    }
    else {
      $definition->setClass('Drupal\path_guardian\BanProvider\InternalBanProvider');
      $definition->setArguments([
        new Reference('database'),
        new Reference('datetime.time'),
      ]);
    }
  }

  /**
   * Resolves the ban provider from the YAML config file on the filesystem.
   *
   * @param \Drupal\Core\DependencyInjection\ContainerBuilder $container
   *   The container builder.
   *
   * @return string
   *   The provider key ('internal' or 'core_ban').
   */
  private function resolveProvider(ContainerBuilder $container): string {
    $appRoot = $container->getParameter('app.root');

    // 1. Try config/sync (standard Drupal config sync directory).
    $candidates = [
      $appRoot . '/../config/sync/path_guardian.settings.yml',
    ];

    // 2. Also check the site-specific config sync if available.
    if ($container->hasParameter('site.path')) {
      $sitePath = $container->getParameter('site.path');
      $candidates[] = $appRoot . '/' . $sitePath . '/files/config_*/path_guardian.settings.yml';
    }

    foreach ($candidates as $candidate) {
      // Support glob patterns for config hash directories.
      $files = glob($candidate);
      if ($files) {
        foreach ($files as $file) {
          if (is_readable($file)) {
            $yaml = Yaml::parseFile($file);
            if (isset($yaml['ban_provider'])) {
              return $yaml['ban_provider'];
            }
          }
        }
      }
      elseif (!str_contains($candidate, '*') && file_exists($candidate) && is_readable($candidate)) {
        $yaml = Yaml::parseFile($candidate);
        if (isset($yaml['ban_provider'])) {
          return $yaml['ban_provider'];
        }
      }
    }

    // 3. Fallback: module's default install config.
    $moduleConfigPath = dirname(__DIR__) . '/config/install/path_guardian.settings.yml';
    if (file_exists($moduleConfigPath) && is_readable($moduleConfigPath)) {
      $yaml = Yaml::parseFile($moduleConfigPath);
      return $yaml['ban_provider'] ?? 'internal';
    }

    return 'internal';
  }

}
