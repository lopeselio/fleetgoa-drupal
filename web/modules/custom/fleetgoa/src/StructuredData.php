<?php

declare(strict_types=1);

namespace Drupal\fleetgoa;

use Drupal\Core\File\FileUrlGeneratorInterface;
use Drupal\file\FileInterface;
use Drupal\node\NodeInterface;

/**
 * Builds schema.org JSON-LD for car pages.
 *
 * Kept separate from the hook so the output can be tested without a request.
 */
final class StructuredData {

  public function __construct(private readonly FileUrlGeneratorInterface $fileUrlGenerator) {}

  /**
   * A Product with a per-day Offer for one car.
   *
   * @return array<string, mixed>
   *   The JSON-LD document, ready for json_encode().
   */
  public function forCar(NodeInterface $car, string $currency = 'INR'): array {
    $data = [
      '@context' => 'https://schema.org',
      '@type' => 'Product',
      'name' => $car->label(),
      'url' => $car->toUrl('canonical', ['absolute' => TRUE])->toString(),
      'category' => 'Chauffeur-driven car hire',
    ];

    $description = trim(strip_tags((string) $car->get('field_description')->value));
    if ($description !== '') {
      $data['description'] = mb_substr($description, 0, 300);
    }

    $photo = $car->get('field_photo')->entity;
    if ($photo instanceof FileInterface) {
      $data['image'] = $this->fileUrlGenerator->generateAbsoluteString($photo->getFileUri());
    }

    $rate = $car->get('field_daily_rate')->value;
    if ($rate !== NULL && $rate !== '') {
      $data['offers'] = [
        '@type' => 'Offer',
        'priceCurrency' => $currency,
        'price' => (string) (int) $rate,
        'availability' => $car->isPublished() ? 'https://schema.org/InStock' : 'https://schema.org/OutOfStock',
        'priceSpecification' => [
          '@type' => 'UnitPriceSpecification',
          'price' => (string) (int) $rate,
          'priceCurrency' => $currency,
          'unitCode' => 'DAY',
        ],
      ];
    }

    return $data;
  }

}
