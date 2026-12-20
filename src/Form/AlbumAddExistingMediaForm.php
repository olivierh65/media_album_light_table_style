<?php

namespace Drupal\media_album_light_table_style\Form;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\entity_browser\Element\EntityBrowserElement;
use Drupal\media_album_av_common\Service\AlbumMediaManager;
use Drupal\node\NodeInterface;

/**
 * Lets editors attach existing media to an album from the light table.
 *
 * Rendered once per album group inside a collapsed <details>. Opens the
 * media_directories_modal entity browser with the album id passed through
 * the standard #widget_context API (see AlbumDirectoryBrowser), then
 * attaches the selected medias with AlbumMediaManager::addMediaToAlbum().
 */
class AlbumAddExistingMediaForm extends FormBase {

  /**
   * The entity type manager.
   *
   * @var \Drupal\Core\Entity\EntityTypeManagerInterface
   */
  protected $entityTypeManager;

  /**
   * The album media manager.
   *
   * @var \Drupal\media_album_av_common\Service\AlbumMediaManager
   */
  protected $albumMediaManager;

  /**
   * Constructs an AlbumAddExistingMediaForm.
   */
  public function __construct(EntityTypeManagerInterface $entity_type_manager, AlbumMediaManager $album_media_manager) {
    $this->entityTypeManager = $entity_type_manager;
    $this->albumMediaManager = $album_media_manager;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(\Symfony\Component\DependencyInjection\ContainerInterface $container) {
    return new static(
      $container->get('entity_type.manager'),
      $container->get('media_album_av_common.album_media_manager'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId() {
    return 'media_light_table_album_add_existing_media';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state, $nid = NULL) {
    $form['#attributes']['class'][] = 'media-light-table-add-existing-form';

    $node = $nid ? $this->entityTypeManager->getStorage('node')->load($nid) : NULL;
    if (!$node instanceof NodeInterface || $node->bundle() !== 'media_album_av' || !$node->access('update')) {
      return $form;
    }

    $form['album_id'] = [
      '#type' => 'hidden',
      '#value' => (int) $node->id(),
    ];

    $form['media_browser'] = [
      '#type' => 'entity_browser',
      '#entity_browser' => 'media_directories_modal',
      '#cardinality' => EntityBrowserElement::CARDINALITY_UNLIMITED,
      '#selection_mode' => EntityBrowserElement::SELECTION_MODE_APPEND,
      '#widget_context' => [
        'album_id' => (int) $node->id(),
      ],
    ];

    $form['selected_summary'] = [
      '#type' => 'html_tag',
      '#tag' => 'div',
      '#value' => $this->t('No media selected yet.'),
      '#attributes' => [
        'class' => ['media-light-table-add-existing-selected'],
        'aria-live' => 'polite',
        'data-empty-text' => $this->t('No media selected yet.'),
      ],
    ];

    $form['actions'] = [
      '#type' => 'actions',
    ];
    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Add selected media to this album'),
      '#button_type' => 'primary',
      '#attributes' => [
        'class' => ['media-light-table-add-existing-submit'],
      ],
    ];

    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state) {
    $album_id = (int) $form_state->getValue('album_id');
    $album = $album_id > 0 ? $this->entityTypeManager->getStorage('node')->load($album_id) : NULL;
    if (!$album instanceof NodeInterface || $album->bundle() !== 'media_album_av' || !$album->access('update')) {
      $this->messenger()->addError($this->t('You are not allowed to modify this album.'));
      return;
    }

    $browser_value = $form_state->getValue('media_browser');
    $entities = is_array($browser_value) ? ($browser_value['entities'] ?? []) : [];
    if (empty($entities)) {
      $this->messenger()->addWarning($this->t('Select at least one media to add to the album.'));
      return;
    }

    $result = $this->albumMediaManager->addMediaToAlbum($entities, $album);
    $added = count($result['added']);
    $duplicates = count($result['skipped_duplicate']);
    $incompatible = count($result['skipped_incompatible']);

    if ($added > 0) {
      $this->messenger()->addStatus($this->formatPlural($added, '1 media was added to the album.', '@count media were added to the album.'));
    }
    if ($duplicates > 0) {
      $this->messenger()->addWarning($this->formatPlural($duplicates, '1 media was already in the album and was skipped.', '@count media were already in the album and were skipped.'));
    }
    if ($incompatible > 0) {
      $this->messenger()->addWarning($this->formatPlural($incompatible, '1 media is not compatible with this album and was skipped.', '@count media are not compatible with this album and were skipped.'));
    }

    // No explicit redirect: re-render the current light-table page so the
    // attached medias appear in their group.
  }

}
