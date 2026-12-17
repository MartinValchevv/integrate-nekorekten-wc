/* global jQuery, inwcAdmin, Swal */
/**
 * Integrate nekorekten.com for WooCommerce - admin scripts.
 *
 * Uses only jQuery APIs that work with jQuery 3.x and 4.x (no event shorthands, $.trim, $.isArray, ...).
 */
jQuery(function ($) {
    'use strict';

    var i18n = inwcAdmin.i18n;

    /**
     * Small helpers
     */
    function toast(icon, text) {
        if (typeof Swal === 'undefined') {
            window.alert(text);
            return;
        }
        Swal.fire({
            text: text,
            icon: icon,
            position: icon === 'success' ? 'top-end' : 'center',
            showConfirmButton: icon !== 'success',
            timer: icon === 'success' ? 4000 : undefined
        });
    }

    function errorMessage(response) {
        if (response && response.data && response.data.message) {
            return response.data.message;
        }
        return i18n.requestFailed;
    }

    function setBusy($button, busy, label) {
        if (busy) {
            $button.data('inwc-label', $button.html());
            $button.prop('disabled', true).attr('aria-busy', 'true').addClass('inwc-is-busy');
            if (label) {
                $button.text(label);
            }
        } else {
            $button.prop('disabled', false).removeAttr('aria-busy').removeClass('inwc-is-busy');
            if ($button.data('inwc-label')) {
                $button.html($button.data('inwc-label'));
            }
        }
    }

    /* ------------------------------------------------------------------
     * Settings page
     * ------------------------------------------------------------------ */

    /** @since 2.0 show / hide the API key */
    $(document).on('click', '.inwc-toggle-key', function () {
        var $field = $('#inwc_settings_API_key');
        var show = $field.attr('type') === 'password';
        $field.attr('type', show ? 'text' : 'password');
        $(this).text(show ? i18n.hide : i18n.show).attr('aria-pressed', show ? 'true' : 'false');
    });

    /** @since 2.0 test the API key */
    $(document).on('click', '#inwc-test-connection', function () {
        var $button = $(this);
        var $result = $('#inwc-test-result');

        setBusy($button, true, i18n.testing);
        $result.prop('hidden', true).removeClass('is-success is-error').empty();

        $.ajax({
            url: inwcAdmin.ajaxUrl,
            type: 'POST',
            dataType: 'json',
            data: {
                action: 'inwc_test_connection',
                nonce: inwcAdmin.testNonce,
                apiKey: String($('#inwc_settings_API_key').val() || '').trim()
            }
        }).done(function (response) {
            var ok = response && response.success;
            var $text = $('<p>').text(ok ? response.data.message : errorMessage(response));
            $result.addClass(ok ? 'is-success' : 'is-error').append($text);

            if (ok && Array.isArray(response.data.details) && response.data.details.length) {
                var $list = $('<ul>');
                response.data.details.forEach(function (line) {
                    $list.append($('<li>').text(line));
                });
                $result.append($list);
            }
        }).fail(function (xhr) {
            $result.addClass('is-error').append($('<p>').text(errorMessage(xhr.responseJSON)));
        }).always(function () {
            $result.prop('hidden', false);
            setBusy($button, false);
        });
    });

    /** @since 1.1 copy the server IP */
    $(document).on('click', '.inwc-copy-ip', function () {
        var $button = $(this);
        var text = String($button.data('copy') || '');

        function copied() {
            var $label = $button.find('.inwc-copy-ip__text');
            var original = $label.data('original') || $label.text();
            $label.data('original', original).text(i18n.ip_copied);
            $button.addClass('is-copied');
            window.setTimeout(function () {
                $label.text(original);
                $button.removeClass('is-copied');
            }, 1500);
        }

        function fallback() {
            var $temp = $('<textarea readonly>').val(text).css({position: 'fixed', top: '-1000px'});
            $('body').append($temp);
            $temp.trigger('select');
            var ok = false;
            try {
                ok = document.execCommand('copy');
            } catch (e) {
                ok = false;
            }
            $temp.remove();
            if (ok) {
                copied();
            } else {
                window.alert(i18n.copyFailed);
            }
        }

        if (navigator.clipboard && window.isSecureContext) {
            navigator.clipboard.writeText(text).then(copied, fallback);
        } else {
            fallback();
        }
    });

    /* ------------------------------------------------------------------
     * Dialogs (shared): open, close, ESC, focus trap
     * ------------------------------------------------------------------ */

    var lastFocus = null;

    function focusable($modal) {
        return $modal.find('button, [href], input:not([type="hidden"]):not(.screen-reader-text), textarea, select, [tabindex]:not([tabindex="-1"])')
            .filter(':visible:not(:disabled)');
    }

    function openModal($modal, focusSelector) {
        lastFocus = document.activeElement;
        $modal.appendTo('body').prop('hidden', false).addClass('is-open');
        $('body').addClass('inwc-modal-open');
        window.setTimeout(function () {
            $modal.find(focusSelector).first().trigger('focus');
        }, 50);
    }

    function closeModal($modal) {
        $modal.removeClass('is-open').prop('hidden', true);
        if (!$('.inwc-modal.is-open').length) {
            $('body').removeClass('inwc-modal-open');
        }
        if (lastFocus) {
            $(lastFocus).trigger('focus');
        }
    }

    $(document).on('click', '.inwc-modal [data-inwc-close]', function (e) {
        e.preventDefault();
        closeModal($(this).closest('.inwc-modal'));
    });

    $(document).on('keydown', '.inwc-modal', function (e) {
        var $modal = $(this);
        if (e.key === 'Escape') {
            // Let the country list close first.
            if ($modal.find('.iti__country-list:not(.iti__hide)').length || $('.iti--container').length) {
                return;
            }
            e.preventDefault();
            closeModal($modal);
            return;
        }
        if (e.key === 'Tab') {
            var $items = focusable($modal);
            if (!$items.length) {
                return;
            }
            var first = $items[0];
            var last = $items[$items.length - 1];
            if (e.shiftKey && document.activeElement === first) {
                e.preventDefault();
                last.focus();
            } else if (!e.shiftKey && document.activeElement === last) {
                e.preventDefault();
                first.focus();
            }
        }
    });

    /* ------------------------------------------------------------------
     * Sent reports: edit and delete (order screen and Reports page)
     * ------------------------------------------------------------------ */

    var $editModal = $('#inwc-edit-modal');
    var $editing = null;

    function reportTarget($item) {
        return {
            nonce: inwcAdmin.reportNonce,
            orderId: $item.data('order-id'),
            reportId: $item.data('report-id')
        };
    }

    $(document).on('click', '.inwc-edit-report', function () {
        $editing = $(this).closest('[data-report-id]');
        // The shown text is HTML with <br>; read it back as plain text.
        var text = $editing.find('.inwc-sent-item__text').first().html() || '';
        text = $('<div>').html(text.replace(/<br\s*\/?>\n?/gi, '\n')).text();
        $('#inwc-edit-text').val(text.trim());
        openModal($editModal, '#inwc-edit-text');
    });

    $(document).on('submit', '#inwc-edit-form', function (e) {
        e.preventDefault();
        if (!$editing) {
            return;
        }
        var $text = $('#inwc-edit-text');
        var text = String($text.val() || '').trim();
        if (text === '') {
            $text.addClass('inwc-field-error').trigger('focus');
            return;
        }
        $text.removeClass('inwc-field-error');

        var $submit = $('#inwc-edit-submit');
        setBusy($submit, true, i18n.saving);

        $.ajax({
            url: inwcAdmin.ajaxUrl,
            type: 'POST',
            dataType: 'json',
            data: $.extend({action: 'inwc_update_report', text: text}, reportTarget($editing))
        }).done(function (response) {
            if (response && response.success) {
                $editing.find('.inwc-sent-item__text').first().text(response.data.text)
                    .html(function (i, html) { return html.replace(/\n/g, '<br>'); });
                closeModal($editModal);
                toast('success', response.data.message);
            } else {
                toast('error', errorMessage(response));
            }
        }).fail(function (xhr) {
            toast('error', errorMessage(xhr.responseJSON));
        }).always(function () {
            setBusy($submit, false);
        });
    });

    $(document).on('click', '.inwc-delete-report', function () {
        var $item = $(this).closest('[data-report-id]');

        var confirmed = (typeof Swal === 'undefined')
            ? $.Deferred().resolve({isConfirmed: window.confirm(i18n.confirmDelete)}).promise()
            : Swal.fire({
                text: i18n.confirmDelete,
                icon: 'warning',
                showCancelButton: true,
                confirmButtonText: i18n.deleteButton,
                cancelButtonText: i18n.cancelButton,
                confirmButtonColor: '#d63638',
                focusCancel: true
            });

        $.when(confirmed).then(function (result) {
            if (!result || !result.isConfirmed) {
                return;
            }
            $item.addClass('is-loading');
            $.ajax({
                url: inwcAdmin.ajaxUrl,
                type: 'POST',
                dataType: 'json',
                data: $.extend({action: 'inwc_delete_report'}, reportTarget($item))
            }).done(function (response) {
                if (response && response.success) {
                    toast('success', response.data.message);
                    var $list = $item.closest('.inwc-sent');
                    var $tbody = $item.closest('tbody');
                    $('[data-inwc-count="sent"]').each(function () {
                        var count = parseInt($(this).text().replace(/\D/g, ''), 10);
                        if (count > 0) {
                            $(this).text(count - 1);
                        }
                    });
                    $item.closest('li, tr').fadeOut(200, function () {
                        $(this).remove();
                        if ($list.length && !$list.find('.inwc-sent-item').length) {
                            $list.remove();
                        }
                        // Reports page: show the empty state once the last row is gone.
                        if ($tbody.length && !$tbody.find('tr').length) {
                            window.location.reload();
                        }
                    });
                } else {
                    $item.removeClass('is-loading');
                    toast('error', errorMessage(response));
                }
            }).fail(function (xhr) {
                $item.removeClass('is-loading');
                toast('error', errorMessage(xhr.responseJSON));
            });
        });
    });

    /* ------------------------------------------------------------------
     * Photo viewer: report photos from nekorekten.com
     * ------------------------------------------------------------------ */

    var $viewer = null;
    var viewerItems = $();
    var viewerIndex = 0;
    var viewerReturn = null;

    function viewerButton(className, icon, label) {
        var $button = $('<button type="button" />').addClass(className);
        $('<span class="dashicons" aria-hidden="true" />').addClass(icon).appendTo($button);
        $('<span class="screen-reader-text" />').text(label).appendTo($button);
        return $button;
    }

    function buildViewer() {
        $viewer = $('<div class="inwc-lightbox" role="dialog" aria-modal="true" hidden />').attr('aria-label', i18n.photoViewer);
        var $figure = $('<figure class="inwc-lightbox__figure"><img alt="" /><figcaption aria-live="polite"></figcaption></figure>');
        $viewer.append(
            viewerButton('inwc-lightbox__close', 'dashicons-no-alt', i18n.closeViewer),
            viewerButton('inwc-lightbox__nav inwc-lightbox__prev', 'dashicons-arrow-left-alt2', i18n.prevPhoto),
            $figure,
            viewerButton('inwc-lightbox__nav inwc-lightbox__next', 'dashicons-arrow-right-alt2', i18n.nextPhoto)
        ).appendTo(document.body);

        $viewer.on('click', function (event) {
            if (event.target === this || $(event.target).is('.inwc-lightbox__figure')) {
                closeViewer();
            }
        });
        $viewer.on('click', '.inwc-lightbox__close', closeViewer);
        $viewer.on('click', '.inwc-lightbox__prev', function () { showPhoto(viewerIndex - 1); });
        $viewer.on('click', '.inwc-lightbox__next', function () { showPhoto(viewerIndex + 1); });
    }

    function showPhoto(index) {
        var count = viewerItems.length;
        viewerIndex = (index + count) % count;
        var $link = viewerItems.eq(viewerIndex);
        $viewer.find('img').attr({src: $link.attr('href'), alt: $link.find('img').attr('alt') || ''});
        $viewer.find('figcaption').text(count > 1 ? i18n.photoOf.replace('%1$d', viewerIndex + 1).replace('%2$d', count) : '');
        $viewer.find('.inwc-lightbox__nav').prop('hidden', count < 2);
    }

    function openViewer($link) {
        if (!$viewer) {
            buildViewer();
        }
        viewerItems = $link.closest('.inwc-photos').find('.inwc-photo').filter(function () {
            return !$(this).closest('li').prop('hidden');
        });
        viewerReturn = $link[0];
        showPhoto(Math.max(0, viewerItems.index($link)));
        $viewer.prop('hidden', false);
        $('body').addClass('inwc-lightbox-open');
        $viewer.find('.inwc-lightbox__close').trigger('focus');
    }

    function closeViewer() {
        if (!$viewer || $viewer.prop('hidden')) {
            return;
        }
        $viewer.prop('hidden', true).find('img').attr('src', '');
        $('body').removeClass('inwc-lightbox-open');
        if (viewerReturn) {
            viewerReturn.focus();
        }
    }

    $(document).on('click', '.inwc-photo', function (event) {
        event.preventDefault();
        openViewer($(this));
    });

    document.addEventListener('keydown', function (event) {
        if (!$viewer || $viewer.prop('hidden')) {
            return;
        }
        if (event.key === 'Escape') {
            event.preventDefault();
            event.stopImmediatePropagation();
            closeViewer();
        } else if (event.key === 'ArrowLeft' && viewerItems.length > 1) {
            showPhoto(viewerIndex - 1);
        } else if (event.key === 'ArrowRight' && viewerItems.length > 1) {
            showPhoto(viewerIndex + 1);
        } else if (event.key === 'Tab') {
            var $buttons = $viewer.find('button:visible');
            var first = $buttons.first()[0];
            var last = $buttons.last()[0];
            if (event.shiftKey && document.activeElement === first) {
                event.preventDefault();
                last.focus();
            } else if (!event.shiftKey && document.activeElement === last) {
                event.preventDefault();
                first.focus();
            }
        }
    }, true);

    // Hide a thumbnail whose file could not be loaded.
    document.addEventListener('error', function (event) {
        var img = event.target;
        if (img && img.tagName === 'IMG' && $(img).closest('.inwc-photos').length) {
            $(img).closest('li').prop('hidden', true);
        }
    }, true);

    /* ------------------------------------------------------------------
     * Order screen: results
     * ------------------------------------------------------------------ */

    var $meta = $('.inwc-meta');
    if (!$meta.length) {
        return;
    }

    /** @since 2.0 check the customer again */
    $(document).on('click', '.inwc-refresh', function () {
        var $button = $(this);
        var $results = $meta.find('.inwc-meta__results');

        setBusy($button, true);
        $results.attr('aria-busy', 'true').addClass('is-loading');

        $.ajax({
            url: inwcAdmin.ajaxUrl,
            type: 'POST',
            dataType: 'json',
            data: {
                action: 'inwc_refresh_signals',
                nonce: $meta.data('refresh-nonce'),
                orderId: $meta.data('order-id')
            }
        }).done(function (response) {
            if (response && response.success) {
                $results.html(response.data.html);
            } else {
                toast('error', errorMessage(response));
                setBusy($button, false);
            }
        }).fail(function (xhr) {
            toast('error', errorMessage(xhr.responseJSON));
            setBusy($button, false);
        }).always(function () {
            $results.removeAttr('aria-busy').removeClass('is-loading');
        });
    });

    /* ------------------------------------------------------------------
     * Order screen: report dialog
     * ------------------------------------------------------------------ */

    var $modal = $('#inwc-report-modal');
    var $form = $('#inwc-report-form');
    var $phone = $('#inwc-phone');
    var iti = null;

    /** @since 1.0 country code picker for the phone field */
    if ($.fn.intlTelInput && $phone.length) {
        $phone.intlTelInput({
            separateDialCode: true,
            initialCountry: 'bg',
            preferredCountries: ['bg', 'ro', 'gr', 'de', 'gb', 'us'],
            nationalMode: true,
            dropdownContainer: document.body,
            autoPlaceholder: 'aggressive'
        });
        // The jQuery build keeps the instance in jQuery data.
        iti = $.data($phone[0], 'plugin_intlTelInput') || null;
    }

    $(document).on('click', '.inwc-open-report', function (e) {
        e.preventDefault();
        openModal($modal, '#inwc-description');
    });

    /** @since 2.0 quick reasons: click adds the text, a second click removes it */
    function syncReasons() {
        var value = String($('#inwc-description').val() || '');
        $modal.find('.inwc-reason').each(function () {
            var used = value.indexOf(String($(this).data('text') || '')) !== -1;
            $(this).toggleClass('is-used', used).attr('aria-pressed', used ? 'true' : 'false');
        });
    }

    $modal.on('click', '.inwc-reason', function () {
        var $desc = $('#inwc-description');
        var value = String($desc.val() || '');
        var text = String($(this).data('text') || '');

        if (value.indexOf(text) !== -1) {
            // Remove the reason (and the line break it added).
            value = value.split(text).join('').replace(/\n{2,}/g, '\n').trim();
        } else {
            value = value.trim() === '' ? text : value.trim() + '\n' + text;
        }

        $desc.val(value);
        syncReasons();
        clearError($desc);
        $desc.trigger('focus');
    });

    $modal.on('input', '#inwc-description', syncReasons);

    /** @since 2.0 photos */
    var photos = [];

    function sprintf(text, value) {
        return String(text).replace('%d', value).replace('%s', value);
    }

    function renderThumbs() {
        var $list = $modal.find('.inwc-thumbs').empty();
        photos.forEach(function (file, index) {
            var url = window.URL.createObjectURL(file);
            var $img = $('<img alt="">').attr('src', url).on('load', function () {
                window.URL.revokeObjectURL(url);
            });
            var $remove = $('<button type="button" class="inwc-thumb__remove">')
                .attr('aria-label', i18n.removePhoto + ': ' + file.name)
                .append('<span class="dashicons dashicons-no-alt" aria-hidden="true"></span>')
                .on('click', function () {
                    photos.splice(index, 1);
                    renderThumbs();
                });
            $list.append($('<li class="inwc-thumb">').attr('title', file.name).append($img, $remove));
        });
    }

    function addPhotos(files) {
        var problems = [];
        Array.prototype.forEach.call(files, function (file) {
            if (['image/jpeg', 'image/png', 'image/webp'].indexOf(file.type) === -1) {
                problems.push(sprintf(i18n.imageWrongType, file.name));
            } else if (file.size > inwcAdmin.maxBytes) {
                problems.push(sprintf(i18n.imageTooBig, file.name));
            } else if (photos.length >= inwcAdmin.maxImages) {
                problems.push(sprintf(i18n.tooManyImages, inwcAdmin.maxImages));
            } else {
                photos.push(file);
            }
        });
        renderThumbs();
        if (problems.length) {
            toast('error', problems.filter(function (v, i, a) { return a.indexOf(v) === i; }).join('\n'));
        }
    }

    $('#inwc-photos').on('change', function () {
        addPhotos(this.files);
        this.value = '';
    });

    $modal.on('dragover dragenter', '.inwc-dropzone', function (e) {
        e.preventDefault();
        $(this).addClass('is-dragover');
    }).on('dragleave drop', '.inwc-dropzone', function (e) {
        e.preventDefault();
        $(this).removeClass('is-dragover');
        if (e.type === 'drop' && e.originalEvent.dataTransfer) {
            addPhotos(e.originalEvent.dataTransfer.files);
        }
    });

    /** Field errors */
    function clearError($field) {
        $field.removeClass('inwc-field-error').removeAttr('aria-invalid aria-describedby');
        $field.closest('.inwc-field').find('.inwc-error-text').remove();
    }

    function showError($field, message) {
        clearError($field);
        var id = ($field.attr('id') || 'inwc-field') + '-error';
        $field.addClass('inwc-field-error').attr({'aria-invalid': 'true', 'aria-describedby': id});
        $field.closest('.inwc-field').append($('<p class="inwc-error-text">').attr('id', id).text(message));
    }

    $form.on('input change', 'input, textarea', function () {
        clearError($(this));
    });

    function phoneValue() {
        var raw = String($phone.val() || '').trim();
        if (raw === '') {
            return '';
        }
        if (iti && window.intlTelInputUtils) {
            return String(iti.getNumber() || '').replace(/^\+/, '');
        }
        return raw.replace(/[^\d]/g, '');
    }

    function validate() {
        var valid = true;
        var $fb = $('#inwc-facebook-url');
        var $site = $('#inwc-website-url');
        var $desc = $('#inwc-description');
        var fb = String($fb.val() || '').trim();
        var site = String($site.val() || '').trim();
        var email = String($('#inwc-email').val() || '').trim();

        $form.find('.inwc-field-error').each(function () {
            clearError($(this));
        });
        $form.find('.inwc-form-error').remove();

        if (fb !== '' && !/^https:\/\/([a-z0-9-]+\.)?facebook\.com\//i.test(fb)) {
            showError($fb, i18n.validateFB_URL);
            valid = false;
        }

        if (site !== '' && !/^https?:\/\/[^\s]+\.[^\s]+/i.test(site)) {
            showError($site, i18n.validateWebsite_URL);
            valid = false;
        }

        if (String($phone.val() || '').trim() !== '' && iti && window.intlTelInputUtils && !iti.isValidNumber()) {
            showError($phone, i18n.validatePhone);
            valid = false;
        }

        if (String($desc.val() || '').trim() === '') {
            showError($desc, i18n.required);
            valid = false;
        }

        if (valid && fb === '' && site === '' && email === '' && phoneValue() === '') {
            $form.find('.inwc-modal__footer').before($('<p class="inwc-form-error" role="alert">').text(i18n.needContact));
            valid = false;
        }

        if (!valid) {
            $form.find('.inwc-field-error').first().trigger('focus');
        }
        return valid;
    }

    /** @since 1.8 send the report */
    $form.on('submit', function (e) {
        e.preventDefault();

        if (!validate()) {
            return;
        }

        var data = new window.FormData();
        var fields = {
            action: 'inwc_form_submission_signal',
            nonce: $('#inwc_submission_nonce').val(),
            orderId: $form.find('[name="order_id"]').val(),
            firstName: $('#inwc-first-name').val(),
            lastName: $('#inwc-last-name').val(),
            phone: phoneValue(),
            email: $('#inwc-email').val(),
            websiteUrl: $('#inwc-website-url').val(),
            facebookUrl: $('#inwc-facebook-url').val(),
            description: $('#inwc-description').val()
        };
        Object.keys(fields).forEach(function (key) {
            data.append(key, fields[key] == null ? '' : fields[key]);
        });
        photos.forEach(function (file) {
            data.append('photos[]', file, file.name);
        });

        var $submit = $('#inwc-report-submit');
        setBusy($submit, true, i18n.sending);

        $.ajax({
            url: inwcAdmin.ajaxUrl,
            type: 'POST',
            dataType: 'json',
            data: data,
            processData: false,
            contentType: false
        }).done(function (response) {
            if (response && response.success) {
                closeModal($modal);
                $('#inwc-description').val('');
                syncReasons();
                photos = [];
                renderThumbs();
                toast('success', response.data.message);
                // Show the new report in the results.
                $meta.find('.inwc-refresh').first().trigger('click');
            } else {
                toast('error', errorMessage(response));
            }
        }).fail(function (xhr) {
            toast('error', errorMessage(xhr.responseJSON));
        }).always(function () {
            setBusy($submit, false);
        });
    });
});
