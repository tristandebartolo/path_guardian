<?php

declare(strict_types=1);

namespace Drupal\path_guardian\Form;

use Drupal\Core\Database\Connection;
use Drupal\Core\Database\Query\PagerSelectExtender;
use Drupal\Core\Database\Query\TableSortExtender;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\State\StateInterface;
use Drupal\Core\Url;
use Drupal\path_guardian\Logger\ActivityLoggerInterface;
use Drupal\path_guardian\Service\GeoIpResolver;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Activity report form with filters, bulk operations, sorting and pagination.
 */
class ActivityReportForm extends FormBase {

  /**
   * Mapping of event types to human-readable labels.
   */
  protected const EVENT_TYPE_LABELS = [
    'suspicious' => 'Suspicious',
    'ban' => 'Ban',
    'unban' => 'Unban',
    'manual_ban' => 'Manual ban',
  ];

  /**
   * Constructs an ActivityReportForm.
   */
  public function __construct(
    protected readonly ActivityLoggerInterface $activityLogger,
    protected readonly Connection $database,
    protected readonly DateFormatterInterface $dateFormatter,
    RequestStack $requestStack,
    protected readonly StateInterface $state,
    protected readonly GeoIpResolver $geoIpResolver,
  ) {
    $this->requestStack = $requestStack;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('path_guardian.activity_logger'),
      $container->get('database'),
      $container->get('date.formatter'),
      $container->get('request_stack'),
      $container->get('state'),
      $container->get('path_guardian.geoip_resolver'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'path_guardian_activity_report_form';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $request = $this->requestStack->getCurrentRequest();
    $stats = $this->activityLogger->getStatistics();

    // Statistics summary.
    $total_blocked = (int) $this->state->get('path_guardian.total_blocked', 0);
    $total_banned = (int) $this->state->get('path_guardian.total_banned', 0);

    $form['stats'] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['messages', 'messages--status']],
      'counters' => [
        '#markup' => '<p>' . $this->t('Total blocked: @blocked | Total banned: @banned', [
          '@blocked' => $total_blocked,
          '@banned' => $total_banned,
        ]) . '</p>',
      ],
      'activity' => [
        '#markup' => '<p>' . $this->t('Log events: @total | Today: @today | This week: @week | This month: @month', [
          '@total' => $stats['total_events'],
          '@today' => $stats['today'],
          '@week' => $stats['this_week'],
          '@month' => $stats['this_month'],
        ]) . '</p>',
      ],
    ];

    // Filters.
    $filters = $this->getFilters($request);

    $form['filters'] = [
      '#type' => 'details',
      '#title' => $this->t('Filters'),
      '#open' => !empty($filters),
    ];

    $form['filters']['ip'] = [
      '#type' => 'textfield',
      '#title' => $this->t('IP'),
      '#default_value' => $filters['ip'] ?? '',
      '#size' => 20,
      '#maxlength' => 43,
    ];

    $form['filters']['event_type'] = [
      '#type' => 'select',
      '#title' => $this->t('Type'),
      '#options' => ['all' => $this->t('All')] + array_map([$this, 't'], self::EVENT_TYPE_LABELS),
      '#default_value' => $filters['event_type'] ?? 'all',
    ];

    $form['filters']['date_from'] = [
      '#type' => 'date',
      '#title' => $this->t('From'),
      '#default_value' => $filters['date_from_raw'] ?? '',
    ];

    $form['filters']['date_to'] = [
      '#type' => 'date',
      '#title' => $this->t('To'),
      '#default_value' => $filters['date_to_raw'] ?? '',
    ];

    $form['filters']['filter_actions'] = ['#type' => 'actions'];
    $form['filters']['filter_actions']['filter'] = [
      '#type' => 'submit',
      '#value' => $this->t('Filter'),
      '#submit' => ['::filterSubmit'],
    ];
    $form['filters']['filter_actions']['reset'] = [
      '#type' => 'submit',
      '#value' => $this->t('Reset'),
      '#submit' => ['::resetSubmit'],
    ];

    // Bulk operations.
    $form['bulk'] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['path-guardian-bulk']],
    ];
    $form['bulk']['operation'] = [
      '#type' => 'select',
      '#title' => $this->t('Action'),
      '#title_display' => 'invisible',
      '#options' => [
        'delete' => $this->t('Delete selected'),
      ],
    ];
    $form['bulk']['apply'] = [
      '#type' => 'submit',
      '#value' => $this->t('Apply'),
      '#submit' => ['::bulkSubmit'],
      '#validate' => ['::bulkValidate'],
    ];

    // Build table with sorting and pagination.
    $header = [
      'created' => [
        'data' => $this->t('Date'),
        'field' => 'l.created',
        'sort' => 'desc',
        'specifier' => 'created',
      ],
      'ip' => [
        'data' => $this->t('IP'),
        'field' => 'l.ip',
        'specifier' => 'ip',
      ],
      'location' => ['data' => $this->t('Location')],
      'path' => ['data' => $this->t('Path')],
      'pattern' => ['data' => $this->t('Pattern')],
      'event_type' => [
        'data' => $this->t('Type'),
        'field' => 'l.event_type',
        'specifier' => 'event_type',
      ],
      'user_agent' => ['data' => $this->t('User-Agent')],
    ];

    $query = $this->database->select('path_guardian_log', 'l')
      ->fields('l')
      ->extend(TableSortExtender::class)
      ->extend(PagerSelectExtender::class)
      ->orderByHeader($header)
      ->limit(50);

    // Apply filters.
    if (!empty($filters['ip'])) {
      $query->condition('l.ip', '%' . $this->database->escapeLike($filters['ip']) . '%', 'LIKE');
    }
    if (!empty($filters['event_type'])) {
      $query->condition('l.event_type', $filters['event_type']);
    }
    if (!empty($filters['date_from'])) {
      $query->condition('l.created', (int) $filters['date_from'], '>=');
    }
    if (!empty($filters['date_to'])) {
      $query->condition('l.created', (int) $filters['date_to'], '<=');
    }

    $result = $query->execute();
    $options = [];

    foreach ($result as $row) {
      $ua = $row->user_agent ?? '';
      $ua_short = mb_strlen($ua) > 60 ? mb_substr($ua, 0, 60) . '...' : $ua;
      $path_display = mb_strlen($row->path) > 80 ? mb_substr($row->path, 0, 80) . '...' : $row->path;

      $options[$row->lid] = [
        'created' => $this->dateFormatter->format((int) $row->created, 'short'),
        'ip' => $row->ip,
        'location' => $this->geoIpResolver->format($row->ip),
        'path' => $path_display,
        'pattern' => $row->pattern ?? '-',
        'event_type' => self::EVENT_TYPE_LABELS[$row->event_type] ?? $row->event_type,
        'user_agent' => [
          'data' => ['#markup' => $ua_short ?: '-'],
          'title' => $ua,
        ],
      ];
    }

    $form['events'] = [
      '#type' => 'tableselect',
      '#header' => $header,
      '#options' => $options,
      '#empty' => $this->t('No activity recorded yet.'),
    ];

    $form['pager'] = ['#type' => 'pager'];

    // Clear all button.
    $form['clear_actions'] = ['#type' => 'actions'];
    $form['clear_actions']['clear_all'] = [
      '#type' => 'submit',
      '#value' => $this->t('Clear all logs'),
      '#submit' => ['::clearAllSubmit'],
      '#button_type' => 'danger',
      '#attributes' => [
        'onclick' => 'return confirm("' . $this->t('Are you sure you want to delete all log entries?') . '");',
      ],
    ];

    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    // Default submit does nothing.
  }

  /**
   * Submit handler for the Filter button.
   */
  public function filterSubmit(array &$form, FormStateInterface $form_state): void {
    $query = [];

    $ip = trim($form_state->getValue('ip') ?? '');
    if ($ip !== '') {
      $query['ip'] = $ip;
    }

    $event_type = $form_state->getValue('event_type');
    if ($event_type !== NULL && $event_type !== 'all') {
      $query['event_type'] = $event_type;
    }

    $date_from = $form_state->getValue('date_from');
    if ($date_from !== NULL && $date_from !== '') {
      $query['date_from'] = $date_from;
    }

    $date_to = $form_state->getValue('date_to');
    if ($date_to !== NULL && $date_to !== '') {
      $query['date_to'] = $date_to;
    }

    $form_state->setRedirectUrl(
      Url::fromRoute('path_guardian.activity_report', [], ['query' => $query]),
    );
  }

  /**
   * Submit handler for the Reset button.
   */
  public function resetSubmit(array &$form, FormStateInterface $form_state): void {
    $form_state->setRedirectUrl(
      Url::fromRoute('path_guardian.activity_report'),
    );
  }

  /**
   * Validation handler for bulk operations.
   */
  public function bulkValidate(array &$form, FormStateInterface $form_state): void {
    $selected = array_filter($form_state->getValue('events') ?? []);
    if (empty($selected)) {
      $form_state->setErrorByName('events', $this->t('Please select at least one entry.'));
    }
  }

  /**
   * Submit handler for bulk operations.
   */
  public function bulkSubmit(array &$form, FormStateInterface $form_state): void {
    $selected = array_filter($form_state->getValue('events') ?? []);
    $lids = array_map('intval', array_values($selected));

    $count = $this->activityLogger->deleteEvents($lids);
    $this->messenger()->addStatus($this->formatPlural(
      $count,
      '1 log entry deleted.',
      '@count log entries deleted.',
    ));
  }

  /**
   * Submit handler for clearing all logs.
   */
  public function clearAllSubmit(array &$form, FormStateInterface $form_state): void {
    $count = $this->activityLogger->deleteAll();
    $this->messenger()->addStatus($this->t('All @count log entries have been deleted.', [
      '@count' => $count,
    ]));
  }

  /**
   * Extracts filter values from the current request.
   *
   * @param \Symfony\Component\HttpFoundation\Request|null $request
   *   The current request.
   *
   * @return array<string, mixed>
   *   Filter values.
   */
  protected function getFilters($request): array {
    if ($request === NULL) {
      return [];
    }

    $filters = [];

    $ip = $request->query->get('ip');
    if ($ip !== NULL && $ip !== '') {
      $filters['ip'] = (string) $ip;
    }

    $event_type = $request->query->get('event_type');
    if ($event_type !== NULL && $event_type !== '' && $event_type !== 'all') {
      $filters['event_type'] = (string) $event_type;
    }

    $date_from = $request->query->get('date_from');
    if ($date_from !== NULL && $date_from !== '') {
      $filters['date_from_raw'] = (string) $date_from;
      $timestamp = strtotime((string) $date_from);
      if ($timestamp !== FALSE) {
        $filters['date_from'] = $timestamp;
      }
    }

    $date_to = $request->query->get('date_to');
    if ($date_to !== NULL && $date_to !== '') {
      $filters['date_to_raw'] = (string) $date_to;
      $timestamp = strtotime((string) $date_to . ' 23:59:59');
      if ($timestamp !== FALSE) {
        $filters['date_to'] = $timestamp;
      }
    }

    return $filters;
  }

}
