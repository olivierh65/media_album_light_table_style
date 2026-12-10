/**
 * @file
 * Highlighting of visually similar images (perceptual hash) in the
 * media light table.
 *
 * Two entry points, same visual representation (same-colour frame +
 * cluster-number badge, see media-light-table-phash.css):
 * - the "Highlight similar images" action of the actions toolbar
 *   (global action, requires a selection): the action plugin returns
 *   similarity clusters through the usual Drupal AJAX response
 *   (SettingsCommand + phashHighlightResponse event, handled below);
 * - the per-media button in the right-side menu
 *   (.draggable-flexgrid__menu-handle, like every other side button):
 *   asks for the images similar to that media within the same album.
 *
 * The highlighting is ephemeral (applied in the page, removed on
 * reload): clicking again on an already-highlighted per-media button
 * clears the marks.
 */

(function (Drupal, drupalSettings, once) {
  'use strict';

  // One colour per cluster number (cycled), kept in sync with the badge.
  var PALETTE = [
    '#d64541', '#2471a3', '#229954', '#b7950b', '#7d3c98', '#ca6f1e',
    '#148f77', '#85929e', '#a93226', '#1a5276', '#145a32', '#6c3483',
  ];

  // Settings of the latest attach() call. NOTE: Drupal.settings does not
  // exist anymore — behaviors receive drupalSettings as argument/global.
  var attachSettings = null;

  function settings() {
    return (attachSettings && attachSettings.mediaLightTablePhash) ||
      (drupalSettings && drupalSettings.mediaLightTablePhash) || {};
  }

  function showMessage(message, type) {
    if (!message) {
      return;
    }
    if (window.console && window.console.warn) {
      window.console.warn('[phash] ' + message);
    }
    if (typeof Drupal.message === 'function') {
      Drupal.message(message, type || 'status', { id: 'media-light-table-phash' });
    }
  }

  function clearAlbum(albumId) {
    var items = albumId
      ? document.querySelectorAll('.media-light-table-media-item[data-album-id="' + albumId + '"]')
      : [];
    // No item carries this album id (e.g. album resolved server-side):
    // fall back to clearing every currently highlighted item.
    if (!items.length) {
      items = document.querySelectorAll('.media-light-table-media-item.phash-similar');
    }
    items.forEach(function (item) {
      item.classList.remove('phash-similar', 'phash-cluster');
      item.removeAttribute('data-phash-cluster');
      item.removeAttribute('data-phash-distance');
      item.removeAttribute('title');
      item.style.removeProperty('--phash-cluster-color');
      var badge = item.querySelector('.media-light-table-phash-badge');
      if (badge) {
        badge.remove();
      }
    });
  }

  function applyClusters(albumId, clusters, similar) {
    clearAlbum(albumId);
    if (!clusters || !clusters.length) {
      return;
    }
    // Media ids are page-unique: index every visible item, not only those
    // carrying data-album-id (it may be empty in some views).
    var byId = {};
    document.querySelectorAll('.media-light-table-media-item').forEach(function (item) {
      var mid = item.getAttribute('data-media-id');
      if (!mid) {
        var thumb = item.querySelector('[data-media-id]');
        mid = thumb ? thumb.getAttribute('data-media-id') : null;
      }
      if (mid) {
        byId[String(mid)] = item;
      }
    });

    clusters.forEach(function (cluster) {
      var number = parseInt(cluster.number, 10) || 1;
      var color = PALETTE[(number - 1) % PALETTE.length];
      (cluster.media_ids || []).forEach(function (mediaId) {
        var item = byId[String(mediaId)];
        if (!item) {
          return;
        }
        item.classList.add('phash-similar', 'phash-cluster');
        item.setAttribute('data-phash-cluster', String(number));
        item.style.setProperty('--phash-cluster-color', color);
        item.setAttribute(
          'title',
          Drupal.t('Similar images — group @number', { '@number': number })
        );
        if (similar && typeof similar[String(mediaId)] !== 'undefined') {
          item.setAttribute('data-phash-distance', String(similar[String(mediaId)]));
          item.setAttribute(
            'title',
            item.getAttribute('title') +
              Drupal.t(' (distance @distance)', { '@distance': similar[String(mediaId)] })
          );
        }
        // Badge is positioned against the item itself (same origin as the
        // selection check ::after), right of it — see media-light-table-phash.css.
        if (!item.querySelector('.media-light-table-phash-badge')) {
          var badge = document.createElement('span');
          badge.className = 'media-light-table-phash-badge';
          badge.textContent = String(number);
          badge.setAttribute(
            'title',
            Drupal.t('Similar images — group @number', { '@number': number })
          );
          item.appendChild(badge);
        }
      });
    });
  }

  function postHighlight(url, albumId) {
    var cfg = settings();
    var body = new URLSearchParams();
    if (albumId) {
      body.append('album_id', albumId);
    }
    // Default threshold is 10 whenever the configured value is missing
    // or not numeric (a stored empty value would otherwise mean 0).
    var threshold = cfg.threshold;
    body.append('threshold', (threshold !== undefined && threshold !== null && threshold !== '' && !isNaN(Number(threshold))) ? threshold : 10);
    body.append('compute_missing', '1');
    return fetch(url, {
      method: 'POST',
      credentials: 'same-origin',
      headers: {
        'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
        'X-Requested-With': 'XMLHttpRequest',
      },
      body: body,
    }).then(function (response) {
      return response.json().then(function (data) {
        return { ok: response.ok, data: data || {} };
      });
    });
  }

  function albumIdOf(button) {
    var albumId = button.getAttribute('data-album-id') || '';
    if (!albumId) {
      var scopes = button.closest('[data-nid]');
      if (scopes) {
        albumId = scopes.getAttribute('data-nid') || '';
      }
    }
    return albumId && albumId !== '-1' ? albumId : '';
  }

  function runSimilar(button) {
    var mediaId = button.getAttribute('data-media-id');
    if (!mediaId) {
      var thumb = button.closest('.media-light-table-media-item') &&
        button.closest('.media-light-table-media-item').querySelector('[data-media-id]');
      mediaId = thumb ? thumb.getAttribute('data-media-id') : '';
    }
    var albumId = albumIdOf(button);
    if (!mediaId || button.getAttribute('data-busy') === '1') {
      return;
    }
    var item = button.closest('.media-light-table-media-item');
    // Toggle: re-clicking a highlighted media clears the marks.
    if (item && item.classList.contains('phash-similar')) {
      clearAlbum(albumId);
      showMessage(Drupal.t('Highlighting cleared.'));
      return;
    }
    var cfg = settings();
    if (!cfg.similarEndpoint) {
      showMessage(Drupal.t('Similar-images highlighting is not available on this page.'), 'error');
      return;
    }
    button.setAttribute('data-busy', '1');
    showMessage(Drupal.t('Searching similar images…'));
    postHighlight(cfg.similarEndpoint + mediaId, albumId)
      .then(function (result) {
        if (result.data && result.data.success) {
          applyClusters(result.data.album_id || albumId, result.data.clusters, result.data.similar);
          if (!result.data.clusters || !result.data.clusters.length) {
            showMessage(result.data.message || Drupal.t('No similar image found.'));
          }
        }
        else {
          showMessage((result.data && result.data.message) || Drupal.t('Search failed.'), 'error');
        }
      })
      .catch(function () {
        showMessage(Drupal.t('Search failed.'), 'error');
      })
      .finally(function () {
        button.removeAttribute('data-busy');
      });
  }

  function bindPhashHighlightResponse() {
    if (window.__mediaLightTablePhashListener || !window.jQuery) {
      return;
    }
    window.__mediaLightTablePhashListener = true;
    // Déclenché par ActionConfigForm (InvokeCommand) après exécution de
    // l'action « Highlight similar images » du menu d'actions. Les
    // clusters arrivent dans drupalSettings.mediaPhashHighlight
    // (SettingsCommand envoyé juste avant, comme mediaAction/mediaSort).
    window.jQuery(document).on('phashHighlightResponse', function () {
      var data = drupalSettings && drupalSettings.mediaPhashHighlight;
      var result = data && data.result;
      if (!result || !result.album_id) {
        return;
      }
      if (result.success) {
        applyClusters(String(result.album_id), result.clusters || [], null);
      }
    });
  }

  Drupal.behaviors.mediaLightTablePhash = {
    attach: function (context, settingsArg) {
      attachSettings = settingsArg || attachSettings;
      bindPhashHighlightResponse();
      once('media-light-table-phash-trigger', '.media-light-table-phash-trigger', context).forEach(function (button) {
        // Capture phase: intercept before the media selection handler
        // (attached on the parent item in bubble phase). The button sits
        // inside .draggable-flexgrid__menu-handle, the side menu area
        // whose clicks must never select the media.
        button.addEventListener('click', function (e) {
          e.preventDefault();
          e.stopPropagation();
          if (e.stopImmediatePropagation) {
            e.stopImmediatePropagation();
          }
          runSimilar(button);
        }, true);
        button.addEventListener('keydown', function (e) {
          if (e.key === 'Enter' || e.key === ' ') {
            e.preventDefault();
            e.stopPropagation();
            runSimilar(button);
          }
        });
      });
    },
  };
})(Drupal, drupalSettings, once);
