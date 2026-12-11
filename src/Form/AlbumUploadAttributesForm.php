<?php

namespace Drupal\media_album_light_table_style\Form;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\media_album_av_common\Service\AlbumEditableFieldsService;
use Drupal\media_album_av_common\Traits\FieldWidgetBuilderTrait;
use Drupal\node\NodeInterface;

/**
 * Common media attributes for direct album uploads from the light table.
 *
 * Renders the very same grouped field widgets as the media-drop/manage
 * step 2 ("Configure Album Fields", see
 * MoveMediaToAlbumAction::buildAlbumConfigurationForm()): fields are
 * grouped by designation via AlbumEditableFieldsService (extracted from
 * BaseAlbumAction) and each widget is built by FieldWidgetBuilderTrait,
 * including the taxonomy #autocreate augmentation used in step 2.
 *
 * This form is never submitted: it is rendered inside the light-table
 * upload block and the upload JS reads the widget values from the DOM
 * and sends them with each file (the album upload controller resolves
 * taxonomy labels/autocreate exactly like the step-2 execution path).
 */
class AlbumUploadAttributesForm extends FormBase {

  use FieldWidgetBuilderTrait;

  /**
   * The entity type manager.
   *
   * @var \Drupal\Core\Entity\EntityTypeManagerInterface
   */
  protected $entityTypeManager;

  /**
   * The album editable fields service.
   *
   * @var \Drupal\media_album_av_common\Service\AlbumEditableFieldsService
   */
  protected $editableFieldsService;

  /**
   * Constructs an AlbumUploadAttributesForm.
   */
  public function __construct(EntityTypeManagerInterface $entity_type_manager, AlbumEditableFieldsService $editable_fields_service) {
    $this->entityTypeManager = $entity_type_manager;
    $this->editableFieldsService = $editable_fields_service;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(\Symfony\Component\DependencyInjection\ContainerInterface $container) {
    return new static(
      $container->get('entity_type.manager'),
      $container->get('media_album_av_common.album_editable_fields'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId() {
    return 'media_light_table_album_upload_attributes';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state, $nid = NULL) {
    $form['#attributes']['class'][] = 'media-light-table-upload-attributes-form';
    // Values are consumed by the upload JS; never submit this form.
    $form['#attributes']['onsubmit'] = 'return false;';

    $node = $nid ? $this->entityTypeManager->getStorage('node')->load($nid) : NULL;
    if (!$node instanceof NodeInterface) {
      $form['empty'] = ['#markup' => ''];
      return $form;
    }

    $grouped_fields = $this->editableFieldsService->getGroupedFields($node, FALSE);
    $values_by_designation = $this->editableFieldsService->getFieldValuesByDesignation($node);

    foreach ($grouped_fields as $designation_key => $field_group) {
      $field_config = $field_group['field_config'];
      $field_name = $field_group['field_names'][0] ?? NULL;
      if (!$field_name) {
        continue;
      }

      // Default value, step-2 parity: album node field with the same
      // machine name first, then designation (label+vocabulary) match.
      $default_value = NULL;
      if ($node->hasField($field_name) && !$node->get($field_name)->isEmpty()) {
        $default_value = $this->defaultFromNodeField($node, $field_name, $field_config);
      }
      elseif (isset($values_by_designation[$designation_key])) {
        $default_value = [['target_id' => $values_by_designation[$designation_key]]];
      }

      $widget = $this->buildFieldWidget($field_config, $default_value);

      // Compact rows for text widgets (step 2 uses full-height default).
      if (isset($widget['#rows'])) {
        $widget['#rows'] = 2;
      }

      // Taxonomy autocreate augmentation, identical to step 2.
      if ($field_config->getType() === 'entity_reference' && $field_config->getSetting('target_type') === 'taxonomy_term') {
        $bundle = method_exists($field_config, 'getTargetBundle') ? $field_config->getTargetBundle() : 'media_album_av_photo';
        $vocabulary_id = $this->editableFieldsService->vocabularyForField($bundle, $field_name);
        if ($vocabulary_id && $this->editableFieldsService->isAutocreateAllowed($bundle, $field_name)) {
          $widget['#autocreate'] = ['bundle' => $vocabulary_id];
          $widget['#description'] = $this->t('Taxonomy autocreate: possible (new terms can be created).');
        }
        elseif ($vocabulary_id) {
          $widget['#description'] = $this->t('Taxonomy autocreate: impossible (only existing terms can be selected).');
        }
      }

      $widget['#attributes']['class'][] = 'media-light-table-upload-grouped-field';
      $widget['#attributes']['data-field-name'] = $field_name;
      $form[$field_name] = $widget;
    }

    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state) {
    // Intentionally empty: values are read from the DOM by the upload JS
    // and sent with each file; this form is never submitted.
  }

  /**
   * Default widget value from an album node field, by field type.
   *
   * @return array|null
   *   Value in the shape expected by FieldWidgetBuilderTrait widgets
   *   ([['target_id' => ...]] for entity references, [['value' => ...]]
   *   otherwise), or NULL when the node field is empty.
   */
  protected function defaultFromNodeField(NodeInterface $node, string $field_name, $field_config): ?array {
    $item = $node->get($field_name)->first();
    if (!$item) {
      return NULL;
    }
    if ($field_config->getType() === 'entity_reference') {
      return !empty($item->target_id) ? [['target_id' => (int) $item->target_id]] : NULL;
    }
    $value = $item->value ?? NULL;
    return ($value === NULL || $value === '') ? NULL : [['value' => $value]];
  }

}
