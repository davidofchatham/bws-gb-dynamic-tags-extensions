/**
 * Custom image tag controls for BWS dynamic tags.
 *
 * Registers one custom control type via the generateblocks.editor.tagSpecificControls filter:
 *
 *   bws-media-picker — WP media library picker; stores `media,<ID>` in the option key (a bare
 *   attachment ID, the shape before FW-197, and a pre-1.7.3 URL still read back).
 *   (URLs cannot be embedded in tag option values — colons and pipes corrupt the
 *   tag-string parser on reopen. See docs/gb-constraints.md §Tag-string-unsafe values.)
 *
 * Image size is handled by the bws-as-size composite (assets/js/as-size-control.js) as of
 * v1.16.0 — size folds into the `as` value (`as:url,medium`); GB's native 'image-size'
 * support is dropped. This file now owns only the fallback media picker.
 *
 * @package BWS_Dynamic_Tags
 * @since   1.6.0
 */
( function () {
	'use strict';

	// The stored value's shape. PHP twin and owner of what each shape means: bws_media_fallback_id().
	// Published before the editor guard below so a harness can reach it.
	var shape = {
		write: function ( id ) { return 'media,' + id; },
		read: function ( value ) {
			var v = String( value || '' );
			var m = /^(?:media,)?(\d+)$/.exec( v );
			if ( m ) { return { id: m[ 1 ], url: '' }; }
			return { id: '', url: /^https?:\/\//.test( v ) ? v : '' };
		},
	};
	window.bwsMediaFallbackShape = shape;

	if ( ! window.wp || ! wp.hooks || ! wp.element || ! wp.components ) {
		return;
	}

	var el          = wp.element.createElement;
	var Fragment    = wp.element.Fragment;
	var Button      = wp.components.Button;
	var BaseControl = wp.components.BaseControl;
	var __          = wp.i18n ? wp.i18n.__ : function ( s ) { return s; };

	// --- Media picker ---

	function MediaPickerControl( props ) {
		var ctx      = props.context;
		var state    = ctx.state || {};
		var setState = ctx.setState;
		var key      = props.optionKey;
		var stored   = shape.read( state[ key ] );
		var id       = stored.id;

		// Preview URL: re-fetched from core store by ID on reopen because only
		// the ID is persisted in the tag string (URLs would corrupt the tag parser).
		// A pre-1.7.3 URL has no ID to fetch, so it shows as stored.
		var media = ( id && wp.data && wp.data.useSelect )
			? wp.data.useSelect( function ( select ) {
				return select( 'core' ).getMedia( parseInt( id, 10 ) );
			}, [ id ] )
			: null;
		var url = ( media && media.source_url ) ? media.source_url : stored.url;

		function open() {
			if ( ! window.wp || ! wp.media ) { return; }
			var frame = wp.media( {
				title: __( 'Select Fallback Image', 'generateblocks' ), button: { text: __( 'Select', 'generateblocks' ) },
				multiple: false, library: { type: 'image' },
			} );
			frame.on( 'select', function () {
				var att = frame.state().get( 'selection' ).first().toJSON();
				var newState = Object.assign( {}, state );
				if ( att.id ) {
					newState[ key ] = shape.write( att.id );
				} else {
					delete newState[ key ];
				}
				setState( newState );
			} );
			frame.open();
		}

		function clear() {
			// Drop the key entirely (not set ''), matching GB's native
			// handleChange — otherwise the serializer emits a bare `fallback:`.
			var newState = Object.assign( {}, state );
			delete newState[ key ];
			setState( newState );
		}

		return el( BaseControl, { label: props.label },
			( id || stored.url )
				? el( Fragment, null,
					el( 'img', { src: url, style: { maxWidth: '100%', maxHeight: '80px', display: 'block', marginBottom: '4px' } } ),
					el( Button, { variant: 'secondary', onClick: open }, __( 'Change', 'generateblocks' ) ),
					el( Button, { variant: 'link', isDestructive: true, onClick: clear, style: { marginLeft: '8px' } }, __( 'Remove', 'generateblocks' ) )
				)
				: el( Button, { variant: 'secondary', onClick: open }, __( 'Select Image', 'generateblocks' ) )
		);
	}

	// --- Filter ---

	function imageTagControlsFilter( element, allOptions, context ) {
		if ( ! element || ! allOptions || ! context ) { return element; }

		var cfg = allOptions[ element.key ];
		if ( ! cfg ) { return element; }

		if ( 'bws-media-picker' === cfg.type ) {
			return el( MediaPickerControl, { key: element.key, optionKey: element.key, label: cfg.label, context: context } );
		}

		return element;
	}

	wp.hooks.addFilter(
		'generateblocks.editor.tagSpecificControls',
		'bws/image-tag-controls',
		imageTagControlsFilter
	);

} )();
