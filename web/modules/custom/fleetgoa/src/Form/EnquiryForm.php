<?php

declare(strict_types=1);

namespace Drupal\fleetgoa\Form;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Flood\FloodInterface;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\node\NodeInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * The "Ask about this car" form on car pages; each sending is an Enquiry.
 *
 * Kept short on purpose (name, phone, date, optional message) because every
 * extra field loses enquiries on a phone.
 */
final class EnquiryForm extends FormBase {

  /**
   * Enquiries allowed from one IP address per hour before it is slowed down.
   */
  public const FLOOD_LIMIT = 5;
  public const FLOOD_WINDOW = 3600;
  public const FLOOD_EVENT = 'fleetgoa.enquiry';

  public function __construct(
    protected readonly EntityTypeManagerInterface $entityTypeManager,
    protected readonly FloodInterface $flood,
    protected readonly TimeInterface $time,
    #[Autowire(service: 'logger.channel.fleetgoa')]
    protected readonly LoggerInterface $logger,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'fleetgoa_enquiry_form';
  }

  /**
   * {@inheritdoc}
   *
   * @param array<string, mixed> $form
   *   The form being built.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   * @param \Drupal\node\NodeInterface|null $car
   *   The car being asked about, if any.
   *
   * @return array<string, mixed>
   *   The form.
   */
  public function buildForm(array $form, FormStateInterface $form_state, ?NodeInterface $car = NULL): array {
    $form_state->set('car', $car?->id());
    $form['#attributes']['class'][] = 'enquiry-form';

    $form['name'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Your name'),
      '#required' => TRUE,
      '#maxlength' => 120,
      '#attributes' => ['autocomplete' => 'name'],
    ];
    $form['phone'] = [
      '#type' => 'tel',
      '#title' => $this->t('Phone or WhatsApp'),
      '#required' => TRUE,
      '#description' => $this->t('We call or message you back, usually within the hour.'),
      '#attributes' => ['autocomplete' => 'tel', 'inputmode' => 'tel'],
    ];
    $form['event_date'] = [
      '#type' => 'date',
      '#title' => $this->t('Date of the event'),
      '#attributes' => ['min' => date('Y-m-d', $this->time->getRequestTime())],
    ];
    $form['message'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Anything we should know?'),
      '#rows' => 3,
      '#maxlength' => 1000,
    ];
    // Hidden from people (and from screen readers); bots tend to fill it in.
    $form['website'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Leave this empty'),
      '#attributes' => ['tabindex' => '-1', 'autocomplete' => 'off'],
      '#wrapper_attributes' => ['class' => ['visually-hidden'], 'aria-hidden' => 'true'],
    ];
    $form['source'] = [
      '#type' => 'hidden',
      '#value' => substr((string) $this->getRequest()->query->get('utm_source', ''), 0, 64),
    ];
    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $car ? $this->t('Ask about the @car', ['@car' => $car->label()]) : $this->t('Send enquiry'),
    ];
    return $form;
  }

  /**
   * {@inheritdoc}
   *
   * @param array<string, mixed> $form
   *   The form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    if (trim((string) $form_state->getValue('website')) !== '') {
      // Looks like a bot: fail quietly with a generic message.
      $form_state->setErrorByName('', $this->t('Sorry, we could not send that. Please call us instead.'));
      return;
    }

    if (!$this->flood->isAllowed(self::FLOOD_EVENT, self::FLOOD_LIMIT, self::FLOOD_WINDOW)) {
      $form_state->setErrorByName('', $this->t('You have sent several enquiries in the last hour. Please call us instead, or try again later.'));
      return;
    }

    $digits = preg_replace('/\D+/', '', (string) $form_state->getValue('phone'));
    if (strlen($digits) < 10 || strlen($digits) > 15) {
      $form_state->setErrorByName('phone', $this->t('Enter a phone number with 10 to 15 digits, for example +91 98765 43210.'));
    }

    $date = (string) $form_state->getValue('event_date');
    if ($date !== '') {
      $today = date('Y-m-d', $this->time->getRequestTime());
      if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || $date < $today) {
        $form_state->setErrorByName('event_date', $this->t('Choose today or a date in the future.'));
      }
    }
  }

  /**
   * {@inheritdoc}
   *
   * @param array<string, mixed> $form
   *   The form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $this->flood->register(self::FLOOD_EVENT, self::FLOOD_WINDOW);

    $enquiry = $this->entityTypeManager->getStorage('fleetgoa_enquiry')->create([
      'name' => trim((string) $form_state->getValue('name')),
      'phone' => trim((string) $form_state->getValue('phone')),
      'car' => $form_state->get('car'),
      'event_date' => $form_state->getValue('event_date') ?: NULL,
      'message' => trim((string) $form_state->getValue('message')),
      'source' => (string) $form_state->getValue('source'),
    ]);
    $enquiry->save();

    $this->logger->info('Enquiry @id received for car @car.', [
      '@id' => $enquiry->id(),
      '@car' => $form_state->get('car') ?? 'none',
    ]);
    $this->messenger()->addStatus($this->t('Thanks, @name. We have your enquiry and will be in touch shortly.', ['@name' => $enquiry->label()]));
  }

}
