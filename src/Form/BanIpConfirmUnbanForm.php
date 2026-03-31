<?php

declare(strict_types=1);

namespace Drupal\path_guardian\Form;

use Drupal\Core\Form\ConfirmFormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Url;
use Drupal\path_guardian\BanProvider\BanProviderInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Confirmation form for unbanning an IP address.
 */
class BanIpConfirmUnbanForm extends ConfirmFormBase {

  /**
   * The IP address to unban.
   *
   * @var string
   */
  protected string $ip;

  /**
   * Constructs a BanIpConfirmUnbanForm.
   *
   * @param \Drupal\path_guardian\BanProvider\BanProviderInterface $banProvider
   *   The ban provider.
   * @param \Psr\Log\LoggerInterface $logger
   *   The logger.
   */
  public function __construct(
    protected readonly BanProviderInterface $banProvider,
    protected readonly LoggerInterface $logger,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('path_guardian.ban_provider'),
      $container->get('logger.channel.path_guardian'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'path_guardian_confirm_unban_form';
  }

  /**
   * {@inheritdoc}
   */
  public function getQuestion(): TranslatableMarkup {
    return $this->t('Are you sure you want to unban IP @ip?', [
      '@ip' => $this->ip,
    ]);
  }

  /**
   * {@inheritdoc}
   */
  public function getDescription(): TranslatableMarkup {
    return $this->t('This IP will be able to access the site again. This action cannot be undone from this page.');
  }

  /**
   * {@inheritdoc}
   */
  public function getConfirmText(): TranslatableMarkup {
    return $this->t('Unban');
  }

  /**
   * {@inheritdoc}
   */
  public function getCancelUrl(): Url {
    return Url::fromRoute('path_guardian.banned_list');
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state, ?string $ip = NULL): array {
    $this->ip = $ip ?? '';

    if ($this->ip === '' || !$this->banProvider->isBanned($this->ip)) {
      $this->messenger()->addWarning($this->t('IP @ip is not currently banned.', [
        '@ip' => $this->ip,
      ]));
      $form_state->setRedirectUrl($this->getCancelUrl());
    }

    return parent::buildForm($form, $form_state);
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $this->banProvider->unbanIp($this->ip);
    $this->logger->notice('IP @ip manually unbanned via admin UI.', ['@ip' => $this->ip]);

    $this->messenger()->addStatus($this->t('IP @ip has been unbanned.', [
      '@ip' => $this->ip,
    ]));

    $form_state->setRedirectUrl($this->getCancelUrl());
  }

}
