<?php

declare(strict_types=1);

namespace Drupal\Tests\fleetgoa\Unit;

use Drupal\fleetgoa\EnquiryRules;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Tests the rules every enquiry is held to.
 */
#[Group('fleetgoa')]
final class EnquiryRulesTest extends TestCase {

  /**
   * Tests which phone numbers are accepted.
   */
  #[DataProvider('phones')]
  public function testPhone(string $phone, bool $valid): void {
    $this->assertSame($valid, EnquiryRules::phoneIsValid($phone));
  }

  /**
   * Phone numbers and whether each is accepted.
   *
   * @return array<string, array{string, bool}>
   *   Cases keyed by description.
   */
  public static function phones(): array {
    return [
      'Indian mobile with spaces' => ['+91 98765 43210', TRUE],
      'ten digits' => ['9876543210', TRUE],
      'too short' => ['12345', FALSE],
      'too long' => ['1234567890123456', FALSE],
      'letters only' => ['call me', FALSE],
    ];
  }

  /**
   * Tests which event dates are accepted, on 16 December 2026.
   */
  #[DataProvider('dates')]
  public function testDate(string $date, bool $valid): void {
    $now = (new \DateTimeImmutable('2026-12-16 12:00'))->getTimestamp();
    $this->assertSame($valid, EnquiryRules::dateIsValid($date, $now));
  }

  /**
   * Event dates and whether each is accepted.
   *
   * @return array<string, array{string, bool}>
   *   Cases keyed by description.
   */
  public static function dates(): array {
    return [
      'today' => ['2026-12-16', TRUE],
      'next year' => ['2027-02-14', TRUE],
      'yesterday' => ['2026-12-15', FALSE],
      'not a real day' => ['2027-02-30', FALSE],
      'wrong format' => ['14/02/2027', FALSE],
    ];
  }

}
