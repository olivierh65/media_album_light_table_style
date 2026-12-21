<?php

namespace Drupal\media_album_light_table_style\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Entity\EntityFieldManagerInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\File\FileSystemInterface;
use Drupal\Core\File\FileUrlGeneratorInterface;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\image\Entity\ImageStyle;
use Drupal\media\Entity\Media;
use Drupal\media_album_av_common\Service\AlbumMediaManager;
use Drupal\media_album_av_common\Service\AlbumStorageResolver;
use Drupal\media_album_av_common\Service\DirectoryService;
use Drupal\media_album_av_common\Service\MediaSaver;
use Drupal\media_album_av_common\Service\MediaUploadService;
use Drupal\media_album_av_common\Service\UploadProgressService;
use Drupal\media_album_av_common\Traits\TaxonomyTrait;
use Drupal\node\NodeInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * Direct upload of media into an album from the light table editor.
 *
 * Same transport as the Media Drop deposit page (Dropzone, chunked
 * uploads, recursive folder drops, duplicate check) but scoped to one
 * album: files land on the album storage policy (scheme + directory),
 * are created as album photo/video bundles with the common attributes
 * chosen in the light-table upload form, and are attached to the album.
 *
 * Persistence goes through MediaSaver (EXIF rotation, video faststart,
 * thumbnail hooks) and attachment through AlbumMediaManager, so the
 * behaviour matches the rest of the ecosystem.
 */
class AlbumUploadController extends ControllerBase {

  use TaxonomyTrait;

  /**
   * Media bundle for uploaded images.
   */
  const IMAGE_BUNDLE = 'media_album_av_photo';

  /**
   * Media bundle for uploaded videos.
   */
  const VIDEO_BUNDLE = 'media_album_av_video';

  /**
   * The entity type manager.
   *
   * @var \Drupal\Core\Entity\EntityTypeManagerInterface
   */
  protected $entityTypeManager;

  /**
   * The entity field manager.
   *
   * @var \Drupal\Core\Entity\EntityFieldManagerInterface
   */
  protected $entityFieldManager;

  /**
   * The file system service.
   *
   * @var \Drupal\Core\File\FileSystemInterface
   */
  protected $fileSystem;

  /**
   * The file URL generator.
   *
   * @var \Drupal\Core\File\FileUrlGeneratorInterface
   */
  protected $fileUrlGenerator;

  /**
   * The logger.
   *
   * @var \Psr\Log\LoggerInterface
   */
  protected $logger;

  /**
   * The album storage resolver.
   *
   * @var \Drupal\media_album_av_common\Service\AlbumStorageResolver
   */
  protected $albumStorageResolver;

  /**
   * The album media manager.
   *
   * @var \Drupal\media_album_av_common\Service\AlbumMediaManager
   */
  protected $albumMediaManager;

  /**
   * The shared upload transport service.
   *
   * @var \Drupal\media_album_av_common\Service\MediaUploadService
   */
  protected $mediaUploadService;

  /**
   * The media saver service.
   *
   * @var \Drupal\media_album_av_common\Service\MediaSaver
   */
  protected $mediaSaver;

  /**
   * The directory service.
   *
   * @var \Drupal\media_album_av_common\Service\DirectoryService
   */
  protected $directoryService;

  /**
   * The shared upload progress service.
   *
   * @var \Drupal\media_album_av_common\Service\UploadProgressService
   */
  protected $uploadProgressService;

  /**
   * Constructs an AlbumUploadController.
   */
  public function __construct(
    EntityTypeManagerInterface $entity_type_manager,
    EntityFieldManagerInterface $entity_field_manager,
    FileSystemInterface $file_system,
    FileUrlGeneratorInterface $file_url_generator,
    LoggerChannelFactoryInterface $logger_factory,
    AlbumStorageResolver $album_storage_resolver,
    AlbumMediaManager $album_media_manager,
    MediaUploadService $media_upload_service,
    MediaSaver $media_saver,
    DirectoryService $directory_service,
    UploadProgressService $upload_progress_service,
  ) {
    $this->entityTypeManager = $entity_type_manager;
    $this->entityFieldManager = $entity_field_manager;
    $this->fileSystem = $file_system;
    $this->fileUrlGenerator = $file_url_generator;
    $this->logger = $logger_factory->get('media_album_light_table_style');
    $this->albumStorageResolver = $album_storage_resolver;
    $this->albumMediaManager = $album_media_manager;
    $this->mediaUploadService = $media_upload_service;
    $this->mediaSaver = $media_saver;
    $this->directoryService = $directory_service;
    $this->uploadProgressService = $upload_progress_service;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container) {
    return new static(
      $container->get('entity_type.manager'),
      $container->get('entity_field.manager'),
      $container->get('file_system'),
      $container->get('file_url_generator'),
      $container->get('logger.factory'),
      $container->get('media_album_av_common.album_storage_resolver'),
      $container->get('media_album_av_common.album_media_manager'),
      $container->get('media_album_av_common.media_upload'),
      $container->get('media_album_av_common.media_saver'),
      $container->get('media_album_av_common.directory_service'),
      $container->get('media_album_av_common.upload_progress'),
    );
  }

  /**
   * AJAX duplicate check (same name + size at the album destination).
   */
  public function checkDuplicate(int $album_id, Request $request) {
    $album = $this->loadAlbumForUpdate($album_id, $this->currentUser());
    if ($album === NULL) {
      return new JsonResponse(['error' => (string) $this->t('Album not found or permission denied.')], 403);
    }

    $filename = basename(str_replace('\\', '/', (string) $request->request->get('filename', '')));
    $file_size = (int) $request->request->get('file_size', 0);
    if ($filename === '' || $filename === '.' || $filename === '..' || $file_size <= 0) {
      return new JsonResponse(['exists' => FALSE]);
    }

    $destination = $this->resolveDestinationDir($album, $this->folderSegments($request)) . '/' . $filename;
    $duplicate = $this->mediaUploadService->checkDuplicateFile($destination, $file_size);

    return new JsonResponse([
      'exists' => (bool) ($duplicate['exists'] ?? FALSE),
      'message' => $this->t('This file already exists (same name and size)'),
    ]);
  }

  /**
   * AJAX upload handler: creates the media in the album.
   *
   * Dropzone sends one file per request (chunked for large files); the
   * common attributes chosen in the upload form travel with each file.
   */
  public function upload(int $album_id, Request $request) {
    $album = $this->loadAlbumForUpdate($album_id, $this->currentUser());
    if ($album === NULL) {
      return new JsonResponse(['error' => (string) $this->t('Album not found or permission denied.')], 403);
    }

    $this->progressPhase($request, 'receiving', (string) $this->t('Receiving…'));
    $files = $this->mediaUploadService->collectUploadedFiles($request);
    $results = [];
    $added_any = FALSE;

    foreach ($files as $descriptor) {
      $result = $this->storeDescriptor($album, $descriptor, $request);
      $results[] = $result;
      $added_any = $added_any || !empty($result['success']);
    }

    // Optional "unpublish while organising": the album disappears from the
    // public gallery until a manager publishes it again (dashboard or
    // node form). Applied once per successful batch; idempotent across
    // the per-file requests of a batch.
    $album_unpublished = FALSE;
    if ($added_any && filter_var($request->request->get('unpublish_album', '0'), FILTER_VALIDATE_BOOLEAN)) {
      $album_unpublished = $this->unpublishAlbum($album);
    }

    return new JsonResponse([
      'results' => $results,
      'album_unpublished' => $album_unpublished,
    ]);
  }

  /**
   * AJAX progress readout for one upload token (polled by the JS).
   */
  public function progress(string $token) {
    $state = $this->uploadProgressService->getState($token);
    return new JsonResponse([
      'phase' => $state['phase'] ?? NULL,
      'text' => $state['text'] ?? NULL,
    ]);
  }

  /**
   * Records the current server-side phase for this request's token.
   */
  protected function progressPhase(Request $request, string $phase, ?string $text = NULL): void {
    $token = $request->request->get('upload_progress_token');
    $this->uploadProgressService->setPhase(is_string($token) ? $token : NULL, $phase, $text);
  }

  /**
   * Publishes or unpublishes an album (editor "organise then release" flow).
   */
  public function setPublished(int $album_id, Request $request) {
    $album = $this->loadAlbumForUpdate($album_id, $this->currentUser());
    if ($album === NULL) {
      return new JsonResponse(['error' => (string) $this->t('Album not found or permission denied.')], 403);
    }
    $published = filter_var($request->request->get('published', '1'), FILTER_VALIDATE_BOOLEAN);
    if ($published) {
      $album->setPublished();
    }
    else {
      $album->setUnpublished();
    }
    $album->save();
    return new JsonResponse([
      'success' => TRUE,
      'published' => $album->isPublished(),
    ]);
  }

  /**
   * Stores one uploaded file: validates, persists, attaches to the album.
   *
   * @return array
   *   Result entry in the shape consumed by the light-table upload JS.
   */
  protected function storeDescriptor(NodeInterface $album, array $descriptor, Request $request): array {
    $file = new UploadedFile(
      $descriptor['tmpPath'] ?? '',
      $descriptor['originalName'] ?? 'unknown',
      $descriptor['mimeType'] ?? NULL,
      ($descriptor['errorCode'] ?? NULL) === NULL ? NULL : 0,
      TRUE
    );

    if (!$file->isValid()) {
      $this->logger->warning('Album upload: invalid file @file: @error', [
        '@file' => $file->getClientOriginalName(),
        '@error' => $file->getErrorMessage(),
      ]);
      return [
        'success' => FALSE,
        'filename' => $file->getClientOriginalName(),
        'error' => $this->t('Upload error: @error', ['@error' => $file->getErrorMessage()]),
      ];
    }

    // Strip any directory component: the client name must never traverse
    // outside the destination directory.
    $filename = basename(str_replace('\\', '/', (string) $file->getClientOriginalName()));
    if ($filename === '' || $filename === '.' || $filename === '..') {
      return [
        'success' => FALSE,
        'filename' => $file->getClientOriginalName(),
        'error' => $this->t('Invalid file name.'),
      ];
    }

    $destination_uri = $this->resolveDestinationDir($album, $this->folderSegments($request)) . '/' . $filename;

    // Server-side duplicate fallback (the JS pre-check is the fast path).
    $duplicate = $this->mediaUploadService->checkDuplicateFile($destination_uri, (int) $file->getSize());
    if (!empty($duplicate['exists'])) {
      return [
        'success' => FALSE,
        'filename' => $filename,
        'error' => $this->t('This file already exists in the destination folder.'),
        'is_duplicate' => TRUE,
      ];
    }

    $mime_type = $this->mediaUploadService->guessMimeType($file->getClientMimeType(), $filename, $file->getRealPath());
    $bundle = $this->bundleForMime((string) $mime_type);
    if ($bundle === NULL) {
      $this->logger->notice('Album upload: unsupported MIME @mime for @file', [
        '@mime' => $mime_type,
        '@file' => $filename,
      ]);
      return [
        'success' => FALSE,
        'filename' => $filename,
        'error' => $this->t('Unsupported file type: @mime', ['@mime' => $mime_type]),
      ];
    }

    $fields = $this->buildCommonFields($request, $filename, $bundle, $album);

    // Optional: fingerprint computed now, while the upload is still a
    // local temporary file (shared code in MediaSaver). Ignored unless
    // the phash submodule is enabled and the bundle carries the field.
    if (filter_var($request->request->get('compute_phash', '0'), FILTER_VALIDATE_BOOLEAN) && $bundle === self::IMAGE_BUNDLE) {
      $this->progressPhase($request, 'hashing', (string) $this->t('Calculating hash…'));
      $phash = $this->mediaSaver->computePhashForLocalFile((string) $file->getRealPath(), $bundle);
      if ($phash !== NULL) {
        $fields['field_media_album_av_phash'] = $phash;
      }
    }

    // Generate the light-table thumbnail from the local upload, before the
    // original is pushed to S3: MediaSaver invokes the callback once the
    // local file is final (EXIF rotation applied), so the derivative matches
    // the stored original without a costly S3 read-back.
    $before_store = NULL;
    if ($bundle === self::IMAGE_BUNDLE
      && \Drupal::hasService('media_album_av_common.derivative_placement')
      && \Drupal::hasService('media_album_s3.derivative_generator')) {
      $style = ImageStyle::load('medium');
      if ($style) {
        $derivative_uri = \Drupal::service('media_album_av_common.derivative_placement')
          ->getDerivativeUri($style, $destination_uri, (int) $album->id());
        $generator = \Drupal::service('media_album_s3.derivative_generator');
        $before_store = function (string $local_path) use ($request, $style, $derivative_uri, $generator, $filename): void {
          $this->progressPhase($request, 'thumbnail', (string) $this->t('Generating thumbnail…'));
          if (!$generator->generateFromLocal($style, $local_path, $derivative_uri)) {
            $this->logger->warning('Album upload: could not pre-generate thumbnail for @file at @dest.', [
              '@file' => $filename,
              '@dest' => $derivative_uri,
            ]);
          }
        };
      }
    }

    // Full persistence pipeline: local EXIF rotation, copy to the album
    // scheme, Media creation. Thumbnail/EXIF/faststart are deferred to
    // the background worker when the bundle carries the processing-status
    // field (MediaSaver defer mode); idempotent for an existing
    // destination file.
    $this->progressPhase($request, 'creating', (string) $this->t('Creating media…'));
    $saved = $this->mediaSaver->saveMediaFromLocal(
      (string) $file->getRealPath(),
      $destination_uri,
      NULL,
      NULL,
      $bundle,
      $filename,
      1,
      '',
      $fields,
      FALSE,
      TRUE,
      $before_store
    );

    $media = $saved['media'] ?? NULL;
    if (!$media instanceof Media) {
      $this->logger->error('Album upload: could not create media for @file at @dest', [
        '@file' => $filename,
        '@dest' => $destination_uri,
      ]);
      return [
        'success' => FALSE,
        'filename' => $filename,
        'error' => $this->t('Error saving the file.'),
      ];
    }

    // Attach to the album (idempotent; an already-attached media is a
    // success, not an error).
    $this->progressPhase($request, 'attaching', (string) $this->t('To album…'));
    $attach = $this->albumMediaManager->addMediaToAlbum((int) $media->id(), $album);
    if (empty($attach['added']) && empty($attach['skipped_duplicate'])) {
      $this->logger->warning('Album upload: media @mid created but not attached to album @aid', [
        '@mid' => $media->id(),
        '@aid' => $album->id(),
      ]);
      return [
        'success' => FALSE,
        'filename' => $filename,
        'error' => $this->t('Could not add the media to the album.'),
        'media_id' => (int) $media->id(),
      ];
    }

    // Pre-generate the light-table thumbnail derivative ('medium') so
    // the post-upload page reload does not hit the on-demand proxy
    // generation lock (transient 503 "thumbnail being generated" when
    // many new thumbnails are requested at once).
    if ($bundle === self::IMAGE_BUNDLE) {
      $this->progressPhase($request, 'thumbnail', (string) $this->t('Generating thumbnail…'));
    }
    $this->generateThumbnailDerivative($media, $album);
    $this->progressPhase($request, 'done', (string) $this->t('To album'));

    return [
      'success' => TRUE,
      'filename' => $filename,
      'media_id' => (int) $media->id(),
      'thumbnail' => $this->getMediaThumbnail($media),
    ];
  }

  /**
   * Maps a MIME type to an album media bundle.
   */
  protected function bundleForMime(string $mime_type): ?string {
    if (str_starts_with($mime_type, 'image/')) {
      $bundle = self::IMAGE_BUNDLE;
    }
    elseif (str_starts_with($mime_type, 'video/')) {
      $bundle = self::VIDEO_BUNDLE;
    }
    else {
      return NULL;
    }
    // The bundle may be absent on sites without the album media types;
    // fail cleanly rather than creating a broken media entity.
    $media_type = $this->entityTypeManager->getStorage('media_type')->load($bundle);
    return $media_type ? $bundle : NULL;
  }

  /**
   * Builds the common media field values from the upload form.
   *
   * Only fields that exist on the target bundle are kept (MediaSaver also
   * filters, this keeps validation explicit):
   * - title: from the title mode (file name / common text with an optional
   *   {filename} placeholder / empty),
   * - description: plain text,
   * - event, moment, author: taxonomy terms from the autocomplete
   *   fields (existing term by id/label, or new term created when the
   *   field allows autocreate),
   * - directory: the album preferred directory (media_directories).
   */
  protected function buildCommonFields(Request $request, string $filename, string $bundle, NodeInterface $album): array {
    $fields = [];

    $title_mode = (string) $request->request->get('title_mode', '');
    $title_common = trim((string) $request->request->get('title_common', ''));
    if ($title_mode === 'filename') {
      $fields['field_media_album_av_title'] = pathinfo($filename, PATHINFO_FILENAME);
    }
    elseif ($title_mode === 'common' && $title_common !== '') {
      $fields['field_media_album_av_title'] = str_replace('{filename}', pathinfo($filename, PATHINFO_FILENAME), $title_common);
    }

    $description = trim(strip_tags((string) $request->request->get('description', '')));
    if ($description !== '') {
      $fields['field_media_album_av_description'] = $description;
    }

    foreach ([
      'event' => 'field_media_album_av_event',
      'moment' => 'field_media_album_av_moment',
      'author' => 'field_media_album_av_author',
    ] as $input => $field_name) {
      $tid = $this->resolveTaxonomyInput($request, $bundle, $field_name, $input);
      if ($tid !== NULL) {
        $fields[$field_name] = ['target_id' => $tid];
      }
    }

    // Album directory (media_directories field on the media).
    $policy = $this->albumStorageResolver->resolve($album);
    if (!empty($policy['directory_tid'])) {
      $fields['directory'] = ['target_id' => (int) $policy['directory_tid']];
    }

    // Grouped step-2 widgets (shared with media-drop/manage): values
    // arrive as grouped[field_name] = raw widget value (entity_autocomplete
    // "Label (id)" / free label for taxonomy, plain text otherwise).
    // InputBag::get() rejects an array default in Symfony 6+: read via all().
    $grouped = $request->request->all()['grouped'] ?? [];
    if (is_array($grouped)) {
      $all_definitions = $this->entityFieldManager->getFieldDefinitions('media', $bundle);
      $text_whitelist = ['field_media_album_av_title', 'field_media_album_av_description'];
      foreach ($grouped as $grouped_field => $grouped_value) {
        if (!is_string($grouped_value) || trim($grouped_value) === '' || !isset($all_definitions[$grouped_field])) {
          continue;
        }
        $definition = $all_definitions[$grouped_field];
        if ($definition->getType() === 'entity_reference' && $definition->getSetting('target_type') === 'taxonomy_term') {
          $grouped_tid = $this->resolveTaxonomyValue(trim($grouped_value), 0, $bundle, $grouped_field);
          if ($grouped_tid !== NULL) {
            $fields[$grouped_field] = ['target_id' => $grouped_tid];
          }
        }
        elseif (in_array($grouped_field, $text_whitelist, TRUE)) {
          $fields[$grouped_field] = trim(strip_tags($grouped_value));
        }
      }
    }

    // Keep only fields defined on this bundle.
    $definitions = $this->entityFieldManager->getFieldDefinitions('media', $bundle);
    return array_filter($fields, static fn($key) => isset($definitions[$key]), ARRAY_FILTER_USE_KEY);
  }

  /**
   * Resolves a taxonomy upload attribute to a term id.
   *
   * Accepts, in order:
   * - an explicit valid *_tid (widget/autocomplete id),
   * - an autocomplete-encoded label ("123|Label" or "Label (123)"),
   * - a plain label matching an existing term in the field vocabulary,
   * - a plain new label, created only when the field allows autocreate
   *   (module settings moment/author autocreate flags, or the field
   *   handler_settings auto_create flag).
   *
   * Term creation reuses TaxonomyTrait::findOrCreateTaxonomyTerm().
   */
  protected function resolveTaxonomyValue(string $raw, int $tid, string $bundle, string $field_name): ?int {
    $vocabulary_id = $this->vocabularyForField($bundle, $field_name);
    if ($vocabulary_id === NULL) {
      return NULL;
    }

    if ($tid > 0) {
      return $this->isValidTermForField($bundle, $field_name, $tid) ? $tid : NULL;
    }

    $raw = trim($raw);
    if ($raw === '') {
      return NULL;
    }

    // Autocomplete-encoded values carry the term id explicitly.
    $encoded_tid = NULL;
    if (preg_match('/^(\d+)\|/', $raw, $m) || preg_match('/\((\d+)\)\s*$/', $raw, $m)) {
      $encoded_tid = (int) $m[1];
    }
    if ($encoded_tid !== NULL) {
      return $this->isValidTermForField($bundle, $field_name, $encoded_tid) ? $encoded_tid : NULL;
    }

    // Existing term with this exact label?
    $existing = $this->findTermIdByLabel($raw, $vocabulary_id);
    if ($existing !== NULL) {
      return $existing;
    }

    // New value: only when autocreate is allowed for this field.
    if (!$this->isAutocreateAllowed($bundle, $field_name)) {
      $this->logger->notice('Album upload: unknown @field label "@label" ignored (autocreate not allowed).', [
        '@field' => $field_name,
        '@label' => $raw,
      ]);
      return NULL;
    }
    return $this->findOrCreateTaxonomyTerm($raw, $vocabulary_id);
  }

  /**
   * Resolves a taxonomy attribute from the *_tid / *_label request params.
   */
  protected function resolveTaxonomyInput(Request $request, string $bundle, string $field_name, string $input): ?int {
    return $this->resolveTaxonomyValue(
      trim((string) $request->request->get($input . '_label', '')),
      (int) $request->request->get($input . '_tid', 0),
      $bundle,
      $field_name,
    );
  }

  /**
   * First target vocabulary for a media taxonomy reference field.
   */
  protected function vocabularyForField(string $bundle, string $field_name): ?string {
    return \Drupal::service('media_album_av_common.album_editable_fields')
      ->vocabularyForField($bundle, $field_name);
  }

  /**
   * Whether creating new terms is allowed for this field.
   *
   * Mirrors the ecosystem rule: the module settings autocreate flags
   * (moment_fields/author_fields per media type) OR the field
   * handler_settings auto_create flag.
   */
  protected function isAutocreateAllowed(string $bundle, string $field_name): bool {
    return \Drupal::service('media_album_av_common.album_editable_fields')
      ->isAutocreateAllowed($bundle, $field_name);
  }

  /**
   * Finds a term id by exact label in a vocabulary.
   */
  protected function findTermIdByLabel(string $label, string $vocabulary_id): ?int {
    $ids = $this->entityTypeManager->getStorage('taxonomy_term')->getQuery()
      ->condition('name', $label)
      ->condition('vid', $vocabulary_id)
      ->accessCheck(FALSE)
      ->range(0, 1)
      ->execute();
    return $ids ? (int) reset($ids) : NULL;
  }

  /**
   * Whether a taxonomy term is valid for a media field of a bundle.
   */
  protected function isValidTermForField(string $bundle, string $field_name, int $tid): bool {
    $term = $this->entityTypeManager->getStorage('taxonomy_term')->load($tid);
    if (!$term) {
      return FALSE;
    }
    $config = $this->entityTypeManager->getStorage('field_config')
      ->load('media.' . $bundle . '.' . $field_name);
    if (!$config) {
      return FALSE;
    }
    $vocabularies = $config->getSetting('handler_settings')['target_bundles'] ?? [];
    return empty($vocabularies) || in_array($term->bundle(), $vocabularies, TRUE);
  }

  /**
   * Folder segments for this request (hierarchy preservation opt-in).
   */
  protected function folderSegments(Request $request): array {
    $preserve = filter_var($request->request->get('preserve_hierarchy', '0'), FILTER_VALIDATE_BOOLEAN);
    if (!$preserve) {
      return [];
    }
    return $this->mediaUploadService->getUploadFolderSegments('', (string) $request->request->get('relative_path', ''));
  }

  /**
   * Resolves the destination directory URI for an album upload.
   *
   * Album storage policy first (scheme + preferred directory), then the
   * sanitized relative folder segments when hierarchy is preserved.
   */
  protected function resolveDestinationDir(NodeInterface $album, array $segments): string {
    $policy = $this->albumStorageResolver->resolve($album);
    $scheme = $policy['scheme'];
    $base_path = '';
    if (!empty($policy['directory_tid']) && $this->moduleHandler()->moduleExists('media_directories')) {
      $base_path = $this->directoryService->buildDirectoryPathFromTerm((int) $policy['directory_tid']);
    }

    $parts = [];
    $base_path = trim((string) $base_path, '/');
    if ($base_path !== '') {
      $parts[] = $base_path;
    }
    foreach ($segments as $segment) {
      $parts[] = $segment;
    }

    return $scheme . '://' . implode('/', $parts);
  }

  /**
   * Unpublishes the album (idempotent).
   *
   * @return bool
   *   TRUE when the album was actually unpublished by this call.
   */
  protected function unpublishAlbum(NodeInterface $album): bool {
    if (!$album->isPublished()) {
      return FALSE;
    }
    $album->setUnpublished();
    $album->save();
    $this->logger->info('Album @aid unpublished after light-table upload batch.', ['@aid' => $album->id()]);
    return TRUE;
  }

  /**
   * Loads an album node and checks the update access for the account.
   */
  protected function loadAlbumForUpdate(int $album_id, AccountInterface $account): ?NodeInterface {
    $album = $this->entityTypeManager->getStorage('node')->load($album_id);
    if (!$album instanceof NodeInterface) {
      return NULL;
    }
    return $album->access('update', $account) ? $album : NULL;
  }

  /**
   * Pre-generates the 'medium' image style derivative for an image media.
   *
   * Best effort: the secure style proxy generates on demand anyway, so a
   * failure here is only logged and never fails the upload. Uses the
   * media_album_s3 derivative services when available, with the album
   * id so the local/S3 thumbnail placement matches the album policy
   * (the file->album lookup cache may not know the new file yet).
   */
  protected function generateThumbnailDerivative(Media $media, NodeInterface $album): void {
    try {
      if (!$this->moduleHandler()->moduleExists('media_album_s3')
        || !\Drupal::hasService('media_album_s3.thumbnail_storage')
        || !\Drupal::hasService('media_album_s3.derivative_generator')) {
        return;
      }
      $source_field = $media->getSource()->getConfiguration()['source_field'] ?? NULL;
      if (!$source_field || !$media->hasField($source_field) || $media->get($source_field)->isEmpty()) {
        return;
      }
      $source_file = $media->get($source_field)->entity;
      if (!$source_file || !str_starts_with((string) $source_file->getMimeType(), 'image/')) {
        return;
      }
      $style = ImageStyle::load('medium');
      $source_uri = $source_file->getFileUri();
      if (!$style || !$style->supportsUri($source_uri)) {
        return;
      }
      $thumbnail_storage = \Drupal::service('media_album_s3.thumbnail_storage');
      $derivative_generator = \Drupal::service('media_album_s3.derivative_generator');
      $derivative_uri = $thumbnail_storage->getDerivativeUri($style, $source_uri, (int) $album->id());
      if ($derivative_generator->generate($style, $source_uri, $derivative_uri)) {
        $derivative_generator->waitForFile($derivative_uri);
      }
      else {
        $this->logger->warning('Album upload: could not pre-generate medium derivative for media @mid (on-demand generation will retry).', ['@mid' => $media->id()]);
      }
    }
    catch (\Throwable $e) {
      $this->logger->warning('Album upload: medium derivative pre-generation failed for media @mid: @message', [
        '@mid' => $media->id(),
        '@message' => $e->getMessage(),
      ]);
    }
  }

  /**
   * Gets a medium thumbnail URL for a freshly created media.
   */
  protected function getMediaThumbnail(Media $media): ?string {
    $has_real_thumbnail = function_exists('media_album_av_common_has_real_thumbnail')
      ? media_album_av_common_has_real_thumbnail($media)
      : ($media->hasField('thumbnail') && !$media->get('thumbnail')->isEmpty());
    $thumbnail = $has_real_thumbnail ? ($media->get('thumbnail')->entity ?? NULL) : NULL;
    if ($thumbnail) {
      $url = ImageStyle::load('medium')->buildUrl($thumbnail->getFileUri());
      return $this->fileUrlGenerator->generateAbsoluteString($url);
    }
    // Video thumbnail is computed in batch (or still points to Drupal's
    // generic icon): show our generic video placeholder until the worker
    // has generated the real thumbnail.
    if ($media->getSource()->getPluginId() === 'video_file') {
      return media_album_av_common_video_placeholder_url();
    }
    return NULL;
  }

}
