<?php

declare(strict_types=1);

namespace Drupal\Tests\fleetgoa\Functional;

use Drupal\fleetgoa\Form\EnquiryForm;
use Drupal\node\NodeInterface;
use Drupal\Tests\BrowserTestBase;
use Drupal\Tests\fleetgoa\Traits\CarTypeTrait;
use PHPUnit\Framework\Attributes\Group;

/**
 * A visitor asking about a car, as they would in a browser.
 */
#[Group('fleetgoa')]
final class EnquiryFormTest extends BrowserTestBase {

  use CarTypeTrait;

  protected static $modules = ['block', 'node', 'image', 'options', 'datetime', 'telephone', 'fleetgoa'];

  protected $defaultTheme = 'stark';

  private NodeInterface $car;

  protected function setUp(): void {
    parent::setUp();
    $this->createCarType();
    $this->car = $this->createCar();
    $this->drupalPlaceBlock('fleetgoa_enquiry', [
      'region' => 'content',
      'context_mapping' => ['node' => '@node.node_route_context:node'],
    ]);
  }

  private function enquiries(): array {
    $storage = $this->container->get('entity_type.manager')->getStorage('fleetgoa_enquiry');
    $storage->resetCache();
    return $storage->loadMultiple();
  }

  private function send(array $edit = [], array $query = []): void {
    $this->drupalGet($this->car->toUrl(), ['query' => $query]);
    $this->submitForm($edit + ['name' => 'Asha', 'phone' => '+91 98765 43210'], 'Ask about the Jaguar XF');
  }

  public function testVisitorCanAskAboutACar(): void {
    $this->send(['event_date' => date('Y-m-d', strtotime('+30 days')), 'message' => 'Arrival at 4pm'], ['utm_source' => 'instagram']);

    $this->assertSession()->pageTextContains('Thanks, Asha. We have your enquiry');
    $enquiries = $this->enquiries();
    $this->assertCount(1, $enquiries);
    $enquiry = reset($enquiries);
    $this->assertSame($this->car->id(), $enquiry->get('car')->target_id);
    $this->assertSame('instagram', $enquiry->get('source')->value);
    $this->assertSame('Arrival at 4pm', $enquiry->get('message')->value);
  }

  public function testShortPhoneNumberIsRejected(): void {
    $this->send(['phone' => '12345']);
    $this->assertSession()->pageTextContains('Enter a phone number with 10 to 15 digits');
    $this->assertEmpty($this->enquiries());
  }

  public function testPastDateIsRejected(): void {
    $this->send(['event_date' => '2020-01-01']);
    $this->assertSession()->pageTextContains('Choose today or a date in the future.');
    $this->assertEmpty($this->enquiries());
  }

  public function testHoneypotStopsBots(): void {
    $this->send(['website' => 'https://spam.example']);
    $this->assertSession()->pageTextContains('Sorry, we could not send that.');
    $this->assertEmpty($this->enquiries());
  }

  public function testOneVisitorIsLimitedPerHour(): void {
    for ($i = 0; $i < EnquiryForm::FLOOD_LIMIT; $i++) {
      $this->send();
    }
    $this->send();
    $this->assertSession()->pageTextContains('You have sent several enquiries in the last hour.');
    $this->assertCount(EnquiryForm::FLOOD_LIMIT, $this->enquiries());
  }

  public function testFormShowsOnCarPagesOnly(): void {
    $this->drupalCreateContentType(['type' => 'page']);
    $page = $this->drupalCreateNode(['type' => 'page', 'title' => 'About us']);
    $this->drupalGet($page->toUrl());
    $this->assertSession()->pageTextNotContains('Ask about this car');

    $this->drupalGet($this->car->toUrl());
    $this->assertSession()->pageTextContains('Ask about this car');
  }

  public function testCarPageCarriesStructuredData(): void {
    $this->drupalGet($this->car->toUrl());
    $json = $this->assertSession()->elementExists('css', 'script[type="application/ld+json"]')->getHtml();
    $data = json_decode($json, TRUE, flags: JSON_THROW_ON_ERROR);
    $this->assertSame('Jaguar XF', $data['name']);
    $this->assertSame('DAY', $data['offers']['priceSpecification']['unitCode']);
  }

  public function testReportIsForStaffOnly(): void {
    $this->drupalGet('/admin/reports/enquiries');
    $this->assertSession()->statusCodeEquals(403);

    $this->send();
    $this->drupalLogin($this->drupalCreateUser(['administer fleetgoa enquiries', 'access administration pages']));
    $this->drupalGet('/admin/reports/enquiries');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->elementTextContains('css', 'table', 'Jaguar XF');
  }

}
