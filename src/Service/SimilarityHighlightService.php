<?php

namespace Drupal\media_album_light_table_style\Service;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\node\NodeInterface;

/**
 * Bridges the light table to the optional perceptual-hash submodule.
 *
 * The media_album_av_phash submodule is optional: this service resolves
 * it lazily and reports itself unavailable when it is not enabled, so the
 * light table (and its buttons/endpoints) degrade gracefully instead of
 * hard-failing. All similarity computation stays in
 * PerceptualHashService; this class only loads the album, enforces its
 * shape and normalizes the result for the AJAX endpoints.
 */
class SimilarityHighlightService {

  /**
   * The entity type manager.
   *
   * @var \Drupal\Core\Entity\EntityTypeManagerInterface
   */
  protected $entityTypeManager;

  /**
   * The module handler.
   *
   * @var \Drupal\Core\Extension\ModuleHandlerInterface
   */
  protected $moduleHandler;

  /**
   * Constructs a SimilarityHighlightService.
   */
  public function __construct(EntityTypeManagerInterface $entity_type_manager, ModuleHandlerInterface $module_handler) {
    $this->entityTypeManager = $entity_type_manager;
    $this->moduleHandler = $module_handler;
  }

  /**
   * Returns the perceptual hash service, or NULL when unavailable.
   *
   * @return \Drupal\media_album_av_phash\Service\PerceptualHashService|object|null
   *   The hash service (untyped return on purpose: the class only exists
   *   when the optional submodule is enabled).
   */
  public function hashService() {
    if (!$this->moduleHandler->moduleExists('media_album_av_phash')) {
      return NULL;
    }
    try {
      return \Drupal::service('media_album_av_phash.hash');
    }
    catch (\Throwable $e) {
      return NULL;
    }
  }

  /**
   * Whether the similarity highlighting feature can be used.
   */
  public function isAvailable(): bool {
    return $this->hashService() !== NULL;
  }

  /**
   * Default similarity threshold (max Hamming distance, 0..64).
   */
  public function defaultThreshold(): int {
    $service = $this->hashService();
    return $service ? $service::DEFAULT_SIMILARITY_THRESHOLD : 10;
  }

  /**
   * Clamps a user-provided threshold to the valid 0..64 range.
   */
  public static function clampThreshold(int $threshold): int {
    return max(0, min(64, $threshold));
  }

  /**
   * Clusters every media of an album (global action).
   *
   * @param int $album_id
   *   Album node id.
   * @param int $threshold
   *   Maximum Hamming distance for a similarity link.
   * @param bool $compute_missing
   *   Compute fingerprints for medias that have none yet.
   *
   * @return array
   *   Normalized payload for the endpoint: success, message, album_id,
   *   threshold, total, computed, missing, grouped, clusters (list of
   *   ['number' => int, 'ids' => int[]]).
   */
  public function highlightAlbum(int $album_id, int $threshold, bool $compute_missing = TRUE): array {
    $service = $this->hashService();
    if ($service === NULL) {
      return [
        'success' => FALSE,
        'message' => 'The media_album_av_phash module is not enabled.',
        'album_id' => $album_id,
        'clusters' => [],
      ];
    }
    $album = $this->loadAlbum($album_id);
    if ($album === NULL) {
      return [
        'success' => FALSE,
        'message' => 'Album not found.',
        'album_id' => $album_id,
        'clusters' => [],
      ];
    }
    $threshold_clamped = self::clampThreshold($threshold);
    \Drupal::logger('media_album_light_table_style')->debug('phash highlightAlbum album=@album threshold=@threshold compute_missing=@compute', ['@album' => $album_id, '@threshold' => $threshold_clamped, '@compute' => $compute_missing ? '1' : '0']);
    $summary = $service->highlightNodeSimilarities($album, $threshold_clamped, $compute_missing);
    return [
      'success' => (bool) $summary['success'],
      'message' => (string) $summary['message'],
      'album_id' => $album_id,
      'threshold' => $summary['threshold'],
      'total' => $summary['total'],
      'computed' => $summary['computed'],
      'missing' => $summary['missing'],
      'grouped' => $summary['grouped'],
      'clusters' => array_map(static fn(array $cluster): array => [
        'number' => (int) $cluster['number'],
        'media_ids' => array_map('intval', $cluster['ids']),
      ], $summary['clusters']),
    ];
  }

  /**
   * Finds the medias similar to one media of an album (per-image action).
   *
   * @param int $album_id
   *   Album node id (the similarity scope).
   * @param int $media_id
   *   Media to search similar images for.
   * @param int $threshold
   *   Maximum Hamming distance for a similarity link.
   * @param bool $compute_missing
   *   Compute fingerprints for medias that have none yet.
   *
   * @return array
   *   Normalized payload: success, found, message, album_id, target_id,
   *   threshold, total, computed, missing, clusters (at most one, with
   *   the same numbering as highlightAlbum()), similar (map of media id
   *   => Hamming distance to the target).
   */
  public function highlightSimilarTo(int $album_id, int $media_id, int $threshold, bool $compute_missing = TRUE): array {
    $service = $this->hashService();
    if ($service === NULL) {
      return [
        'success' => FALSE,
        'found' => FALSE,
        'message' => 'The media_album_av_phash module is not enabled.',
        'album_id' => $album_id,
        'target_id' => $media_id,
        'clusters' => [],
        'similar' => [],
      ];
    }
    $album = $this->loadAlbum($album_id);
    if ($album === NULL) {
      return [
        'success' => FALSE,
        'found' => FALSE,
        'message' => 'Album not found.',
        'album_id' => $album_id,
        'target_id' => $media_id,
        'clusters' => [],
        'similar' => [],
      ];
    }
    $threshold_clamped = self::clampThreshold($threshold);
    \Drupal::logger('media_album_light_table_style')->debug('phash highlightSimilarTo album=@album media=@mid threshold=@threshold compute_missing=@compute', ['@album' => $album_id, '@mid' => $media_id, '@threshold' => $threshold_clamped, '@compute' => $compute_missing ? '1' : '0']);
    $summary = $service->findSimilarInNode($album, $media_id, $threshold_clamped, $compute_missing);
    $similar = [];
    foreach ($summary['similar'] as $mid => $distance) {
      $similar[(int) $mid] = (int) $distance;
    }
    return [
      'success' => (bool) $summary['success'],
      'found' => (bool) $summary['found'],
      'message' => (string) $summary['message'],
      'album_id' => $album_id,
      'target_id' => $media_id,
      'threshold' => $summary['threshold'],
      'total' => $summary['total'],
      'computed' => $summary['computed'],
      'missing' => $summary['missing'],
      'clusters' => array_map(static fn(array $cluster): array => [
        'number' => (int) $cluster['number'],
        'media_ids' => array_map('intval', $cluster['ids']),
      ], $summary['clusters']),
      'similar' => $similar,
    ];
  }

  /**
   * Finds medias similar to a target across the whole library.
   *
   * Fallback for contexts without an album (media_drop deposits not yet
   * sent to an album, or medias belonging to several albums): compare
   * against stored fingerprints library-wide, computing the target's
   * own fingerprint on demand when missing.
   *
   * @param int $media_id
   *   Media to search similar images for.
   * @param int $threshold
   *   Maximum Hamming distance for a similarity link.
   * @param bool $compute_missing_target
   *   Compute the target fingerprint if it has none yet.
   *
   * @return array
   *   Normalized payload like highlightSimilarTo(), with
   *   scope = 'library' and album_id = 0.
   */
  public function highlightSimilarInLibrary(int $media_id, int $threshold, bool $compute_missing_target = TRUE, ?int $directory_term_id = NULL): array {
    $service = $this->hashService();
    if ($service === NULL) {
      return [
        'success' => FALSE,
        'found' => FALSE,
        'message' => 'The media_album_av_phash module is not enabled.',
        'album_id' => 0,
        'scope' => $directory_term_id ? 'directory' : 'library',
      'scope_term_id' => $directory_term_id,
        'target_id' => $media_id,
        'clusters' => [],
        'similar' => [],
      ];
    }
    $threshold_clamped = self::clampThreshold($threshold);
    \Drupal::logger('media_album_light_table_style')->debug('phash highlightSimilarInLibrary media=@mid threshold=@threshold compute_target=@compute', ['@mid' => $media_id, '@threshold' => $threshold_clamped, '@compute' => $compute_missing_target ? '1' : '0']);
    $summary = $service->findSimilarInLibrary($media_id, $threshold_clamped, $compute_missing_target, $directory_term_id);
    $similar = [];
    foreach ($summary['similar'] as $mid => $distance) {
      $similar[(int) $mid] = (int) $distance;
    }
    return [
      'success' => (bool) $summary['success'],
      'found' => (bool) $summary['found'],
      'message' => (string) $summary['message'],
      'album_id' => 0,
      'scope' => $directory_term_id ? 'directory' : 'library',
      'scope_term_id' => $directory_term_id,
      'target_id' => $media_id,
      'threshold' => $summary['threshold'],
      'total' => $summary['total'],
      'computed' => $summary['computed'],
      'missing' => $summary['missing'],
      'clusters' => array_map(static fn(array $cluster): array => [
        'number' => (int) $cluster['number'],
        'media_ids' => array_map('intval', $cluster['ids']),
      ], $summary['clusters']),
      'similar' => $similar,
    ];
  }

  /**
   * Loads an album node by id.
   */
  protected function loadAlbum(int $album_id): ?NodeInterface {
    $album = $this->entityTypeManager->getStorage('node')->load($album_id);
    return $album instanceof NodeInterface ? $album : NULL;
  }

  /**
   * Resolves the album containing a media when it is unambiguous.
   *
   * Used when the light table context carries no album id (e.g. directory
   * grouped medias): the media must belong to exactly one album.
   *
   * @param int $media_id
   *   The media id.
   *
   * @return int|null
   *   The album nid, or NULL when none or several albums contain it.
   */
  public function resolveSingleAlbumForMedia(int $media_id): ?int {
    try {
      $nids = $this->entityTypeManager->getStorage('node')->getQuery()
        ->condition('type', 'media_album_av')
        ->condition('field_media_album_av_media', $media_id)
        ->accessCheck(FALSE)
        ->execute();
      if (count($nids) === 1) {
        return (int) reset($nids);
      }
    }
    catch (\Throwable $e) {
      // Ignore: no unambiguous album.
    }
    return NULL;
  }

}
