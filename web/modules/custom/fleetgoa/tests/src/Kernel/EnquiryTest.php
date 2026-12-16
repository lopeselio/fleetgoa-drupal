<?php

declare(strict_types=1);

namespace Drupal\Tests\fleetgoa\Kernel;

use Drupal\Core\Test\AssertMailTrait;
use Drupal\fleetgoa\Controller\EnquiryReportController;
use Drupal\fleetgoa\Entity\Enquiry;
use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\fleetgoa\Traits\CarTypeTrait;
use Drupal\Tests\user\Traits\UserCreationTrait;
use PHPUnit\Framework\Attributes\Group;

/**
 * The enquiry entity, the owner's email and the bookings report.
 */
#[Group('fleetgoa')]
final class EnquiryTest extends KernelTestBase {

  use AssertMailTrait;
  use CarTypeTrait;
  use UserCreationTrait;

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
    $this->installEntitySchema('fleetgoa_enquiry');
    $this->installConfig(['system', 'filter', 'node', 'fleetgoa']);
    $this->config('system.site')->set('mail', 'site@example.com')->save();
    $this->createCarType();
  }

  /**
   * Creates and saves an enquiry, with overridable values.
   *
   * @param array<string, mixed> $values
   *   Field values that replace the defaults.
   */
  private function enquiry(array $values = []): Enquiry {
    $enquiry = Enquiry::create($values + [
      'name' => 'Asha',
      'phone' => '+91 98765 43210',
    ]);
    $enquiry->save();
    return $enquiry;
  }

  /**
   * Tests that new enquiry starts as new.
   */
  public function testNewEnquiryStartsAsNew(): void {
    $this->assertSame('new', $this->enquiry()->get('status')->value);
  }

  /**
   * Tests that owner is emailed at the configured address.
   */
  public function testOwnerIsEmailedAtTheConfiguredAddress(): void {
    $this->config('fleetgoa.settings')->set('notify_email', 'bookings@example.com')->save();
    $car = $this->createCar();
    $this->enquiry(['car' => $car->id(), 'event_date' => '2027-02-14', 'source' => 'instagram']);

    $mails = $this->getMails(['id' => 'fleetgoa_new_enquiry']);
    $this->assertCount(1, $mails);
    $this->assertSame('bookings@example.com', $mails[0]['to']);
    $this->assertSame('New enquiry from Asha about the Jaguar XF', (string) $mails[0]['subject']);
    $this->assertMailString('body', '2027-02-14', 1);
    $this->assertMailString('body', 'instagram', 1);
  }

  /**
   * Tests that site address is used when none is configured.
   */
  public function testSiteAddressIsUsedWhenNoneIsConfigured(): void {
    $this->enquiry();
    $this->assertSame('site@example.com', $this->getMails()[0]['to']);
  }

  /**
   * Tests that report counts bookings per car.
   */
  public function testReportCountsBookingsPerCar(): void {
    $this->setUpCurrentUser([], ['administer fleetgoa enquiries']);
    $rolls = $this->createCar(['title' => 'Rolls-Royce']);
    $jaguar = $this->createCar();
    foreach ([[$rolls, 'booked'], [$rolls, 'new'], [$rolls, 'booked'], [$jaguar, 'contacted']] as [$car, $status]) {
      $this->enquiry(['car' => $car->id(), 'status' => $status]);
    }

    $build = $this->container->get('class_resolver')->getInstanceFromDefinition(EnquiryReportController::class)();
    $rows = $build['by_car']['#rows'];

    $this->assertCount(2, $rows);
    $this->assertSame('Rolls-Royce', $rows[0][0]->getText(), 'The car with most enquiries comes first.');
    $this->assertSame([3, 0, 2, '67%'], array_slice($rows[0], 1));
    $this->assertSame([1, 1, 0, '0%'], array_slice($rows[1], 1));
  }

}
