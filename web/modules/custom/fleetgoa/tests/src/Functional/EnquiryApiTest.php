<?php

declare(strict_types=1);

namespace Drupal\Tests\fleetgoa\Functional;

use Drupal\fleetgoa\Controller\EnquiryApiController;
use Drupal\fleetgoa\Entity\Enquiry;
use Drupal\node\NodeInterface;
use Drupal\Tests\BrowserTestBase;
use Drupal\Tests\fleetgoa\Traits\CarTypeTrait;
use PHPUnit\Framework\Attributes\Group;
use Psr\Http\Message\ResponseInterface;

/**
 * The booking site sending leads in, and reading cars through JSON:API.
 */
#[Group('fleetgoa')]
final class EnquiryApiTest extends BrowserTestBase {

  use CarTypeTrait;

  private const KEY = 'test-key-0123456789';

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['node', 'image', 'options', 'datetime', 'telephone', 'jsonapi', 'fleetgoa'];

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * A car that is also on the booking site.
   */
  private NodeInterface $car;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->createCarType();
    // JSON:API builds its routes per bundle: let it see the new Car type.
    $this->rebuildAll();
    $this->car = $this->createCar(['field_booking_slug' => 'jaguar-xjl-white']);
    $this->writeSettings([
      'settings' => ['fleetgoa_api_key' => (object) ['value' => self::KEY, 'required' => TRUE]],
    ]);
  }

  /**
   * Posts a body to the enquiries API.
   *
   * @param array<string, mixed>|string $body
   *   The body: an array is sent as JSON, a string as it is.
   * @param string|null $key
   *   The key to send, or NULL for none.
   */
  private function post(array|string $body, ?string $key = self::KEY): ResponseInterface {
    return $this->getHttpClient()->request('POST', $this->buildUrl('/api/fleetgoa/enquiries'), [
      'http_errors' => FALSE,
      'headers' => array_filter(['Content-Type' => 'application/json', 'X-FleetGoa-Key' => $key]),
      'body' => is_string($body) ? $body : json_encode($body),
    ]);
  }

  /**
   * Decodes a JSON response.
   *
   * @return array<string, mixed>
   *   The decoded body.
   */
  private function json(ResponseInterface $response): array {
    return json_decode((string) $response->getBody(), TRUE, 8, JSON_THROW_ON_ERROR);
  }

  /**
   * Tests that a lead is saved and linked to the car by its booking slug.
   */
  public function testLeadIsSavedAgainstTheCar(): void {
    $response = $this->post([
      'name' => 'Asha Naik',
      'phone' => '+91 98765 43210',
      'email' => 'asha@example.com',
      'car_slug' => 'jaguar-xjl-white',
      'event_date' => date('Y-m-d', strtotime('+30 days')),
      'message' => 'Occasion: wedding day.',
    ]);
    $this->assertSame(201, $response->getStatusCode());
    $this->assertSame((int) $this->car->id(), $this->json($response)['car']);

    $enquiry = Enquiry::load($this->json($response)['id']);
    $this->assertSame('Asha Naik', $enquiry->get('name')->value);
    $this->assertSame('asha@example.com', $enquiry->get('email')->value);
    $this->assertSame($this->car->id(), $enquiry->get('car')->target_id);
    $this->assertSame(EnquiryApiController::DEFAULT_SOURCE, $enquiry->get('source')->value);
    $this->assertSame('new', $enquiry->get('status')->value);
  }

  /**
   * Tests that a lead for a car Drupal does not have is kept, without a car.
   */
  public function testUnknownCarIsKeptWithoutOne(): void {
    $response = $this->post([
      'name' => 'Rui',
      'phone' => '9876543210',
      'car_slug' => 'not-here',
      'source' => 'instagram',
    ]);
    $this->assertSame(201, $response->getStatusCode());
    $this->assertNull($this->json($response)['car']);
    $this->assertSame('instagram', Enquiry::load($this->json($response)['id'])->get('source')->value);
  }

  /**
   * Tests that callers without the right key are turned away.
   */
  public function testKeyIsRequired(): void {
    $lead = ['name' => 'Rui', 'phone' => '9876543210'];
    $this->assertSame(401, $this->post($lead, NULL)->getStatusCode());
    $this->assertSame(401, $this->post($lead, 'wrong')->getStatusCode());
    $this->assertSame([], Enquiry::loadMultiple());
  }

  /**
   * Tests that the API stays shut until a key is configured.
   */
  public function testNoKeyConfiguredMeansUnavailable(): void {
    $this->writeSettings([
      'settings' => ['fleetgoa_api_key' => (object) ['value' => '', 'required' => TRUE]],
    ]);
    $this->assertSame(503, $this->post(['name' => 'Rui', 'phone' => '9876543210'], '')->getStatusCode());
  }

  /**
   * Tests that invalid leads get every problem back, and nothing is saved.
   */
  public function testInvalidLeadIsExplained(): void {
    $response = $this->post(['name' => '', 'phone' => '123', 'email' => 'not-an-email', 'event_date' => '2020-01-01']);
    $this->assertSame(422, $response->getStatusCode());
    $this->assertSame(['name', 'phone', 'event_date', 'email'], array_keys($this->json($response)['fields']));

    $this->assertSame(400, $this->post('not json')->getStatusCode());
    $this->assertSame([], Enquiry::loadMultiple());
  }

  /**
   * Tests that JSON:API serves cars by booking slug, and nothing else.
   */
  public function testJsonApiServesOnlyCars(): void {
    $this->drupalGet('/jsonapi/node/car', ['query' => ['filter' => ['field_booking_slug' => 'jaguar-xjl-white']]]);
    $this->assertSession()->statusCodeEquals(200);
    $data = json_decode($this->getSession()->getPage()->getContent(), TRUE)['data'];
    $this->assertCount(1, $data);
    $this->assertSame('Jaguar XF', $data[0]['attributes']['title']);
    $this->assertArrayNotHasKey('uid', $data[0]['relationships']);

    $this->drupalGet('/jsonapi/user/user');
    $this->assertSession()->statusCodeEquals(404);
    $this->drupalGet('/jsonapi/fleetgoa_enquiry/fleetgoa_enquiry');
    $this->assertSession()->statusCodeEquals(404);
  }

}
