<?php

declare(strict_types=1);

namespace Drupal\fleetgoa\Hook;

use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\fleetgoa\StructuredData;
use Drupal\node\NodeInterface;

/**
 * Adds JSON-LD to the <head> of car pages.
 */
final class StructuredDataHooks {

  public function __construct(
    private readonly RouteMatchInterface $routeMatch,
    private readonly StructuredData $structuredData,
  ) {}

  /**
   * Implements hook_page_attachments().
   *
   * @param array<mixed> $attachments
   *   The page attachments.
   */
  #[Hook('page_attachments')]
  public function pageAttachments(array &$attachments): void {
    $cache = CacheableMetadata::createFromRenderArray($attachments)->addCacheContexts(['route']);

    $node = $this->routeMatch->getParameter('node');
    if ($this->routeMatch->getRouteName() === 'entity.node.canonical' && $node instanceof NodeInterface && $node->bundle() === 'car') {
      $attachments['#attached']['html_head'][] = [
        [
          '#type' => 'html_tag',
          '#tag' => 'script',
          '#attributes' => ['type' => 'application/ld+json'],
          '#value' => json_encode($this->structuredData->forCar($node), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG),
        ],
        'fleetgoa_car_jsonld',
      ];
      $cache->addCacheableDependency($node);
    }

    $cache->applyTo($attachments);
  }

}
