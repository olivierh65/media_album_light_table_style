/**
 * @file
 * Direct upload of files/folders into an album from the light table.
 *
 * The Dropzone mechanics (chunking, recursive folder drops, duplicate
 * pre-check, status marking) come from the shared
 * media_album_av_common/media_upload_dropzone library — the same code
 * path as the Media Drop deposit page. This behavior only adds the
 * album-specific parts: one dropzone per album group, common attributes
 * (taxonomy fields accept existing terms via autocomplete or free-text
 * new values, resolved server-side), and page reload on completion so
 * new media appear in their event/moment groups.
 */

(function (Drupal, drupalSettings, once) {
  "use strict";

  Drupal.behaviors.mediaLightTableUpload = {
    attach: function (context) {
      var settings = drupalSettings.mediaLightTableUpload || {};
      var shared = Drupal.MediaUploadDropzone;
      if (typeof Dropzone === "undefined" || !shared) {
        return;
      }
      Dropzone.autoDiscover = false;

      once("media-light-table-upload", ".media-light-table-upload", context).forEach(function (container) {
        var $container = window.jQuery(container);
        var $attributes = $container.find(".media-light-table-upload-attributes");
        var zone = container.querySelector(".media-light-table-dropzone");
        var albumId = container.getAttribute("data-album-id");

        // The upload block is a collapsed <details> by default: when
        // files are dragged over it, open it so the dropzone becomes
        // visible and can receive the drop.
        var uploadDetails = container.querySelector("details.media-light-table-upload-attributes");
        if (uploadDetails) {
          container.addEventListener("dragenter", function (event) {
            var types = (event.dataTransfer && event.dataTransfer.types) || [];
            if (Array.prototype.indexOf.call(types, "Files") !== -1) {
              uploadDetails.open = true;
            }
          });
        }

        function attr(name) {
          var el = $attributes.find('[name="' + name + '"]')[0];
          if (!el) {
            return "";
          }
          if (el.type === "checkbox") {
            return el.checked && !el.disabled ? "1" : "0";
          }
          return el.value || "";
        }

        function preserveHierarchy() {
          return attr("preserve_hierarchy") === "1";
        }

        // Grouped step-2 widgets (shared form): read every widget value
        // from the attributes form rendered in the upload block.
        function groupedValues() {
          var values = {};
          $container
            .find(".media-light-table-upload-attributes-form input, .media-light-table-upload-attributes-form textarea, .media-light-table-upload-attributes-form select")
            .each(function () {
              if (!this.name || this.name.indexOf("form_") === 0) {
                return;
              }
              values[this.name] =
                this.type === "checkbox" ? (this.checked ? "1" : "0") : this.value;
            });
          return values;
        }

        // Taxonomy attribute from a grouped widget value: an autocomplete
        // pick arrives as "Label (tid)" (core widget) or free text for a
        // new term (server resolves/creates when autocreate allows).
        function taxonomy(raw) {
          var tid = "";
          var label = raw || "";
          var m = label.match(/^(\d+)\|/);
          if (m) {
            tid = m[1];
            label = label.slice(m[0].length);
          } else if ((m = label.match(/\((\d+)\)\s*$/))) {
            tid = m[1];
            label = label.slice(0, m.index).trim();
          }
          return { tid: tid, label: label };
        }

        // Same full Dropzone factory as the Media Drop deposit page
        // (animated previews, progress, retry/abort, folder drops).
        var dropzone = shared.createFullDropzone(zone, {
          url: container.getAttribute("data-upload-url"),
          maxFileSize: settings.max_file_size || 250,
          maxPhotoSize: settings.max_photo_size || 50,
          maxVideoSize: settings.max_video_size || 250,
          acceptedFiles: settings.accepted_files || "image/*,video/*",
          chunkSize: settings.chunk_size,
          duplicateCheckUrl: container.getAttribute("data-check-url"),
          duplicateData: function (file) {
            return {
              filename: file.name,
              file_size: file.size,
              preserve_hierarchy: preserveHierarchy() ? "1" : "0",
              relative_path: preserveHierarchy() ? shared.getRelativePath(file) : "",
            };
          },
          $rootContainer: $container,
          dropzoneContainerSelector: ".media-light-table-dropzone",
          showClearButton: true,
          progressUrl: container.getAttribute("data-progress-url"),
          // Album-specific status texts: Uploading… → To album… (server
          // processing) → To album (inserted). Depot keeps "Transferred".
          successText: Drupal.t("To album"),
          processingText: Drupal.t("To album…"),

          onSending: function (file, xhr, formData) {
            // Common attributes travel with every file of the batch.
            formData.append("album_id", albumId);
            // Grouped step-2 widget values (taxonomy, title, description…).
            var grouped = groupedValues();
            Object.keys(grouped).forEach(function (fieldName) {
              formData.append("grouped[" + fieldName + "]", grouped[fieldName]);
            });

            // BC *_tid/*_label params parsed from the grouped widgets.
            [
              ["event", "field_media_album_av_event"],
              ["moment", "field_media_album_av_moment"],
              ["author", "field_media_album_av_author"],
            ].forEach(function (pair) {
              var taxo = taxonomy(grouped[pair[1]] || "");
              formData.append(pair[0] + "_tid", taxo.tid);
              formData.append(pair[0] + "_label", taxo.label);
            });

            formData.append("preserve_hierarchy", preserveHierarchy() ? "1" : "0");
            formData.append("relative_path", preserveHierarchy() ? shared.getRelativePath(file) : "");
            formData.append("unpublish_album", attr("unpublish_album"));
            formData.append("compute_phash", attr("compute_phash"));
            return true;
          },

          onFolderCollected: function (files) {
            if (typeof Drupal.announce === "function") {
              Drupal.announce(
                Drupal.t("@count file(s) added from the folder.", { "@count": files.length })
              );
            }
          },

          onQueueComplete: function (dz) {
            var success = 0;
            var errors = 0;
            dz.files.forEach(function (f) {
              if (f.uploadStatus === "success") {
                success++;
              } else if (f.uploadStatus === "error") {
                errors++;
              }
            });
            var statusEl = container.querySelector(".media-light-table-upload-status");
            if (statusEl) {
              statusEl.textContent = Drupal.t("@success added, @errors error(s). Reloading…", {
                "@success": success,
                "@errors": errors,
              });
            }
            if (success > 0) {
              // Reload so the new media appear in their event/moment
              // groups (the album filter lives in the URL and survives).
              setTimeout(function () {
                window.location.reload();
              }, 1200);
            }
          },
        });

        // File-browser selection: zone click is handled by Dropzone; the
        // folder button opens a webkitdirectory picker whose files keep
        // their relative paths.
        var folderInput = container.querySelector(".media-light-table-upload-folder-input");
        $container.find(".media-light-table-upload-folder").on("click", function (e) {
          e.preventDefault();
          if (folderInput) {
            folderInput.click();
          }
        });
        if (folderInput) {
          folderInput.addEventListener("change", function () {
            Array.prototype.forEach.call(folderInput.files, function (file) {
              shared.markRelativePath(file);
              dropzone.addFile(file);
            });
            folderInput.value = "";
          });
        }
        $container.find(".media-light-table-upload-files").on("click", function (e) {
          e.preventDefault();
          zone.click();
        });

        // "Organise then release": publish an album left unpublished.
        $container.find(".media-light-table-publish-album").on("click", function (e) {
          e.preventDefault();
          window
            .jQuery.ajax({
              url: "/media-light-table/album-publish/" + albumId,
              type: "POST",
              dataType: "json",
              data: { published: "1" },
              headers: { "X-Requested-With": "XMLHttpRequest" },
            })
            .done(function (response) {
              if (response.success) {
                window.location.reload();
              }
            });
        });
      });
    },
  };
})(Drupal, drupalSettings, once);
