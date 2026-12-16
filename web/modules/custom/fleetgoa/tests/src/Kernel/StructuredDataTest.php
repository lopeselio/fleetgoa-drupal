<?php

declare(strict_types=1);

namespace Drupal\Tests\fleetgoa\Kernel;

use Drupal\fleetgoa\StructuredData;
use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\fleetgoa\Traits\CarTypeTrait;
use PHPUnit\Framework\Attributes\Group;

/**
 * Checks the schema.org data search engines read from car pages.
 */
#[Group('fleetgoa')]
final class StructuredDataTest extends KernelTestBase {

  use CarTypeTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system', 'user', 'node', 'field', 'text', 'filter', 'file', 'image',
    'options', 'datetime', 'telephone', 'fleetgoa',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('node');
    $this->installEntitySchema('file');
    $this->installConfig(['filter', 'node']);
    $this->createCarType();
  }

  /**
   * Tests that car is a product priced per day.
   */
  public function testCarIsProductPricedPerDay(): void {
    $car = $this->createCar([
      'field_description' => ['value' => '<p>A <b>dark red</b> saloon.</p>', 'format' => 'plain_text'],
    ]);
    $data = $this->container->get(StructuredData::class)->forCar($car);

    $this->assertSame('Product', $data['@type']);
    $this->assertSame('Jaguar XF', $data['name']);
    $this->assertSame('A dark red saloon.', $data['description'], 'Markup is stripped from the description.');
    $this->assertSame('12000', $data['offers']['price']);
    $this->assertSame('INR', $data['offers']['priceCurrency']);
    $this->assertSame('DAY', $data['offers']['priceSpecification']['unitCode']);
    $this->assertSame('https://schema.org/InStock', $data['offers']['availability']);
    $this->assertArrayNotHasKey('image', $data, 'No image is claimed when the car has no photo.');
  }

  /**
   * Tests that unpublished car is out of stock.
   */
  public function testUnpublishedCarIsOutOfStock(): void {
    $data = $this->container->get(StructuredData::class)->forCar($this->createCar(['status' => 0]));
    $this->assertSame('https://schema.org/OutOfStock', $data['offers']['availability']);
  }

  /**
   * Tests that car without rate has no offer.
   */
  public function testCarWithoutRateHasNoOffer(): void {
    $data = $this->container->get(StructuredData::class)->forCar($this->createCar(['field_daily_rate' => NULL]));
    $this->assertArrayNotHasKey('offers', $data);
  }

}
