/**
 * @file
 * Per-album access roles editor for the media light table.
 *
 * Each media item carries a lock button in the right-side menu. Clicking it
 * opens a modal with the list of roles (checkboxes), the gallery visibility
 * flag, and saves per album->media link via AJAX. A badge on the button
 * shows when restrictions are set.
 */

(function (Drupal, once) {
  'use strict';

  function esc(s) {
    return String(s === null || s === undefined ? '' : s)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;');
  }

  function openModal(button) {
    var mediaId = button.getAttribute('data-media-id');
    var albumId = button.getAttribute('data-album-id') || '';
    if (!mediaId || !albumId) {
      return;
    }

    fetch('/media-light-table/media-access/' + mediaId + '?album_id=' + encodeURIComponent(albumId), {
      method: 'GET',
      credentials: 'same-origin',
      headers: { 'X-Requested-With': 'XMLHttpRequest' },
    })
      .then(function (response) {
        if (!response.ok) {
          throw new Error('HTTP ' + response.status);
        }
        return response.json();
      })
      .then(function (data) {
        if (data && data.success) {
          showDialog(button, data);
        }
      })
      .catch(function () {
        // Silent failure: keep current state.
      });
  }

  function showDialog(button, data) {
    var existing = document.getElementById('media-light-table-roles-dialog');
    if (existing) {
      existing.remove();
    }

    var dialog = document.createElement('div');
    dialog.id = 'media-light-table-roles-dialog';
    dialog.className = 'media-light-table-roles-dialog';
    dialog.setAttribute('role', 'dialog');
    dialog.setAttribute('aria-modal', 'true');

    var checked = {};
    (data.allowed_roles || []).forEach(function (r) {
      checked[r] = true;
    });

    var rolesHtml = (data.roles || [])
      .map(function (role) {
        var isChecked = checked[role.id] ? ' checked' : '';
        return (
          '<label class="media-light-table-roles-option">' +
          '<input type="checkbox" name="allowed_roles" value="' + esc(role.id) + '"' + isChecked + '> ' +
          '<span>' + esc(role.label) + ' <code>' + esc(role.id) + '</code></span>' +
          '</label>'
        );
      })
      .join('');

    var galleryChecked = data.in_album_gallery !== false ? ' checked' : '';
    var publicChecked = data.visu_public ? ' checked' : '';

    dialog.innerHTML =
      '<div class="media-light-table-roles-backdrop"></div>' +
      '<div class="media-light-table-roles-modal" role="document">' +
      '<h2>' + Drupal.t('Access rights — media @id', { '@id': data.media_id }) + '</h2>' +
      '<p class="description">' +
      Drupal.t('Empty selection = public in this album. Checked roles restrict viewing to those roles, for this album only.') +
      '</p>' +
      '<label class="media-light-table-roles-gallery">' +
      '<input type="checkbox" name="in_album_gallery" value="1"' + galleryChecked + '> ' +
      '<span>' + Drupal.t('Show in this album gallery') + '</span>' +
      '</label>' +
      '<label class="media-light-table-roles-public">' +
      '<input type="checkbox" name="visu_public" value="1"' + publicChecked + '> ' +
      '<span>' + Drupal.t('Publicly visible (including anonymous) — album access still required') + '</span>' +
      '</label>' +
      '<fieldset class="media-light-table-roles-list"><legend>' + Drupal.t('Allowed roles') + '</legend>' +
      (rolesHtml || '<p>' + Drupal.t('No roles available.') + '</p>') +
      '</fieldset>' +
      '<div class="media-light-table-roles-actions">' +
      '<button type="button" class="button button--primary media-light-table-roles-save">' + Drupal.t('Save') + '</button>' +
      '<button type="button" class="button media-light-table-roles-cancel">' + Drupal.t('Cancel') + '</button>' +
      '</div>' +
      '<div class="media-light-table-roles-status" aria-live="polite"></div>' +
      '</div>';

    document.body.appendChild(dialog);

    function close() {
      dialog.remove();
      button.focus();
    }

    dialog.querySelector('.media-light-table-roles-backdrop').addEventListener('click', close);
    dialog.querySelector('.media-light-table-roles-cancel').addEventListener('click', close);
    dialog.addEventListener('keydown', function (e) {
      if (e.key === 'Escape') {
        close();
      }
    });

    dialog.querySelector('.media-light-table-roles-save').addEventListener('click', function () {
      var saveBtn = dialog.querySelector('.media-light-table-roles-save');
      var status = dialog.querySelector('.media-light-table-roles-status');
      saveBtn.setAttribute('disabled', 'disabled');
      status.textContent = Drupal.t('Saving…');

      var formData = new FormData();
      formData.append('album_id', data.album_id);
      dialog.querySelectorAll('input[name="allowed_roles"]:checked').forEach(function (cb) {
        formData.append('allowed_roles[]', cb.value);
      });
      var galleryCb = dialog.querySelector('input[name="in_album_gallery"]');
      formData.append('in_album_gallery', galleryCb && galleryCb.checked ? '1' : '0');
      var publicCb = dialog.querySelector('input[name="visu_public"]');
      formData.append('visu_public', publicCb && publicCb.checked ? '1' : '0');

      fetch('/media-light-table/media-access/' + data.media_id, {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'X-Requested-With': 'XMLHttpRequest' },
        body: new URLSearchParams(formData),
      })
        .then(function (response) {
          if (!response.ok) {
            throw new Error('HTTP ' + response.status);
          }
          return response.json();
        })
        .then(function (result) {
          if (result && result.success) {
            updateBadge(button, result);
            close();
          }
          else {
            status.textContent = (result && result.message) || Drupal.t('Save failed.');
            saveBtn.removeAttribute('disabled');
          }
        })
        .catch(function () {
          status.textContent = Drupal.t('Save failed.');
          saveBtn.removeAttribute('disabled');
        });
    });

    var firstCheckbox = dialog.querySelector('input[type="checkbox"]');
    if (firstCheckbox) {
      firstCheckbox.focus();
    }
  }

  function updateBadge(button, result) {
    var roles = result.allowed_roles || [];
    var isPublic = !!result.visu_public;
    var hasRestriction = !isPublic && (roles.length > 0 || result.in_album_gallery === false);
    button.classList.toggle('has-restriction', !!hasRestriction);
    button.classList.toggle('is-public', isPublic);
    var badge = button.querySelector('.media-light-table-roles-badge');
    if (isPublic || hasRestriction) {
      if (!badge) {
        badge = document.createElement('span');
        badge.className = 'media-light-table-roles-badge';
        button.appendChild(badge);
      }
      badge.textContent = isPublic ? 'P' : (roles.length > 0 ? String(roles.length) : '!');
      badge.setAttribute('title', isPublic ? Drupal.t('Public in this album') : Drupal.t('Restricted in this album'));
    }
    else if (badge) {
      badge.remove();
    }
    // Sync gallery toggle state if present on the same item.
    var item = button.closest('.media-item, .draggable-flexgrid__item');
    if (item) {
      var toggle = item.querySelector('.media-light-table-gallery-toggle');
      if (toggle && typeof result.in_album_gallery !== 'undefined' && result.in_album_gallery !== null) {
        toggle.setAttribute('data-in-gallery', result.in_album_gallery ? '1' : '0');
        toggle.setAttribute('aria-pressed', result.in_album_gallery ? 'true' : 'false');
        toggle.classList.toggle('is-off', !result.in_album_gallery);
      }
    }
  }

  Drupal.behaviors.mediaLightTableRoles = {
    attach: function (context) {
      once('media-light-table-roles', '.media-light-table-roles-trigger', context).forEach(function (button) {
        // Capture phase : intercepter avant le gestionnaire de sélection
        // du média (attaché sur l'item parent en phase bubble).
        button.addEventListener('click', function (e) {
          e.preventDefault();
          e.stopPropagation();
          if (e.stopImmediatePropagation) {
            e.stopImmediatePropagation();
          }
          openModal(button);
        }, true);
        button.addEventListener('keydown', function (e) {
          if (e.key === 'Enter' || e.key === ' ') {
            e.preventDefault();
            e.stopPropagation();
            openModal(button);
          }
        });
      });
    },
  };
})(Drupal, once);
