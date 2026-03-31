<?php

declare(strict_types=1);

namespace Drupal\path_guardian\Form;

use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;
use Drupal\path_guardian\BanProvider\BanProviderInterface;
use Drupal\path_guardian\Service\PatternMatcherInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Configuration form for Path Guardian.
 */
class PathGuardianSettingsForm extends ConfigFormBase {

  /**
   * The module handler.
   *
   * @var \Drupal\Core\Extension\ModuleHandlerInterface
   */
  protected ModuleHandlerInterface $moduleHandler;

  /**
   * The ban provider.
   *
   * @var \Drupal\path_guardian\BanProvider\BanProviderInterface
   */
  protected BanProviderInterface $banProvider;

  /**
   * The pattern matcher.
   *
   * @var \Drupal\path_guardian\Service\PatternMatcherInterface
   */
  protected PatternMatcherInterface $patternMatcher;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    $instance = parent::create($container);
    $instance->moduleHandler = $container->get('module_handler');
    $instance->banProvider = $container->get('path_guardian.ban_provider');
    $instance->patternMatcher = $container->get('path_guardian.pattern_matcher');
    return $instance;
  }

  /**
   * {@inheritdoc}
   */
  protected function getEditableConfigNames(): array {
    return ['path_guardian.settings'];
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'path_guardian_settings_form';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $config = $this->config('path_guardian.settings');

    // Status summary banner.
    $enabled = (bool) $config->get('enabled');
    $banned_count = count($this->banProvider->findAll());
    $pattern_count = count($this->patternMatcher->getPatterns());

    $status_label = $enabled
      ? $this->t('Path Guardian is <strong>enabled</strong>')
      : $this->t('Path Guardian is <strong>disabled</strong>');

    $banned_link = Url::fromRoute('path_guardian.banned_list')->toString();

    $form['status_summary'] = [
      '#type' => 'container',
      '#attributes' => [
        'class' => ['messages', $enabled ? 'messages--status' : 'messages--warning'],
      ],
      'status' => [
        '#markup' => '<p>' . $status_label . '</p>',
      ],
      'details' => [
        '#markup' => '<p>' . $this->t('@banned_count IP(s) currently banned | <a href="@url">View banned IPs</a>', [
          '@banned_count' => $banned_count,
          '@url' => $banned_link,
        ]) . '<br />'
        . $this->t('@pattern_count pattern(s) active', [
          '@pattern_count' => $pattern_count,
        ]) . '</p>',
      ],
    ];

    $form['general'] = [
      '#type' => 'details',
      '#title' => $this->t('General settings'),
      '#open' => TRUE,
    ];

    $form['general']['enabled'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Enable Path Guardian'),
      '#description' => $this->t('When disabled, no requests are intercepted.'),
      '#default_value' => $config->get('enabled'),
    ];

    $form['general']['ban_provider'] = [
      '#type' => 'select',
      '#title' => $this->t('Ban provider'),
      '#description' => $this->t('Backend used to store banned IPs. "Internal" uses a dedicated table managed by this module. "Core Ban" delegates to the Drupal Ban module (deprecated in D11).'),
      '#options' => [
        'internal' => $this->t('Internal (path_guardian_ban table)'),
        'core_ban' => $this->t('Core Ban module'),
      ],
      '#default_value' => $config->get('ban_provider'),
    ];

    $form['threshold_settings'] = [
      '#type' => 'details',
      '#title' => $this->t('Ban threshold'),
      '#open' => TRUE,
    ];

    $form['threshold_settings']['threshold'] = [
      '#type' => 'number',
      '#title' => $this->t('Threshold'),
      '#description' => $this->t('Number of suspicious requests before an IP is banned.'),
      '#default_value' => $config->get('threshold'),
      '#min' => 1,
      '#max' => 1000,
      '#required' => TRUE,
    ];

    $form['threshold_settings']['window'] = [
      '#type' => 'number',
      '#title' => $this->t('Time window (seconds)'),
      '#description' => $this->t('Period in seconds during which attempts are counted. Default: 3600 (1 hour).'),
      '#default_value' => $config->get('window'),
      '#min' => 60,
      '#max' => 86400,
      '#required' => TRUE,
    ];

    $form['threshold_settings']['ban_duration'] = [
      '#type' => 'number',
      '#title' => $this->t('Ban duration (seconds)'),
      '#description' => $this->t('Default ban duration in seconds. 0 = permanent ban. Examples: 3600 (1 hour), 86400 (1 day), 604800 (1 week).'),
      '#default_value' => $config->get('ban_duration') ?? 0,
      '#min' => 0,
      '#max' => 31536000,
    ];

    $form['geoip_section'] = [
      '#type' => 'details',
      '#title' => $this->t('GeoIP'),
      '#open' => FALSE,
    ];

    $form['geoip_section']['geoip_database_path'] = [
      '#type' => 'textfield',
      '#title' => $this->t('GeoLite2 database path'),
      '#description' => $this->t('Absolute path to the MaxMind GeoLite2-City.mmdb file. Leave empty to disable IP geolocation.'),
      '#default_value' => $config->get('geoip_database_path') ?? '',
      '#maxlength' => 512,
    ];

    $form['patterns_section'] = [
      '#type' => 'details',
      '#title' => $this->t('URL patterns'),
      '#open' => TRUE,
    ];

    $form['patterns_section']['patterns'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Suspicious URL patterns'),
      '#description' => $this->t('One pattern per line. Lines starting with # are comments. Matching is case-insensitive and uses substring search (str_contains).'),
      '#default_value' => $config->get('patterns'),
      '#rows' => 20,
    ];

    $form['whitelist_section'] = [
      '#type' => 'details',
      '#title' => $this->t('IP whitelist'),
      '#open' => TRUE,
    ];

    $form['whitelist_section']['ip_whitelist'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Whitelisted IPs'),
      '#description' => $this->t('One IP per line. Supports CIDR notation (e.g. 192.168.1.0/24). Whitelisted IPs are never blocked or banned.'),
      '#default_value' => $config->get('ip_whitelist'),
      '#rows' => 6,
    ];

    $form['messages_section'] = [
      '#type' => 'details',
      '#title' => $this->t('Response messages'),
      '#open' => FALSE,
    ];

    $form['messages_section']['block_message'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Block message (before ban)'),
      '#description' => $this->t('HTML message returned with 403 status when a suspicious URL is detected (before the threshold is reached).'),
      '#default_value' => $config->get('block_message'),
      '#rows' => 3,
    ];

    $form['messages_section']['ban_message'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Ban message'),
      '#description' => $this->t('HTML message returned with 403 status after an IP has been banned.'),
      '#default_value' => $config->get('ban_message'),
      '#rows' => 3,
    ];

    return parent::buildForm($form, $form_state);
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    parent::validateForm($form, $form_state);

    $threshold = (int) $form_state->getValue('threshold');
    if ($threshold < 1) {
      $form_state->setErrorByName('threshold', $this->t('Threshold must be at least 1.'));
    }

    $window = (int) $form_state->getValue('window');
    if ($window < 60) {
      $form_state->setErrorByName('window', $this->t('Time window must be at least 60 seconds.'));
    }

    $ban_provider = $form_state->getValue('ban_provider');
    if ($ban_provider === 'core_ban' && !$this->moduleHandler->moduleExists('ban')) {
      $form_state->setErrorByName('ban_provider', $this->t('The Ban module must be enabled to use the "Core Ban" provider.'));
    }

    $geoip_path = trim($form_state->getValue('geoip_database_path') ?? '');
    if ($geoip_path !== '' && !file_exists($geoip_path)) {
      $form_state->setErrorByName('geoip_database_path', $this->t('The GeoIP database file does not exist at the specified path.'));
    }
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $this->config('path_guardian.settings')
      ->set('enabled', (bool) $form_state->getValue('enabled'))
      ->set('ban_provider', $form_state->getValue('ban_provider'))
      ->set('threshold', (int) $form_state->getValue('threshold'))
      ->set('window', (int) $form_state->getValue('window'))
      ->set('patterns', $form_state->getValue('patterns'))
      ->set('ip_whitelist', $form_state->getValue('ip_whitelist'))
      ->set('ban_duration', (int) ($form_state->getValue('ban_duration') ?? 0))
      ->set('geoip_database_path', trim($form_state->getValue('geoip_database_path') ?? ''))
      ->set('ban_message', $form_state->getValue('ban_message'))
      ->set('block_message', $form_state->getValue('block_message'))
      ->save();

    parent::submitForm($form, $form_state);
  }

}
