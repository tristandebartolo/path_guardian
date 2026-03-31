<?php

declare(strict_types=1);

namespace Drupal\path_guardian\Form;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;
use Drupal\path_guardian\BanProvider\BanProviderInterface;
use Drupal\path_guardian\Logger\ActivityLoggerInterface;
use Drupal\path_guardian\Utility\IpUtils;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Form for manually banning an IP address or CIDR range.
 */
class BanIpForm extends FormBase {

  /**
   * Constructs a BanIpForm.
   */
  public function __construct(
    protected readonly BanProviderInterface $banProvider,
    protected readonly LoggerInterface $logger,
    protected readonly ActivityLoggerInterface $activityLogger,
    protected readonly TimeInterface $time,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('path_guardian.ban_provider'),
      $container->get('logger.channel.path_guardian'),
      $container->get('path_guardian.activity_logger'),
      $container->get('datetime.time'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'path_guardian_ban_ip_form';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $form['ip'] = [
      '#type' => 'textfield',
      '#title' => $this->t('IP address or CIDR range'),
      '#description' => $this->t('Enter an IP address (IPv4/IPv6) or CIDR range (e.g. 192.168.1.0/24).'),
      '#required' => TRUE,
      '#maxlength' => 43,
    ];

    $form['reason'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Reason'),
      '#description' => $this->t('Optional reason for the ban.'),
      '#maxlength' => 255,
    ];

    $form['expiration_type'] = [
      '#type' => 'radios',
      '#title' => $this->t('Expiration'),
      '#options' => [
        'permanent' => $this->t('Permanent'),
        'duration' => $this->t('Expires after duration'),
      ],
      '#default_value' => 'permanent',
    ];

    $form['duration'] = [
      '#type' => 'number',
      '#title' => $this->t('Duration (seconds)'),
      '#description' => $this->t('Ban duration in seconds. Examples: 3600 (1 hour), 86400 (1 day), 604800 (1 week).'),
      '#min' => 60,
      '#max' => 31536000,
      '#states' => [
        'visible' => [
          ':input[name="expiration_type"]' => ['value' => 'duration'],
        ],
        'required' => [
          ':input[name="expiration_type"]' => ['value' => 'duration'],
        ],
      ],
    ];

    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Ban this IP'),
      '#button_type' => 'primary',
    ];

    $form['actions']['cancel'] = [
      '#type' => 'link',
      '#title' => $this->t('Cancel'),
      '#url' => $this->buildCancelUrl(),
      '#attributes' => ['class' => ['button']],
    ];

    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    $ip = trim($form_state->getValue('ip'));

    if (!IpUtils::isValidIpOrCidr($ip)) {
      $form_state->setErrorByName('ip', $this->t('Please enter a valid IP address or CIDR range.'));
      return;
    }

    if ($this->banProvider->isBanned($ip)) {
      $form_state->setErrorByName('ip', $this->t('IP @ip is already banned.', [
        '@ip' => $ip,
      ]));
    }

    $expiration_type = $form_state->getValue('expiration_type');
    if ($expiration_type === 'duration') {
      $duration = $form_state->getValue('duration');
      if (empty($duration) || (int) $duration < 60) {
        $form_state->setErrorByName('duration', $this->t('Duration must be at least 60 seconds.'));
      }
    }
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $ip = trim($form_state->getValue('ip'));
    $reason = trim($form_state->getValue('reason') ?? '');
    $reason = $reason !== '' ? $reason : 'Manual ban via admin UI';

    $expires = NULL;
    if ($form_state->getValue('expiration_type') === 'duration') {
      $duration = (int) $form_state->getValue('duration');
      $expires = $this->time->getRequestTime() + $duration;
    }

    $this->banProvider->banIp($ip, $reason, $expires);
    $this->activityLogger->logManualBan($ip, 'admin');
    $this->logger->warning('IP @ip manually banned via admin UI.', ['@ip' => $ip]);

    $this->messenger()->addStatus($this->t('IP @ip has been banned.', [
      '@ip' => $ip,
    ]));

    $form_state->setRedirectUrl($this->buildCancelUrl());
  }

  /**
   * Builds the cancel URL (back to banned list).
   */
  protected function buildCancelUrl(): Url {
    return Url::fromRoute('path_guardian.banned_list');
  }

}
