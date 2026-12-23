/* global EVDA, wp, ajaxurl */
(function ($) {
    'use strict';

    // Translations (1.7.0). Every user-facing string goes through wp.i18n.
    var __      = wp.i18n.__;
    var _n      = wp.i18n._n;
    var sprintf = wp.i18n.sprintf;

    // Escape a value before placing it inside HTML built as a string.
    // Default "Valid until" date for a letter type: site's today + the type's validity days.
    // Returns '' when the type has no validity period (no expiry).
    function evdaDefaultValidUntil( type ) {
        var days = ( EVDA.validity && EVDA.validity[ type ] ) ? parseInt( EVDA.validity[ type ], 10 ) : 0;
        if ( ! days || days <= 0 ) return '';
        var p = String( EVDA.today || '' ).split( '-' );
        var d = p.length === 3 ? new Date( Date.UTC( +p[0], +p[1] - 1, +p[2] ) ) : new Date();
        d.setUTCDate( d.getUTCDate() + days );
        return d.toISOString().split( 'T' )[0];
    }

    function evdaEsc( value ) {
        return String( value === null || value === undefined ? '' : value )
            .replace( /&/g, '&amp;' )
            .replace( /</g, '&lt;' )
            .replace( />/g, '&gt;' )
            .replace( /"/g, '&quot;' )
            .replace( /'/g, '&#039;' );
    }

    // Show a list of plain-text lines inside an element (no HTML is interpreted).
    function evdaShowLines( $el, lines ) {
        $el.empty();
        $.each( lines, function ( i, line ) {
            if ( i > 0 ) { $el.append( document.createElement( 'br' ) ); }
            $el.append( document.createTextNode( line ) );
        } );
    }

    // =========================================================================
    // Tab navigation (Settings + Employee form pages)
    // =========================================================================
    $(document).on('click', '.ev-tab', function () {
        $('.ev-tab').removeClass('active');
        $('.ev-tab-panel').removeClass('active');
        $(this).addClass('active');
        $('#tab-' + $(this).data('tab')).addClass('active');
    });

    // Settings > General, "People are called" (2.2.0): own words only for "Other".
    $(document).on('change', '#evda-people-preset', function () {
        $('#evda-people-custom').toggleClass( 'evda-hidden', 'custom' !== this.value );
    });

    // =========================================================================
    // Media uploader - Photo URL field
    // =========================================================================
    $(document).on('click', '#ev-upload-photo', function (e) {
        e.preventDefault();
        var frame = wp.media({ title: __( 'Select Employee Photo', 'employee-verification-document-authentication' ), button: { text: __( 'Use this photo', 'employee-verification-document-authentication' ) }, multiple: false });
        frame.on('select', function () {
            var att = frame.state().get('selection').first().toJSON();
            $('#ev-photo-url').val(att.url);
        });
        frame.open();
    });

    $(document).on('click', '#ev-upload-logo', function (e) {
        e.preventDefault();
        var frame = wp.media({ title: __( 'Select Company Logo', 'employee-verification-document-authentication' ), button: { text: __( 'Use this logo', 'employee-verification-document-authentication' ) }, multiple: false });
        frame.on('select', function () {
            var att = frame.state().get('selection').first().toJSON();
            $('#ev-settings-logo-id').val(att.id);
            $('#ev-logo-preview').remove();
            $('#ev-upload-logo').after( $( '<img id="ev-logo-preview" style="max-height:60px;max-width:220px;display:block;margin-top:8px;" alt="">' ).attr( 'src', att.url ) );
        });
        frame.open();
    });

    // =========================================================================
    // Status select - toggle intern / former-employee date rows
    // =========================================================================
    function evToggleStatusFields() {
        var v = $('#ev-status-select').val();
        $('.ev-row-intern').toggle(v === 'Intern');
        $('.ev-row-former').toggle(v === 'Former Employee');
    }
    $(document).on('change', '#ev-status-select', evToggleStatusFields);
    evToggleStatusFields();

    // =========================================================================
    // Save employee form via AJAX
    // =========================================================================
    $(document).on('submit', '#ev-employee-form', function (e) {
        e.preventDefault();
        var $form   = $(this);
        var $result = $('#ev-save-result');
        var $btn    = $form.find('button[type="submit"]');

        $btn.prop('disabled', true).text( __( 'Saving...', 'employee-verification-document-authentication' ) );
        $result.css('color', '#666').text('');

        var data = {
            action:          'evda_save_employee',
            nonce:           EVDA.nonce,
            evda_emp_id:     $form.find('[name="evda_emp_id"]').val(),
            employee_id:     $form.find('[name="employee_id"]').val(),
            full_name:       $form.find('[name="full_name"]').val(),
            father_name:     $form.find('[name="father_name"]').val(),
            cnic:            $form.find('[name="cnic"]').val(),
            email:           $form.find('[name="email"]').val(),
            position:        $form.find('[name="position"]').val(),
            department:      $form.find('[name="department"]').val(),
            joining_date:    $form.find('[name="joining_date"]').val(),
            leaving_date:    $form.find('[name="leaving_date"]').val(),
            intern_start:    $form.find('[name="intern_start"]').val(),
            intern_end:      $form.find('[name="intern_end"]').val(),
            status:          $form.find('[name="status"]').val(),
            photo_url:       $form.find('[name="photo_url"]').val(),
            tasks_completed: $form.find('[name="tasks_completed"]').val(),
        };
        if ( $form.find('[name="date_of_birth"]').length ) {
            data.date_of_birth = $form.find('[name="date_of_birth"]').val();
        }

        $form.find('[name^="evda_cf_val"]').each(function () {
            data[$(this).attr('name')] = $(this).val();
        });
        $form.find('[name^="evda_cf_show"]').each(function () {
            data[$(this).attr('name')] = $(this).is(':checked') ? '1' : '';
        });

        $.post(EVDA.ajax_url, data, function (res) {
            $btn.prop('disabled', false).text( __( 'Save Employee', 'employee-verification-document-authentication' ) );
            if (res.success) {
                $result.css('color', 'green').text( __( 'Saved!', 'employee-verification-document-authentication' ) + ' ' + res.data.message );
                setTimeout(function () {
                    window.location.href = window.location.href.split('&action')[0];
                }, 1200);
            } else {
                /* translators: the placeholders are a verification ID, a name, a number or an error message, filled in automatically. */
                $result.css('color', 'red').text( sprintf( __( 'Error: %s', 'employee-verification-document-authentication' ), res.data ) );
            }
        }).fail(function (xhr) {
            $btn.prop('disabled', false).text( __( 'Save Employee', 'employee-verification-document-authentication' ) );
            /* translators: the placeholders are a verification ID, a name, a number or an error message, filled in automatically. */
            $result.css('color', 'red').text( sprintf( __( 'Server error (HTTP %s). Check WP debug log.', 'employee-verification-document-authentication' ), xhr.status ) );
        });
    });

    // =========================================================================
    // Delete employee
    // =========================================================================
    $(document).on('click', '.ev-delete-emp', function () {
        if (!confirm( __( 'Delete this employee?\n\nAn employee who has letters is archived instead: hidden from the list and the public lookup, while their letters stay verifiable.', 'employee-verification-document-authentication' ) )) return;
        var id  = $(this).data('id');
        var row = $(this).closest('tr');
        $.post(EVDA.ajax_url, { action: 'evda_delete_employee', id: id, nonce: EVDA.nonce }, function (res) {
            if (res.success) {
                if ( res.data && res.data.archived ) { alert( res.data.message ); }
                row.fadeOut();
            } else {
                alert(res.data);
            }
        });
    });

    // =========================================================================
    // Generate document modal
    // =========================================================================
    $(document).on('click', '.ev-gen-doc', function () {
        var empid = $(this).data('empid');
        var type  = $(this).data('type');

        $('#ev-modal-empid').val(empid);
        $('#ev-modal-type').val(type);
        $('#ev-modal-result').html('');
        $('#ev-modal-valid-until').val( evdaDefaultValidUntil( type ) ).attr( 'min', EVDA.today || '' );

        var today = new Date().toISOString().split('T')[0];
        $('#ev-modal-leaving').val(today);
        $('#ev-modal-intern-end').val(today);

        $('#ev-modal-idcard-wrap').hide();
        $('#ev-modal-confirm').text( type === 'evda_id_card' ? __( 'Generate ID Card', 'employee-verification-document-authentication' ) : __( 'Generate Letter', 'employee-verification-document-authentication' ) );
        if (type === 'evda_id_card') {
            // Employee ID card (1.9.0).
            $('#ev-modal-title').text( __( 'Generate Employee ID Card', 'employee-verification-document-authentication' ) );
            /* translators: %s: employee name and ID */
            $('#ev-modal-desc').text( sprintf( __( 'This will issue an ID card for %s, with its own verification ID and QR code.', 'employee-verification-document-authentication' ), ( $(this).data('empname') ? $(this).data('empname') + ' (' + empid + ')' : empid ) ) );
            $('#ev-modal-intern-wrap').hide();
            $('#ev-modal-leaving-wrap').hide();
            $('#ev-modal-idcard-photo').toggle( String( $(this).data('photo') ) === '0' );
            $('#ev-modal-idcard-wrap').show();
        } else if (type === 'internship') {
            $('#ev-modal-title').text( __( 'Generate Internship Completion Letter', 'employee-verification-document-authentication' ) );
            /* translators: the placeholders are a verification ID, a name, a number or an error message, filled in automatically. */
            $('#ev-modal-desc').text( sprintf( __( 'This will generate an Internship Completion Letter for %s. Please confirm or adjust the internship dates below.', 'employee-verification-document-authentication' ), empid ) );
            $('#ev-modal-intern-wrap').show();
            $('#ev-modal-leaving-wrap').hide();
        } else {
            $('#ev-modal-title').text( __( 'Generate Experience Letter', 'employee-verification-document-authentication' ) );
            /* translators: the placeholders are a verification ID, a name, a number or an error message, filled in automatically. */
            $('#ev-modal-desc').text( sprintf( __( 'This will generate an Experience Letter for %s. Please enter the employee\'s last working day.', 'employee-verification-document-authentication' ), empid ) );
            $('#ev-modal-intern-wrap').hide();
            $('#ev-modal-leaving-wrap').show();
        }

        $('#ev-gen-doc-modal').show();
    });

    $(document).on('click', '#ev-modal-cancel', function () {
        $('#ev-gen-doc-modal').hide();
    });

    $(document).on('click', '#ev-gen-doc-modal', function (e) {
        if ($(e.target).is('#ev-gen-doc-modal')) $(this).hide();
    });

    $(document).on('click', '#ev-modal-confirm', function () {
        var empid       = $('#ev-modal-empid').val();
        var type        = $('#ev-modal-type').val();
        var leaving     = $('#ev-modal-leaving').val();
        var internStart = $('#ev-modal-intern-start').val();
        var internEnd   = $('#ev-modal-intern-end').val();
        var $btn        = $(this);
        var isCard      = ( type === 'evda_id_card' );
        var btnLabel    = isCard ? __( 'Generate ID Card', 'employee-verification-document-authentication' ) : __( 'Generate Letter', 'employee-verification-document-authentication' );
        if ( isCard ) { leaving = ''; internStart = ''; internEnd = ''; }

        $btn.prop('disabled', true).text( __( 'Generating...', 'employee-verification-document-authentication' ) );
        $('#ev-modal-result').html( $( '<em style="color:#666;">' ).text( isCard ? __( 'Please wait, issuing the ID card...', 'employee-verification-document-authentication' ) : __( 'Please wait, generating letter...', 'employee-verification-document-authentication' ) ) );

        $.post(EVDA.ajax_url, {
            action:       'evda_generate_document',
            employee_id:  empid,
            doc_type:     type,
            leaving_date: leaving,
            intern_start: internStart,
            intern_end:   internEnd,
            valid_until:  $('#ev-modal-valid-until').val() || '',
            nonce:        EVDA.nonce
        }, function (res) {
            $btn.prop('disabled', false).text( btnLabel );
            if (res.success) {
                var d = res.data;
                $('#ev-modal-result').html(
                    '<div style="background:#f0fff4;border:1px solid #28a745;border-radius:6px;padding:16px;margin-top:4px;">' +
                    '<div style="color:#155724;font-weight:700;font-size:15px;margin-bottom:10px;">' + evdaEsc( isCard ? __( 'ID Card Issued Successfully!', 'employee-verification-document-authentication' ) : __( 'Letter Generated Successfully!', 'employee-verification-document-authentication' ) ) + '</div>' +
                    '<div style="margin-bottom:8px;"><strong>' + evdaEsc( __( 'Verification ID:', 'employee-verification-document-authentication' ) ) + '</strong><br>' +
                    '<code style="font-size:14px;background:#e9ecef;padding:3px 8px;border-radius:3px;">' + evdaEsc( d.verification_id ) + '</code></div>' +
                    '<div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:10px;">' +
                    '<a href="' + evdaEsc( d.pdf_url ) + '" target="_blank" class="button button-primary">' + evdaEsc( isCard ? __( 'Open and Print ID Card', 'employee-verification-document-authentication' ) : __( 'Open Letter', 'employee-verification-document-authentication' ) ) + '</a>' +
                    '<a href="' + evdaEsc( d.verify_url ) + '" target="_blank" class="button">' + evdaEsc( __( 'Verify Link', 'employee-verification-document-authentication' ) ) + '</a>' +
                    '</div></div>'
                );
            } else {
                /* translators: the placeholders are a verification ID, a name, a number or an error message, filled in automatically. */
                $('#ev-modal-result').html('<div style="color:red;padding:10px;background:#fff5f5;border:1px solid #f5c6cb;border-radius:6px;">' + evdaEsc( sprintf( __( 'Error: %s', 'employee-verification-document-authentication' ), res.data ) ) + '</div>');
            }
        }).fail(function (xhr) {
            $btn.prop('disabled', false).text( btnLabel );
            /* translators: the placeholders are a verification ID, a name, a number or an error message, filled in automatically. */
            $('#ev-modal-result').html('<div style="color:red;">' + evdaEsc( sprintf( __( 'Server error (HTTP %s)', 'employee-verification-document-authentication' ), xhr.status ) ) + '</div>');
        });
    });

    // =========================================================================
    // Revoke document
    // =========================================================================
    $(document).on('click', '.ev-revoke-doc', function () {
        var reason = window.prompt( __( 'Revoke this document? It will show as invalid when verified.\n\nPlease enter the reason (kept for your records):', 'employee-verification-document-authentication' ) );
        if ( reason === null ) return;
        if ( ! reason.trim() ) { alert( __( 'A reason is required to revoke a document.', 'employee-verification-document-authentication' ) ); return; }
        var vid = $(this).data('vid');
        var btn = $(this);
        $.post(EVDA.ajax_url, { action: 'evda_revoke_document', verification_id: vid, reason: reason, nonce: EVDA.nonce }, function (res) {
            if (res.success) {
                btn.closest('tr').find('.ev-status').removeClass('ev-status-active').addClass('ev-status-invalid').text( __( 'Revoked', 'employee-verification-document-authentication' ) );
                btn.remove();
            } else {
                alert(res.data);
            }
        });
    });

    // 1.9.9: deleting a document needs its verification ID typed in. Returns the typed ID, or null.
    function evdaConfirmDelete( vid ) {
        vid = String( vid || '' );
        /* translators: %s: verification ID */
        var typed = window.prompt( sprintf( __( 'Delete %s permanently?\n\nAnyone who checks this letter will see "Not found". Its verification link and QR code stop working. This cannot be undone.\n\nType the verification ID to confirm:', 'employee-verification-document-authentication' ), vid ) );
        if ( typed === null ) return null;
        typed = String( typed ).trim();
        if ( vid && typed !== vid ) {
            alert( __( 'The verification ID does not match. Nothing was deleted.', 'employee-verification-document-authentication' ) );
            return null;
        }
        return typed;
    }

    // 1.9.9: "Revoke" under an issued letter on the Employees list (replaces the one-click Delete).
    $(document).on('click', '.evda-emp-revoke-doc', function () {
        var $btn  = $(this);
        var vid   = String( $btn.data('vid') || '' );
        var label = String( $btn.data('label') || vid );
        /* translators: %s: letter type and employee name, e.g. "Experience Letter for Jane Smith" */
        var reason = window.prompt( sprintf( __( 'Revoke %s? It will show as revoked when verified.\n\nPlease enter the reason (kept for your records):', 'employee-verification-document-authentication' ), label ) );
        if ( reason === null ) return;
        if ( ! String( reason ).trim() ) { alert( __( 'A reason is required to revoke a document.', 'employee-verification-document-authentication' ) ); return; }
        $btn.prop('disabled', true);
        $.post(EVDA.ajax_url, { action: 'evda_revoke_document', verification_id: vid, reason: reason, nonce: EVDA.nonce }, function (res) {
            if ( res.success ) {
                location.reload();
            } else {
                $btn.prop('disabled', false);
                alert( res.data || __( 'The action failed.', 'employee-verification-document-authentication' ) );
            }
        }).fail(function () { $btn.prop('disabled', false); alert( __( 'Request failed. Please try again.', 'employee-verification-document-authentication' ) ); });
    });

    // =========================================================================
    // Document lifecycle actions (Documents list, 1.6.0)
    // =========================================================================
    $(document).on('click', '.evda-doc-action', function (e) {
        e.preventDefault();
        var $a     = $(this);
        var act    = $a.data('doc-action');
        var vid    = $a.data('vid');
        var data   = { nonce: EVDA.nonce, verification_id: vid };

        if ( act === 'revoke' ) {
            /* translators: the placeholders are a verification ID, a name, a number or an error message, filled in automatically. */
            var reason = window.prompt( sprintf( __( 'Revoke %s? It will show as invalid when verified.\n\nPlease enter the reason (kept for your records):', 'employee-verification-document-authentication' ), vid ) );
            if ( reason === null ) return;
            if ( ! reason.trim() ) { alert( __( 'A reason is required to revoke a document.', 'employee-verification-document-authentication' ) ); return; }
            data.action = 'evda_revoke_document';
            data.reason = reason;
        } else if ( act === 'reactivate' ) {
            /* translators: the placeholders are a verification ID, a name, a number or an error message, filled in automatically. */
            if ( ! confirm( sprintf( __( 'Reactivate %s? It will show as valid again when verified.', 'employee-verification-document-authentication' ), vid ) ) ) return;
            data.action = 'evda_reactivate_document';
        } else if ( act === 'reissue' ) {
            /* translators: the placeholders are a verification ID, a name, a number or an error message, filled in automatically. */
            if ( ! confirm( sprintf( __( 'Reissue this letter?\n\nA new letter with a new verification ID is issued from the current employee data and template. The old one (%s) is marked as replaced and its verification page points to the new one.', 'employee-verification-document-authentication' ), vid ) ) ) return;
            data.action = 'evda_reissue_document';
        } else if ( act === 'freeze' ) {
            /* translators: the placeholders are a verification ID, a name, a number or an error message, filled in automatically. */
            if ( ! confirm( sprintf( __( 'Freeze the content of %s?\n\nThe letter text as it reads today becomes fixed. Later changes to the employee record or the template will no longer change this letter. You can unfreeze it later if needed.', 'employee-verification-document-authentication' ), vid ) ) ) return;
            data.action = 'evda_freeze_document';
        } else if ( act === 'email' ) {
            /* translators: %s: verification ID */
            if ( ! confirm( sprintf( __( 'Email %s to the employee again?', 'employee-verification-document-authentication' ), vid ) ) ) return;
            data.action = 'evda_resend_email';
        } else if ( act === 'unfreeze' ) {
            /* translators: the placeholders are a verification ID, a name, a number or an error message, filled in automatically. */
            if ( ! confirm( sprintf( __( 'Unfreeze the content of %s?\n\nThe letter will be built from the current employee record and template each time it is opened, so its text may change from what the employee received.\n\nThe fixed wording is kept and can be restored from the Details page.', 'employee-verification-document-authentication' ), vid ) ) ) return;
            data.action = 'evda_unfreeze_document';
        } else if ( act === 'expiry' ) {
            var current = String( $a.data('expires') || '' );
            /* translators: the placeholders are a verification ID, a name, a number or an error message, filled in automatically. */
            var entered = window.prompt( sprintf( __( 'Valid until date for %s (YYYY-MM-DD).\n\nLeave empty for a letter that never expires.', 'employee-verification-document-authentication' ), vid ), current );
            if ( entered === null ) return;
            data.action      = 'evda_set_expiry';
            data.valid_until = entered.trim();
        } else if ( act === 'delete' ) {
            var typedVid = evdaConfirmDelete( vid );
            if ( typedVid === null ) return;
            data.action  = 'evda_delete_document';
            data.id      = $a.data('id');
            data.confirm = typedVid;
        } else {
            return;
        }

        $.post(EVDA.ajax_url, data, function (res) {
            if ( res.success ) {
                if ( res.data && res.data.message ) { alert( res.data.message ); }
                // 2.1.0: Reissue on Document details opens the new letter's details.
                if ( act === 'reissue' && $a.data('after') === 'details' && res.data && res.data.vid ) {
                    location.href = String( $a.data('details-url') ) + encodeURIComponent( res.data.vid );
                    return;
                }
                location.reload();
            } else {
                alert( res.data || __( 'The action failed.', 'employee-verification-document-authentication' ) );
            }
        }).fail(function () { alert( __( 'Request failed. Please try again.', 'employee-verification-document-authentication' ) ); });
    });

    // Document details screen: save the "valid until" date.
    $(document).on('click', '.evda-save-expiry', function () {
        var $btn = $(this);
        $btn.prop('disabled', true);
        $.post(EVDA.ajax_url, {
            action: 'evda_set_expiry',
            verification_id: $btn.data('vid'),
            valid_until: $('#evda-details-valid-until').val() || '',
            nonce: EVDA.nonce
        }, function (res) {
            $btn.prop('disabled', false);
            if ( res.success ) { alert( res.data.message ); location.reload(); } else { alert( res.data ); }
        }).fail(function () { $btn.prop('disabled', false); alert( __( 'Request failed. Please try again.', 'employee-verification-document-authentication' ) ); });
    });

    // =========================================================================
    // Archived employees: restore and permanent delete (1.6.0)
    // =========================================================================
    $(document).on('click', '.evda-restore-emp', function () {
        var $btn = $(this);
        $.post(EVDA.ajax_url, { action: 'evda_restore_employee', id: $btn.data('id'), nonce: EVDA.nonce }, function (res) {
            if ( res.success ) { $btn.closest('tr').fadeOut(); } else { alert(res.data); }
        });
    });
    $(document).on('click', '.evda-purge-emp', function () {
        var $btn  = $(this);
        var empid = String( $btn.data('empid') );
        /* translators: the placeholders are a verification ID, a name, a number or an error message, filled in automatically. */
        var typed = window.prompt( sprintf( __( 'Delete this employee permanently?\n\nThis cannot be undone. Type the Employee ID (%s) to confirm:', 'employee-verification-document-authentication' ), empid ) );
        if ( typed === null ) return;
        if ( typed.trim() !== empid ) { alert( __( 'The Employee ID does not match. Nothing was deleted.', 'employee-verification-document-authentication' ) ); return; }
        var revoke = confirm( __( 'What should happen to this employee\'s documents?\n\nOK = revoke them (they show as revoked when verified)\nCancel = keep them valid (they stay verifiable without an employee record)', 'employee-verification-document-authentication' ) );
        $.post(EVDA.ajax_url, { action: 'evda_purge_employee', id: $btn.data('id'), confirm: typed.trim(), documents: revoke ? 'revoke' : 'keep', nonce: EVDA.nonce }, function (res) {
            if ( res.success ) { $btn.closest('tr').fadeOut(); } else { alert(res.data); }
        });
    });

    // =========================================================================
    // Delete document
    // =========================================================================
    $(document).on('click', '.ev-delete-doc', function () {
        var $btn  = $(this);
        var typed = evdaConfirmDelete( $btn.data('vid') );
        if ( typed === null ) return;
        var id    = $btn.data('id');
        var text  = $btn.text();
        $btn.prop('disabled', true).text( __( 'Deleting...', 'employee-verification-document-authentication' ) );
        $.post(EVDA.ajax_url, { action: 'evda_delete_document', id: id, confirm: typed, nonce: EVDA.nonce }, function (res) {
            if (res.success) {
                location.reload();
            } else {
                $btn.prop('disabled', false).text( text );
                /* translators: the placeholders are a verification ID, a name, a number or an error message, filled in automatically. */
                alert( sprintf( __( 'Delete failed: %s', 'employee-verification-document-authentication' ), res.data ) );
            }
        });
    });

    // =========================================================================
    // CSV Import (employees page)
    // =========================================================================
    $(document).on('click', '#ev-import-csv-btn', function () {
        var file = $('#ev-csv-file')[0].files[0];
        if (!file) { alert( __( 'Please select a CSV file.', 'employee-verification-document-authentication' ) ); return; }
        var mode = $('#ev-csv-mode').val() || 'skip';
        var $r   = $('#ev-import-result');

        function send( dryRun, done ) {
            var fd = new FormData();
            fd.append('action', 'evda_import_csv');
            fd.append('nonce', EVDA.nonce);
            fd.append('csv_file', file);
            fd.append('mode', mode);
            if ( dryRun ) { fd.append('dry_run', '1'); }
            $.ajax({ url: EVDA.ajax_url, type: 'POST', data: fd, processData: false, contentType: false,
                success: function (res) {
                    if (res && res.success) {
                        done( res.data );
                    } else {
                        /* translators: the placeholders are a verification ID, a name, a number or an error message, filled in automatically. */
                        $r.css('color', 'red').text( sprintf( __( 'Error: %s', 'employee-verification-document-authentication' ), ( res && res.data ? res.data : __( 'Import failed.', 'employee-verification-document-authentication' ) ) ) );
                    }
                },
                error: function () {
                    $r.css('color', 'red').text( __( 'Import failed. Please try again.', 'employee-verification-document-authentication' ) );
                }
            });
        }

        function showResult( d ) {
            /* translators: the placeholders are a verification ID, a name, a number or an error message, filled in automatically. */
            var lines = [ sprintf( __( 'Added: %1$d | Updated: %2$d | Skipped (already exist): %3$d | Errors: %4$d', 'employee-verification-document-authentication' ), d.success || 0, d.updated || 0, d.skipped || 0, d.errors || 0 ) ];
            if ( d.details && d.details.length ) { lines = lines.concat( d.details ); }
            $r.css('color', d.errors ? '#a00' : 'green');
            evdaShowLines( $r, lines );
            // Reload automatically only when there is nothing the admin needs to read.
            if ( ! d.errors && ! ( d.details && d.details.length ) ) {
                setTimeout(function () { location.reload(); }, 1500);
            }
        }

        $r.css('color', '#666').text( __( 'Checking file...', 'employee-verification-document-authentication' ) );

        if ( mode === 'update' ) {
            // Check first, so the admin sees how many existing employees would change.
            send( true, function ( d ) {
                /* translators: the placeholders are a verification ID, a name, a number or an error message, filled in automatically. */
                var ok = window.confirm( sprintf(
                    /* translators: the placeholders are a verification ID, a name, a number or an error message, filled in automatically. */
                    __( 'This file will:\n\n  - update %1$d existing employee(s)\n  - add %2$d new employee(s)\n  - leave %3$d row(s) out because of errors\n\nEmpty cells never erase existing details. Continue?', 'employee-verification-document-authentication' ),
                    d.updated || 0, d.success || 0, d.errors || 0
                ) );
                if ( ! ok ) { $r.css('color', '#666').text( __( 'Import cancelled. Nothing was changed.', 'employee-verification-document-authentication' ) ); return; }
                $r.css('color', '#666').text( __( 'Importing...', 'employee-verification-document-authentication' ) );
                send( false, showResult );
            } );
        } else {
            send( false, showResult );
        }
    });

    // =========================================================================
    // Test email button (settings page)
    // =========================================================================
    $(document).on('click', '#ev-send-test-email', function (e) {
        e.preventDefault();
        e.stopPropagation();
        var to   = $('#ev-test-email-addr').val().trim();
        var $btn = $(this);
        var $r   = $('#ev-test-email-result');
        if (!to) { $r.css('color', 'red').text( __( 'Please enter an email address.', 'employee-verification-document-authentication' ) ); return; }
        $btn.prop('disabled', true).text( __( 'Sending...', 'employee-verification-document-authentication' ) );
        $r.css('color', '#666').text('');
        $.ajax({
            url:  EVDA.ajax_url,
            type: 'POST',
            data: { action: 'evda_send_test_email', email: to, nonce: EVDA.nonce },
            success: function (res) {
                if (res.success) {
                    $r.css('color', 'green').text(res.data.message);
                } else {
                    $r.css('color', 'red').text( res.data || __( 'Unknown error', 'employee-verification-document-authentication' ) );
                }
            },
            error: function (xhr, status, err) {
                /* translators: the placeholders are a verification ID, a name, a number or an error message, filled in automatically. */
                $r.css('color', 'red').text( sprintf( __( 'Request failed: %1$s - %2$s', 'employee-verification-document-authentication' ), status, err ) );
            },
            complete: function () {
                $btn.prop('disabled', false).text( __( 'Send Test Email', 'employee-verification-document-authentication' ) );
            }
        });
    });

    // =========================================================================
    // Manual import - single record (import page)
    // =========================================================================
    $(document).on('click', '#ev-imp-submit', function () {
        var $btn = $(this);
        var $r   = $('#ev-imp-result');
        $btn.prop('disabled', true).text( __( 'Importing...', 'employee-verification-document-authentication' ) );
        $r.css('color', '#666').text('');
        $.post(EVDA.ajax_url, {
            action:          'evda_import_manual',
            nonce:           EVDA.nonce,
            employee_id:     $('#ev-imp-empid').val(),
            doc_type:        $('#ev-imp-type').val(),
            verification_id: $('#ev-imp-vid').val(),
            issue_date:      $('#ev-imp-date').val(),
            leaving_date:    $('#ev-imp-leaving').val(),
            notes:           $('#ev-imp-notes').val(),
            valid_until:     $('#ev-imp-valid-until').val(),
        }, function (res) {
            $btn.prop('disabled', false).text( __( 'Import Record', 'employee-verification-document-authentication' ) );
            if (res.success) {
                var d = res.data;
                $r.css('color', 'green').html(
                    evdaEsc( d.message ) + '<br>' +
                    '<a href="' + evdaEsc( d.verify_url ) + '" target="_blank">' + evdaEsc( __( 'Open Verification Link', 'employee-verification-document-authentication' ) ) + '</a>'
                );
                setTimeout(function () { location.reload(); }, 2000);
            } else {
                /* translators: the placeholders are a verification ID, a name, a number or an error message, filled in automatically. */
                $r.css('color', 'red').text( sprintf( __( 'Error: %s', 'employee-verification-document-authentication' ), res.data ) );
            }
        });
    });

    // =========================================================================
    // Manual import - bulk CSV (import page)
    // =========================================================================
    $(document).on('click', '#ev-imp-csv-btn', function () {
        var file = $('#ev-imp-csv')[0] && $('#ev-imp-csv')[0].files[0];
        if (!file) { alert( __( 'Please select a CSV file.', 'employee-verification-document-authentication' ) ); return; }
        var fd = new FormData();
        fd.append('action', 'evda_import_manual_csv');
        fd.append('nonce', EVDA.nonce);
        fd.append('csv_file', file);
        var $r = $('#ev-imp-csv-result');
        $r.css('color', '#666').text( __( 'Importing...', 'employee-verification-document-authentication' ) );
        $.ajax({ url: EVDA.ajax_url, type: 'POST', data: fd, processData: false, contentType: false,
            success: function (res) {
                if (res.success) {
                    /* translators: the placeholders are a verification ID, a name, a number or an error message, filled in automatically. */
                    var lines = [ sprintf( __( 'Imported: %1$d | Errors: %2$d', 'employee-verification-document-authentication' ), res.data.success, res.data.errors ) ];
                    if (res.data.details && res.data.details.length) {
                        lines = lines.concat( res.data.details );
                    }
                    $r.css('color', res.data.errors ? '#a00' : 'green');
                    evdaShowLines( $r, lines );
                    // Reload automatically only when there is nothing the admin needs to read.
                    if ( ! res.data.errors ) {
                        setTimeout(function () { location.reload(); }, 2000);
                    }
                } else {
                    /* translators: the placeholders are a verification ID, a name, a number or an error message, filled in automatically. */
                    $r.css('color', 'red').text( sprintf( __( 'Error: %s', 'employee-verification-document-authentication' ), res.data ) );
                }
            }
        });
    });

    // =========================================================================
    // Color picker sync (letter styling & email colors)
    // Uses data-target and data-color-name attributes - no inline oninput handlers
    // =========================================================================
    // Color swatch -> hex text (data-target based)
    $(document).on('input', '.evda-color-picker', function () {
        var targetId = $(this).data('target');
        if ( targetId ) { document.getElementById( targetId ).value = this.value; }
    });
    // Hex text -> color swatch (data-target based)
    $(document).on('input', '.evda-hex-text', function () {
        var targetId = $(this).data('target');
        if ( targetId && /^#[0-9a-f]{6}$/i.test( this.value ) ) {
            document.getElementById( targetId ).value = this.value;
        }
    });
    // Hex text -> color swatch (sibling based - email colors)
    $(document).on('input change', '.evda-hex-sibling', function () {
        var $swatch = $(this).prev('input[type="color"]');
        if ( $swatch.length && /^#[0-9a-f]{6}$/i.test( this.value ) ) {
            $swatch.val( this.value );
        }
        // Also handle data-color-name for settings page
        var colorName = $(this).data('color-name');
        if ( colorName ) {
            var $input = $('input[name="' + colorName + '"]');
            if ( $input.length ) { $input.val( this.value ); }
        }
    });

    // =========================================================================
    // Signature toggle + upload (Settings page)
    // =========================================================================
    $(document).on('change', '#ev-sig-toggle', function () {
        $('#ev-sig-fields').toggle(this.checked);
    });
    $(document).on('click', '#ev-upload-signature', function () {
        var frame = wp.media({
            title: __( 'Select Signature Image', 'employee-verification-document-authentication' ),
            button: { text: __( 'Use This Image', 'employee-verification-document-authentication' ) },
            multiple: false
        });
        frame.on('select', function () {
            var att = frame.state().get('selection').first().toJSON();
            $('#ev-sig-image-id').val(att.id);
            $('#ev-remove-signature').show();
            var img = (att.sizes && att.sizes.thumbnail) ? att.sizes.thumbnail.url : att.url;
            $('#ev-sig-preview').html('<img src="' + evdaEsc( img ) + '" style="max-height:80px;max-width:200px;display:block;margin-top:4px;" alt="">');
        });
        frame.open();
    });
    // Remove the signature image (1.7.0: this button had no handler before).
    $(document).on('click', '#ev-remove-signature', function () {
        $('#ev-sig-image-id').val('0');
        $('#ev-sig-preview').empty();
        $(this).hide();
    });

    // =========================================================================
    // DB repair button (admin notice)
    // =========================================================================
    $(document).on('click', '#ev-repair-btn', function () {
        var $btn = $(this);
        $btn.prop('disabled', true).text( __( 'Creating tables...', 'employee-verification-document-authentication' ) );
        $.post(ajaxurl, { action: 'evda_repair_tables', nonce: EVDA.nonce }, function (res) {
            if (res.success) {
                $('#ev-repair-result').css('color', 'green').text(res.data.message);
                setTimeout(function () { location.reload(); }, 1200);
            } else {
                $btn.prop('disabled', false).text( __( 'Create Tables Now', 'employee-verification-document-authentication' ) );
                $('#ev-repair-result').css('color', 'red').text(res.data);
            }
        });
    });


    // =========================================================================
    // Data migration button (dashboard page)
    // =========================================================================
    $(document).on('click', '#evda-run-migration', function () {
        var $btn    = $(this);
        var $result = $('#evda-migration-result');
        $btn.prop('disabled', true).text( __( 'Running...', 'employee-verification-document-authentication' ) );
        $result.css('color', '#666').text('');
        var fd = new FormData();
        fd.append('action', 'evda_run_migration');
        fd.append('nonce', EVDA.migration_nonce);
        fetch(EVDA.ajax_url, { method: 'POST', body: fd })
            .then(function (r) { return r.json(); })
            .then(function (res) {
                $btn.prop('disabled', false).text( __( 'Re-run Data Migration', 'employee-verification-document-authentication' ) );
                if (res.success) {
                    $result.css('color', 'green').text(res.data.message);
                    setTimeout(function () { location.reload(); }, 1500);
                } else {
                    $result.css('color', 'red').text(res.data);
                }
            });
    });


    // =========================================================================
    // OTHER LETTERS: Dropdown toggle
    // =========================================================================
    $( document ).on( 'click', '.evda-dropdown-toggle', function ( e ) {
        e.preventDefault();
        e.stopPropagation();
        var $menu = $( this ).siblings( '.evda-dropdown-menu' );
        // Close all other open dropdowns first.
        $( '.evda-dropdown-menu' ).not( $menu ).removeClass( 'evda-open' );
        $menu.toggleClass( 'evda-open' );
    } );

    // Close dropdown when clicking outside.
    $( document ).on( 'click', function ( e ) {
        if ( ! $( e.target ).closest( '.evda-dropdown' ).length ) {
            $( '.evda-dropdown-menu' ).removeClass( 'evda-open' );
        }
    } );

    // =========================================================================
    // OTHER LETTERS: Generate Modal
    // =========================================================================
    var $olModal     = $( '#evda-other-letter-modal' );
    var olEmpId      = '';
    var olLetterType = '';

    function openOtherLetterModal( empId, empName, type, typeName, fields ) {
        olEmpId      = empId;
        olLetterType = type;

        $( '#evda-other-modal-title' ).text( typeName );
        $( '#evda-other-modal-emp' ).text( '👤 ' + empName );
        $( '#evda-other-modal-result' ).text( '' ).removeClass( 'evda-msg-ok evda-msg-err' );
        $( '#evda-other-modal-confirm' ).prop( 'disabled', false ).text( __( 'Generate Letter', 'employee-verification-document-authentication' ) );
        $( '#evda-other-valid-until' ).val( evdaDefaultValidUntil( type ) ).attr( 'min', EVDA.today || '' );

        // Build dynamic field inputs (labels and keys are escaped).
        evdaBuildExtraFields( $( '#evda-other-modal-fields' ), fields, 'evda-ol-' );

        $olModal.fadeIn( 150 );
    }

    $( document ).on( 'click', '.evda-other-letter-btn', function ( e ) {
        e.preventDefault();
        $( '.evda-dropdown-menu' ).removeClass( 'evda-open' );
        var $btn   = $( this );
        // Use .attr(), not .data(). jQuery .data() auto-parses JSON, which breaks JSON.parse().
        var fields = [];
        var rawFields = $btn.attr( 'data-fields' ) || '[]';
        try { fields = JSON.parse( rawFields ); } catch(ex) { fields = []; }
        openOtherLetterModal(
            $btn.data( 'emp' ),
            $btn.data( 'empname' ),
            $btn.data( 'type' ),
            $btn.data( 'typename' ),
            fields
        );
    } );

    $( document ).on( 'click', '#evda-other-modal-close, #evda-other-modal-cancel', function () {
        $olModal.fadeOut( 150 );
    } );

    $( document ).on( 'click', '#evda-other-modal-confirm', function () {
        var $btn = $( this );

        // Collect extra field values.
        var extraData = {};
        $( '#evda-other-modal-fields [id^="evda-ol-"]' ).each( function () {
            var key = this.id.replace( 'evda-ol-', '' );
            extraData[ key ] = $( this ).val();
        } );

        $btn.prop( 'disabled', true ).text( __( 'Generating…', 'employee-verification-document-authentication' ) );
        $( '#evda-other-modal-result' ).text( '' ).removeClass( 'evda-msg-ok evda-msg-err' );

        // Build POST data with extra_data array.
        var postData = {
            action:      'evda_generate_other_letter',
            nonce:       EVDA.nonce,
            employee_id: olEmpId,
            letter_type: olLetterType,
            valid_until: $( '#evda-other-valid-until' ).val() || '',
        };
        $.each( extraData, function ( k, v ) {
            postData[ 'extra_data[' + k + ']' ] = v;
        } );

        $.post( EVDA.ajax_url, postData, function ( res ) {
            $btn.prop( 'disabled', false ).text( __( 'Generate Letter', 'employee-verification-document-authentication' ) );
            if ( res.success ) {
                var $res = $( '#evda-other-modal-result' );
                $res.addClass( 'evda-msg-ok' ).html(
                    '✅ ' + evdaEsc( res.data.message ) +
                    ( res.data.pdf_url
                        ? ' <a href="' + evdaEsc( res.data.pdf_url ) + '" target="_blank" style="margin-left:8px;">📄 ' + evdaEsc( __( 'View Letter', 'employee-verification-document-authentication' ) ) + '</a>'
                        : '' )
                );
                // Auto-close after 4s.
                setTimeout( function () { $olModal.fadeOut( 150 ); }, 4000 );
            } else {
                $( '#evda-other-modal-result' ).addClass( 'evda-msg-err' ).text( '❌ ' + res.data );
            }
        } ).fail( function () {
            $btn.prop( 'disabled', false ).text( __( 'Generate Letter', 'employee-verification-document-authentication' ) );
            $( '#evda-other-modal-result' ).addClass( 'evda-msg-err' ).text( '❌ ' + __( 'Request failed. Please try again.', 'employee-verification-document-authentication' ) );
        } );
    } );

    // =========================================================================
    // LETTER TYPE EDITOR MODAL (Settings → Other Letters)
    // =========================================================================
    function openLtModal( ltData ) {
        var isEdit = !! ( ltData && ltData.slug );
        $( '#evda-lt-is-edit' ).val( isEdit ? '1' : '0' );
        $( '#evda-lt-modal-heading' ).text( isEdit ? '✏️ ' + __( 'Edit Letter Type', 'employee-verification-document-authentication' ) : '➕ ' + __( 'Add New Letter Type', 'employee-verification-document-authentication' ) );
        $( '#evda-lt-save-result' ).text( '' ).removeClass( 'evda-msg-ok evda-msg-err' );
        $( '#evda-lt-save-btn' ).prop( 'disabled', false );

        if ( isEdit && ltData ) {
            $( '#evda-lt-name' ).val( ltData.name || '' );
            $( '#evda-lt-slug' ).val( ltData.slug || '' ).prop( 'readonly', true );
            $( '#evda-lt-description' ).val( ltData.description || '' );
            $( '#evda-lt-status' ).val( ltData.status || 'active' );
            $( '#evda-lt-allow-multiple' ).prop( 'checked', !! ltData.allow_multiple );
            $( '#evda-lt-validity' ).val( parseInt( ltData.validity_days, 10 ) || 0 );
            $( '#evda-lt-email-subject' ).val( ltData.email_subject || '' );
            $( '#evda-lt-email-body' ).val( ltData.email_body || '' );

            // Fetch template via AJAX.
            $( '#evda-lt-opening, #evda-lt-closing, #evda-lt-reference' ).val( '' );
            $.post( EVDA.ajax_url, {
                action:    'evda_get_lt_data',
                nonce:     EVDA.nonce,
                slug:      ltData.slug,
            }, function ( res ) {
                if ( res.success ) {
                    evdaLtEditorLoad( res.data.template || '' );
                    $( '#evda-lt-email-subject' ).val( res.data.email_subject || ltData.email_subject || '' );
                    $( '#evda-lt-email-body' ).val( res.data.email_body || ltData.email_body || '' );
                    $( '#evda-lt-opening' ).val( res.data.opening_line || '' );
                    $( '#evda-lt-closing' ).val( res.data.closing_line || '' );
                    $( '#evda-lt-reference' ).val( res.data.reference_pattern || '' );
                    evdaCheckSalutation( '__editor' );
                }
            } );

            // Populate extra fields.
            renderEfRows( ltData.extra_fields || [] );
        } else {
            $( '#evda-lt-name, #evda-lt-description, #evda-lt-email-subject, #evda-lt-email-body' ).val( '' );
            evdaLtEditorLoad( '' );
            $( '#evda-lt-slug' ).val( '' ).prop( 'readonly', false );
            $( '#evda-lt-status' ).val( 'active' );
            $( '#evda-lt-allow-multiple' ).prop( 'checked', true );
            $( '#evda-lt-validity' ).val( 0 );
            $( '#evda-lt-opening' ).val( EVDA.default_opening || '' );
            $( '#evda-lt-closing' ).val( EVDA.default_closing || '' );
            $( '#evda-lt-reference' ).val( '' );
            renderEfRows( [] );
            evdaCheckSalutation( '__editor' );
        }

        $( '#evda-lt-modal' ).fadeIn( 150 );
    }

    function renderEfRows( fields ) {
        var $tbody = $( '#evda-lt-ef-rows' );
        $tbody.empty();
        if ( fields && fields.length ) {
            $.each( fields, function ( i, f ) {
                $tbody.append( buildEfRow( f ) );
            } );
        }
        evdaRefreshExtraPlaceholders();
    }

    function buildEfRow( f ) {
        f = f || {};
        return $( '<tr>' ).append(
            $( '<td>' ).append( $( '<input type="text" class="regular-text" name="ef_key[]">' ).val( f.key || '' ).attr( 'placeholder', 'salary' ) ),
            $( '<td>' ).append( $( '<input type="text" class="regular-text" name="ef_label[]">' ).val( f.label || '' ).attr( 'placeholder', __( 'Monthly Salary', 'employee-verification-document-authentication' ) ) ),
            $( '<td>' ).append(
                $( '<select name="ef_type[]">' ).append(
                    [ 'text', 'textarea', 'number', 'date', 'email' ].map( function ( t ) {
                        return $( '<option>' ).val( t ).text( t ).prop( 'selected', ( f.type || 'text' ) === t );
                    } )
                )
            ),
            $( '<td style="text-align:center;">' ).append(
                $( '<input type="checkbox" name="ef_required[]" value="1">' ).prop( 'checked', !! f.required )
            ),
            $( '<td>' ).append(
                $( '<button type="button" class="button button-small evda-ef-remove-btn">🗑</button>' ).on( 'click', function () {
                    $( this ).closest( 'tr' ).remove();
                } )
            )
        );
    }

    // Auto-generate slug from name.
    $( document ).on( 'input', '#evda-lt-name', function () {
        if ( $( '#evda-lt-is-edit' ).val() === '0' ) {
            var slug = $( this ).val().toLowerCase()
                .replace( /[^a-z0-9]+/g, '_' )
                .replace( /^_+|_+$/g, '' );
            $( '#evda-lt-slug' ).val( slug );
        }
    } );

    $( document ).on( 'click', '#evda-lt-add-ef', function () {
        $( '#evda-lt-ef-rows' ).append( buildEfRow( {} ) );
    } );

    $( document ).on( 'click', '#evda-add-letter-type-btn', function () {
        openLtModal( null ); // null = Add New mode
    } );

    $( document ).on( 'click', '.evda-edit-lt-btn', function () {
        // Use .attr(), not .data(). jQuery .data() auto-parses JSON, which breaks JSON.parse().
        var ltData = {};
        var rawLt = $( this ).attr( 'data-lt' ) || '{}';
        try { ltData = JSON.parse( rawLt ); } catch(ex) { ltData = {}; }
        openLtModal( ltData );
    } );

    $( document ).on( 'click', '#evda-lt-modal-close, #evda-lt-modal-cancel', function () {
        $( '#evda-lt-modal' ).fadeOut( 150 );
    } );

    // Save letter type.
    $( document ).on( 'click', '#evda-lt-save-btn', function () {
        var $btn = $( this );
        $btn.prop( 'disabled', true ).text( __( 'Saving…', 'employee-verification-document-authentication' ) );
        $( '#evda-lt-save-result' ).text( '' ).removeClass( 'evda-msg-ok evda-msg-err' );

        // Collect extra field arrays.
        var efKeys     = [];
        var efLabels   = [];
        var efTypes    = [];
        var efRequired = [];
        $( '#evda-lt-ef-rows tr' ).each( function () {
            var $tr = $( this );
            efKeys.push( $tr.find( '[name="ef_key[]"]' ).val() );
            efLabels.push( $tr.find( '[name="ef_label[]"]' ).val() );
            efTypes.push( $tr.find( '[name="ef_type[]"]' ).val() );
            efRequired.push( $tr.find( '[name="ef_required[]"]' ).is( ':checked' ) ? '1' : '0' );
        } );

        var postData = {
            action:         'evda_save_letter_type',
            nonce:          EVDA.nonce,
            slug:           $( '#evda-lt-slug' ).val(),
            name:           $( '#evda-lt-name' ).val(),
            description:    $( '#evda-lt-description' ).val(),
            status:         $( '#evda-lt-status' ).val(),
            allow_multiple: $( '#evda-lt-allow-multiple' ).is( ':checked' ) ? '1' : '0',
            template:       evdaEditorGet( 'evda-lt-template' ),
            template_rich:  ( window.wp && wp.editor && wp.editor.initialize ) ? '1' : '',
            email_subject:  $( '#evda-lt-email-subject' ).val(),
            email_body:     $( '#evda-lt-email-body' ).val(),
            is_edit:        $( '#evda-lt-is-edit' ).val(),
            validity_days:  $( '#evda-lt-validity' ).val() || 0,
            opening_line:   $( '#evda-lt-opening' ).val(),
            closing_line:   $( '#evda-lt-closing' ).val(),
            reference_pattern: $( '#evda-lt-reference' ).val(),
        };
        $.each( efKeys,     function ( i, v ) { postData[ 'ef_key['     + i + ']' ] = v; } );
        $.each( efLabels,   function ( i, v ) { postData[ 'ef_label['   + i + ']' ] = v; } );
        $.each( efTypes,    function ( i, v ) { postData[ 'ef_type['    + i + ']' ] = v; } );
        $.each( efRequired, function ( i, v ) { postData[ 'ef_required[' + i + ']' ] = v; } );

        $.post( EVDA.ajax_url, postData, function ( res ) {
            $btn.prop( 'disabled', false ).text( '💾 ' + __( 'Save Letter Type', 'employee-verification-document-authentication' ) );
            if ( res.success ) {
                $( '#evda-lt-save-result' ).addClass( 'evda-msg-ok' ).text( '✅ ' + res.data.message );
                // Reload to reflect new/updated type in the table.
                setTimeout( function () { location.reload(); }, 1200 );
            } else {
                $( '#evda-lt-save-result' ).addClass( 'evda-msg-err' ).text( '❌ ' + res.data );
            }
        } ).fail( function () {
            $btn.prop( 'disabled', false ).text( '💾 ' + __( 'Save Letter Type', 'employee-verification-document-authentication' ) );
            $( '#evda-lt-save-result' ).addClass( 'evda-msg-err' ).text( '❌ ' + __( 'Request failed.', 'employee-verification-document-authentication' ) );
        } );
    } );

    // Delete letter type.
    $( document ).on( 'click', '.evda-delete-lt-btn', function () {
        var slug = $( this ).data( 'slug' );
        var name = $( this ).data( 'name' );
        /* translators: the placeholders are a verification ID, a name, a number or an error message, filled in automatically. */
        if ( ! window.confirm( sprintf( __( 'Delete "%s"? This cannot be undone.', 'employee-verification-document-authentication' ), name ) ) ) return;

        $.post( EVDA.ajax_url, {
            action: 'evda_delete_letter_type',
            nonce:  EVDA.nonce,
            slug:   slug,
        }, function ( res ) {
            if ( res.success ) {
                $( '#evda-lt-row-' + slug ).fadeOut( 300, function () { $( this ).remove(); } );
            } else {
                alert( res.data );
            }
        } );
    } );


    // =========================================================================
    // RESET LETTER TEMPLATES TO DEFAULTS
    // =========================================================================
    $( document ).on( 'click', '#evda-reseed-templates-btn', function () {
        if ( ! window.confirm( __( 'This replaces the templates and email text of the included letter types with the defaults.\n\nLetter types you created and your other settings are not changed.\n\nContinue?', 'employee-verification-document-authentication' ) ) ) {
            return;
        }
        var $btn = $( this );
        $btn.prop( 'disabled', true ).text( '⏳ ' + __( 'Resetting…', 'employee-verification-document-authentication' ) );

        $.post( EVDA.ajax_url, {
            action: 'evda_reseed_lt_templates',
            nonce:  EVDA.nonce,
        }, function ( res ) {
            $btn.prop( 'disabled', false ).text( '🔄 ' + __( 'Reset Templates to Default', 'employee-verification-document-authentication' ) );
            if ( res.success ) {
                alert( '✅ ' + res.data.message );
            } else {
                alert( '❌ ' + res.data );
            }
        } ).fail( function () {
            $btn.prop( 'disabled', false ).text( '🔄 ' + __( 'Reset Templates to Default', 'employee-verification-document-authentication' ) );
            alert( '❌ ' + __( 'Request failed. Please try again.', 'employee-verification-document-authentication' ) );
        } );
    } );

    // =========================================================================
    // DATA SAFETY: confirm before opting in to data deletion on uninstall
    // =========================================================================
    $( document ).on( 'change', '#evda-delete-data-on-uninstall', function () {
        if ( ! this.checked ) return;
        var ok = window.confirm( __( 'Are you sure?\n\nWith this option ticked, deleting the plugin will permanently erase all employees, all issued documents and all settings. Printed verification IDs and QR codes will stop working.\n\nClick Cancel to keep your data safe.', 'employee-verification-document-authentication' ) );
        if ( ! ok ) {
            this.checked = false;
        }
    } );


    // =========================================================================
    // Extra fields of a letter type (Other Letters dialog, 1.7.0)
    // Labels and keys come from the letter type settings; they are escaped here.
    // =========================================================================
    function evdaBuildExtraFields( $container, fields, idPrefix ) {
        $container.empty();
        if ( ! fields || ! fields.length ) {
            $container.append( $( '<p style="color:#888;font-size:13px;margin-bottom:10px;">' ).text( __( 'No additional information required for this letter type.', 'employee-verification-document-authentication' ) ) );
            return;
        }
        $.each( fields, function ( i, f ) {
            var key   = String( f.key || '' ).replace( /[^a-z0-9_\-]/gi, '' );
            var type  = [ 'text', 'textarea', 'number', 'date', 'email' ].indexOf( f.type ) >= 0 ? f.type : 'text';
            var $row  = $( '<div class="evda-ol-field-row">' );
            var $lab  = $( '<label>' ).attr( 'for', idPrefix + key ).text( f.label || key );
            if ( f.required ) {
                $lab.append( $( '<span class="evda-ol-required">' ).text( '*' ) );
            }
            var $input = 'textarea' === type
                ? $( '<textarea>' )
                : $( '<input>' ).attr( 'type', type );
            $input.attr( { id: idPrefix + key, name: 'extra_' + key, placeholder: f.label || '' } ).attr( 'data-key', key );
            $row.append( $lab, $input );
            $container.append( $row );
        } );
    }

    // =========================================================================
    // Opening / closing line that repeats the template's own (1.7.0)
    // =========================================================================
    function evdaStripTags( html ) {
        var div = document.createElement( 'div' );
        div.innerHTML = String( html || '' );
        return div.textContent || '';
    }

    // Rich text template editors (1.8.0): settings page uses evda_tpl_{slug}, the
    // letter type window uses evda-lt-template. Both fall back to a plain textarea.
    function evdaEditorId( slug ) {
        return '__editor' === slug ? 'evda-lt-template' : 'evda_tpl_' + slug;
    }

    function evdaTiny( id ) {
        return ( window.tinymce && window.tinymce.get( id ) && ! window.tinymce.get( id ).isHidden() ) ? window.tinymce.get( id ) : null;
    }

    function evdaEditorGet( id ) {
        if ( evdaTiny( id ) && window.wp && wp.editor && wp.editor.getContent ) {
            return wp.editor.getContent( id );
        }
        return $( '#' + id ).val() || '';
    }

    function evdaLtEditorLoad( text ) {
        var id = 'evda-lt-template';
        if ( window.wp && wp.editor && wp.editor.initialize ) {
            wp.editor.remove( id );
            $( '#' + id ).val( text || '' );
            wp.editor.initialize( id, {
                tinymce: {
                    wpautop: true,
                    toolbar1: 'bold,italic,underline,bullist,numlist,alignleft,aligncenter,alignright,link,unlink,undo,redo',
                    setup: function ( ed ) { ed.on( 'keyup change', function () { evdaCheckSalutation( '__editor' ); } ); }
                },
                quicktags: { buttons: 'strong,em,ul,ol,li,link,close' }
            } );
        } else {
            $( '#' + id ).val( text || '' );
        }
        evdaCheckSalutation( '__editor' );
    }

    $( document ).on( 'tinymce-editor-init', function ( event, editor ) {
        if ( editor && editor.id && 0 === editor.id.indexOf( 'evda_tpl_' ) ) {
            var slug = editor.id.substring( 'evda_tpl_'.length );
            editor.on( 'keyup change', function () { evdaCheckSalutation( slug ); } );
            evdaCheckSalutation( slug );
        }
    } );

    function evdaCheckSalutation( slug ) {
        var id   = evdaEditorId( slug );
        var $row = $( '.evda-salutation-warning[data-slug="' + slug + '"]' );
        if ( ! document.getElementById( id ) || ! $row.length ) return;
        var text    = evdaStripTags( evdaEditorGet( id ) );
        var opening = String( $( '.evda-opening-input[data-slug="' + slug + '"]' ).val() || '' ).trim();
        var closing = String( $( '.evda-closing-input[data-slug="' + slug + '"]' ).val() || '' ).trim();
        var dupOpen  = '' !== opening && /^\s*(to whom it may concern|dear\b)/i.test( text );
        var dupClose = '' !== closing && /(sincerely|faithfully|regards|truly)\s*,?\s*(\r?\n[^\r\n]{0,80})?\s*$/i.test( text );
        var message  = '';
        if ( dupOpen && dupClose ) {
            message = __( 'The template already starts with its own salutation and ends with its own sign-off, so letters would show both twice.', 'employee-verification-document-authentication' );
        } else if ( dupOpen ) {
            message = __( 'The template already starts with its own salutation, so letters would show it twice.', 'employee-verification-document-authentication' );
        } else if ( dupClose ) {
            message = __( 'The template already ends with its own sign-off, so letters with a signature would show it twice.', 'employee-verification-document-authentication' );
        }
        $row.find( '.evda-salutation-warning-text' ).text( message + ' ' );
        $row.find( '.evda-salutation-fix' ).data( 'dupOpen', dupOpen ).data( 'dupClose', dupClose );
        $row.toggleClass( 'evda-hidden', '' === message );
    }

    $( document ).on( 'input change', '.evda-opening-input, .evda-closing-input', function () {
        evdaCheckSalutation( String( $( this ).data( 'slug' ) ) );
    } );
    $( document ).on( 'input change', 'textarea.evda-salutation-check, textarea[id^="evda_tpl_"]', function () {
        var id = String( this.id );
        evdaCheckSalutation( 'evda-lt-template' === id ? '__editor' : id.replace( 'evda_tpl_', '' ) );
    } );

    $( document ).on( 'click', '.evda-salutation-fix', function () {
        var slug = String( $( this ).data( 'slug' ) );
        if ( $( this ).data( 'dupOpen' ) ) {
            $( '.evda-opening-input[data-slug="' + slug + '"]' ).val( '' );
        }
        if ( $( this ).data( 'dupClose' ) ) {
            $( '.evda-closing-input[data-slug="' + slug + '"]' ).val( '' );
        }
        evdaCheckSalutation( slug );
        if ( '__editor' !== slug ) {
            alert( __( 'Done. Click "Save Changes" to keep the change.', 'employee-verification-document-authentication' ) );
        }
    } );

    $.each( [ 'internship', 'experience' ], function ( i, slug ) { evdaCheckSalutation( slug ); } );

    // =========================================================================
    // Placeholder picker and preview (1.8.0)
    // =========================================================================
    $( document ).on( 'click', '.evda-ph-insert', function () {
        var ph = String( $( this ).data( 'ph' ) );
        var id = String( $( this ).closest( '.evda-ph-picker' ).data( 'editor' ) );
        var ed = evdaTiny( id );
        if ( ed ) {
            ed.focus();
            ed.insertContent( ph );
            ed.fire( 'change' );
            return;
        }
        var el = document.getElementById( id );
        if ( ! el ) return;
        var start = el.selectionStart || 0;
        var end   = el.selectionEnd || 0;
        el.value  = el.value.substring( 0, start ) + ph + el.value.substring( end );
        el.selectionStart = el.selectionEnd = start + ph.length;
        el.focus();
        $( el ).trigger( 'input' );
    } );

    // Extra fields of the letter type being edited become placeholder buttons too.
    $( document ).on( 'input', '#evda-lt-ef-rows [name="ef_key[]"]', evdaRefreshExtraPlaceholders );
    function evdaRefreshExtraPlaceholders() {
        var $box = $( '.evda-ph-picker[data-editor="evda-lt-template"] .evda-ph-extra' );
        $box.empty();
        $( '#evda-lt-ef-rows [name="ef_key[]"]' ).each( function () {
            var key = String( $( this ).val() || '' ).toLowerCase().replace( /[^a-z0-9_]/g, '' );
            if ( key ) {
                $box.append( $( '<button type="button" class="button button-small evda-ph-insert">' ).attr( 'data-ph', '{' + key + '}' ).text( '{' + key + '}' ) );
            }
        } );
        if ( $box.children().length ) {
            $box.prepend( $( '<span class="evda-ph-group-label">' ).text( __( 'Extra fields:', 'employee-verification-document-authentication' ) + ' ' ) );
        }
    }

    // Preview: posts what is on screen (not saved) to a new tab.
    $( document ).on( 'click', '.evda-preview-btn', function () {
        var type   = String( $( this ).data( 'type' ) );
        var $form  = $( '#evda-preview-form' );
        var values = {};
        if ( window.tinymce ) { window.tinymce.triggerSave(); }
        $( '#evda-settings-form' ).find( 'input, select, textarea' ).each( function () {
            var name = this.name;
            if ( ! name || 0 !== name.indexOf( 'evda_' ) ) return;
            if ( 'checkbox' === this.type ) {
                if ( /\[\]$/.test( name ) ) { if ( this.checked ) { values[ name ] = ( values[ name ] || [] ).concat( [ this.value ] ); } return; }
                values[ name ] = this.checked ? this.value : '';
                return;
            }
            if ( 'radio' === this.type && ! this.checked ) return;
            values[ name ] = $( this ).val();
        } );
        if ( '__editor' === type ) {
            type = String( $( '#evda-lt-slug' ).val() || '' );
            if ( ! type || '1' !== $( '#evda-lt-is-edit' ).val() ) {
                alert( __( 'Save the new letter type first, then preview it.', 'employee-verification-document-authentication' ) );
                return;
            }
            values[ 'evda_letter_template_' + type ]   = evdaEditorGet( 'evda-lt-template' );
            values[ 'evda_opening_line_' + type ]      = $( '#evda-lt-opening' ).val();
            values[ 'evda_closing_line_' + type ]      = $( '#evda-lt-closing' ).val();
            values[ 'evda_reference_pattern_' + type ] = $( '#evda-lt-reference' ).val();
        } else {
            values[ 'evda_letter_template_' + type ] = evdaEditorGet( evdaEditorId( type ) );
        }
        $form.find( '.evda-dyn' ).remove();
        $form.append( $( '<input type="hidden" class="evda-dyn" name="letter_type">' ).val( type ) );
        $.each( values, function ( name, value ) {
            // evda_letter_margins[top] -> values[evda_letter_margins][top]
            var cut   = name.indexOf( '[' );
            var field = cut < 0 ? 'values[' + name + ']' : 'values[' + name.substring( 0, cut ) + ']' + name.substring( cut );
            if ( Array.isArray( value ) ) {
                $.each( value, function ( i, v ) { $form.append( $( '<input type="hidden" class="evda-dyn">' ).attr( 'name', field ).val( v ) ); } );
            } else {
                $form.append( $( '<input type="hidden" class="evda-dyn">' ).attr( 'name', field ).val( value ) );
            }
        } );
        $form.trigger( 'submit' );
    } );

    // =========================================================================
    // Employees list checkboxes. They appear only when an add-on adds bulk
    // actions (filter evda_employee_bulk_actions, 1.8.6); the add-on's own
    // script handles the Apply button.
    // =========================================================================
    $( document ).on( 'change', '#evda-select-all', function () {
        $( '.evda-emp-cb' ).prop( 'checked', this.checked );
    } );

})(jQuery);
