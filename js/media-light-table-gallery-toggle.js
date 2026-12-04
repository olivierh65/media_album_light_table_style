/**
 * @file
 * Gallery visibility toggle for the media light table.
 *
 * Clicking it updates the per-album in_album_gallery flag via AJAX so the
 * media stays attached to the album but is hidden from (or shown in) that
 * album's gallery. A button (not a checkbox) is used on purpose: clicks
 * outside the right-side menu select the media instead of toggling.
 */

(function (Drupal, once) {
  'use strict';

  function setState(button, inGallery) {
    button.setAttribute('data-in-gallery', inGallery ? '1' : '0');
    button.setAttribute('aria-pressed', inGallery ? 'true' : 'false');
    button.classList.toggle('is-off', !inGallery);
    button.setAttribute(
      'title',
      inGallery ? Drupal.t('Shown in this album gallery — click to hide') : Drupal.t('Hidden from this album gallery — click to show')
    );
  }

  function toggle(button) {
    var mediaId = button.getAttribute('data-media-id');
    var albumId = button.getAttribute('data-album-id') || '';
    // Fallback: read the album nid from the closest grid container.
    if (!albumId) {
      var grid = button.closest('[data-nid]');
      if (grid) {
        albumId = grid.getAttribute('data-nid') || '';
      }
    }
    if (!mediaId || button.getAttribute('data-busy') === '1') {
      return;
    }
    if (!albumId || albumId === '-1') {
      if (window.console && window.console.warn) {
        window.console.warn('Media album gallery toggle: missing album id.');
      }
      return;
    }

    var next = button.getAttribute('data-in-gallery') === '1' ? 0 : 1;
    button.setAttribute('data-busy', '1');

    var body = 'in_gallery=' + next + '&album_id=' + encodeURIComponent(albumId);
    fetch('/media-light-table/toggle-gallery/' + mediaId, {
      method: 'POST',
      credentials: 'same-origin',
      headers: {
        'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
        'X-Requested-With': 'XMLHttpRequest',
      },
      body: body,
    })
      .then(function (response) {
        if (!response.ok) {
          throw new Error('HTTP ' + response.status);
        }
        return response.json();
      })
      .then(function (data) {
        if (data && data.success) {
          setState(button, !!data.in_gallery);
        }
      })
      .catch(function () {
        // Keep current state on failure.
      })
      .finally(function () {
        button.removeAttribute('data-busy');
      });
  }

  Drupal.behaviors.mediaLightTableGalleryToggle = {
    attach: function (context) {
      once('media-light-table-gallery-toggle', '.media-light-table-gallery-toggle', context).forEach(function (button) {
        setState(button, button.getAttribute('data-in-gallery') !== '0');
        // Capture phase : intercepter avant le gestionnaire de sélection
        // du média (qui est attaché sur l'item parent en phase bubble).
        button.addEventListener('click', function (e) {
          e.preventDefault();
          e.stopPropagation();
          if (e.stopImmediatePropagation) {
            e.stopImmediatePropagation();
          }
          toggle(button);
        }, true);
        button.addEventListener('keydown', function (e) {
          if (e.key === 'Enter' || e.key === ' ') {
            e.preventDefault();
            e.stopPropagation();
            toggle(button);
          }
        });
      });
    },
  };
})(Drupal, once);
