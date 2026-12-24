<?php

namespace Drupal\media_album_light_table_style\Controller;

use Drupal\Core\Ajax\AjaxResponse;
use Drupal\Core\Ajax\OpenDialogCommand;
use Drupal\Core\Form\FormState;
use Drupal\Component\Plugin\ConfigurableInterface;
use Drupal\Core\Controller\ControllerBase;
use Drupal\media_album_light_table_style\Service\MediaActionService;
use Drupal\media_album_light_table_style\Service\SimilarityHighlightService;
use Drupal\media_album_light_table_style\Form\MediaLightTableActionsForm;
use Drupal\Core\Form\FormBuilderInterface;
use Drupal\Core\Render\RendererInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * Controller for media light table actions.
 */
class MediaActionController extends ControllerBase {

  /**
   * The media action service.
   *
   * @var \Drupal\media_album_light_table_style\Service\MediaActionService
   */
  protected $mediaActionService;

  /**
   * The action plugin manager.
   *
   * @var \Drupal\Core\Action\ActionManager|\Drupal\Core\Action\ActionPluginManager
   */
  protected $actionPluginManager;

  /**
   * The form builder.
   *
   * @var \Drupal\Core\Form\FormBuilderInterface
   */
  protected $formBuilder;

  /**
   * The renderer.
   *
   * @var \Drupal\Core\Render\RendererInterface
   */
  protected $renderer;

  /**
   * The optional similarity-highlighting service (pHash based).
   *
   * @var \Drupal\media_album_light_table_style\Service\SimilarityHighlightService|null
   */
  protected $similarityHighlightService;

  /**
   * Constructs a MediaActionController object.
   */
  public function __construct(
    MediaActionService $media_action_service,
    $action_plugin_manager,
    FormBuilderInterface $form_builder,
    RendererInterface $renderer,
    ?SimilarityHighlightService $similarity_highlight_service = NULL,
  ) {
    $this->mediaActionService = $media_action_service;
    $this->actionPluginManager = $action_plugin_manager;
    $this->formBuilder = $form_builder;
    $this->renderer = $renderer;
    $this->similarityHighlightService = $similarity_highlight_service;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container) {
    return new static(
      $container->get('media_album_light_table_style.media_action'),
      $container->get('plugin.manager.action'),
      $container->get('form_builder'),
      $container->get('renderer'),
      $container->has('media_album_light_table_style.similarity_highlight')
        ? $container->get('media_album_light_table_style.similarity_highlight')
        : NULL
    );
  }

  /**
   * Returns media file info (URL, MIME type, dimensions) for a given media ID.
   *
   * Called by the JS zoom callback to avoid embedding the full URL in the HTML.
   *
   * @param int $media_id
   *   The media entity ID.
   *
   * @return \Symfony\Component\HttpFoundation\JsonResponse
   *   JSON with keys: url, alt, mime_type, media_type, width, height.
   */
  public function getMediaInfo(int $media_id) {
    if ($this->currentUser()->isAnonymous()) {
      return new JsonResponse(['error' => 'Access denied.'], 403);
    }

    /** @var \Drupal\media\MediaInterface|null $media */
    $media = $this->entityTypeManager()->getStorage('media')->load($media_id);

    if (!$media || !$media->access('view', $this->currentUser())) {
      return new JsonResponse(['error' => 'Media not found or access denied.'], 404);
    }

    try {
      $source_field_def = $media->getSource()->getSourceFieldDefinition($media->bundle->entity);
      $field_name = $source_field_def->getName();

      if (!$media->hasField($field_name) || $media->get($field_name)->isEmpty()) {
        return new JsonResponse(['error' => 'No source file on this media.'], 404);
      }

      $file = $media->get($field_name)->entity;

      if (!$file) {
        return new JsonResponse(['error' => 'File entity not found.'], 404);
      }

      $file_uri = $file->getFileUri();
      /** @var \Drupal\Core\File\FileUrlGeneratorInterface $file_url_generator */
      $file_url_generator = \Drupal::service('file_url_generator');
      $url = $file_url_generator->generateAbsoluteString($file_uri);
      $mime_type = $file->getMimeType();

      $width = 0;
      $height = 0;
      $real_path = \Drupal::service('file_system')->realpath($file_uri);
      if ($real_path && file_exists($real_path)) {
        $image_info = @getimagesize($real_path);
        if (is_array($image_info)) {
          $width = $image_info[0];
          $height = $image_info[1];
        }
      }

      $alt = '';
      if ($media->hasField('field_media_image') && !$media->get('field_media_image')->isEmpty()) {
        $alt = $media->get('field_media_image')->first()->alt ?? '';
      }
      if (empty($alt)) {
        $alt = $media->label();
      }

      $custom_fields = $this->extractCustomMediaFields($media);

      return new JsonResponse([
        'url'        => $url,
        'alt'        => $alt,
        'mime_type'  => $mime_type,
        'media_type' => explode('/', $mime_type)[0] ?? 'image',
        'width'      => $width,
        'height'     => $height,
        // Données pour le popup "More…"
        'id'         => $media->id(),
        'label'      => $media->label(),
        'file_name'  => $file->getFilename(),
        'file_path'  => $real_path ?: '',
        'size_bytes' => $file->getSize(),
        'bundle'     => $media->bundle(),
        'custom_fields' => $custom_fields,
      ]);
    }
    catch (\Exception $e) {
      \Drupal::logger('media_album_light_table_style')->error('getMediaInfo error for media @id: @msg', [
        '@id'  => $media_id,
        '@msg' => $e->getMessage(),
      ]);
      return new JsonResponse(['error' => 'Server error.'], 500);
    }
  }

  /**
   * Returns all non-system (configured) fields with normalized values.
   *
   * @param \Drupal\media\MediaInterface $media
   *   The media entity.
   *
   * @return array
   *   Keyed by machine name: ['label' => string, 'value' => string].
   */
  protected function extractCustomMediaFields($media): array {
    $result = [];

    foreach ($media->getFieldDefinitions() as $field_name => $field_definition) {
      // Keep only configured (non base/system) fields.
      if ($field_definition->getFieldStorageDefinition()->isBaseField()) {
        continue;
      }

      if (!$media->hasField($field_name) || $media->get($field_name)->isEmpty()) {
        continue;
      }

      $normalized_value = $this->normalizeFieldItemList($media->get($field_name), $field_definition->getType());
      if ($normalized_value === NULL || $normalized_value === '') {
        continue;
      }

      $result[$field_name] = [
        'label' => (string) $field_definition->getLabel(),
        'value' => $normalized_value,
      ];
    }

    return $result;
  }

  /**
   * Normalizes a field item list to a human readable string.
   *
   * @param \Drupal\Core\Field\FieldItemListInterface $items
   *   Field items.
   * @param string $field_type
   *   Field type.
   *
   * @return string|null
   *   Normalized value.
   */
  protected function normalizeFieldItemList($items, string $field_type): ?string {
    switch ($field_type) {
      case 'entity_reference':
        $labels = [];
        foreach ($items->referencedEntities() as $entity) {
          $labels[] = $entity->label();
        }

        if (!empty($labels)) {
          return implode(', ', $labels);
        }

        $ids = [];
        foreach ($items as $item) {
          if (!empty($item->target_id)) {
            $ids[] = (string) $item->target_id;
          }
        }
        return !empty($ids) ? implode(', ', $ids) : NULL;

      case 'boolean':
        $item = $items->first();
        if (!$item) {
          return NULL;
        }
        return !empty($item->value) ? (string) $this->t('Yes') : (string) $this->t('No');

      case 'link':
        $values = [];
        foreach ($items as $item) {
          $uri = $item->uri ?? '';
          $title = $item->title ?? '';
          if ($uri !== '') {
            $values[] = $title !== '' ? $title . ' (' . $uri . ')' : $uri;
          }
        }
        return !empty($values) ? implode(', ', $values) : NULL;

      default:
        $values = [];
        $main_property = $items->getFieldDefinition()->getFieldStorageDefinition()->getMainPropertyName() ?: 'value';

        foreach ($items as $item) {
          $value = $item->{$main_property} ?? NULL;
          if (is_scalar($value) && $value !== '') {
            $values[] = (string) $value;
            continue;
          }

          $item_array = $item->toArray();
          foreach ($item_array as $candidate) {
            if (is_scalar($candidate) && $candidate !== '') {
              $values[] = (string) $candidate;
              break;
            }
          }
        }

        return !empty($values) ? implode(', ', $values) : NULL;
    }
  }

  /**
   * Execute action on selected media.
   */
  public function executeAction(Request $request) {
    // Check if user is authenticated.
    if ($this->currentUser()->isAnonymous()) {
      return new JsonResponse([
        'success' => FALSE,
        'message' => 'You must be logged in to execute actions',
      ], 403);
    }

    $action_id = $request->request->get('action_id');
    // InputBag::get() rejects an array default in Symfony 6+: read via all().
    $posted = $request->request->all();
    $media_ids = $posted['media_ids'] ?? [];
    $configuration = $posted['configuration'] ?? [];

    if (empty($action_id) || empty($media_ids)) {
      return new JsonResponse([
        'success' => FALSE,
        'message' => 'Invalid action or media selection',
      ]);
    }

    // Execute action.
    $result = $this->mediaActionService->executeActionOnMedia($action_id, $media_ids, $configuration);

    return new JsonResponse($result);
  }

  /**
   * Get action configuration form.
   */
  public function getActionConfig($action_id, Request $request) {
    // Check if user is authenticated.
    if ($this->currentUser()->isAnonymous()) {
      return new JsonResponse([
        'success' => FALSE,
        'message' => 'You must be logged in',
      ], 403);
    }

    // Récupérer le contenu JSON envoyé par le JS.
    $content = $request->getContent();
    $params = json_decode($content, TRUE);
    $media_ids = $params['media_ids'] ?? [];
    // Log pour debug.
    \Drupal::logger('media_album_light_table_style')->notice('showActionDialog received: content=@content, params=@params, media_ids=@ids', [
      '@content' => $content,
      '@params' => json_encode($params),
      '@ids' => json_encode($media_ids),
    ]);
    try {
      $action = $this->actionPluginManager->createInstance($action_id);

      // Check if action implements ConfigurableActionInterface.
      if ($action instanceof ConfigurableInterface) {
        // Créer un FormState avec les media_ids.
        $form_state = new FormState();
        // Force fresh form - don't use previous configuration.
        $form_state->set('selected_media_ids', $media_ids);
        $form_state->set('skip_configuration', TRUE);
        // Construire le formulaire.
        $form = [];
        $form = $action->buildConfigurationForm($form, $form_state);

        // Important: ajouter les librairies AJAX et form.
        if (!isset($form['#attached'])) {
          $form['#attached'] = [];
        }
        if (!isset($form['#attached']['library'])) {
          $form['#attached']['library'] = [];
        }

        $form['#attached']['library'][] = 'core/drupal.ajax';
        $form['#attached']['library'][] = 'core/drupal.form';
        $form['#attached']['library'][] = 'core/drupal.form-states';
        $form['#attached']['library'][] = 'core/jquery.form';

        // Rendre le formulaire avec tous les attachements.
        $html = $this->renderer->render($form);

        return new JsonResponse([
          'html' => $html,
          'success' => TRUE,
        ]);
      }
      else {
        // Action does not need configuration.
        return new JsonResponse([
          'success' => FALSE,
          'message' => 'This action does not require configuration',
        ]);
      }
    }
    catch (\Exception $e) {
      \Drupal::logger('media_album_light_table_style')->error('Error loading action configuration for @action_id: @error', [
        '@action_id' => $action_id,
        '@error' => $e->getMessage(),
      ]);
      return new JsonResponse([
        'success' => FALSE,
        'message' => 'Action configuration not available',
      ]);
    }
  }

  /**
   * Show action configuration as AJAX dialog.
   */
  public function showActionDialog($action_id, Request $request) {
    // Check if user is authenticated.
    if ($this->currentUser()->isAnonymous()) {
      return new AjaxResponse();
    }

    // Récupérer le contenu JSON envoyé par le JS.
    $content = $request->getContent();
    $params = json_decode($content, TRUE);
    $media_ids = $params['media_ids'] ?? [];

    try {
      $action = $this->actionPluginManager->createInstance($action_id);

      // Check if action implements ConfigurableActionInterface.
      if ($action instanceof ConfigurableInterface) {
        // Créer un FormState avec les media_ids.
        $form_state = new FormState();
        $form_state->set('selected_media_ids', $media_ids);
        // $form_state->set('skip_configuration', TRUE);
        // Construire le formulaire.
        $form = [];
        $form = $action->buildConfigurationForm($form, $form_state);

        // Rendre le formulaire.
        $html = $this->renderer->render($form);

        // Créer une réponse AJAX avec OpenDialogCommand.
        $response = new AjaxResponse();
        $response->addCommand(new OpenDialogCommand(
          '#media-light-table-action-dialog',
          $action->getPluginDefinition()['label'],
          $html,
          [
            'width' => '90%',
            'modal' => TRUE,
          ]
        ));

        return $response;
      }
      else {
        // Action does not need configuration - execute directly.
        $response = new AjaxResponse();
        return $response;
      }
    }
    catch (\Exception $e) {
      \Drupal::logger('media_album_light_table_style')->error('Error opening action dialog for @action_id: @error', [
        '@action_id' => $action_id,
        '@error' => $e->getMessage(),
      ]);
      return new AjaxResponse();
    }
  }

  /**
   * Toggle the per-album gallery flag on an album->media link.
   *
   * Replaces the former global field_media_album_av_in_gallery toggle:
   * visibility is now stored on the album's field_media_album_av_media
   * item (in_album_gallery column), so hiding a media only affects
   * the given album.
   */
  public function toggleGallery(int $media_id, Request $request) {
    if ($this->currentUser()->isAnonymous()) {
      return new JsonResponse(['success' => FALSE, 'message' => 'You must be logged in.'], 403);
    }

    $album_id = (int) $request->request->get('album_id', 0);
    if ($album_id <= 0) {
      // Fallback: resolve the album from the media when it belongs to a
      // single album. Avoids a 400 when the front-end could not provide
      // the album context (e.g. cached markup without data-album-id).
      $album_id = $this->resolveSingleAlbumForMedia($media_id);
    }
    if ($album_id <= 0) {
      return new JsonResponse(['success' => FALSE, 'message' => 'Missing album_id.'], 400);
    }

    /** @var \Drupal\node\NodeInterface|null $album */
    $album = $this->entityTypeManager()->getStorage('node')->load($album_id);
    if (!$album || $album->bundle() !== 'media_album_av' || !$album->access('update', $this->currentUser())) {
      return new JsonResponse(['success' => FALSE, 'message' => 'Album not found or access denied.'], 404);
    }

    if (!$album->hasField('field_media_album_av_media')) {
      return new JsonResponse(['success' => FALSE, 'message' => 'Album media field is missing.'], 400);
    }

    $value = $request->request->get('in_gallery');
    // Accept 1/0, true/false, "true"/"false".
    $in_gallery = filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
    if ($in_gallery === NULL) {
      return new JsonResponse(['success' => FALSE, 'message' => 'Invalid value.'], 400);
    }

    try {
      $found = FALSE;
      foreach ($album->get('field_media_album_av_media') as $item) {
        if ((int) ($item->target_id ?? 0) === $media_id) {
          if (method_exists($item, 'setInAlbumGallery')) {
            $item->setInAlbumGallery($in_gallery);
          }
          else {
            $item->set('in_album_gallery', $in_gallery ? 1 : 0);
          }
          $found = TRUE;
          break;
        }
      }
      if (!$found) {
        return new JsonResponse(['success' => FALSE, 'message' => 'Media is not attached to this album.'], 404);
      }
      $album->save();
    }
    catch (\Exception $e) {
      \Drupal::logger('media_album_light_table_style')->error('toggleGallery error for media @id in album @album: @msg', [
        '@id' => $media_id,
        '@album' => $album_id,
        '@msg' => $e->getMessage(),
      ]);
      return new JsonResponse(['success' => FALSE, 'message' => 'Server error.'], 500);
    }

    return new JsonResponse(['success' => TRUE, 'in_gallery' => $in_gallery]);
  }

  /**
   * Save the inline-edited description of a media from the light table.
   *
   * Writes field_media_album_av_description on the media itself (the
   * field the album galleries use as "[M] Description" caption), so a
   * description can be added/corrected quickly while organizing an
   * album. HTML is stripped (plain text), length capped defensively.
   *
   * @param int $media_id
   *   The media entity ID.
   * @param \Symfony\Component\HttpFoundation\Request $request
   *   The current request ('description' POST parameter).
   *
   * @return \Symfony\Component\HttpFoundation\JsonResponse
   *   JSON with keys: success, description (saved value).
   */
  public function setMediaDescription(int $media_id, Request $request) {
    if ($this->currentUser()->isAnonymous()) {
      return new JsonResponse(['success' => FALSE, 'message' => 'You must be logged in.'], 403);
    }

    /** @var \Drupal\media\MediaInterface|null $media */
    $media = $this->entityTypeManager()->getStorage('media')->load($media_id);
    if (!$media) {
      return new JsonResponse(['success' => FALSE, 'message' => 'Media not found.'], 404);
    }
    if (!$media->access('update', $this->currentUser())) {
      return new JsonResponse(['success' => FALSE, 'message' => 'Access denied.'], 403);
    }
    if (!$media->hasField('field_media_album_av_description')) {
      return new JsonResponse(['success' => FALSE, 'message' => 'This media type has no description field.'], 400);
    }

    $description = trim(strip_tags((string) $request->request->get('description', '')));
    if (mb_strlen($description) > 5000) {
      $description = mb_substr($description, 0, 5000);
    }

    try {
      $media->set('field_media_album_av_description', $description);
      $media->save();
    }
    catch (\Exception $e) {
      \Drupal::logger('media_album_light_table_style')->error('setMediaDescription error for media @id: @msg', [
        '@id' => $media_id,
        '@msg' => $e->getMessage(),
      ]);
      return new JsonResponse(['success' => FALSE, 'message' => 'Server error.'], 500);
    }

    return new JsonResponse(['success' => TRUE, 'description' => $description]);
  }

  /**
   * Get per-album access rights for a media (roles + gallery flag).
   *
   * Used by the light table roles modal. Returns the current link item
   * values plus the list of available roles.
   */
  public function getMediaAccess(int $media_id, Request $request) {
    if ($this->currentUser()->isAnonymous()) {
      return new JsonResponse(['success' => FALSE, 'message' => 'You must be logged in.'], 403);
    }

    $album_id = (int) ($request->query->get('album_id') ?? $request->request->get('album_id', 0));
    if ($album_id <= 0) {
      return new JsonResponse(['success' => FALSE, 'message' => 'Missing album_id.'], 400);
    }

    /** @var \Drupal\node\NodeInterface|null $album */
    $album = $this->entityTypeManager()->getStorage('node')->load($album_id);
    if (!$album || $album->bundle() !== 'media_album_av' || !$album->access('update', $this->currentUser())) {
      return new JsonResponse(['success' => FALSE, 'message' => 'Album not found or access denied.'], 404);
    }

    $current = ['allowed_roles' => [], 'allowed_users' => [], 'in_album_gallery' => TRUE, 'visu_public' => FALSE, 'found' => FALSE];
    if ($album->hasField('field_media_album_av_media')) {
      foreach ($album->get('field_media_album_av_media') as $item) {
        if ((int) ($item->target_id ?? 0) === $media_id) {
          $current['found'] = TRUE;
          if (method_exists($item, 'getAllowedRoles')) {
            $current['allowed_roles'] = $item->getAllowedRoles();
          }
          if (method_exists($item, 'getAllowedUsers')) {
            $current['allowed_users'] = $item->getAllowedUsers();
          }
          if (method_exists($item, 'isInAlbumGallery')) {
            $current['in_album_gallery'] = $item->isInAlbumGallery();
          }
          if (method_exists($item, 'isVisuPublic')) {
            $current['visu_public'] = $item->isVisuPublic();
          }
          elseif (isset($item->visu_public)) {
            $current['visu_public'] = (bool) $item->visu_public;
          }
          break;
        }
      }
    }
    if (!$current['found']) {
      return new JsonResponse(['success' => FALSE, 'message' => 'Media is not attached to this album.'], 404);
    }

    $roles = [];
    foreach (\Drupal\user\Entity\Role::loadMultiple() as $rid => $role) {
      if (in_array($rid, ['anonymous', 'authenticated'], TRUE)) {
        continue;
      }
      $roles[] = ['id' => $rid, 'label' => (string) $role->label()];
    }

    return new JsonResponse([
      'success' => TRUE,
      'media_id' => $media_id,
      'album_id' => $album_id,
      'allowed_roles' => $current['allowed_roles'],
      'allowed_users' => $current['allowed_users'],
      'in_album_gallery' => $current['in_album_gallery'],
      'visu_public' => $current['visu_public'],
      'roles' => $roles,
    ]);
  }

  /**
   * Save per-album access rights for a media.
   *
   * Expects JSON or form-encoded: album_id, allowed_roles[], allowed_users[],
   * in_album_gallery (bool-ish, optional), visu_public (bool-ish, optional).
   */
  public function setMediaAccess(int $media_id, Request $request) {
    if ($this->currentUser()->isAnonymous()) {
      return new JsonResponse(['success' => FALSE, 'message' => 'You must be logged in.'], 403);
    }

    $album_id = (int) $request->request->get('album_id', 0);
    if ($album_id <= 0) {
      return new JsonResponse(['success' => FALSE, 'message' => 'Missing album_id.'], 400);
    }

    /** @var \Drupal\node\NodeInterface|null $album */
    $album = $this->entityTypeManager()->getStorage('node')->load($album_id);
    if (!$album || $album->bundle() !== 'media_album_av' || !$album->access('update', $this->currentUser())) {
      return new JsonResponse(['success' => FALSE, 'message' => 'Album not found or access denied.'], 404);
    }

    if (!$album->hasField('field_media_album_av_media')) {
      return new JsonResponse(['success' => FALSE, 'message' => 'Album media field is missing.'], 400);
    }

    $allowed_roles = $request->request->all('allowed_roles') ?? [];
    if (!is_array($allowed_roles)) {
      $allowed_roles = [$allowed_roles];
    }
    $allowed_roles = array_values(array_unique(array_filter(array_map('strval', $allowed_roles))));

    $allowed_users_raw = $request->request->all('allowed_users') ?? [];
    if (!is_array($allowed_users_raw)) {
      $allowed_users_raw = [$allowed_users_raw];
    }
    $allowed_users = [];
    foreach ($allowed_users_raw as $uid) {
      if (is_numeric($uid) && (int) $uid > 0) {
        $allowed_users[] = (int) $uid;
      }
    }
    $allowed_users = array_values(array_unique($allowed_users));

    $has_gallery_flag = $request->request->has('in_album_gallery');
    $in_gallery = $has_gallery_flag
      ? filter_var($request->request->get('in_album_gallery'), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE)
      : NULL;

    $has_visu_public = $request->request->has('visu_public');
    $visu_public = $has_visu_public
      ? filter_var($request->request->get('visu_public'), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE)
      : NULL;

    try {
      $found = FALSE;
      foreach ($album->get('field_media_album_av_media') as $item) {
        if ((int) ($item->target_id ?? 0) === $media_id) {
          if (method_exists($item, 'setAllowedRoles')) {
            $item->setAllowedRoles($allowed_roles);
          }
          else {
            $item->set('allowed_roles', $allowed_roles ? json_encode($allowed_roles) : NULL);
          }
          if (method_exists($item, 'setAllowedUsers')) {
            $item->setAllowedUsers($allowed_users);
          }
          else {
            $item->set('allowed_users', $allowed_users ? json_encode($allowed_users) : NULL);
          }
          if ($in_gallery !== NULL) {
            if (method_exists($item, 'setInAlbumGallery')) {
              $item->setInAlbumGallery($in_gallery);
            }
            else {
              $item->set('in_album_gallery', $in_gallery ? 1 : 0);
            }
          }
          if ($visu_public !== NULL) {
            if (method_exists($item, 'setVisuPublic')) {
              $item->setVisuPublic($visu_public);
            }
            else {
              $item->set('visu_public', $visu_public ? 1 : NULL);
            }
          }
          $found = TRUE;
          break;
        }
      }
      if (!$found) {
        return new JsonResponse(['success' => FALSE, 'message' => 'Media is not attached to this album.'], 404);
      }
      $album->save();
    }
    catch (\Exception $e) {
      \Drupal::logger('media_album_light_table_style')->error('setMediaAccess error for media @id in album @album: @msg', [
        '@id' => $media_id,
        '@album' => $album_id,
        '@msg' => $e->getMessage(),
      ]);
      return new JsonResponse(['success' => FALSE, 'message' => 'Server error.'], 500);
    }

    return new JsonResponse([
      'success' => TRUE,
      'media_id' => $media_id,
      'album_id' => $album_id,
      'allowed_roles' => $allowed_roles,
      'allowed_users' => $allowed_users,
      'in_album_gallery' => $in_gallery,
      'visu_public' => $visu_public,
    ]);
  }

  /**
   * Highlight similar images in an album (global light table action).
   *
   * Computes (when asked) the perceptual fingerprints missing on the
   * album medias and returns similarity clusters: medias sharing a
   * cluster number must be shown with the same frame colour / badge.
   * The album order itself is never modified.
   */
  public function highlightPhashAlbum(int $album_id, Request $request) {
    $service = $this->similarityHighlightService();
    if ($service === NULL || !$service->isAvailable()) {
      return new JsonResponse(['success' => FALSE, 'message' => 'The media_album_av_phash module is not enabled.', 'clusters' => []], 503);
    }

    /** @var \Drupal\node\NodeInterface|null $album */
    $album = $this->entityTypeManager()->getStorage('node')->load($album_id);
    if (!$album || $album->bundle() !== 'media_album_av' || !$album->access('update', $this->currentUser())) {
      return new JsonResponse(['success' => FALSE, 'message' => 'Album not found or access denied.', 'clusters' => []], 404);
    }

    $payload = $service->highlightAlbum(
      $album_id,
      $this->phashThreshold($request, $service),
      $this->phashComputeMissing($request),
    );
    return new JsonResponse($payload, $payload['success'] ? 200 : 400);
  }

  /**
   * Highlight the images similar to one media, within its album.
   *
   * Same visual representation as the global action: the returned
   * cluster keeps the numbering a whole-album highlighting would give
   * it.
   */
  public function highlightPhashSimilar(int $media_id, Request $request) {
    $service = $this->similarityHighlightService();
    if ($service === NULL || !$service->isAvailable()) {
      return new JsonResponse(['success' => FALSE, 'message' => 'The media_album_av_phash module is not enabled.', 'clusters' => []], 503);
    }

    $album_id = (int) ($request->request->get('album_id') ?? $request->query->get('album_id', 0));
    if ($album_id <= 0) {
      // No album context in the page (e.g. media_drop deposits grouped
      // by directory): fall back to the media's own album when it is
      // unambiguous, otherwise search the whole library (below).
      $album_id = $service->resolveSingleAlbumForMedia($media_id) ?? 0;
    }
    if ($album_id <= 0) {
      // Not in any (single) album — e.g. a fresh deposit not yet sent
      // to an album: library-wide search over stored fingerprints.
      $scope_term_id = (int) ($request->request->get('scope_term_id') ?? $request->query->get('scope_term_id', 0));
      $payload = $service->highlightSimilarInLibrary(
        $media_id,
        $this->phashThreshold($request, $service),
        $this->phashComputeMissing($request),
        $scope_term_id > 0 ? $scope_term_id : NULL,
      );
      return new JsonResponse($payload, $payload['success'] ? 200 : 400);
    }

    /** @var \Drupal\node\NodeInterface|null $album */
    $album = $this->entityTypeManager()->getStorage('node')->load($album_id);
    if (!$album || $album->bundle() !== 'media_album_av' || !$album->access('update', $this->currentUser())) {
      return new JsonResponse(['success' => FALSE, 'message' => 'Album not found or access denied.', 'clusters' => []], 404);
    }

    $payload = $service->highlightSimilarTo(
      $album_id,
      $media_id,
      $this->phashThreshold($request, $service),
      $this->phashComputeMissing($request),
    );
    return new JsonResponse($payload, $payload['success'] ? 200 : 400);
  }

  /**
   * Returns the similarity service, resolving it lazily when needed.
   */
  protected function similarityHighlightService(): ?SimilarityHighlightService {
    if ($this->similarityHighlightService === NULL) {
      $this->similarityHighlightService = \Drupal::service('media_album_light_table_style.similarity_highlight');
    }
    return $this->similarityHighlightService;
  }

  /**
   * Reads and clamps the similarity threshold from the request.
   */
  protected function phashThreshold(Request $request, SimilarityHighlightService $service): int {
    $raw = $request->request->get('threshold', $request->query->get('threshold'));
    $threshold = is_numeric($raw) ? (int) $raw : $service->defaultThreshold();
    return SimilarityHighlightService::clampThreshold($threshold);
  }

  /**
   * Reads the compute_missing flag from the request (defaults to TRUE:
   * clicking the action is an explicit request for a complete result).
   */
  protected function phashComputeMissing(Request $request): bool {
    $raw = $request->request->get('compute_missing', $request->query->get('compute_missing'));
    if ($raw === NULL) {
      return TRUE;
    }
    return filter_var($raw, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? TRUE;
  }

  /**
   * Render the actions toolbar form.
   */
  public function renderActionsToolbar($album_grp, Request $request) {
    // Check if user is authenticated.
    if ($this->currentUser()->isAnonymous()) {
      return ['#markup' => ''];
    }

    // Get available actions from request.
    $content = $request->getContent();
    $params = json_decode($content, TRUE);
    $available_actions = $params['available_actions'] ?? [];

    if (empty($available_actions)) {
      return ['#markup' => ''];
    }

    // Create form state with available actions.
    $form_state = new FormState();
    $form_state->set('available_actions', $available_actions);
    $form_state->set('album_grp', $album_grp);

    // Build and render the form.
    $form = $this->formBuilder()->getForm(
      MediaLightTableActionsForm::class,
      $form_state
    );

    return $form;
  }

  /**
   * Delete a media entity.
   *
   * Loads the media entity and deletes it if the user has permission.
   * Also attempts to delete the source file if the media has one.
   *
   * @param int $media_id
   *   The media entity ID.
   * @param \Symfony\Component\HttpFoundation\Request $request
   *   The current request.
   *
   * @return \Symfony\Component\HttpFoundation\JsonResponse
   *   A JSON response indicating success or failure.
   */
  public function deleteMedia(int $media_id, Request $request): JsonResponse {
    // Check that the user has permission to manage media.
    if (!$this->currentUser()->hasPermission('administer media')) {
      return new JsonResponse(['error' => $this->t('Permission denied.'), 'access' => FALSE], 403);
    }

    // Load the media entity.
    $storage = \Drupal::entityTypeManager()->getStorage('media');
    $media = $storage->load($media_id);

    if (!$media) {
      return new JsonResponse(['error' => $this->t('Media not found.'), 'access' => FALSE], 404);
    }

    // Attempt to delete the media entity.
    try {
      // Delete the source file if one exists.
      $source_field = $media->getSource()->getConfiguration()['source_field'] ?? '';
      if ($source_field !== '' && $media->hasField($source_field)) {
        $source = $media->get($source_field)->entity;
        if ($source instanceof \Drupal\file\FileInterface) {
          // Delete the source file entity if possible.
          try {
            $source->delete();
          }
          catch (\Exception $e) {
            // Continue regardless; the media entity will be deleted below.
          }
        }
      }

      // Delete the media entity.
      $media->delete();

      return new JsonResponse(['status' => 'ok', 'message' => $this->t('Media deleted successfully.')]);
    }
    catch (\Exception $e) {
      return new JsonResponse(['error' => $this->t('Failed to delete media: @msg', ['@msg' => $e->getMessage()]), 'access' => FALSE], 500);
    }
  }

}
