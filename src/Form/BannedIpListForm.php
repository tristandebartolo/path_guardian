<?php

declare(strict_types=1);

namespace Drupal\path_guardian\Form;

use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;
use Drupal\path_guardian\BanProvider\BanProviderInterface;
use Drupal\path_guardian\Service\GeoIpResolver;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Form displaying banned IPs with tableselect and bulk unban.
 */
class BannedIpListForm extends FormBase {

  /**
   * Constructs a BannedIpListForm.
   */
  public function __construct(
    protected readonly BanProviderInterface $banProvider,
    protected readonly DateFormatterInterface $dateFormatter,
    protected readonly LoggerInterface $logger,
    protected readonly GeoIpResolver $geoIpResolver,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('path_guardian.ban_provider'),
      $container->get('date.formatter'),
      $container->get('logger.channel.path_guardian'),
      $container->get('path_guardian.geoip_resolver'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'path_guardian_banned_ip_list_form';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $banned = $this->banProvider->findAll();

    $form['summary'] = [
      '#markup' => '<p>' . $this->t('@count IP(s) currently banned.', [
        '@count' => count($banned),
      ]) . '</p>',
    ];

    if (empty($banned)) {
      $form['empty'] = [
        '#markup' => '<p>' . $this->t('No IPs are currently banned.') . '</p>',
      ];
      return $form;
    }

    $header = [
      'ip' => ['data' => $this->t('IP address'), 'field' => 'ip'],
      'location' => ['data' => $this->t('Location')],
      'reason' => ['data' => $this->t('Reason')],
      'created' => [
        'data' => $this->t('Banned on'),
        'field' => 'created',
        'sort' => 'desc',
      ],
      'expires' => ['data' => $this->t('Expires')],
      'operations' => $this->t('Operations'),
    ];

    $options = [];
    foreach ($banned as $record) {
      $reason = $record['reason'] ?? '-';
      if (mb_strlen($reason) > 80) {
        $reason = mb_substr($reason, 0, 80) . '...';
      }

      $expires_display = $record['expires'] !== NULL
        ? $this->dateFormatter->format($record['expires'], 'short')
        : $this->t('Permanent');

      $options[$record['ip']] = [
        'ip' => $record['ip'],
        'location' => $this->geoIpResolver->format($record['ip']),
        'reason' => $reason,
        'created' => $this->dateFormatter->format($record['created'], 'short'),
        'expires' => $expires_display,
        'operations' => [
          'data' => [
            '#type' => 'operations',
            '#links' => [
              'unban' => [
                'title' => $this->t('Unban'),
                'url' => Url::fromRoute('path_guardian.unban_ip', [
                  'ip' => $record['ip'],
                ]),
              ],
            ],
          ],
        ],
      ];
    }

    $form['banned'] = [
      '#type' => 'tableselect',
      '#header' => $header,
      '#options' => $options,
      '#empty' => $this->t('No IPs are currently banned.'),
    ];

    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['unban_selected'] = [
      '#type' => 'submit',
      '#value' => $this->t('Unban selected'),
      '#button_type' => 'danger',
    ];

    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    $selected = array_filter($form_state->getValue('banned') ?? []);
    if (empty($selected)) {
      $form_state->setErrorByName('banned', $this->t('Please select at least one IP to unban.'));
    }
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $selected = array_filter($form_state->getValue('banned') ?? []);
    $count = 0;

    foreach ($selected as $ip) {
      $this->banProvider->unbanIp($ip);
      $this->logger->warning('IP @ip unbanned via bulk operation.', ['@ip' => $ip]);
      $count++;
    }

    $this->messenger()->addStatus($this->formatPlural(
      $count,
      '1 IP has been unbanned.',
      '@count IPs have been unbanned.',
    ));
  }

}
