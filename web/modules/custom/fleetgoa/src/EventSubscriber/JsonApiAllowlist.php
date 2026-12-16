<?php

declare(strict_types=1);

namespace Drupal\fleetgoa\EventSubscriber;

use Drupal\jsonapi\ResourceType\ResourceTypeBuildEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Exposes only what the booking site reads through JSON:API: cars and photos.
 *
 * JSON:API publishes every entity type by default. Turning off the rest
 * (users, enquiries, configuration) keeps the public API to the fields the
 * booking site needs, instead of relying on access checks alone.
 */
final class JsonApiAllowlist implements EventSubscriberInterface {

  /**
   * The car fields the booking site may read.
   */
  private const CAR_FIELDS = [
    'nid',
    'status',
    'title',
    'changed',
    'path',
    'field_booking_slug',
    'field_daily_rate',
    'field_description',
    'field_occasions',
    'field_photo',
    'field_seats',
  ];

  /**
   * The file fields needed to show a car photo.
   */
  private const FILE_FIELDS = ['uri', 'filemime'];

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    // ResourceTypeBuildEvents::BUILD, written out so this module still loads
    // on a site without JSON:API.
    return ['jsonapi.resource_type.build' => 'onBuild'];
  }

  /**
   * Turns off every resource and field the booking site does not read.
   */
  public function onBuild(ResourceTypeBuildEvent $event): void {
    $allowed = match ($event->getResourceTypeName()) {
      'node--car' => self::CAR_FIELDS,
      'file--file' => self::FILE_FIELDS,
      default => NULL,
    };
    if ($allowed === NULL) {
      $event->disableResourceType();
      return;
    }
    foreach ($event->getFields() as $field) {
      if (!in_array($field->getInternalName(), $allowed, TRUE)) {
        $event->disableField($field);
      }
    }
  }

}
