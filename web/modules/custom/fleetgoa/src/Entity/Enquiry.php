<?php

declare(strict_types=1);

namespace Drupal\fleetgoa\Entity;

use Drupal\Core\Entity\Attribute\ContentEntityType;
use Drupal\Core\Entity\ContentEntityBase;
use Drupal\Core\Entity\ContentEntityDeleteForm;
use Drupal\Core\Entity\ContentEntityForm;
use Drupal\Core\Entity\EntityChangedTrait;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Entity\Routing\AdminHtmlRouteProvider;
use Drupal\Core\Field\BaseFieldDefinition;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\fleetgoa\EnquiryListBuilder;

/**
 * A lead sent from a car page: who asked, for which car, and for which day.
 *
 * Staff move it through the statuses below; the enquiries report counts them
 * per car to show which pages turn visitors into bookings.
 */
#[ContentEntityType(
  id: 'fleetgoa_enquiry',
  label: new TranslatableMarkup('Enquiry'),
  label_collection: new TranslatableMarkup('Enquiries'),
  label_singular: new TranslatableMarkup('enquiry'),
  label_plural: new TranslatableMarkup('enquiries'),
  entity_keys: [
    'id' => 'id',
    'uuid' => 'uuid',
    'label' => 'name',
  ],
  handlers: [
    'list_builder' => EnquiryListBuilder::class,
    'form' => [
      'edit' => ContentEntityForm::class,
      'delete' => ContentEntityDeleteForm::class,
    ],
    'route_provider' => [
      'html' => AdminHtmlRouteProvider::class,
    ],
  ],
  links: [
    'edit-form' => '/admin/content/enquiries/{fleetgoa_enquiry}',
    'delete-form' => '/admin/content/enquiries/{fleetgoa_enquiry}/delete',
    'collection' => '/admin/content/enquiries',
  ],
  admin_permission: 'administer fleetgoa enquiries',
  base_table: 'fleetgoa_enquiry',
  label_count: [
    'singular' => '@count enquiry',
    'plural' => '@count enquiries',
  ],
)]
final class Enquiry extends ContentEntityBase {

  use EntityChangedTrait;

  public const STATUSES = [
    'new' => 'New',
    'contacted' => 'Contacted',
    'booked' => 'Booked',
    'lost' => 'Lost',
  ];

  /**
   * {@inheritdoc}
   */
  public static function baseFieldDefinitions(EntityTypeInterface $entity_type): array {
    $fields = parent::baseFieldDefinitions($entity_type);

    $fields['name'] = BaseFieldDefinition::create('string')
      ->setLabel(new TranslatableMarkup('Name'))
      ->setRequired(TRUE)
      ->setSetting('max_length', 120)
      ->setDisplayOptions('form', ['type' => 'string_textfield', 'weight' => 0])
      ->setDisplayConfigurable('form', TRUE);

    $fields['phone'] = BaseFieldDefinition::create('telephone')
      ->setLabel(new TranslatableMarkup('Phone'))
      ->setRequired(TRUE)
      ->setDisplayOptions('form', ['type' => 'telephone_default', 'weight' => 1]);

    $fields['email'] = BaseFieldDefinition::create('email')
      ->setLabel(new TranslatableMarkup('Email'))
      ->setDisplayOptions('form', ['type' => 'email_default', 'weight' => 2]);

    $fields['car'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(new TranslatableMarkup('Car'))
      ->setSetting('target_type', 'node')
      ->setSetting('handler_settings', ['target_bundles' => ['car' => 'car']])
      ->setDisplayOptions('form', ['type' => 'entity_reference_autocomplete', 'weight' => 3]);

    $fields['event_date'] = BaseFieldDefinition::create('datetime')
      ->setLabel(new TranslatableMarkup('Event date'))
      ->setSetting('datetime_type', 'date')
      ->setDisplayOptions('form', ['type' => 'datetime_default', 'weight' => 4]);

    $fields['message'] = BaseFieldDefinition::create('string_long')
      ->setLabel(new TranslatableMarkup('Message'))
      ->setDisplayOptions('form', ['type' => 'string_textarea', 'weight' => 5]);

    $fields['status'] = BaseFieldDefinition::create('list_string')
      ->setLabel(new TranslatableMarkup('Status'))
      ->setRequired(TRUE)
      ->setDefaultValue('new')
      ->setSetting('allowed_values', self::STATUSES)
      ->setDisplayOptions('form', ['type' => 'options_select', 'weight' => -1]);

    $fields['source'] = BaseFieldDefinition::create('string')
      ->setLabel(new TranslatableMarkup('Source'))
      ->setDescription(new TranslatableMarkup('Where the visitor came from (utm_source), if known.'))
      ->setSetting('max_length', 64);

    $fields['created'] = BaseFieldDefinition::create('created')
      ->setLabel(new TranslatableMarkup('Received'));

    $fields['changed'] = BaseFieldDefinition::create('changed')
      ->setLabel(new TranslatableMarkup('Changed'));

    return $fields;
  }

}
