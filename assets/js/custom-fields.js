/**
 * Settings > Custom Fields (1.9.7): list of custom employee fields with an editor card.
 *
 * Every field is a row of the list that holds the hidden inputs posted to
 * options.php (evda_custom_field_defs[label|key|help][] in list order, plus any
 * add-on values named in the editor through data-name="...%key%..."). Adding,
 * updating or deleting a field saves the tab at once; a new order is saved with
 * the Save Changes button.
 */
( function ( $ ) {
    'use strict';

    var __      = window.wp && wp.i18n ? wp.i18n.__ : function ( s ) { return s; };
    var sprintf = window.wp && wp.i18n ? wp.i18n.sprintf : function ( s, a ) { return String( s ).replace( '%s', a ); };

    $( function () {
        var $root = $( '#evda-cf' );
        if ( ! $root.length ) {
            return;
        }
        var $form    = $root.closest( 'form' );
        var $editor  = $( '#evda-cf-editor' );
        var $rows    = $( '#evda-cf-rows' );
        var $list    = $( '#evda-cf-list' );
        var $empty   = $( '#evda-cf-empty' );
        var $error   = $( '#evda-cf-error' );
        var $label   = $( '#evda-cf-f-label' );
        var $key     = $( '#evda-cf-f-key' );
        var $type    = $( '#evda-cf-f-type' );
        var $help    = $( '#evda-cf-f-help' );
        var $apply   = $( '#evda-cf-apply' );
        var $current = null;   // Row being edited, null when adding.
        var keyTouched = false; // The key was typed by hand (stop following the label).
        var dirty    = false;
        var saving   = false;

        // ── Helpers ───────────────────────────────────────────────────────
        function slugify( text ) {
            var t = String( text ).toLowerCase();
            if ( t.normalize ) {
                t = t.normalize( 'NFD' ).replace( /[\u0300-\u036f]/g, '' ); // é -> e
            }
            return t.replace( /[^a-z0-9]+/g, '_' ).replace( /^_+|_+$/g, '' ).slice( 0, 60 );
        }

        function nameFor( template, key ) {
            return String( template ).split( '%key%' ).join( key );
        }

        /** Editor inputs that belong to the chosen type (rows without data-types always do). */
        function activeProps() {
            var type = $type.val();
            return $editor.find( '.evda-cf-prop' ).filter( function () {
                var $row  = $( this ).closest( '.evda-cf-editor__row[data-types]' );
                if ( ! $row.length ) return true;
                return ( ' ' + $row.attr( 'data-types' ) + ' ' ).indexOf( ' ' + type + ' ' ) !== -1;
            } );
        }

        function showTypeRows() {
            var type = $type.val();
            $editor.find( '.evda-cf-editor__row[data-types]' ).each( function () {
                var on = ( ' ' + $( this ).attr( 'data-types' ) + ' ' ).indexOf( ' ' + type + ' ' ) !== -1;
                $( this ).prop( 'hidden', ! on );
            } );
        }

        function showError( msg, $focus ) {
            $error.find( 'p' ).text( msg );
            $error.prop( 'hidden', false );
            if ( $focus ) {
                $focus.attr( 'aria-invalid', 'true' ).trigger( 'focus' );
            }
        }

        function clearError() {
            $error.prop( 'hidden', true ).find( 'p' ).text( '' );
            $editor.find( '[aria-invalid]' ).removeAttr( 'aria-invalid' );
        }

        function refreshList() {
            var count = $rows.children( '.evda-cf-item' ).length;
            $list.prop( 'hidden', 0 === count );
            $empty.prop( 'hidden', count > 0 );
            $( '#evda-cf-sort-hint' ).prop( 'hidden', count < 2 );
        }

        /** Type label and badges of a row, read from its hidden inputs. */
        function describeRow( $row ) {
            var key    = $row.attr( 'data-key' );
            var values = {};
            $row.find( '.evda-cf-item__props input' ).each( function () {
                values[ this.name ] = this.value;
            } );
            var typeName = $type.attr( 'data-name' );
            var type     = typeName && values[ nameFor( typeName, key ) ] ? values[ nameFor( typeName, key ) ] : 'text';
            var $opt     = $type.find( 'option' ).filter( function () { return this.value === type; } );
            $row.find( '.evda-cf-type' ).text( $opt.length ? $opt.text() : type );

            var $badges = $row.find( '.evda-cf-badges' ).empty();
            $editor.find( '.evda-cf-prop[data-badge]' ).each( function () {
                var name = $( this ).attr( 'data-name' );
                if ( name && values[ nameFor( name, key ) ] && '0' !== values[ nameFor( name, key ) ] ) {
                    $badges.append( $( '<span class="evda-cf-badge">' ).text( $( this ).attr( 'data-badge' ) ) );
                }
            } );
            if ( $row.find( '.evda-cf-in-help' ).val() ) {
                $badges.append( $( '<span class="evda-cf-badge evda-cf-badge--muted">' ).text( __( 'Help text', 'employee-verification-document-authentication' ) ) );
            }
            if ( ! $badges.children().length ) {
                $badges.append( $( '<span class="evda-cf-none">' ).text( '—' ) );
            }
        }

        // ── Editor ────────────────────────────────────────────────────────
        function openEditor( $row ) {
            $current   = $row && $row.length ? $row : null;
            keyTouched = false;
            clearError();

            var editing = !! $current;
            var title   = $( '#evda-cf-editor-title' );
            title.text( title.attr( editing ? 'data-edit' : 'data-add' ) );
            $apply.text( $apply.attr( editing ? 'data-edit' : 'data-add' ) );

            // Reset add-on inputs, then load the row's values.
            $editor.find( '.evda-cf-prop' ).each( function () {
                if ( this.type === 'checkbox' || this.type === 'radio' ) {
                    this.checked = false;
                } else if ( this.tagName === 'SELECT' ) {
                    this.selectedIndex = 0;
                } else {
                    this.value = '';
                }
            } );

            if ( editing ) {
                var key    = $current.attr( 'data-key' );
                var values = {};
                $current.find( '.evda-cf-item__props input' ).each( function () {
                    values[ this.name ] = this.value;
                } );
                $label.val( $current.find( '.evda-cf-in-label' ).val() );
                $key.val( key );
                $help.val( $current.find( '.evda-cf-in-help' ).val() );
                $editor.find( '.evda-cf-prop[data-name]' ).each( function () {
                    var name = nameFor( $( this ).attr( 'data-name' ), key );
                    if ( ! Object.prototype.hasOwnProperty.call( values, name ) ) return;
                    if ( this.type === 'checkbox' || this.type === 'radio' ) {
                        this.checked = values[ name ] === this.value;
                    } else {
                        $( this ).val( values[ name ] );
                    }
                } );
                if ( ! $type.val() ) {
                    $type.val( 'text' );
                }
                keyTouched = true;
            } else {
                $label.val( '' );
                $key.val( '' );
                $help.val( '' );
                $type.val( 'text' );
            }

            var locked = editing && '1' === $current.attr( 'data-saved' );
            $key.prop( 'readonly', locked );
            $( '#evda-cf-key-locked' ).prop( 'hidden', ! locked );
            $( '#evda-cf-key-help' ).prop( 'hidden', locked );

            showTypeRows();
            $editor.prop( 'hidden', false );
            $( '#evda-cf-add' ).prop( 'disabled', true );
            $editor[0].scrollIntoView( { behavior: 'smooth', block: 'nearest' } );
            $label.trigger( 'focus' );
        }

        function closeEditor() {
            $editor.prop( 'hidden', true );
            $( '#evda-cf-add' ).prop( 'disabled', false ).trigger( 'focus' );
            $current = null;
            clearError();
        }

        function validate() {
            clearError();
            var label = String( $label.val() || '' ).trim();
            var key   = String( $key.val() || '' ).trim();
            if ( '' === label ) {
                showError( __( 'Please enter a field label.', 'employee-verification-document-authentication' ), $label );
                return false;
            }
            if ( '' === key ) {
                showError( __( 'Please enter a field key.', 'employee-verification-document-authentication' ), $key );
                return false;
            }
            if ( ! $key.prop( 'readonly' ) && ! /^[a-z0-9_]+$/.test( key ) ) {
                showError( __( 'The field key can only contain lowercase letters, numbers and underscores.', 'employee-verification-document-authentication' ), $key );
                return false;
            }
            var taken = false;
            $rows.children( '.evda-cf-item' ).each( function () {
                if ( ( ! $current || this !== $current[0] ) && $( this ).attr( 'data-key' ) === key ) {
                    taken = true;
                }
            } );
            if ( taken ) {
                /* translators: %s: field key */
                showError( sprintf( __( 'Another field already uses the key "%s". Each field needs its own key.', 'employee-verification-document-authentication' ), key ), $key );
                return false;
            }
            var ok = true;
            activeProps().each( function () {
                if ( ok && this.checkValidity && ! this.checkValidity() ) {
                    showError( this.validationMessage || __( 'Please check the highlighted value.', 'employee-verification-document-authentication' ), $( this ) );
                    ok = false;
                }
            } );
            return ok;
        }

        function applyEditor() {
            if ( ! validate() ) {
                return;
            }
            var label = String( $label.val() || '' ).trim();
            var key   = String( $key.val() || '' ).trim();
            var help  = String( $help.val() || '' ).trim();
            var $row  = $current;
            if ( ! $row ) {
                $row = $( $( '#evda-cf-row-template' ).html().trim() );
                $rows.append( $row );
            }
            $row.attr( 'data-key', key );
            $row.find( '.evda-cf-item__label' ).text( label );
            $row.find( '.evda-cf-item__key' ).text( key );
            $row.find( '.evda-cf-item__help' ).text( help );
            $row.find( '.evda-cf-in-label' ).val( label );
            $row.find( '.evda-cf-in-key' ).val( key );
            $row.find( '.evda-cf-in-help' ).val( help );

            // Rewrite the add-on values from the editor (values of hidden rows are left out).
            var $props = $row.find( '.evda-cf-item__props' );
            var names  = {};
            $editor.find( '.evda-cf-prop[data-name]' ).each( function () {
                names[ $( this ).attr( 'data-name' ) ] = true;
            } );
            $props.children( 'input' ).each( function () {
                var input = this;
                $.each( names, function ( tpl ) {
                    var re = new RegExp( '^' + tpl.replace( /[.*+?^${}()|[\]\\]/g, '\\$&' ).split( '%key%' ).join( '[a-z0-9_-]*' ) + '$' );
                    if ( re.test( input.name ) ) {
                        $( input ).remove();
                        return false;
                    }
                } );
            } );
            activeProps().filter( '[data-name]' ).each( function () {
                if ( ( this.type === 'checkbox' || this.type === 'radio' ) && ! this.checked ) {
                    return;
                }
                $props.append( $( '<input type="hidden">' ).attr( 'name', nameFor( $( this ).attr( 'data-name' ), key ) ).val( $( this ).val() ) );
            } );

            describeRow( $row );
            refreshList();
            save();
        }

        function save() {
            saving = true;
            $apply.prop( 'disabled', true ).addClass( 'is-busy' );
            $form.find( '[type=submit]' ).prop( 'disabled', true );
            HTMLFormElement.prototype.submit.call( $form[0] );
        }

        // ── Events ────────────────────────────────────────────────────────
        $( '#evda-cf-add' ).on( 'click', function () { openEditor( null ); } );
        $( '#evda-cf-cancel' ).on( 'click', closeEditor );
        $apply.on( 'click', applyEditor );
        $type.on( 'change', showTypeRows );

        $label.on( 'input', function () {
            if ( ! keyTouched && ! $key.prop( 'readonly' ) ) {
                $key.val( slugify( $label.val() ) );
            }
        } );
        $key.on( 'input', function () {
            keyTouched = true;
            var clean = this.value.toLowerCase().replace( /[\s-]+/g, '_' ).replace( /[^a-z0-9_]/g, '' );
            if ( clean !== this.value ) {
                this.value = clean;
            }
        } );

        // Enter inside the editor applies it instead of submitting the whole form.
        $editor.on( 'keydown', 'input', function ( e ) {
            if ( 13 === e.which ) {
                e.preventDefault();
                applyEditor();
            }
        } );
        $editor.on( 'keydown', function ( e ) {
            if ( 27 === e.which ) {
                closeEditor();
            }
        } );

        $rows.on( 'click', '.evda-cf-edit', function () {
            openEditor( $( this ).closest( '.evda-cf-item' ) );
        } );

        $rows.on( 'click', '.evda-cf-delete', function () {
            var $row  = $( this ).closest( '.evda-cf-item' );
            var label = $row.find( '.evda-cf-in-label' ).val();
            /* translators: %s: field label */
            var msg = sprintf( __( 'Delete the field "%s"?', 'employee-verification-document-authentication' ), label ) + '\n\n' +
                __( 'It disappears from the employee form, the CSV file and the ID card choices. Values already entered stay in each employee\'s record until that employee is saved again, and letters with fixed content never change.', 'employee-verification-document-authentication' );
            // eslint-disable-next-line no-alert
            if ( ! window.confirm( msg ) ) {
                return;
            }
            if ( $current && $current[0] === $row[0] ) {
                closeEditor();
            }
            $row.remove();
            refreshList();
            save();
        } );

        function moved() {
            dirty = true;
            $( '#evda-cf-dirty' ).prop( 'hidden', false );
        }
        $rows.on( 'click', '.evda-cf-up', function () {
            var $row = $( this ).closest( '.evda-cf-item' );
            if ( $row.prev().length ) {
                $row.insertBefore( $row.prev() );
                $( this ).trigger( 'focus' );
                moved();
            }
        } );
        $rows.on( 'click', '.evda-cf-down', function () {
            var $row = $( this ).closest( '.evda-cf-item' );
            if ( $row.next().length ) {
                $row.insertAfter( $row.next() );
                $( this ).trigger( 'focus' );
                moved();
            }
        } );
        if ( $.fn.sortable ) {
            $rows.sortable( {
                handle: '.evda-cf-handle',
                axis: 'y',
                placeholder: 'evda-cf-placeholder',
                helper: function ( e, tr ) {
                    // Keep the column widths while dragging.
                    var $cells = tr.children();
                    var $clone = tr.clone();
                    $clone.children().each( function ( i ) { $( this ).width( $cells.eq( i ).width() ); } );
                    return $clone;
                },
                update: moved
            } );
        }

        $form.on( 'submit', function () { saving = true; } );
        $( window ).on( 'beforeunload', function () {
            if ( ( dirty || ! $editor.prop( 'hidden' ) && ( $label.val() || $key.val() ) ) && ! saving ) {
                return __( 'You have unsaved changes.', 'employee-verification-document-authentication' );
            }
        } );

        // Type labels and badges for the saved rows.
        $rows.children( '.evda-cf-item' ).each( function () { describeRow( $( this ) ); } );
        refreshList();

        // Links ending in #add (for example from the employee screen) open the editor.
        if ( '#add' === window.location.hash ) {
            openEditor( null );
        }
    } );
}( jQuery ) );
