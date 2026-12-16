<?php

declare(strict_types=1);

namespace Drupal\fleetgoa\Hook;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Language\LanguageManagerInterface;
use Drupal\Core\Mail\MailManagerInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\fleetgoa\Entity\Enquiry;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Emails the owner as soon as an enquiry is saved, so no lead is left waiting.
 */
final class EnquiryMailHooks {

  use StringTranslationTrait;

  public function __construct(
    private readonly MailManagerInterface $mailManager,
    private readonly ConfigFactoryInterface $configFactory,
    private readonly LanguageManagerInterface $languageManager,
    #[Autowire(service: 'logger.channel.fleetgoa')]
    private readonly LoggerInterface $logger,
  ) {}

  /**
   * Implements hook_ENTITY_TYPE_insert() for fleetgoa_enquiry.
   */
  #[Hook('fleetgoa_enquiry_insert')]
  public function enquiryInsert(Enquiry $enquiry): void {
    $to = $this->configFactory->get('fleetgoa.settings')->get('notify_email')
      ?: $this->configFactory->get('system.site')->get('mail');
    if (!$to) {
      $this->logger->warning('Enquiry @id was saved but no notification address is set.', ['@id' => $enquiry->id()]);
      return;
    }
    $result = $this->mailManager->mail('fleetgoa', 'new_enquiry', $to, $this->languageManager->getDefaultLanguage()->getId(), ['enquiry' => $enquiry]);
    if (empty($result['result'])) {
      $this->logger->error('Could not email enquiry @id to @to.', ['@id' => $enquiry->id(), '@to' => $to]);
    }
  }

  /**
   * Implements hook_mail().
   *
   * @param string $key
   *   The mail key.
   * @param array<string, mixed> $message
   *   The message being built.
   * @param array{enquiry: \Drupal\fleetgoa\Entity\Enquiry} $params
   *   The enquiry to describe.
   */
  #[Hook('mail')]
  public function mail(string $key, array &$message, array $params): void {
    if ($key !== 'new_enquiry') {
      return;
    }
    /** @var \Drupal\fleetgoa\Entity\Enquiry $enquiry */
    $enquiry = $params['enquiry'];
    $car = $enquiry->get('car')->entity;
    $message['subject'] = $this->t('New enquiry from @name@car', [
      '@name' => $enquiry->label(),
      '@car' => $car ? ' about the ' . $car->label() : '',
    ]);
    $message['body'][] = $this->t("Name: @name\nPhone: @phone\nEvent date: @date\nSource: @source\n\n@message\n\nOpen it: @link", [
      '@name' => $enquiry->label(),
      '@phone' => $enquiry->get('phone')->value,
      '@date' => $enquiry->get('event_date')->value ?: 'not given',
      '@source' => $enquiry->get('source')->value ?: 'direct',
      '@message' => $enquiry->get('message')->value ?: '',
      '@link' => $enquiry->toUrl('edit-form', ['absolute' => TRUE])->toString(),
    ]);
  }

}
