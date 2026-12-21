/**
 * @file
 * Lazy loading of media light table thumbnails.
 *
 * Replaces the native loading="lazy" attribute with a configurable
 * IntersectionObserver threshold (style option "Lazy loading threshold"),
 * and cancels the downloads of images that leave the viewport before they
 * are loaded (fast scrolling).
 */

(function (Drupal, once) {
  "use strict";

  /**
   * The LazyLoad instance of the page, if any.
   *
   * The root of the IntersectionObserver must be the viewport (default
   * container), not the light table element: the whole album grid is taller
   * than the screen, so using it as root would make every image intersect at
   * once.
   *
   * @type {object|null}
   */
  let instance = null;

  /**
   * Creates (or refreshes) the lazy loader from the current settings.
   *
   * @param {object} settings
   *   The Drupal settings.
   */
  function init(settings) {
    if (typeof LazyLoad === "undefined") {
      return;
    }

    if (instance !== null) {
      instance.update();
      return;
    }

    const threshold = Number.parseInt(
      settings?.mediaLightTableLazyload?.threshold ?? 200,
      10,
    );

    instance = new LazyLoad({
      elements_selector:
        ".draggable-flexgrid[data-view-id] img.media-album-av-thumbnail",
      threshold: Number.isFinite(threshold) ? threshold : 200,
      // Do not keep downloading images the user scrolled past.
      cancel_on_exit: true,
      unobserve_completed: true,
      class_loading: "media-light-table-image--loading",
      class_loaded: "media-light-table-image--loaded",
      class_error: "media-light-table-image--error",
    });
  }

  Drupal.behaviors.mediaLightTableLazyload = {
    attach: function (context, settings) {
      const containers = once(
        "media-light-table-lazyload",
        ".draggable-flexgrid[data-view-id]",
        context,
      );
      if (containers.length === 0) {
        return;
      }
      init(settings);
    },
  };

  /**
   * Re-observes thumbnails after an AJAX refresh of the light table.
   *
   * The groups' content is replaced with freshly rendered HTML, so the
   * existing instance must be told to observe the new images.
   */
  Drupal.mediaLightTableLazyloadUpdate = function () {
    if (instance !== null) {
      instance.update();
    }
  };
})(Drupal, once);
