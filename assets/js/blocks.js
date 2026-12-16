/**
 * Blocks "Document Verification" and "Employee Verification" (1.9.6).
 *
 * Plain script, no build step. The front end is rendered in PHP from the same
 * shortcodes ([evda_document_verification], [evda_employee_verification]); the
 * editor shows that output through ServerSideRender.
 */
( function ( wp, data ) {
	'use strict';
	if ( ! wp || ! wp.blocks || ! data ) {
		return;
	}

	var el = wp.element.createElement;
	var Fragment = wp.element.Fragment;
	var __ = wp.i18n.__;
	var be = wp.blockEditor || wp.editor;
	var c = wp.components;
	var ServerSideRender = wp.serverSideRender;
	var NO = [ 'no', 'false', '0', 'off' ];

	function keysOf( options ) {
		return options.map( function ( o ) { return o.value; } );
	}

	/** Attributes from a shortcode's named attributes (unknown detail keys dropped). */
	function attrsFromNamed( named, options ) {
		named = named || {};
		var known = keysOf( options );
		var showForm = NO.indexOf( String( undefined === named.show_form ? 'yes' : named.show_form ).trim().toLowerCase() ) === -1;
		var fields = String( named.fields || '' ).split( ',' ).map( function ( s ) {
			return s.trim().toLowerCase();
		} ).filter( function ( s ) {
			return known.indexOf( s ) !== -1;
		} );
		return { showForm: showForm, fields: fields };
	}

	function shortcodeText( tag, attributes ) {
		var text = '[' + tag;
		if ( false === attributes.showForm ) {
			text += ' show_form="no"';
		}
		if ( attributes.fields && attributes.fields.length ) {
			text += ' fields="' + attributes.fields.join( ',' ) + '"';
		}
		return text + ']';
	}

	function currentPostId() {
		var editor = wp.data && wp.data.select( 'core/editor' );
		return editor && editor.getCurrentPostId ? editor.getCurrentPostId() : 0;
	}

	function register( name, tag, options, pageId, help ) {
		wp.blocks.registerBlockType( name, {
			// Same as block.json: block API 3, ready for the iframe editor (WordPress 7.0+).
			apiVersion: 3,
			edit: function ( props ) {
				var attributes = props.attributes;
				var fields = attributes.fields || [];
				var blockProps = be.useBlockProps ? be.useBlockProps() : { className: props.className };
				var postId = currentPostId();
				var pageNote = null;

				if ( postId && pageId !== postId ) {
					pageNote = el( c.Notice, { status: 'info', isDismissible: false, className: 'evda-block-page-note' },
						pageId
							? __( 'Verification links and QR codes open the page chosen in Employee Verify > Settings > General, not this one. Choose this page there if visitors should land here.', 'employee-verification-document-authentication' )
							: __( 'No verification page is chosen yet. Choose this page in Employee Verify > Settings > General so verification links and QR codes open it.', 'employee-verification-document-authentication' ),
						' ',
						el( 'a', { href: data.settingsUrl, target: '_blank', rel: 'noopener noreferrer' }, __( 'Open settings', 'employee-verification-document-authentication' ) )
					);
				}

				var checkboxes = options.map( function ( o ) {
					return el( c.CheckboxControl, {
						key: o.value,
						label: o.label,
						checked: fields.indexOf( o.value ) !== -1,
						onChange: function ( on ) {
							var next = fields.filter( function ( f ) { return f !== o.value; } );
							if ( on ) {
								next.push( o.value );
							}
							// Keep the order of the settings list.
							next = keysOf( options ).filter( function ( k ) { return next.indexOf( k ) !== -1; } );
							props.setAttributes( { fields: next } );
						}
					} );
				} );

				return el( Fragment, null,
					el( be.InspectorControls, null,
						el( c.PanelBody, { title: __( 'Verification form', 'employee-verification-document-authentication' ), initialOpen: true },
							pageNote,
							el( c.ToggleControl, {
								label: __( 'Show the search form', 'employee-verification-document-authentication' ),
								help: help,
								checked: false !== attributes.showForm,
								onChange: function ( on ) { props.setAttributes( { showForm: !! on } ); }
							} ),
							el( 'p', { className: 'components-base-control__label' }, el( 'strong', null, __( 'Details to show', 'employee-verification-document-authentication' ) ) ),
							checkboxes,
							el( 'p', { className: 'description' }, __( 'Tick nothing to show every detail allowed in Employee Verify > Settings > Verification. You can hide details here, never show more than the settings allow.', 'employee-verification-document-authentication' ) )
						)
					),
					el( 'div', blockProps,
						el( c.Disabled, null,
							el( ServerSideRender, { block: name, attributes: attributes } )
						)
					)
				);
			},
			save: function () {
				return null;
			},
			transforms: {
				from: [
					{
						type: 'shortcode',
						tag: tag,
						transform: function ( named ) {
							return wp.blocks.createBlock( name, attrsFromNamed( named && named.named ? named.named : named, options ) );
						}
					},
					{
						type: 'block',
						blocks: [ 'core/shortcode' ],
						isMatch: function ( attrs ) {
							return !! ( attrs && attrs.text && wp.shortcode.next( tag, attrs.text ) );
						},
						transform: function ( attrs ) {
							var found = wp.shortcode.next( tag, attrs.text );
							return wp.blocks.createBlock( name, attrsFromNamed( found ? found.shortcode.attrs.named : {}, options ) );
						}
					}
				],
				to: [
					{
						type: 'block',
						blocks: [ 'core/shortcode' ],
						transform: function ( attributes ) {
							return wp.blocks.createBlock( 'core/shortcode', { text: shortcodeText( tag, attributes ) } );
						}
					}
				]
			}
		} );
	}

	register(
		'evda/document-verification',
		'evda_document_verification',
		data.documentFields || [],
		parseInt( data.documentPage, 10 ) || 0,
		__( 'Off: only the result is shown, for visitors who arrive by a verification link or QR code.', 'employee-verification-document-authentication' )
	);
	register(
		'evda/employee-verification',
		'evda_employee_verification',
		data.employeeFields || [],
		parseInt( data.employeePage, 10 ) || 0,
		__( 'Off: only the result is shown, for searches sent here from an employee verification form on another page.', 'employee-verification-document-authentication' )
	);
}( window.wp, window.EVDA_BLOCKS ) );
