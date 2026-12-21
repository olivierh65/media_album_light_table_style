/**
 * @file
 * Lazy loading of media light table thumbnails.
 *
 * vanilla-lazyload detects which thumbnails are near the viewport
 * (configurable threshold) but has no option to limit the number of
 * concurrent downloads, so a bounded queue does the loading: the library
 * only reports visibility (data_src points to an attribute that does not
 * exist, so it never sets src itself).
 *
 * Failed downloads are retried with an exponential backoff; a retry only
 * starts when a download slot is free again.
 */

(function (Drupal, once) {
  "use strict";

  const MAX_RETRIES = 3;
  const RETRY_BASE_DELAY = 2000;

  /**
   * The LazyLoad instance of the page, if any.
   *
   * @type {object|null}
   */
  let instance = null;

  /**
   * Maximum number of simultaneous downloads.
   *
   * @type {number}
   */
  let maxConcurrent = 5;

  /**
   * Number of downloads currently active.
   *
   * @type {number}
   */
  let active = 0;

  /**
   * Elements waiting for a free download slot.
   *
   * @type {Array<HTMLImageElement>}
   */
  const queue = [];

  /**
   * Membership set of the queue.
   *
   * @type {Set<HTMLImageElement>}
   */
  const queued = new Set();

  /**
   * Preloader image of each active download.
   *
   * @type {Map<HTMLImageElement, HTMLImageElement>}
   */
  const inFlight = new Map();

  /**
   * Retry count per element.
   *
   * @type {WeakMap<HTMLImageElement, number>}
   */
  const retries = new WeakMap();

  /**
   * Queues a thumbnail and starts it when a slot is free.
   *
   * @param {HTMLImageElement} el
   *   The thumbnail.
   */
  function enqueue(el) {
    if (!el.dataset.src || el.getAttribute("src") || queued.has(el)) {
      return;
    }
    queued.add(el);
    queue.push(el);
    drain();
  }

  /**
   * Cancels a thumbnail that left the viewport.
   *
   * @param {HTMLImageElement} el
   *   The thumbnail.
   */
  function cancel(el) {
    if (queued.has(el)) {
      queued.delete(el);
      const index = queue.indexOf(el);
      if (index !== -1) {
        queue.splice(index, 1);
      }
    }
    const preloader = inFlight.get(el);
    if (preloader) {
      // Aborts the pending download: nothing was displayed yet.
      preloader.src = "";
      inFlight.delete(el);
      active = Math.max(0, active - 1);
      drain();
    }
  }

  /**
   * Starts one download.
   *
   * @param {HTMLImageElement} el
   *   The thumbnail.
   */
  function load(el) {
    const src = el.dataset.src;
    active++;
    const preloader = new Image();
    inFlight.set(el, preloader);

    preloader.onload = () => {
      inFlight.delete(el);
      el.src = src;
      el.classList.add("media-light-table-image--loaded");
      active = Math.max(0, active - 1);
      drain();
    };

    preloader.onerror = () => {
      inFlight.delete(el);
      active = Math.max(0, active - 1);
      el.classList.add("media-light-table-image--error");

      const tries = (retries.get(el) ?? 0) + 1;
      retries.set(el, tries);
      el.dataset.mltRetries = String(tries);

      if (tries <= MAX_RETRIES && el.isConnected) {
        // Retry later: enqueue() only restarts it when a slot is free.
        setTimeout(() => {
          if (el.isConnected && !el.getAttribute("src")) {
            el.classList.remove("media-light-table-image--error");
            enqueue(el);
          }
        }, RETRY_BASE_DELAY * 2 ** (tries - 1));
      }
      drain();
    };

    preloader.src = src;
  }

  /**
   * Starts queued downloads while slots are available.
   */
  function drain() {
    while (active < maxConcurrent && queue.length > 0) {
      const el = queue.shift();
      queued.delete(el);
      if (!el.isConnected || el.getAttribute("src")) {
        continue;
      }
      load(el);
    }
  }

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

    const config = settings?.mediaLightTableLazyload ?? {};
    const threshold = Number.parseInt(config.threshold ?? 200, 10);
    const concurrent = Number.parseInt(config.maxConcurrent ?? 5, 10);
    maxConcurrent =
      Number.isFinite(concurrent) && concurrent > 0 ? concurrent : 5;

    if (instance !== null) {
      instance.update();
      drain();
      return;
    }

    instance = new LazyLoad({
      elements_selector:
        ".draggable-flexgrid[data-view-id] img.media-album-av-thumbnail",
      // Visibility only: never set src from the library, the bounded queue
      // below does it (data-mlt-src* attributes do not exist).
      data_src: "mlt-src",
      data_srcset: "mlt-srcset",
      data_sizes: "mlt-sizes",
      threshold: Number.isFinite(threshold) ? threshold : 200,
      // Leaving the viewport is handled by cancel() through callback_exit.
      cancel_on_exit: false,
      callback_enter: (el) => enqueue(el),
      callback_exit: (el) => cancel(el),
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
   */
  Drupal.mediaLightTableLazyloadUpdate = function () {
    if (instance === null) {
      return;
    }
    instance.update();
    // Drop downloads of elements removed by the refresh.
    Array.from(inFlight.keys()).forEach((el) => {
      if (!el.isConnected) {
        cancel(el);
      }
    });
    drain();
  };
})(Drupal, once);
