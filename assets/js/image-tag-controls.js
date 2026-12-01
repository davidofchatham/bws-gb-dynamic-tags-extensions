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

	// The picture, the Select/Change/Remove buttons and the media frame, for a value this file's
	// callers keep in their own shape: the fallback option (`media,<ID>`, a bare id, a URL) and the
	// `media` root's argument (the id alone). `onPick( id )` and `onClear()` write it back.
	function MediaPickerBody( props ) {
		var id = props.id;

		// Preview URL: re-fetched from core store by ID on reopen because only
		// the ID is persisted in the tag string (URLs would corrupt the tag parser).
		// A pre-1.7.3 URL has no ID to fetch, so it shows as stored.
		var media = ( id && wp.data && wp.data.useSelect )
			? wp.data.useSelect( function ( select ) {
				return select( 'core' ).getMedia( parseInt( id, 10 ) );
			}, [ id ] )
			: null;
		var url = ( media && media.source_url ) ? media.source_url : props.url;
		// An audio or PDF attachment has no picture to show: name it instead of drawing a broken image.
		var notImage = !! ( media && media.mime_type && 0 !== String( media.mime_type ).indexOf( 'image/' ) );
		var name = notImage ? ( ( media.title && media.title.rendered ) || media.slug || ( '#' + id ) ) : '';

		function open() {
			if ( ! window.wp || ! wp.media ) { return; }
			var frame = wp.media( {
				title: props.frameTitle, button: { text: __( 'Select', 'generateblocks' ) },
				multiple: false, library: props.anyType ? {} : { type: 'image' },
			} );
			frame.on( 'select', function () {
				var att = frame.state().get( 'selection' ).first().toJSON();
				if ( att.id ) {
					props.onPick( att.id );
				} else {
					props.onClear();
				}
			} );
			frame.open();
		}

		return el( BaseControl, { label: props.label },
			( id || props.url )
				? el( Fragment, null,
					notImage
						? el( 'p', { style: { margin: '0 0 4px' } }, name )
						: el( 'img', { src: url, style: { maxWidth: '100%', maxHeight: '80px', display: 'block', marginBottom: '4px' } } ),
					el( Button, { variant: 'secondary', onClick: open }, __( 'Change', 'generateblocks' ) ),
					el( Button, { variant: 'link', isDestructive: true, onClick: props.onClear, style: { marginLeft: '8px' } }, __( 'Remove', 'generateblocks' ) )
				)
				: el( Button, { variant: 'secondary', onClick: open }, props.selectLabel )
		);
	}

	function MediaPickerControl( props ) {
		var ctx      = props.context;
		var state    = ctx.state || {};
		var setState = ctx.setState;
		var key      = props.optionKey;
		var stored   = shape.read( state[ key ] );

		return el( MediaPickerBody, {
			label: props.label,
			id: stored.id,
			url: stored.url,
			frameTitle: __( 'Select Fallback Image', 'generateblocks' ),
			selectLabel: __( 'Select Image', 'generateblocks' ),
			onPick: function ( id ) {
				setState( Object.assign( {}, state, ( function () { var o = {}; o[ key ] = shape.write( id ); return o; }() ) ) );
			},
			onClear: function () {
				// Drop the key entirely (not set ''), matching GB's native
				// handleChange — otherwise the serializer emits a bare `fallback:`.
				var newState = Object.assign( {}, state );
				delete newState[ key ];
				setState( newState );
			}
		} );
	}

	// The `media` chain root's ARGUMENT control (FW-197): the root row declares
	// `control: 'bws-media-picker'` and the chain editor looks it up here by that name. The value
	// is the attachment id alone (the chain spells `media,<ID>`); any attachment type, because the
	// media item read renders an audio or PDF attachment's own thumbnail when it has one.
	function MediaRootPicker( props ) {
		return el( MediaPickerBody, {
			label: props.label,
			id: String( props.value || '' ),
			url: '',
			anyType: true,
			frameTitle: __( 'Select Media Item', 'generateblocks' ),
			selectLabel: __( 'Select Media', 'generateblocks' ),
			onPick: function ( id ) { props.onChange( String( id ) ); },
			onClear: function () { props.onChange( '' ); }
		} );
	}
	window.bwsRootArgControls = window.bwsRootArgControls || {};
	window.bwsRootArgControls[ 'bws-media-picker' ] = MediaRootPicker;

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
