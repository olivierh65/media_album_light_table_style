<?php

namespace Drupal\media_album_light_table_style\Plugin\views\style;

use Drupal\node\NodeInterface;
use Drupal\media_album_av\Service\SecureTokenService;
use Drupal\media\MediaInterface;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\taxonomy\Entity\Vocabulary;
use Drupal\Core\File\FileUrlGeneratorInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\views\Plugin\views\style\StylePluginBase;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Drupal\image\Entity\ImageStyle;
use Drupal\Core\StreamWrapper\StreamWrapperManagerInterface;
use Drupal\Core\Url;
use Drupal\media_album_av_common\Traits\MediaTrait;
use Drupal\media_album_av_common\Service\AlbumGroupingConfigService;
use Drupal\node\Entity\Node;
use Drupal\media_album_light_table_style\Form\AlbumAddExistingMediaForm;
use Drupal\media_album_light_table_style\Form\AlbumUploadAttributesForm;
use Drupal\media_album_light_table_style\Form\MediaLightTableActionsForm;
use Drupal\Component\Utility\Crypt;

/**
 * A custom style plugin for rendering media album light tables.
 *
 * Renders a light table specifically for media album items.
 *
 * @ingroup views_style_plugins
 *
 * @ViewsStyle(
 *   id = "media_album_light_table",
 *   title = @Translation("Media Album Light Table"),
 *   help = @Translation("Renders a light table specifically for media album items."),
 *   theme = "views_view_media_album_light_table",
 *   display_types = {"normal"}
 * )
 */
class MediaAlbumLightTableStyle extends StylePluginBase {
  use MediaTrait;
  /**
   * The file URL generator service.
   *
   * @var \Drupal\Core\File\FileUrlGeneratorInterface
   */
  protected $fileUrlGenerator;
  /**
   * The stream wrapper manager service.
   *
   * @var \Drupal\Core\StreamWrapper\StreamWrapperManagerInterface
   */
  protected $streamWrapperManager;

  /**
   * The entity type manager service.
   *
   * @var \Drupal\Core\Entity\EntityTypeManagerInterface
   */
  protected $entityTypeManager;

  /**
   * The grouping config service.
   *
   * @var \Drupal\media_album_av_common\Service\AlbumGroupingConfigService
   */
  protected AlbumGroupingConfigService $groupingConfigService;

  /**
   * The media action service.
   *
   * @var \Drupal\media_album_light_table_style\Service\MediaActionService
   */
  protected $mediaActionService;

  /**
   * Whether a single global actions bar is used for all groups.
   *
   * @var bool
   */
  protected bool $globalActions = FALSE;

  /**
   * {@inheritdoc}
   */
  protected $usesRowPlugin = TRUE;

  /**
   * {@inheritdoc}
   */
  protected $usesFields = TRUE;

  /**
   * {@inheritdoc}
   */
  protected $usesGrouping = TRUE;

  /**
   * Constructs a MediaAlbumLightTableStyle style plugin instance.
   *
   * @param array $configuration
   *   A configuration array containing information about the plugin instance.
   * @param string $plugin_id
   *   The plugin ID for the plugin instance.
   * @param mixed $plugin_definition
   *   The plugin implementation definition.
   * @param \Drupal\Core\File\FileUrlGeneratorInterface $file_url_generator
   *   The file URL generator service.
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entity_type_manager
   *   The entity type manager service.
   * @param \Drupal\Core\StreamWrapper\StreamWrapperManagerInterface $stream_wrapper_manager
   *   The stream wrapper manager service.
   */
  public function __construct(
    array $configuration,
    $plugin_id,
    $plugin_definition,
    FileUrlGeneratorInterface $file_url_generator,
    EntityTypeManagerInterface $entity_type_manager,
    StreamWrapperManagerInterface $stream_wrapper_manager,
    AlbumGroupingConfigService $grouping_config_service,
    $media_action_service,
  ) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);
    $this->fileUrlGenerator = $file_url_generator;
    $this->entityTypeManager = $entity_type_manager;
    $this->streamWrapperManager = $stream_wrapper_manager;
    $this->groupingConfigService = $grouping_config_service;
    $this->mediaActionService = $media_action_service;
  }

  /**
   * Creates an instance of the AlbumIsotopeGallery style plugin.
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition) {
    return new static(
        $configuration,
        $plugin_id,
        $plugin_definition,
        $container->get('file_url_generator'),
        $container->get('entity_type.manager'),
        $container->get('stream_wrapper_manager'),
        $container->get('media_album_av_common.album_grouping_config'),
        $container->get('media_album_light_table_style.media_action')
    );
  }

  /**
   * {@inheritdoc}
   */
  protected function defineOptions() {
    $options = parent::defineOptions();

    $options['columns'] = ['default' => 6];
    $options['gap'] = ['default' => '10px'];
    $options['justify'] = ['default' => 'flex-start'];
    $options['align'] = ['default' => 'stretch'];
    $options['responsive'] = ['default' => TRUE];
    // On-page control reducing the number of columns (bigger thumbnails).
    $options['use_column_control'] = ['default' => TRUE];
    // Distance before the viewport at which thumbnails start loading
    // (IntersectionObserver rootMargin, in pixels).
    $options['lazy_load_threshold'] = ['default' => 1200];
    // Maximum number of simultaneous thumbnail downloads.
    $options['lazy_load_max_concurrent'] = ['default' => 10];
    $options['field_groups'] = ['default' => []];
    $options['show_ungrouped'] = ['default' => TRUE];
    $options['use_actions'] = ['default' => TRUE];
    $options['use_upload'] = ['default' => TRUE];
    $options['use_save_reorg'] = ['default' => TRUE];
    $options['use_global_actions'] = ['default' => FALSE];
    // Highlighting of visually similar images (optional pHash submodule).
    $options['use_phash_similarity'] = ['default' => TRUE];
    $options['phash_similarity_threshold'] = ['default' => 10];

    // CSS class/selector overrides.
    $options['css_selectors'] = [
      'default' => [
    // Album container.
    // Group container.
        'container' => 'media-light-table-group',
    // media-grid.
        'gridContainer' => 'media-light-table-album-container',
    // One grid (one  group)
        'mediaItem' => 'media-light-table-media-item',
    // The zoom/preview button.
        'zoomTrigger' => 'media-light-table-zoom-trigger',
    // The Icon that serves as drag handle.
        'dragHandle' => 'media-light-table-drag-icon',
    // The menu bar.
        'menuHandle' => 'media-light-table-menu-handle',
        'selectedClass' => 'selected',
    // Album container.
        'groupContainer' => 'media-light-table-group',
    // Subform form.
        'counterWrapper' => 'media-light-table-group-counter-wrapper',
    // Subform counter.
        'counter' => 'media-light-table-group-selection-counter',
    // Subform save button.
        'saveButton' => 'media-light-table-save-button',
    // The thumbnail only.
        'thumbnail' => 'media-light-table-thumbnail',
      ],
    ];

    return $options;
  }

  /**
   * {@inheritdoc}
   */
  public function buildOptionsForm(&$form, FormStateInterface $form_state) {
    parent::buildOptionsForm($form, $form_state);

    // Check if this is a media management view that uses field grouping.
    if ((($this->view->id() == 'media_drop_manage') && ($this->view->current_display == 'page_1')) ||
      ($this->view->id() == 'media_album_light_gallery' && in_array($this->view->current_display, ['page_1', 'page', 'default']))) {
      $manage = TRUE;
    }
    else {
      $manage = FALSE;
    }

    // Create a details element for grouping options.
    $form['grouping']['#type'] = 'details';
    $form['grouping']['#title'] = $this->t('Grouping options');
    $form['grouping']['#open'] = FALSE;

    $form['visu_params'] = [
      '#type' => 'details',
      '#title' => $this->t('Visual parameters'),
      '#open' => TRUE,
    ];

    $form['visu_params']['columns'] = [
      '#type' => 'number',
      '#title' => $this->t('Number of columns'),
      '#default_value' => $this->options['columns'],
      '#min' => 1,
      '#max' => 12,
      '#parents' => ['style_options', 'columns'],
    ];

    $form['visu_params']['gap'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Gap between items'),
      '#default_value' => $this->options['gap'],
      '#description' => $this->t('CSS gap value (e.g., 20px, 1rem, 2em)'),
      '#parents' => ['style_options', 'gap'],
    ];

    $form['visu_params']['lazy_load_threshold'] = [
      '#type' => 'number',
      '#title' => $this->t('Lazy loading threshold (px)'),
      '#description' => $this->t('Distance before the viewport at which thumbnails start loading. 0 loads only the thumbnails actually visible.'),
      '#default_value' => $this->options['lazy_load_threshold'] ?? 1200,
      '#min' => 0,
      '#max' => 5000,
      '#step' => 50,
      '#parents' => ['style_options', 'lazy_load_threshold'],
    ];

    $form['visu_params']['lazy_load_max_concurrent'] = [
      '#type' => 'number',
      '#title' => $this->t('Maximum simultaneous downloads'),
      '#description' => $this->t('Number of thumbnails downloaded at the same time. Lower it when the server reaches its resource limits.'),
      '#default_value' => $this->options['lazy_load_max_concurrent'] ?? 10,
      '#min' => 1,
      '#max' => 30,
      '#parents' => ['style_options', 'lazy_load_max_concurrent'],
    ];

    $form['visu_params']['justify'] = [
      '#type' => 'select',
      '#title' => $this->t('Justify content'),
      '#options' => [
        'flex-start' => $this->t('Flex start'),
        'flex-end' => $this->t('Flex end'),
        'center' => $this->t('Center'),
        'space-between' => $this->t('Space between'),
        'space-around' => $this->t('Space around'),
        'space-evenly' => $this->t('Space evenly'),
      ],
      '#default_value' => $this->options['justify'],
      '#parents' => ['style_options', 'justify'],
    ];

    $form['visu_params']['align'] = [
      '#type' => 'select',
      '#title' => $this->t('Align items'),
      '#options' => [
        'stretch' => $this->t('Stretch'),
        'flex-start' => $this->t('Flex start'),
        'flex-end' => $this->t('Flex end'),
        'center' => $this->t('Center'),
        'baseline' => $this->t('Baseline'),
      ],
      '#default_value' => $this->options['align'],
      '#parents' => ['style_options', 'align'],
    ];

    $form['visu_params']['responsive'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Responsive grid'),
      '#description' => $this->t('Automatically adjust columns based on screen size'),
      '#default_value' => $this->options['responsive'],
      '#parents' => ['style_options', 'responsive'],
    ];

    $form['options'] = [
      '#type' => 'details',
      '#title' => $this->t('Options'),
      '#open' => TRUE,
    ];
    $form['options']['use_actions'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Enable actions toolbar'),
      '#default_value' => $this->options['use_actions'] ?? TRUE,
      '#description' => $this->t('Display an actions toolbar for media items.'),
      '#parents' => ['style_options', 'use_actions'],
    ];

    $form['options']['use_column_control'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Enable column count control'),
      '#default_value' => $this->options['use_column_control'] ?? TRUE,
      '#description' => $this->t('Display a control in the light table to reduce the number of columns (bigger thumbnails). The device standard column count always remains the maximum, so the responsive display is preserved.'),
      '#parents' => ['style_options', 'use_column_control'],
    ];

    $form['options']['use_save_reorg'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Enable save button for reorganization'),
      '#default_value' => $this->options['use_save_reorg'] ?? TRUE,
      '#description' => $this->t('Display a save button to confirm media reorganization after drag-and-drop.'),
      '#parents' => ['style_options', 'use_save_reorg'],
    ];

    $form['options']['use_upload'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Enable direct upload to album'),
      '#default_value' => $this->options['use_upload'] ?? TRUE,
      '#description' => $this->t('Display a dropzone (files or folders, with common attributes) in each album group. Only rendered when the group has an album context (editor view).'),
      '#parents' => ['style_options', 'use_upload'],
    ];

    $form['options']['use_global_actions'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Use a single global actions toolbar'),
      '#default_value' => $this->options['use_global_actions'] ?? FALSE,
      '#description' => $this->t('Selected media from all groups are handled by one actions toolbar instead of one toolbar per group. Only relevant when the view displays several groups (multiple albums, taxonomy groups or directories): with a single group, the toolbar is the same in both modes.'),
      '#parents' => ['style_options', 'use_global_actions'],
    ];

    $form['options']['use_phash_similarity'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Highlight visually similar images'),
      '#default_value' => $this->options['use_phash_similarity'] ?? TRUE,
      '#description' => $this->t('Adds the "Highlight similar images" action to the actions toolbar (requires a selection; similar images of the album get a same-colour frame + cluster number, order unchanged) and a per-media button finding the images similar to that media. Requires the optional media_album_av_phash module (perceptual fingerprints); has no effect when it is disabled.'),
      '#parents' => ['style_options', 'use_phash_similarity'],
    ];

    $form['options']['phash_similarity_threshold'] = [
      '#type' => 'number',
      '#title' => $this->t('Similarity threshold (Hamming distance)'),
      // A stored empty/non-numeric value (views saved before this option
      // existed) must fall back to the default 10, not to 0.
      '#default_value' => is_numeric($this->options['phash_similarity_threshold'] ?? NULL) ? (int) $this->options['phash_similarity_threshold'] : 10,
      '#min' => 0,
      '#max' => 64,
      '#description' => $this->t('Two images are similar when their 64-bit perceptual fingerprints differ by at most this many bits (0 = identical, 10 = near-duplicates / burst shots, the default).'),
      '#parents' => ['style_options', 'phash_similarity_threshold'],
    ];

    // Récupérer tous les champs disponibles.
    $fields = $this->displayHandler->getHandlers('field');
    $field_options = ['' => $this->t('- None -')];
    foreach ($fields as $field_name => $field) {
      $field_options[$field_name] = $field->adminLabel();
    }

    // Section pour la configuration des groupes avec sélection spécifique des zones.
    $form['field_mapping'] = [
      '#type' => 'details',
      '#title' => $this->t('Field/zone mapping'),
      '#open' => TRUE,
      '#weight' => 10,
      '#tree' => TRUE,
    ];

    $form['field_mapping']['description'] = [
      '#markup' => '<p>' . $this->t('Select which field to use for each media album light table zone.') . '</p>',
    ];

    // Zone 1: Thumbnail (always active, uses thumbnail_url from media info)
    $form['field_mapping']['thumbnail'] = [
      '#type' => 'details',
      '#title' => $this->t('Thumbnail Zone'),
      '#open' => !empty($this->options['field_mapping']['thumbnail']['enabled']),
    ];

    $form['field_mapping']['thumbnail']['enabled'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Enable thumbnail zone'),
      '#default_value' => $this->options['field_mapping']['thumbnail']['enabled'] ?? TRUE,
      '#description' => $this->t('Display the media thumbnail image'),
    ];

    // Zone 3: Name.
    $form['field_mapping']['name'] = [
      '#type' => 'details',
      '#title' => $this->t('Name Zone'),
      '#open' => !empty($this->options['field_mapping']['name']['enabled']),
    ];

    $form['field_mapping']['name']['enabled'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Enable name zone'),
      '#default_value' => $this->options['field_mapping']['name']['enabled'] ?? TRUE,
    ];

    $form['field_mapping']['name']['field'] = [
      '#type' => 'select',
      '#title' => $this->t('Name field (text field)'),
      '#options' => $field_options,
      '#default_value' => $this->options['field_mapping']['name']['field'] ?? '',
      '#description' => $this->t('Select a text field for the media name'),
      '#states' => [
        'visible' => [
          ':input[name="style_options[field_mapping][name][enabled]"]' => ['checked' => TRUE],
        ],
      ],
    ];

    // Zone 4: Media Details (uses media info: file_name, file_path, size_bytes, mime_type, width, height, bundle)
    $form['field_mapping']['details'] = [
      '#type' => 'details',
      '#title' => $this->t('Media Details Zone'),
      '#open' => !empty($this->options['field_mapping']['details']['enabled']),
    ];

    $form['field_mapping']['details']['enabled'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Enable media details zone'),
      '#default_value' => $this->options['field_mapping']['details']['enabled'] ?? TRUE,
      '#description' => $this->t('Display media details popup (filename, size, MIME type, dimensions, media type)'),
    ];
    // Zone 6: Preview (uses media URL automatically)
    $form['field_mapping']['preview'] = [
      '#type' => 'details',
      '#title' => $this->t('Preview Zone'),
      '#open' => !empty($this->options['field_mapping']['preview']['enabled']),
    ];

    $form['field_mapping']['preview']['enabled'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Enable preview zone'),
      '#default_value' => $this->options['field_mapping']['preview']['enabled'] ?? TRUE,
      '#description' => $this->t('Display a zoom button to preview the media'),
    ];

    // CSS Selectors configuration.
    $form['css_selectors'] = [
      '#type' => 'details',
      '#title' => $this->t('CSS Selectors'),
      '#open' => FALSE,
      '#weight' => 15,
      '#tree' => TRUE,
    ];

    $form['css_selectors']['description'] = [
      '#markup' => '<p>' . $this->t('Customize CSS class names and selectors used by JavaScript components. These values are made available to JS via drupalSettings. Enter class names without the dot (.) prefix.') . '</p>',
    ];

    $css_defaults = $this->options['css_selectors'];

    $form['css_selectors']['container'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Light table container selector'),
      '#default_value' => $css_defaults['container'] ?? 'light-table-content',
      '#description' => $this->t('CSS selector for the main light table container'),
    ];

    $form['css_selectors']['gridContainer'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Media grid container selector'),
      '#default_value' => $css_defaults['gridContainer'] ?? 'media-light-table-album-container',
      '#description' => $this->t('CSS selector for the media grid container'),
    ];

    $form['css_selectors']['mediaItem'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Media item selector'),
      '#default_value' => $css_defaults['mediaItem'] ?? 'media-light-table-media-item',
      '#description' => $this->t('CSS selector for individual media items'),
    ];

    $form['css_selectors']['zoomTrigger'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Zoom trigger selector'),
      '#default_value' => $css_defaults['zoomTrigger'] ?? 'media-light-table-zoom-trigger',
      '#description' => $this->t('CSS selector for zoom/preview trigger button'),
    ];

    $form['css_selectors']['dragHandle'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Drag handle selector'),
      '#default_value' => $css_defaults['dragHandle'] ?? 'media-light-table-drag-icon',
      '#description' => $this->t('CSS selector for drag handle element'),
    ];

    $form['css_selectors']['menuHandle'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Menu handle selector'),
      '#default_value' => $css_defaults['menuHandle'] ?? 'draggable-flexgrid__menu-handle',
      '#description' => $this->t('CSS selector for menu handle element'),
    ];

    $form['css_selectors']['selectedClass'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Selected class name'),
      '#default_value' => $css_defaults['selectedClass'] ?? 'selected',
      '#description' => $this->t('CSS class name applied to selected items (without dot)'),
    ];

    $form['css_selectors']['groupContainer'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Group container selector'),
      '#default_value' => $css_defaults['groupContainer'] ?? 'draggable-flexgrid__group-container',
      '#description' => $this->t('CSS selector for group container element'),
    ];

    $form['css_selectors']['counterWrapper'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Counter wrapper class'),
      '#default_value' => $css_defaults['counterWrapper'] ?? 'media-light-table-group-counter-wrapper',
      '#description' => $this->t('CSS class for counter wrapper (without dot)'),
    ];

    $form['css_selectors']['counter'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Counter class'),
      '#default_value' => $css_defaults['counter'] ?? 'media-light-table-group-selection-counter',
      '#description' => $this->t('CSS class for counter element (without dot)'),
    ];

    $form['css_selectors']['saveButton'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Save button class'),
      '#default_value' => $css_defaults['saveButton'] ?? 'media-light-table-save-button',
      '#description' => $this->t('CSS class for save button (without dot)'),
    ];

    $form['css_selectors']['thumbnail'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Thumbnail selector'),
      '#default_value' => $css_defaults['thumbnail'] ?? '.media-light-table-thumbnail',
      '#description' => $this->t('CSS selector for thumbnail image'),
    ];

  }

  /**
   * {@inheritdoc}
   */
  public function validateOptionsForm(&$form, FormStateInterface $form_state) {
    parent::validateOptionsForm($form, $form_state);

    // Validation of field selections if needed
    // Currently no specific validation required.
  }

  /**
   * Get all grouped fields.
   *
   * @return array
   *   Array of field IDs that are assigned to groups.
   */
  protected function getGroupedFields() {
    $grouped = [];
    if (!empty($this->options['field_groups'])) {
      foreach ($this->options['field_groups'] as $group_config) {
        if (!empty($group_config['enabled']) && !empty($group_config['fields'])) {
          foreach ($group_config['fields'] as $field_id => $checked) {
            if ($checked) {
              $grouped[] = $field_id;
            }
          }
        }
      }
    }
    return $grouped;
  }

  /**
   * {@inheritdoc}
   */
  public function render() {

    // Un seul bandeau d'actions pour tous les groupes (ou un par groupe).
    $this->globalActions = !empty($this->options['use_global_actions']);

    $build = [
      '#theme' => $this->themeFunctions(),
      '#view' => $this->view,
      '#options' => $this->options,
      '#rows' => [],
      '#attributes' => [
        'class' => ['album-light-table'],
      ],
    ];

    // Vérifier si NID est présent dans les résultats.
    $nid_field = $this->getNidFieldName();

    // Check if there's any grouping configured.
    $has_grouping = !empty($this->options['grouping']) && array_filter($this->options['grouping']);

    // Variable temporaire pour le passage par référence.
    if ($nid_field && $has_grouping) {
      // Mode "regroupement par album" spécifique à chaque node.
      $build['#groups'] = $this->renderWithPerNodeGroupingLightTable($nid_field, $build);
    }
    elseif ($has_grouping) {
      // Mode standard : utiliser les champs de regroupement de la vue.
      $grouped_rows = $this->renderGrouping($this->view->result, $this->options['grouping'], TRUE);
      $build['#groups'] = $this->processGroupRecursiveLightTable($grouped_rows, $this->view->result, $build, $this->options['grouping']);
    }
    elseif (isset($this->view->directoryGrouping)) {
      // Mode regroupement par repertoire pour media_drop_manage.
      $grouped_rows = $this->renderGrouping($this->view->result, $this->view->directoryGrouping, TRUE);
      $build['#groups'] = $this->processGroupRecursiveLightTable($grouped_rows, $this->view->result, $build, $this->view->directoryGrouping);
    }
    else {
      // No grouping : afficher simplement les médias sans regroupement
      // Normalize the results through renderGrouping with empty config to ensure proper structure.
      $grouped_rows = $this->renderGrouping($this->view->result, [], TRUE);

      $build['#groups'] = [];
      $idx = rand();

      // Extract rows from the first (and only) group structure.
      if (!empty($grouped_rows) && isset(reset($grouped_rows)['rows'])) {
        $rows = reset($grouped_rows)['rows'];

        // Try to extract NID from the first row if available.
        $first_row = reset($rows);
        $nid = $first_row->nid ?? NULL;

        $album_data = $this->buildAlbumDataFromGroup($rows, $idx, $nid);
        if ($album_data) {
          $album_grp_id = rand();
          $action_form = NULL;
          if (!$this->globalActions) {
            $action_form = $this->buildActionsForm($album_grp_id);
          }
          $build['#groups'][] = [
            'group_title' => '',
            'level' => 0,
            'albums' => [$album_data],
            'subgroups' => [],
            'termid' => 0,
            'taxo_name' => '',
            'nid' => $nid,
            'node_title' => '',
            'album_group' => $album_grp_id,
            'groupid' => 'album-no-grouping',
            'field_type' => NULL,
            'field_target_type' => NULL,
            'field_name' => NULL,
            'term_weight' => 0,
            'info_action' => $action_form,
          ];
        }
      }
    }

    // Filter out empty groups recursively (groups without albums and without subgroups).
    $build['#groups'] = $this->filterEmptyGroups($build['#groups']);

    // Ajout direct de médias dans l'album (zone de dépôt par groupe).
    // Uniquement si l'option du style est active ET si le socle commun
    // est présent (librairie Dropzone partagée) ET si le groupe a un
    // contexte album.
    $build['#upload_enabled'] = FALSE;
    if (!empty($this->options['use_upload']) && \Drupal::moduleHandler()->moduleExists('media_album_av_common')) {
      foreach ($build['#groups'] as &$group) {
        $group['upload'] = $this->buildUploadDataForGroup($group);
      }
      unset($group);
      $build['#upload_enabled'] = TRUE;
      $build['#attached']['library'][] = 'media_album_av_common/media_upload_dropzone';
      $build['#attached']['drupalSettings']['mediaLightTableUpload'] = $this->buildUploadSettings();
    }

    // Filter out empty groups recursively (groups without albums and without subgroups).
    // $build['#groups'] = $this->filterEmptyGroups($build['#groups']);.
    unset($this->view->row_index);

    // Add grouped fields for template.
    $build['#grouped_fields'] = $this->getGroupedFields();

    // Load available actions for media.
    $build['#available_actions'] = $this->getAvailableActions();

    // Images similaires (pHash) : fonctionnalité optionnelle, active
    // seulement si l'option du style est cochée ET si le sous-module
    // media_album_av_phash est activé.
    $phash_enabled = !empty($this->options['use_phash_similarity'])
      && \Drupal::moduleHandler()->moduleExists('media_album_av_phash');
    $build['#phash_similarity_enabled'] = $phash_enabled;
    $build['#options']['phash_similarity_enabled'] = $phash_enabled;
    $build['#attached']['drupalSettings']['mediaLightTablePhash'] = [
      'enabled' => $phash_enabled,
      // Default 10 when the stored option is empty/non-numeric (views
      // saved before the option existed), clamped to 0..64 otherwise.
      'threshold' => is_numeric($this->options['phash_similarity_threshold'] ?? NULL)
        ? max(0, min(64, (int) $this->options['phash_similarity_threshold']))
        : 10,
      'albumEndpoint' => '/media-light-table/phash-album/',
      'similarEndpoint' => '/media-light-table/phash-similar/',
    ];

    // Bandeau d'actions unique pour l'ensemble des groupes/répertoires.
    if ($this->globalActions) {
      $build['#global_action'] = \Drupal::formBuilder()->getForm(
        MediaLightTableActionsForm::class,
        'all',
        $build['#available_actions'],
        $this->options['use_actions'] ?? 1,
        0
      );
    }

    // Ajouter les librairies.
    $build['#attached']['library'][] = 'media_album_av_common/sortablejs';
    $build['#attached']['library'][] = 'media_album_light_table_style/media-light-table';

    // Ajouter les settings pour JavaScript.
    $build['#attached']['drupalSettings']['draggableFlexGrid'] = [
      'view_id' => $this->view->id(),
      'display_id' => $this->view->current_display,
    ];

    // Prefetch distance of the thumbnail lazy loader (see
    // media-light-table-lazyload.js).
    $build['#attached']['drupalSettings']['mediaLightTableLazyload'] = [
      'threshold' => max(0, (int) ($this->options['lazy_load_threshold'] ?? 1200)),
      'maxConcurrent' => max(1, (int) ($this->options['lazy_load_max_concurrent'] ?? 10)),
    ];

    // Pass available actions to drupalSettings.
    $build['#attached']['drupalSettings']['mediaLightTableActions'] = [
      'available_actions' => $build['#available_actions'],
    ];

    foreach ($build['#groups'] as $group) {
      // Passer l'album group pour chaque groupe.
      $album_grp[] = $group['album_group'] ?? NULL;
    }

    // Get CSS selectors from options with fallback defaults.
    $css_selectors = $this->options['css_selectors'] ?? $this->defineOptions()['css_selectors']['default'];
    $build['#attached']['drupalSettings']['dragtool'] = [
      'dragtool' => 'sortable',
      'sortable' => [
        'options' => [
          'animation' => 150,
          'delayOnTouchOnly' => TRUE,
          'swapThreshold' => 0.85,
          'touchStartThreshold' => 4,
          'handle' => "." . $css_selectors['dragHandle'],
          'draggable' => "." . $css_selectors['mediaItem'],
          'ghostClass' => 'sortable-ghost',
          'chosenClass' => 'sortable-chosen',
          'scroll' => TRUE,
          'forceAutoScrollFallback' => TRUE,
          'bubbleScroll' => FALSE,
        ],
        'albumsGroup' => $album_grp ?? [],
        'callbacks' => [
          'saveorder' => 'media-drop/draggable-flexgrid/save-order',
        ],
      ],
      'lightTable' => [
        'container' => $css_selectors['container'],
        'gridContainer' => $css_selectors['gridContainer'],
        'mediaItem' => $css_selectors['mediaItem'],
        'zoomTrigger' => $css_selectors['zoomTrigger'],
        'dragHandle' => $css_selectors['dragHandle'],
        'menuHandle' => $css_selectors['menuHandle'],
        'selectedClass' => $css_selectors['selectedClass'],
        'groupContainer' => $css_selectors['groupContainer'],
        'counterWrapper' => $css_selectors['counterWrapper'],
        'counter' => $css_selectors['counter'],
        'saveButton' => $css_selectors['saveButton'],
        'thumbnail' => $css_selectors['thumbnail'],
        'mediaInfoCallback' => '/media-light-table/media-info/',
      ],
      'callbacks' => [
        'saveMediaOrder' => 'media-album-av-common/save-media-order',
      ],
    ];

    // 1. Préparer les éléments de sécurité uniques pour ce rendu.
    $render_id = Crypt::randomBytesBase64(8);
    $account = \Drupal::currentUser();
    $s_token = SecureTokenService::generateTokenStatic($render_id, $account);

    // 2. Injecter récursivement via la méthode privée.
    $this->injectSecurityTokens($build['#groups'], $s_token, $render_id);

    // 3. Sécuriser le cache.
    $build['#cache']['contexts'][] = 'user';

    return $build;
  }

  /**
   * Retourne toutes les informations pertinentes d'un media.
   *
   * @param int $index
   *   L'index de la ligne dans la vue.
   *
   * @return array
   *   Tableau contenant les informations du media, ou vide si inexistant.
   */
  public function getMediaFullInfo($index) {
    if (!isset($this->view->result[$index])) {
      return [];
    }

    $row = $this->view->result[$index];
    return $this->getMediaRowFullInfo($row);
  }

  /**
   * Recursively filter out empty groups and albums without medias.
   *
   * Removes groups that have no albums with medias and no non-empty subgroups.
   * Also filters albums that have no medias.
   *
   * @param array $groups
   *   The groups array to filter.
   *
   * @return array
   *   Filtered groups array with empty groups/albums removed.
   */
  private function filterEmptyGroups(array $groups) {
    $filtered = [];

    foreach ($groups as $group) {
      // Keep albums as-is (including empty ones) - the template will handle empty states.
      $filtered_albums = $group['albums'] ?? [];

      // Recursively filter subgroups (but keep empty subgroups structure).
      $filtered_subgroups = [];
      if (!empty($group['subgroups'])) {
        $filtered_subgroups = $this->filterEmptyGroups($group['subgroups']);
      }

      // Always keep the group to maintain structure for drag-and-drop.
      // Even if it's empty, it needs a container for dropping media.
      $group['albums'] = $filtered_albums;
      $group['subgroups'] = $filtered_subgroups;
      $filtered[] = $group;
    }

    return $filtered;
  }

  /**
   * Recursively process the grouping structure from Views.
   *
   * @param array $groups
   *   The grouping structure returned by renderGrouping().
   * @param array $result
   *   The full view result set.
   * @param array &$build
   *   The build array (passed by reference to add settings).
   * @param array $grouping
   *   The grouping configuration from the view.
   * @param int $depth
   *   Current depth (for debug/styling).
   *
   * @return array
   *   Normalized structure for Twig.
   */
  private function processGroupRecursiveLightTable(array $groups, array $result, array &$build, array $grouping, int $depth = 0, $idx = 0, $album_grp = NULL) {

    $processed = [];

    // Get term sorting configuration if available.
    $term_sort_config = $this->getTermSortConfiguration($groups, $result, $depth, $grouping);

    foreach ($groups as $group_key => $group_data) {
      $idx = rand();
      if ($album_grp == NULL || $depth == 0) {
        $album_grp = $idx;
      }

      // Get the field type for this grouping level.
      $field_type = NULL;
      $field_target_type = NULL;
      $field_name = NULL;
      $field_entity_type = NULL;
      $node_id = NULL;
      if (!empty($grouping[$depth])) {
        $grouping_field = $grouping[$depth]['field'] ?? NULL;
        if ($grouping_field && !empty($result)) {
          // Get the first row to determine the entity type.
          $row = reset($result);
          $node_id = $row->nid ?? NULL;
          $entity = $row->_entity ?? NULL;

          if ($entity) {
            $entity_type_id = $entity->getEntityTypeId();
            $field_entity_type = $entity_type_id;

            // Check if the field exists on the main entity.
            $field_info = $this->getFieldDefinitionData($grouping_field, $entity);
            if ($field_info) {
              $field_type = $field_info['type'];
              $field_name = $field_info['name'];
              $field_target_type = $field_info['target_type'];
              $grouping_label = $field_info['label'];
            }
            else {
              // Use entity_field.manager service to get field definitions.
              $field_manager = \Drupal::service('entity_field.manager');

              // Try to check if it's a field on a related entity (via relationship).
              $handlers = $this->view->getHandlers('field');
              if (!empty($handlers[$grouping_field])) {
                $handler = $handlers[$grouping_field];
                // Check if this field is linked to a relationship.
                if (!empty($handler['relationship']) && $handler['relationship'] !== 'none') {
                  $rel_handlers = $this->view->getHandlers('relationship');
                  if (!empty($rel_handlers[$handler['relationship']])) {
                    $rel_handler = $rel_handlers[$handler['relationship']];
                    $rel_field_name = $rel_handler['field'] ?? NULL;

                    if ($rel_field_name) {
                      $rel_field_definitions = $field_manager->getFieldDefinitions($entity_type_id, $entity->bundle());
                      if (isset($rel_field_definitions[$rel_field_name])) {
                        $rel_field_def = $rel_field_definitions[$rel_field_name];
                        $rel_settings = $rel_field_def->getSettings();
                        $target_type = $rel_settings['target_type'] ?? NULL;

                        if ($target_type) {
                          // Récupérer le field handler['field'] sur l'entité cible.
                          $target_field_name = $handler['field'];
                          // Update field_entity_type to the target entity type.
                          $field_entity_type = $target_type;

                          // Charger le FieldStorageConfig.
                          $target_field_storage_def = FieldStorageConfig::loadByName($target_type, $target_field_name);

                          if ($target_field_storage_def) {
                            $field_type = $target_field_storage_def->getType();

                            if ($field_type === 'entity_reference') {
                              $target_field_settings = $target_field_storage_def->getSettings();
                              $field_target_type = $target_field_settings['target_type'] ?? NULL;

                              if ($field_target_type === 'taxonomy_term') {
                                // Charger le FieldConfig pour avoir les target_bundles.
                                $target_bundles_configs = $target_field_storage_def->getBundles();

                                if (!empty($target_bundles_configs)) {
                                  $field_config = FieldConfig::loadByName(
                                    $target_type,
                                    reset($target_bundles_configs),
                                    $target_field_name
                                  );

                                  if ($field_config) {
                                    $label = $this->getVocabularyLabelFromHandlerSettings(
                                      $field_config->getSetting('handler_settings') ?? []
                                    );
                                    if ($label !== NULL) {
                                      $grouping_label = $label;
                                    }
                                  }
                                }
                              }
                            }

                            // Fallback : utiliser le label du champ lui-même.
                            if (!$grouping_label && !empty($target_bundles_configs)) {
                              $field_config = FieldConfig::loadByName(
                                $target_type,
                                reset($target_bundles_configs),
                                $target_field_name
                              );
                              if ($field_config) {
                                $grouping_label = $field_config->getLabel();
                              }
                            }
                          }
                        }
                      }
                    }
                  }
                }
              }
            }
          }
        }
      }

      try {
        $term_storage = $this->entityTypeManager->getStorage('taxonomy_term');
        $term = $term_storage->load($group_key);
      }
      catch (\Exception $e) {
        // Term could not be loaded.
        $term = '!--!';
      }
      // Convert group_key to string to match JSON keys.
      $group_key_str = (string) $group_key;

      // Build prefixed field name with entity type prefix (e.g., "media:field_name").
      $prefixed_field_name = NULL;
      if (!empty($field_name) && !empty($field_entity_type)) {
        $prefixed_field_name = $field_entity_type . ':' . $field_name;
      }
      elseif (!empty($target_field_name) && !empty($field_entity_type)) {
        $prefixed_field_name = $field_entity_type . ':' . $target_field_name;
      }

      $group_item = [
        'group_title' => (is_object($term) ? $term->label() : $term) ?? '--',
        'level' => $group_data['level'] ?? $depth,
        'albums' => [],
        'subgroups' => [],
        'termid' => $group_key,
        'taxo_name' => $grouping_label ?? '--',
        'nid' => $node_id,
        'node_title' => isset($node_id) ? Node::load($node_id)->getTitle() : '--',
        'album_group' => $album_grp,
        'groupid' => 'album-group-' . $idx,
        'field_type' => $field_type,
        'field_target_type' => $field_target_type,
        'field_name' => $prefixed_field_name,
        'term_weight' => $term_sort_config[$group_key_str] ?? 0,
      ];

      if ($depth == 0 && !$this->globalActions) {
        // 1. On récupère le rendu du mini-formulaire.
        $group_item['info_action'] = $this->buildActionsForm($album_grp);
      }
      // Check if this group contains rows (final results)
      if (isset($group_data['rows']) && is_array($group_data['rows']) && !empty($group_data['rows'])) {

        // Determine if the "rows" are actually other groups or real rows.
        $first_row = reset($group_data['rows']);

        if (is_array($first_row) && isset($first_row['group']) && isset($first_row['level'])) {
          // These are subgroups, process recursively.
          $group_item['subgroups'] = $this->processGroupRecursiveLightTable(
            $group_data['rows'],
            $result,
            $build,
            $grouping,
            $depth + 1,
            $idx,
            $album_grp
          );
        }
        else {
          $r = $this->buildAlbumDataFromGroup($group_data['rows'], $idx, $group_item['nid'] ?? NULL);
          if ($r) {
            $group_item['albums'][] = $r;
          }
        }
      }

      $processed[] = $group_item;
    }

    // Sort groups by term weight if configuration exists.
    if (!empty($term_sort_config)) {
      usort($processed, function ($a, $b) {
        return ($a['term_weight'] ?? 0) <=> ($b['term_weight'] ?? 0);
      });
    }

    return $processed;
  }

  /**
   * Gets metadata for a field defined on an entity.
   *
   * @param string $field_name
   *   The field machine name.
   * @param object $entity
   *   The entity to inspect.
   *
   * @return array|null
   *   An array with definition, entity_type, type, name, target_type and label
   *   keys, or NULL when the field is not defined on the entity.
   */
  private function getFieldDefinitionData(string $field_name, $entity): ?array {
    if (!$field_name || !$entity) {
      return NULL;
    }

    $entity_type_id = $entity->getEntityTypeId();
    $field_manager = \Drupal::service('entity_field.manager');
    $field_definitions = $field_manager->getFieldDefinitions($entity_type_id, $entity->bundle());
    if (!isset($field_definitions[$field_name])) {
      return NULL;
    }

    $field_def = $field_definitions[$field_name];
    $field_type = $field_def->getType();
    $target_type = NULL;
    $label = $field_def->getLabel();

    // If it's an entity_reference, get the target type and vocabulary label.
    if ($field_type === 'entity_reference' || $field_type === 'media_album_media_reference') {
      $settings = $field_def->getSettings();
      $target_type = $settings['target_type'] ?? NULL;

      if ($target_type === 'taxonomy_term') {
        $label = $this->getVocabularyLabelFromFieldSettings($settings) ?? $label;
      }
    }

    return [
      'definition' => $field_def,
      'entity_type' => $entity_type_id,
      'type' => $field_type,
      'name' => $field_def->getName(),
      'target_type' => $target_type,
      'label' => $label,
    ];
  }

  /**
   * Resolves a vocabulary label from entity reference handler settings.
   *
   * @param array $handler_settings
   *   The entity reference handler settings.
   *
   * @return string|null
   *   The vocabulary label, or NULL when it cannot be resolved.
   */
  private function getVocabularyLabelFromHandlerSettings(array $handler_settings): ?string {
    $target_bundles = $handler_settings['target_bundles'] ?? [];
    if (empty($target_bundles)) {
      return NULL;
    }

    $vocabulary = Vocabulary::load(reset($target_bundles));
    return $vocabulary ? $vocabulary->label() : NULL;
  }

  /**
   * Resolves a vocabulary label from an entity reference field's settings.
   *
   * @param array $field_settings
   *   The entity reference field settings.
   *
   * @return string|null
   *   The vocabulary label, or NULL when it cannot be resolved.
   */
  private function getVocabularyLabelFromFieldSettings(array $field_settings): ?string {
    if (($field_settings['target_type'] ?? NULL) !== 'taxonomy_term') {
      return NULL;
    }

    return $this->getVocabularyLabelFromHandlerSettings($field_settings['handler_settings'] ?? []);
  }

  /**
   * Builds the actions toolbar form for an album group.
   *
   * @param int|string $album_group_id
   *   The album group identifier.
   *
   * @return array
   *   The rendered form build array.
   */
  private function buildActionsForm($album_group_id): array {
    return \Drupal::formBuilder()->getForm(
      MediaLightTableActionsForm::class,
      $album_group_id,
      $this->getAvailableActions(),
      $this->options['use_actions'] ?? 1,
      $this->options['use_save_reorg'] ?? 0
    );
  }

  /**
   * Taxonomy vocabularies cache for the upload attributes form.
   *
   * @var array|null
   */
  protected $uploadTaxonomyOptions = NULL;

  /**
   * Builds the upload block data for one album group.
   *
   * @param array $group
   *   The processed group (with 'nid' when it is an album context).
   *
   * @return array|null
   *   Upload data for the Twig template, or NULL without album context.
   */
  protected function buildUploadDataForGroup(array $group): ?array {
    $nid = isset($group['nid']) && is_numeric($group['nid']) ? (int) $group['nid'] : 0;
    if ($nid <= 0) {
      return NULL;
    }
    $node = Node::load($nid);
    if (!$node || $node->bundle() !== 'media_album_av') {
      return NULL;
    }

    // Default event: the album event term (same rule as AlbumTrait).
    $event_field = \Drupal::config('media_album_av.settings')->get('event_field') ?? 'field_media_album_av_event';
    $default_event = 0;
    if ($node->hasField($event_field) && !$node->get($event_field)->isEmpty()) {
      $default_event = (int) $node->get($event_field)->target_id;
    }

    if ($this->uploadTaxonomyOptions === NULL) {
      $vocabularies = [
        'event' => $this->taxonomyVocabularyForMediaField('field_media_album_av_event'),
        'moment' => $this->taxonomyVocabularyForMediaField('field_media_album_av_moment'),
        'author' => $this->taxonomyVocabularyForMediaField('field_media_album_av_author'),
      ];
      $autocomplete_urls = [];
      foreach ($vocabularies as $key => $vid) {
        $autocomplete_urls[$key] = $vid
          ? \Drupal\Core\Url::fromRoute('media_album_av_common.taxonomy_autocomplete', ['vocabularies' => $vid])->toString()
          : '';
      }
      $this->uploadTaxonomyOptions = [
        'vocabularies' => $vocabularies,
        'autocomplete_urls' => $autocomplete_urls,
      ];
    }

    // Default event label for the taxonomy input (album event term).
    $default_event_label = '';
    if ($default_event > 0) {
      $term = $this->entityTypeManager->getStorage('taxonomy_term')->load($default_event);
      $default_event_label = $term ? $term->label() : '';
    }

    $add_existing = NULL;
    if ($node->access('update') && \Drupal::moduleHandler()->moduleExists('entity_browser')) {
      $browser = $this->entityTypeManager->getStorage('entity_browser')->load('media_directories_modal');
      if ($browser) {
        $add_existing = \Drupal::formBuilder()->getForm(AlbumAddExistingMediaForm::class, $nid);
      }
    }

    return [
      'nid' => $nid,
      'published' => $node->isPublished(),
      'phash_enabled' => \Drupal::moduleHandler()->moduleExists('media_album_av_phash'),
      'attributes_form' => \Drupal::formBuilder()->getForm(AlbumUploadAttributesForm::class, $nid),
      'add_existing' => $add_existing,
      'vocabularies' => $this->uploadTaxonomyOptions['vocabularies'],
      'autocomplete_urls' => $this->uploadTaxonomyOptions['autocomplete_urls'],
      'defaults' => [
        'event_tid' => $default_event,
        'event_label' => $default_event_label,
      ],
      'upload_url' => \Drupal\Core\Url::fromRoute('media_light_table_album_upload', ['album_id' => $nid])->toString(),
      'check_url' => \Drupal\Core\Url::fromRoute('media_light_table_album_check_duplicate', ['album_id' => $nid])->toString(),
      'progress_url' => \Drupal\Core\Url::fromRoute('media_light_table_album_progress', ['token' => '__TOKEN__'])->toString(),
    ];
  }

  /**
   * First target vocabulary for a media taxonomy reference field.
   */
  protected function taxonomyVocabularyForMediaField(string $field_name): ?string {
    $field_config = FieldConfig::loadByName('media', 'media_album_av_photo', $field_name);
    if (!$field_config) {
      $field_config = FieldConfig::loadByName('media', 'media_album_av_video', $field_name);
    }
    if (!$field_config) {
      return NULL;
    }
    $vocabularies = $field_config->getSetting('handler_settings')['target_bundles'] ?? [];
    if (empty($vocabularies)) {
      return NULL;
    }
    $vid = reset($vocabularies);
    return $vid !== FALSE ? (string) $vid : NULL;
  }

  /**
   * drupalSettings for the light-table upload JS.
   */
  protected function buildUploadSettings(): array {
    $max_photo = 50;
    $max_video = 250;
    try {
      if (\Drupal::moduleHandler()->moduleExists('media_album_av_common') && \Drupal::hasService('media_album_av_common.directory_service')) {
        $directory_service = \Drupal::service('media_album_av_common.directory_service');
        $photo = $directory_service->getMediaSourceFieldSettings('media_album_av_photo');
        $video = $directory_service->getMediaSourceFieldSettings('media_album_av_video');
        $max_photo = (int) ($photo['max_filesize'] ?? 0) ?: $max_photo;
        $max_video = (int) ($video['max_filesize'] ?? 0) ?: $max_video;
      }
    }
    catch (\Throwable) {
    }
    $chunk_mb = (int) (\Drupal::config('media_album_av.settings')->get('upload_chunk_size_mb') ?? 2);
    $chunk_mb = max(1, min(64, $chunk_mb));
    return [
      'max_photo_size' => $max_photo,
      'max_video_size' => $max_video,
      'max_file_size' => max($max_photo, $max_video),
      'accepted_files' => 'image/*,video/*',
      'chunk_size' => $chunk_mb * 1024 * 1024,
    ];
  }

  /**
   * Available toolbar actions, honouring this style's options.
   *
   * Only the curated light-table actions are proposed (in this order):
   * Move to Album, Add to Album, Set album access rights (album editor
   * context only — see below), Sort media, Highlight similar images,
   * Extract EXIF data. Other configurable media actions (bulk edit,
   * move-to-directory, add-to-node…) stay available to their own
   * contexts but are not offered here.
   *
   * Set-access is excluded in the media_drop manage view: there is no
   * album context there (directory-grouped deposits, the per-media
   * lock button is hidden too), so the action could only fail with
   * "Album not found". In the album editor it stays, for one or more
   * selected medias of an album (the actions form already drops it
   * from the single global toolbar spanning several albums).
   *
   * The "Highlight similar images" action (media_album_av_phash plugin)
   * is only listed when the style option is enabled; the plugin itself
   * also only exists when the optional submodule is enabled.
   *
   * @return array
   *   Action definitions keyed by action id.
   */
  private function getAvailableActions(): array {
    $actions = $this->mediaActionService->getAvailableActions();
    $whitelist = [
      'media_drop_move_to_album',
      'media_drop_add_to_album',
    ];
    // Album-bound action: keep it in album contexts (editor), drop it
    // in media_drop's directory-grouped management view.
    if ($this->view->id() !== 'media_drop_manage') {
      $whitelist[] = 'media_album_av_set_access';
    }
    $whitelist = array_merge($whitelist, [
      // Post-upload retouche en masse des attributs (action existante).
      'media_drop_bulk_edit',
      'media_drop_sort_media',
      'media_album_av_phash_highlight_similar',
      'media_drop_extract_exif',
    ]);
    $filtered = [];
    foreach ($whitelist as $action_id) {
      if (isset($actions[$action_id])) {
        $filtered[$action_id] = $actions[$action_id];
      }
    }
    $actions = $filtered;
    if (empty($this->options['use_phash_similarity'])) {
      unset($actions['media_album_av_phash_highlight_similar']);
    }
    return $actions;
  }

  /**
   * Get term sort configuration for a grouping level from node's grouping field.
   *
   * @param int $level
   *   The grouping level (0, 1, 2, etc.).
   *
   * @return array
   *   Array mapping term IDs to weights, or empty array if not available.
   */
  private function getTermSortConfiguration(array $groups, array $result, int $level, array $grouping) {
    try {
      // Get the first node (album) from the view results.
      if (empty($groups) || empty($result)) {
        return [];
      }

      $row = reset($result);
      $entity = $row->_entity ?? NULL;

      if (!$entity || $entity->getEntityTypeId() !== 'node') {
        return [];
      }

      // The configuration is stored in a dynamic field (from settings), not a hardcoded field!
      $config = \Drupal::config('media_album_av.settings');
      $config_field = $config->get('grouping_config_field') ?? 'field_media_album_av_grouping';

      if (!$entity->hasField($config_field)) {
        \Drupal::logger('media_album_light_table_style')->debug(
          'DEBUG: Entity does not have config field @field',
          ['@field' => $config_field]
        );
        return [];
      }

      // Load all grouping configurations from the configuration field.
      $grouping_data = $entity->get($config_field)->getValue();

      \Drupal::logger('media_album_light_table_style')->debug(
        'DEBUG: At level @level, found @count config items',
        ['@level' => $level, '@count' => count($grouping_data)]
      );

      // Find the configuration for this specific level (index by position).
      if (isset($grouping_data[$level]) && !empty($grouping_data[$level]['value'])) {
        $config = json_decode($grouping_data[$level]['value'], TRUE);
        \Drupal::logger('media_album_light_table_style')->debug(
          'DEBUG: Decoded config at level @level: field=@field, terms_count=@count',
          [
            '@level' => $level,
            '@field' => $config['field'] ?? 'N/A',
            '@count' => !empty($config['terms']) ? count($config['terms']) : 0,
          ]
        );
        if (!empty($config['terms'])) {
          \Drupal::logger('media_album_light_table_style')->debug(
            'Found term config at level @level with weights: @config',
            ['@level' => $level, '@config' => json_encode($config['terms'])]
          );
          // Return term weights indexed by term ID (as strings).
          return $config['terms'];
        }
      }
      else {
        \Drupal::logger('media_album_light_table_style')->debug(
          'DEBUG: No data at index @level (available: @count items)',
          ['@level' => $level, '@count' => count($grouping_data)]
        );
      }

      return [];
    }
    catch (\Exception $e) {
      \Drupal::logger('media_album_light_table_style')->error(
        'Error getting term sort configuration at level @level: @message',
        ['@level' => $level, '@message' => $e->getMessage()]
          );
      return [];
    }
  }

  /**
   * Resolves the thumbnail image style for one album group.
   *
   * The album's own light table setting wins (field_mav_light_table_style or
   * the light_table_style key of its grouping configuration), then the global
   * media_album_av.settings value. A single derivative is used for every
   * zoom level: the browser scales it to the grid size.
   *
   * @param int|string|null $nid
   *   The album node ID when the group belongs to one.
   *
   * @return string
   *   An existing image style ID.
   */
  protected function resolveThumbnailStyle($nid = NULL): string {
    $style = '';
    if ($nid && ($album = Node::load((int) $nid))) {
      $style = $this->groupingConfigService->getNodeLightTableStyleConfig($album, TRUE);
    }

    if ($style === '') {
      $style = \Drupal::hasService('media_album_av.album_config')
        ? \Drupal::service('media_album_av.album_config')->getPreferredLightTableStyle()
        : (string) \Drupal::config('media_album_av.settings')->get('prefered_light_table_style');
    }

    if ($style === '' || !ImageStyle::load($style)) {
      // "large" (480px) matches the maximum zoom height of the column control.
      $style = 'large';
    }

    return $style;
  }

  /**
   * Build album data from grouped rows.
   *
   * @param array $rows
   *   Array of rows in the same group.
   * @param int $group_index
   *   The group index.
   *
   * @return array|null
   *   The album data or NULL on error.
   */
  private function buildAlbumDataFromGroup($rows, $group_index, $nid = NULL) {
    $medias = [];

    $thumbnail_style = $this->resolveThumbnailStyle($nid);

    foreach ($rows as $index => $row) {
      $this->view->row_index = $index;

      // Get the media entity from the row.
      $media = NULL;

      if ($row->_entity instanceof MediaInterface) {
        $media = $row->_entity;
      }
      else {
        $media = $this->getReferencedMediaEntity($row);
      }

      if (!$media) {
        continue;
      }

      // Light table d'édition : on garde tous les médias, y compris ceux
      // masqués dans la galerie, afin de pouvoir les réactiver. Le statut
      // est transmis au template via link_access (in_gallery + rôles).
      // Seuls les médias interdits par les rôles de l'utilisateur courant
      // sont exclus ici.
      if (!$this->hasEditorAccessFromRow($row)) {
        continue;
      }

      $media_thumbnail = $this->getMediaThumbnail($media, $thumbnail_style);
      $media_info = $this->getMediaRowFullInfo($row, $thumbnail_style);

      if ($media_thumbnail || $media_info) {
        $link_access = $this->getLinkAccessInfo($row, $media, $nid);
        // Deferred-processing status (when the bundle carries the
        // media_album_av_processing_status field type): NULL when ready
        // or unsupported, so the template only adds a framing class for
        // medias still waiting / processing / failed.
        $processing_status = NULL;
        $relaunch_url = NULL;
        if (\Drupal::hasService('media_album_av_common.media_processing')) {
          $status = \Drupal::service('media_album_av_common.media_processing')->getStatus($media);
          if ($status !== 'ready') {
            $processing_status = $status;
          }
        }
        // Per-media (re)launch link (single media enqueue, token-protected
        // route in media_drop). NULL when the route/module is absent.
        if (in_array($processing_status, ['pending', 'failed'], TRUE)) {
          try {
            $relaunch_url = Url::fromRoute('media_drop.run_processing_one', ['media_id' => $media->id()], [
              'query' => ['token' => \Drupal::service('csrf_token')->get('media_drop_run_processing_one_' . $media->id())],
            ])->toString();
          }
          catch (\Throwable) {
            $relaunch_url = NULL;
          }
        }
        // Per-video re-encode link: offered while deferred processing is
        // pending/failed, or when the media was never marked video-checked
        // (cheap flag read, no probing at render time). The endpoint
        // transcodes to browser MP4 + regenerates the thumbnail through
        // the shared single-media treatment service.
        $reencode_url = NULL;
        $is_video = FALSE;
        try {
          $src_field = $media->getSource()->getConfiguration()['source_field'] ?? '';
          $src_file = ($src_field !== '' && $media->hasField($src_field)) ? $media->get($src_field)->entity : NULL;
          $is_video = $src_file !== NULL && str_starts_with((string) $src_file->getMimeType(), 'video/');
        }
        catch (\Throwable) {
          $is_video = FALSE;
        }
        $video_check_unchecked = $media->hasField('field_media_album_av_video_check')
          && empty($media->get('field_media_album_av_video_check')->value);
        if ($is_video && ($processing_status !== NULL || $video_check_unchecked)) {
          try {
            $reencode_url = Url::fromRoute('media_drop.run_processing_one', ['media_id' => $media->id()], [
              'query' => [
                'mode' => 'reencode',
                'token' => \Drupal::service('csrf_token')->get('media_drop_run_video_' . $media->id()),
              ],
            ])->toString();
          }
          catch (\Throwable) {
            $reencode_url = NULL;
          }
        }
        $medias[] = [
          'thumbnail' => $media_thumbnail,
          'media' => $media_info,
        // To avoid to compute it again in Twig.
          'row_index' => $index,
          // Per-album access info from the album->media link item.
          'link_access' => $link_access,
          // Visible dans la galerie publique de cet album ?
          'is_hidden_in_gallery' => !$link_access['in_gallery'],
          'processing_status' => $processing_status,
          'relaunch_url' => $relaunch_url,
          'reencode_url' => $reencode_url,
          // Le bouton « images similaires » pHash n'a de sens que pour les
          // médias image : seuls leurs bundles portent le champ d'empreinte
          // (les vidéos n'ont pas de champ phash et l'endpoint répondrait 400).
          'phash_eligible' => $media->hasField('field_media_album_av_phash'),
          // Description du média (field_media_album_av_description),
          // affichée/éditable sous la vignette. NULL quand le bundle du
          // média n'a pas ce champ (le template ne rend alors rien) ;
          // chaîne vide quand elle n'est pas encore renseignée. Ne pas
          // confondre avec media_info['description'] (MediaTrait), qui
          // vaut en réalité le titre de l'image source.
          'description' => $media->hasField('field_media_album_av_description')
            ? (string) ($media->get('field_media_album_av_description')->value ?? '')
            : NULL,
        ];
      }
    }

    if (empty($medias)) {
      return NULL;
    }

    $album_id = 'album-group-' . $group_index;

    return [
      'id' => $album_id,
      'group_index' => $group_index,
      'medias' => $medias,
      'nid' => $nid,
    ];
  }

  /**
   * Render results grouping by NID first, then by each node's specific grouping config.
   *
   * @param string $nid_field
   *   The field name/key for NID in the view results.
   * @param array &$build
   *   The build array.
   *
   * @return array
   *   The merged groups from all nodes.
   */
  protected function renderWithPerNodeGroupingLightTable($nid_field, array &$build) {
    // PREMIÈRE PASSE : Grouper uniquement par NID.
    $nid_grouping = [
      [
        'field' => $nid_field,
        'rendered' => TRUE,
        'rendered_strip' => FALSE,
      ],
    ];

    $grouped_by_nid = $this->renderGrouping($this->view->result, $nid_grouping, TRUE);

    $all_groups = [];

    // DEUXIÈME PASSE : Pour chaque NID (chaque album)
    foreach ($grouped_by_nid as $nid_group) {
      // Récupérer les rows de ce groupe.
      $rows = $nid_group['rows'] ?? [];
      if (empty($rows)) {
        continue;
      }

      // Extraire le NID depuis la première row.
      $first_row = reset($rows);
      $nid = $this->getFieldValueFromRow($first_row, $nid_field);

      if (!$nid || !is_numeric($nid)) {
        continue;
      }

      $node = Node::load($nid);
      if (!$node) {
        continue;
      }

      // Récupérer la config de regroupement spécifique à ce node.
      $node_grouping_fields = $this->groupingConfigService->getAlbumGroupingFields($node);

      if (!empty($node_grouping_fields)) {
        $grouping = $this->groupingConfigService->convertFieldsToViewGrouping($node_grouping_fields, FALSE);
      }
      else {
        // Si pas de config spécifique, ne pas regrouper davantage.
        $grouping = $this->options['grouping'];
      }

      // Traiter uniquement ces rows avec la config de l'album.
      $result = $rows;
      $album_groups_raw = $this->renderGrouping($result, $grouping, TRUE);

      // IMPORTANT : Appeler processGroupRecursive sur CE sous-groupe spécifique.
      $album_groups_processed = $this->processGroupRecursiveLightTable($album_groups_raw, $result, $build, $grouping);

      // Wrapper dans un niveau parent (l'album) - level -1 pour le différencier.
      if (!empty($album_groups_processed)) {
        /* $all_groups[] = [
        // Ou juste $node->getTitle() si vous ne voulez pas de lien.
        'title' => $node->toLink()->toString(),
        // Niveau spécial pour l'album (géré dans votre Twig)
        'level' => -1,
        'groupid' => 'album-node-' . $nid,
        'subgroups' => $album_groups_processed,
        'albums' => [],
        'nid' => $nid,
        ]; */
        $all_groups = array_merge($all_groups, $album_groups_processed);
      }
    }

    return $all_groups;
  }

  /**
   * Extracts per-album access info for a media from the album link item.
   *
   * @param object $row
   *   The view row.
   * @param \Drupal\media\MediaInterface $media
   *   The media entity.
   * @param int|null $nid
   *   The album node ID.
   *
   * @return array
   *   Keys: roles (string[]), users_count (int), in_gallery (bool),
   *   visu_public (bool), has_restriction (bool).
   */
  protected function getLinkAccessInfo($row, $media, $nid = NULL): array {
    $info = [
      'roles' => [],
      'users_count' => 0,
      'in_gallery' => TRUE,
      'visu_public' => FALSE,
      'has_restriction' => FALSE,
    ];
    $mid = (int) $media->id();
    $node = NULL;
    if (isset($row->_entity) && $row->_entity instanceof NodeInterface) {
      $node = $row->_entity;
    }
    elseif ($nid) {
      $node = \Drupal::entityTypeManager()->getStorage('node')->load($nid);
    }
    if ($node && $node->hasField('field_media_album_av_media')) {
      foreach ($node->get('field_media_album_av_media') as $item) {
        if ((int) ($item->target_id ?? 0) !== $mid) {
          continue;
        }
        if (method_exists($item, 'getAllowedRoles')) {
          $info['roles'] = $item->getAllowedRoles();
        }
        if (method_exists($item, 'getAllowedUsers')) {
          $info['users_count'] = count($item->getAllowedUsers());
        }
        if (method_exists($item, 'isInAlbumGallery')) {
          $info['in_gallery'] = $item->isInAlbumGallery();
        }
        if (method_exists($item, 'isVisuPublic')) {
          $info['visu_public'] = $item->isVisuPublic();
        }
        break;
      }
    }
    $info['has_restriction'] = !$info['visu_public'] && (!empty($info['roles']) || $info['users_count'] > 0 || !$info['in_gallery']);
    return $info;
  }

  /**
   * Gets the album media field item matching the row's media ID.
   *
   * @param object $row
   *   The view row containing media access data.
   *
   * @return \Drupal\Core\Field\FieldItemInterface|null
   *   The matching field item, or NULL when it cannot be found.
   */
  protected function getAlbumMediaItemFromRow($row) {
    $mid = $row->media_field_data_node__field_media_album_av_media_mid ?? NULL;
    if (!$mid || !isset($row->_entity) || !$row->_entity->hasField('field_media_album_av_media')) {
      return NULL;
    }

    foreach ($row->_entity->get('field_media_album_av_media') as $item) {
      if ((int) ($item->target_id ?? 0) === (int) $mid) {
        return $item;
      }
    }

    return NULL;
  }

  /**
   * Checks if the current user may edit a media row in the light table.
   *
   * Contrairement aux galeries publiques, la light table d'édition affiche
   * aussi les médias masqués (in_album_gallery = 0) : ils restent
   * sélectionnables et réactivables. Seules les restrictions de rôles /
   * utilisateurs s'appliquent ici.
   *
   * @param object $row
   *   The view row containing media access data.
   *
   * @return bool
   *   TRUE if the current user may see/edit this row.
   */
  /**
   * Reads the media access columns carried by a view row.
   *
   * @param object $row
   *   The view row containing media access data.
   *
   * @return array
   *   An array with 'roles', 'users', 'gallery' and 'public' keys holding
   *   the raw column values (or NULL when the column is absent from the row).
   */
  protected function getRowAccessData($row): array {
    $prefix = 'media_field_data_node__field_media_album_av_media_';
    return [
      'roles' => $row->{$prefix . 'allowed_roles'} ?? NULL,
      'users' => $row->{$prefix . 'allowed_users'} ?? NULL,
      'gallery' => $row->{$prefix . 'in_album_gallery'} ?? NULL,
      'public' => $row->{$prefix . 'visu_public'} ?? NULL,
    ];
  }

  protected function hasEditorAccessFromRow($row): bool {
    $account = \Drupal::currentUser();

    $access = $this->getRowAccessData($row);
    $item = $this->getAlbumMediaItemFromRow($row);
    $visu_public = $access['public'];
    if ($visu_public === NULL && $item && method_exists($item, 'isVisuPublic')) {
      $visu_public = $item->isVisuPublic() ? 1 : 0;
    }
    if ($visu_public !== NULL && $visu_public !== '' && (bool) $visu_public) {
      return TRUE;
    }

    if ($access['roles'] !== NULL || $access['users'] !== NULL) {
      return $this->checkAccessValues($access['roles'], $access['users'], $account);
    }

    if ($item && method_exists($item, 'access')) {
      return $item->access($account);
    }

    return TRUE;
  }

  /**
   * Checks if the current user has access to a media based on row data.
   *
   * @param object $row
   *   The view row containing media access data.
   *
   * @return bool
   *   TRUE if access is allowed, FALSE otherwise.
   */
  protected function hasMediaAccessFromRow($row): bool {
    $account = \Drupal::currentUser();

    // 1. Fast path: access columns selected directly in the view row.
    $access = $this->getRowAccessData($row);
    $item = $this->getAlbumMediaItemFromRow($row);

    $in_gallery = $access['gallery'];
    if (($in_gallery === NULL || $in_gallery === '') && $item && method_exists($item, 'isInAlbumGallery')) {
      $in_gallery = $item->isInAlbumGallery() ? 1 : 0;
    }
    if ($in_gallery !== NULL && $in_gallery !== '' && !(bool) $in_gallery) {
      return FALSE;
    }

    $visu_public = $access['public'];
    if ($visu_public === NULL && $item && method_exists($item, 'isVisuPublic')) {
      $visu_public = $item->isVisuPublic() ? 1 : 0;
    }
    if ($visu_public !== NULL && $visu_public !== '' && (bool) $visu_public) {
      return TRUE;
    }

    if ($access['roles'] !== NULL || $access['users'] !== NULL || $access['gallery'] !== NULL) {
      return $this->checkAccessValues($access['roles'], $access['users'], $account);
    }

    if ($item && method_exists($item, 'access')) {
      return $item->access($account);
    }

    // No restriction found: public by default.
    return TRUE;
  }

  /**
   * Checks decoded access values against an account.
   */
  protected function checkAccessValues($allowed_roles_json, $allowed_users_json, $account): bool {
    if (empty($allowed_roles_json) && empty($allowed_users_json)) {
      return TRUE;
    }

    if (!empty($allowed_users_json)) {
      $allowed_users = json_decode($allowed_users_json, TRUE);
      if (is_array($allowed_users) && in_array($account->id(), $allowed_users, TRUE)) {
        return TRUE;
      }
    }

    if (!empty($allowed_roles_json)) {
      $allowed_roles = json_decode($allowed_roles_json, TRUE);
      if (is_array($allowed_roles)) {
        $account_roles = $account->getRoles();
        foreach ($allowed_roles as $role) {
          if (in_array($role, $account_roles, TRUE)) {
            return TRUE;
          }
        }
      }
    }

    return FALSE;
  }

  /**
   * Trouve le nom du champ NID dans les handlers de la vue.
   *
   * @return string|null
   *   Le nom du champ ou NULL si non trouvé.
   */
  protected function getNidFieldName() {
    foreach ($this->displayHandler->getHandlers('field') as $field_name => $handler) {
      // Cherche nid dans field ou realField.
      if (isset($handler->field) && $handler->field === 'nid') {
        return $field_name;
      }
      if (isset($handler->realField) && $handler->realField === 'nid') {
        return $field_name;
      }
    }
    return NULL;
  }

  /**
   * Récupère la valeur d'un champ depuis une row.
   *
   * @param object $row
   *   The view row.
   * @param string $field_name
   *   The field name/key.
   *
   * @return mixed
   *   The field value.
   */
  protected function getFieldValueFromRow($row, $field_name) {
    // Si c'est une propriété directe (nid sur node)
    if (isset($row->$field_name)) {
      return $row->$field_name;
    }
    // Si c'est dans _entity.
    if (isset($row->_entity) && $row->_entity->hasField($field_name)) {
      return $row->_entity->get($field_name)->value;
    }
    // Si c'est dans le rendered output (plus complexe, nécessite le field handler)
    if (isset($this->view->field[$field_name])) {
      return $this->view->field[$field_name]->getValue($row);
    }
    return NULL;
  }

  /**
   * Gets the display label for a field.
   *
   * @param string $field_name
   *   The field machine name.
   * @param object $entity
   *   The entity the field belongs to.
   *
   * @return string
   *   The field label.
   */
  protected function getFieldLabel($field_name, $entity) {
    $grouping_field = $field_name;
    $grouping_label = NULL;
    if ($grouping_field && $entity) {
      // Vérifier si le champ existe sur l'entité principale.
      $field_info = $this->getFieldDefinitionData($grouping_field, $entity);
      if ($field_info) {
        $grouping_label = $field_info['label'];
      }
      // Sinon, essayer de récupérer depuis une relation (votre code existant)
      else {
        $handlers = $this->view->getHandlers('field');
        if (!empty($handlers[$grouping_field])) {
          $handler = $handlers[$grouping_field];

          // Utiliser le label du handler de Views comme fallback.
          $grouping_label = $handler['label'] ?? $grouping_field;

          // Ou creuser dans la relation comme vous le faites déjà...
        }
      }
    }

    // Fallback : utiliser le nom système du champ.
    if (!$grouping_label) {
      $grouping_label = $grouping_field;
    }
    return $grouping_label;
  }

  /**
   * Inject security tokens recursively into the groups structure.
   *
   * @param array $groups
   *   The groups array to process.
   * @param string $s_token
   *   The generated HMAC token.
   * @param string $render_id
   *   The random render ID.
   */
  private function injectSecurityTokens(array &$groups, string $s_token, string $render_id) {
    foreach ($groups as &$group) {
      // On injecte les tokens au niveau du groupe.
      $group['s_token'] = $s_token;
      $group['s_id'] = $render_id;

      // Si le groupe contient des albums, on les marque aussi.
      if (!empty($group['albums'])) {
        foreach ($group['albums'] as &$album) {
          $album['s_token'] = $s_token;
          $album['s_id'] = $render_id;
        }
      }

      // Si on a des sous-groupes, on descend d'un niveau (récursivité).
      if (!empty($group['subgroups'])) {
        $this->injectSecurityTokens($group['subgroups'], $s_token, $render_id);
      }
    }
  }

}
