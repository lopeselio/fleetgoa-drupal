<?php

declare(strict_types=1);

namespace Drupal\fleetgoa;

/**
 * The checks every enquiry passes, wherever it comes from.
 *
 * Shared by the form on car pages and the API the booking site posts to, so
 * a lead is held to the same rules either way.
 */
final class EnquiryRules {

  /**
   * Whether a phone number has 10 to 15 digits, ignoring spaces and symbols.
   */
  public static function phoneIsValid(string $phone): bool {
    $digits = preg_replace('/\D+/', '', $phone) ?? '';
    return strlen($digits) >= 10 && strlen($digits) <= 15;
  }

  /**
   * Whether an event date is a real Y-m-d date, today or later.
   *
   * @param string $date
   *   The date, as Y-m-d.
   * @param int $now
   *   The current Unix time.
   */
  public static function dateIsValid(string $date, int $now): bool {
    $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
    if ($parsed === FALSE || $parsed->format('Y-m-d') !== $date) {
      return FALSE;
    }
    return $date >= date('Y-m-d', $now);
  }

}
