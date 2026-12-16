<?php

declare(strict_types=1);

namespace Drupal\fleetgoa\Controller;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\DependencyInjection\AutowireTrait;
use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Url;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Enquiries and bookings per car and per traffic source over a period.
 *
 * The booking rate (booked / enquiries) is the number to watch when a car
 * page or a campaign changes.
 */
final class EnquiryReportController implements ContainerInjectionInterface {

  use AutowireTrait;
  use StringTranslationTrait;

  public const PERIODS = [7, 30, 90, 365];

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly TimeInterface $time,
    private readonly RequestStack $requestStack,
  ) {}

  /**
   * Builds the report page for the chosen period.
   *
   * @return array<string, mixed>
   *   A render array.
   */
  public function __invoke(): array {
    $days = (int) $this->requestStack->getCurrentRequest()?->query->get('days', 30);
    $days = in_array($days, self::PERIODS, TRUE) ? $days : 30;
    $since = $this->time->getRequestTime() - $days * 86400;

    $links = [];
    foreach (self::PERIODS as $period) {
      $links[] = [
        'title' => $this->formatPlural($period, 'Last day', 'Last @count days'),
        'url' => Url::fromRoute('fleetgoa.enquiry_report', [], ['query' => ['days' => $period]]),
        'attributes' => $period === $days ? ['aria-current' => 'page'] : [],
      ];
    }

    return [
      'periods' => ['#theme' => 'links', '#links' => $links, '#attributes' => ['class' => ['inline']]],
      'by_car' => $this->table('car', $since, $this->t('By car')),
      'by_source' => $this->table('source', $since, $this->t('By traffic source')),
      '#cache' => [
        'tags' => ['fleetgoa_enquiry_list', 'node_list:car'],
        'contexts' => ['url.query_args:days', 'user.permissions'],
        'max-age' => 3600,
      ],
    ];
  }

  /**
   * One table of enquiries grouped by a field, split by status.
   *
   * @param string $field
   *   The enquiry field to group by: car or source.
   * @param int $since
   *   Only enquiries received at or after this Unix time.
   * @param \Drupal\Core\StringTranslation\TranslatableMarkup $caption
   *   The table caption.
   *
   * @return array<string, mixed>
   *   A table render array.
   */
  private function table(string $field, int $since, TranslatableMarkup $caption): array {
    $storage = $this->entityTypeManager->getStorage('fleetgoa_enquiry');
    $rows = $storage->getAggregateQuery()
      ->accessCheck(TRUE)
      ->condition('created', $since, '>=')
      ->groupBy($field . ($field === 'car' ? '.target_id' : ''))
      ->groupBy('status')
      ->aggregate('id', 'COUNT')
      ->execute();

    $groups = [];
    foreach ($rows as $row) {
      $group = (string) ($row[$field] ?? '');
      $groups[$group][$row['status']] = (int) $row['id_count'];
    }

    $labels = [];
    if ($field === 'car' && $groups) {
      foreach ($this->entityTypeManager->getStorage('node')->loadMultiple(array_filter(array_keys($groups))) as $id => $car) {
        $labels[$id] = $car->toLink();
      }
    }

    $out = [];
    foreach ($groups as $group => $counts) {
      $total = array_sum($counts);
      $booked = $counts['booked'] ?? 0;
      $out[] = [
        'sort' => $total,
        'data' => [
          $labels[$group] ?? ($group === '' ? ($field === 'car' ? $this->t('No car') : $this->t('Direct')) : $group),
          $total,
          $counts['contacted'] ?? 0,
          $booked,
          $total ? round(100 * $booked / $total) . '%' : '0%',
        ],
      ];
    }
    usort($out, fn($a, $b) => $b['sort'] <=> $a['sort']);

    return [
      '#type' => 'table',
      '#caption' => $caption,
      '#header' => [
        $field === 'car' ? $this->t('Car') : $this->t('Source'),
        $this->t('Enquiries'),
        $this->t('Contacted'),
        $this->t('Booked'),
        $this->t('Booking rate'),
      ],
      '#rows' => array_column($out, 'data'),
      '#empty' => $this->t('No enquiries in this period.'),
    ];
  }

}
