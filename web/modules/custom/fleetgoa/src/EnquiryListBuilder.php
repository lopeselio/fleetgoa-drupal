<?php

declare(strict_types=1);

namespace Drupal\fleetgoa;

use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityListBuilder;
use Drupal\Core\Entity\EntityTypeInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Drupal\fleetgoa\Entity\Enquiry;

/**
 * Lists enquiries, newest first, with the car and status at a glance.
 */
final class EnquiryListBuilder extends EntityListBuilder {

  /**
   * The date formatter.
   */
  protected DateFormatterInterface $dateFormatter;

  /**
   * {@inheritdoc}
   */
  public static function createInstance(ContainerInterface $container, EntityTypeInterface $entity_type): static {
    $instance = parent::createInstance($container, $entity_type);
    $instance->dateFormatter = $container->get('date.formatter');
    return $instance;
  }

  /**
   * {@inheritdoc}
   *
   * @return array<int|string, int|string>
   *   Enquiry IDs, newest first.
   */
  protected function getEntityIds(): array {
    $query = $this->getStorage()->getQuery()
      ->accessCheck(TRUE)
      ->sort('created', 'DESC')
      ->pager($this->limit);
    return $query->execute();
  }

  /**
   * {@inheritdoc}
   *
   * @return array<string, mixed>
   *   The table header.
   */
  public function buildHeader(): array {
    return [
      'name' => $this->t('Name'),
      'phone' => $this->t('Phone'),
      'car' => $this->t('Car'),
      'event_date' => $this->t('Event date'),
      'status' => $this->t('Status'),
      'created' => $this->t('Received'),
    ] + parent::buildHeader();
  }

  /**
   * {@inheritdoc}
   *
   * @return array<string, mixed>
   *   One table row.
   */
  public function buildRow(EntityInterface $entity): array {
    assert($entity instanceof Enquiry);
    $car = $entity->get('car')->entity;
    return [
      'name' => $entity->label(),
      'phone' => $entity->get('phone')->value,
      'car' => $car ? $car->toLink() : '',
      'event_date' => $entity->get('event_date')->value ?? '',
      'status' => Enquiry::STATUSES[$entity->get('status')->value] ?? '',
      'created' => $this->dateFormatter->format((int) $entity->get('created')->value, 'short'),
    ] + parent::buildRow($entity);
  }

}
