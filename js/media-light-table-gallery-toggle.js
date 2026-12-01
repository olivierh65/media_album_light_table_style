/**
 * @file
 * Gallery visibility toggle for the media light table.
 *
 * Each media item carries an eye icon button in the right-side menu.
 * Clicking it updates field_media_album_av_in_gallery via AJAX so the media
 * stays attached to the album but is hidden from (or shown in) the public
 * gallery. A button (not a checkbox) is used on purpose: clicks outside the
 * right-side menu select the media instead of toggling.
 */

(function (Drupal, once) {
  'use strict';

  function setState(button, inGallery) {
    button.setAttribute('data-in-gallery', inGallery ? '1' : '0');
    button.setAttribute('aria-pressed', inGallery ? 'true' : 'false');
    button.classList.toggle('is-off', !inGallery);
    button.setAttribute(
      'title',
      inGallery ? Drupal.t('Shown in public gallery — click to hide') : Drupal.t('Hidden from public gallery — click to show')
    );
  }

  function toggle(button) {
    var mediaId = button.getAttribute('data-media-id');
    if (!mediaId || button.getAttribute('data-busy') === '1') {
      return;
    }

    var next = button.getAttribute('data-in-gallery') === '1' ? 0 : 1;
    button.setAttribute('data-busy', '1');

    fetch('/media-light-table/toggle-gallery/' + mediaId, {
      method: 'POST',
      credentials: 'same-origin',
      headers: {
        'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
        'X-Requested-With': 'XMLHttpRequest',
      },
      body: 'in_gallery=' + next,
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
        button.addEventListener('click', function (e) {
          e.preventDefault();
          e.stopPropagation();
          toggle(button);
        });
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
