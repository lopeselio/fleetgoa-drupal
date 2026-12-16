<?php

declare(strict_types=1);

namespace Drupal\Tests\fleetgoa\Traits;

use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\node\NodeInterface;

/**
 * Builds the Car content type (the site keeps it in config/sync) for tests.
 */
trait CarTypeTrait {

  /**
   * Creates the Car content type with the fields the module reads.
   */
  protected function createCarType(): void {
    NodeType::create(['type' => 'car', 'name' => 'Car'])->save();
    foreach ([
      'field_daily_rate' => 'integer',
      'field_seats' => 'integer',
      'field_description' => 'text_long',
      'field_booking_slug' => 'string',
    ] as $name => $type) {
      FieldStorageConfig::create(['field_name' => $name, 'entity_type' => 'node', 'type' => $type])->save();
      FieldConfig::create(['field_name' => $name, 'entity_type' => 'node', 'bundle' => 'car', 'label' => $name])->save();
    }
    FieldStorageConfig::create(['field_name' => 'field_photo', 'entity_type' => 'node', 'type' => 'image'])->save();
    FieldConfig::create(['field_name' => 'field_photo', 'entity_type' => 'node', 'bundle' => 'car', 'label' => 'Photo'])->save();
  }

  /**
   * Creates and saves a published car, with overridable values.
   *
   * @param array<string, mixed> $values
   *   Field values that replace the defaults.
   */
  protected function createCar(array $values = []): NodeInterface {
    $car = Node::create($values + [
      'type' => 'car',
      'title' => 'Jaguar XF',
      'status' => 1,
      'field_daily_rate' => 12000,
      'field_seats' => 4,
    ]);
    $car->save();
    return $car;
  }

}
