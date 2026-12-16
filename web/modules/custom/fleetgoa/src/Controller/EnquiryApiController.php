<?php

declare(strict_types=1);

namespace Drupal\fleetgoa\Controller;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\DependencyInjection\AutowireTrait;
use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Site\Settings;
use Drupal\fleetgoa\EnquiryRules;
use Drupal\fleetgoa\Entity\Enquiry;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * POST /api/fleetgoa/enquiries: leads from the FleetGoa booking site.
 *
 * The booking site (Next.js) keeps its own copy of each lead and sends it
 * here too, so the owner works every enquiry, from either site, in one
 * place and the bookings report counts them all. It authenticates with a
 * shared key in the X-FleetGoa-Key header, which settings.php sets as
 * $settings['fleetgoa_api_key'].
 *
 * Body (JSON): name and phone, required; email, car_slug (the car's slug on
 * the booking site), event_date (Y-m-d), message and source, optional.
 */
final class EnquiryApiController implements ContainerInjectionInterface {

  use AutowireTrait;

  /**
   * The source recorded when the booking site does not send one.
   */
  public const DEFAULT_SOURCE = 'booking-site';

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly TimeInterface $time,
    private readonly Settings $settings,
    #[Autowire(service: 'logger.channel.fleetgoa')]
    private readonly LoggerInterface $logger,
  ) {}

  /**
   * Saves one enquiry and says where it went.
   */
  public function __invoke(Request $request): JsonResponse {
    $key = (string) $this->settings->get('fleetgoa_api_key', '');
    if ($key === '') {
      return $this->error(503, 'The enquiries API is not configured on this site.');
    }
    if (!hash_equals($key, (string) $request->headers->get('X-FleetGoa-Key', ''))) {
      return $this->error(401, 'Missing or wrong X-FleetGoa-Key header.');
    }

    try {
      $body = json_decode($request->getContent(), TRUE, 8, JSON_THROW_ON_ERROR);
    }
    catch (\JsonException) {
      $body = NULL;
    }
    if (!is_array($body)) {
      return $this->error(400, 'Send a JSON object.');
    }
    $value = static fn (string $name): string => is_scalar($body[$name] ?? NULL) ? trim((string) $body[$name]) : '';

    $errors = [];
    if ($value('name') === '') {
      $errors['name'] = 'Enter a name.';
    }
    if (!EnquiryRules::phoneIsValid($value('phone'))) {
      $errors['phone'] = 'Enter a phone number with 10 to 15 digits.';
    }
    if ($value('event_date') !== '' && !EnquiryRules::dateIsValid($value('event_date'), $this->time->getRequestTime())) {
      $errors['event_date'] = 'Send today or a later date, as Y-m-d.';
    }

    $car = NULL;
    if ($value('car_slug') !== '') {
      $ids = $this->entityTypeManager->getStorage('node')->getQuery()
        ->accessCheck(FALSE)
        ->condition('type', 'car')
        ->condition('field_booking_slug', $value('car_slug'))
        ->range(0, 1)
        ->execute();
      $car = $ids ? (int) reset($ids) : NULL;
    }

    $enquiry = Enquiry::create([
      'name' => $value('name'),
      'phone' => $value('phone'),
      'email' => $value('email') ?: NULL,
      'car' => $car,
      'event_date' => $value('event_date') ?: NULL,
      'message' => $value('message'),
      'source' => $value('source') ?: self::DEFAULT_SOURCE,
    ]);
    // The entity's own constraints catch the rest: email format and lengths.
    foreach ($enquiry->validate() as $violation) {
      $field = strtok($violation->getPropertyPath(), '.') ?: 'body';
      $errors[$field] ??= strip_tags((string) $violation->getMessage());
    }
    if ($errors) {
      return new JsonResponse(['error' => 'Some fields are not valid.', 'fields' => $errors], 422);
    }

    $enquiry->save();
    $this->logger->info('Enquiry @id received from the booking site for car @car.', [
      '@id' => $enquiry->id(),
      '@car' => $car ?? 'none',
    ]);
    return new JsonResponse(['id' => (int) $enquiry->id(), 'car' => $car], 201);
  }

  /**
   * A JSON error response.
   */
  private function error(int $status, string $message): JsonResponse {
    return new JsonResponse(['error' => $message], $status);
  }

}
