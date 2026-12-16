<?php

declare(strict_types=1);

namespace Drupal\fleetgoa\Plugin\Block;

use Drupal\Core\Block\Attribute\Block;
use Drupal\Core\Block\BlockBase;
use Drupal\Core\Cache\Cache;
use Drupal\Core\Form\FormBuilderInterface;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\Plugin\Context\EntityContextDefinition;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\fleetgoa\Form\EnquiryForm;
use Drupal\node\NodeInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Shows "Ask about this car" on car pages, and nothing anywhere else.
 */
#[Block(
  id: 'fleetgoa_enquiry',
  admin_label: new TranslatableMarkup('Ask about this car'),
  category: new TranslatableMarkup('FleetGoa'),
  context_definitions: [
    'node' => new EntityContextDefinition('entity:node', new TranslatableMarkup('Car'), required: FALSE),
  ],
)]
final class EnquiryBlock extends BlockBase implements ContainerFactoryPluginInterface {

  public function __construct(array $configuration, $plugin_id, $plugin_definition, protected readonly FormBuilderInterface $formBuilder) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): static {
    return new static($configuration, $plugin_id, $plugin_definition, $container->get('form_builder'));
  }

  /**
   * {@inheritdoc}
   */
  public function build(): array {
    $car = $this->getContextValue('node');
    if (!$car instanceof NodeInterface || $car->bundle() !== 'car') {
      return [];
    }
    return [
      'heading' => [
        '#type' => 'html_tag',
        '#tag' => 'h2',
        '#value' => $this->t('Ask about this car'),
        '#attributes' => ['id' => 'enquire'],
      ],
      'form' => $this->formBuilder->getForm(EnquiryForm::class, $car),
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function getCacheContexts(): array {
    // The form reads utm_source from the query string.
    return Cache::mergeContexts(parent::getCacheContexts(), ['route', 'url.query_args:utm_source']);
  }

}
