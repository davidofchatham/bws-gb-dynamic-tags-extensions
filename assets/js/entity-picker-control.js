/**
 * Entity picker control (`bws-entity-picker`) for a chain root's ARGUMENT (FW-39).
 *
 * NOT registered via `generateblocks.editor.tagSpecificControls` — a root's argument is
 * not an option key with a `type`, it is a value carried INSIDE the chain wire's position
 * 0 (`bws_fold_chain_root_arg()`). The component is exposed for COMPOSITION instead
 * (`window.bwsEntityPickerControl`), the same pattern `field-combo-control.js` uses for
 * the same reason, and `slot-fold-control.js`'s `chainSteps()` mounts it at position 0
 * when the selected root's row declares `arg.control === 'bws-entity-picker'` — the ONE
 * place a chain's root and its steps are both rendered, for base tags, `{{join}}` fields
 * and `try_` attempts alike (D11, D15, D18's acceptance criterion: "the same picker").
 *
 * DELIBERATELY NOT the field-discovery envelope shape (D14): a field vocabulary is
 * bounded and ships up front; an entity vocabulary is not, so this control queries the
 * entity-lookup REST route (`includes/rest/entity-lookup.php`) on demand rather than
 * reading an inlined global.
 *
 * NO MINIMUM-CHARACTER GATE (D17): the browse fetch runs with an EMPTY search on mount,
 * so the list opens populated rather than waiting for the first keystroke.
 *
 * THE GROUP FILTER IS REQUEST-TIME UI STATE AND NEVER PART OF THE STORED WIRE (D16). It
 * rides the browse request as the route's `group` param, because the server caps each
 * group's rows and a client-side narrowing of a capped list would hide entities. The
 * filter's option set is a bounded, stable list inlined into the page, independent of the
 * rows, so the selector renders on mount and does not collapse when the typed search or
 * a chosen group leaves one group's rows.
 *
 * @package BWS_Dynamic_Tags
 * @since 1.20.0
 */
( function () {
	'use strict';

	if ( ! window.wp || ! wp.element || ! wp.components || ! wp.apiFetch ) {
		return;
	}

	var el         = wp.element.createElement;
	var Fragment   = wp.element.Fragment;
	var useState   = wp.element.useState;
	var useEffect  = wp.element.useEffect;
	var useMemo    = wp.element.useMemo;
	var ComboboxControl = wp.components.ComboboxControl;
	var SelectControl   = wp.components.SelectControl;
	var __ = ( wp.i18n && wp.i18n.__ ) ? wp.i18n.__ : function ( s ) { return s; };

	// WordPress's warning-notice colors on the field configuration note's panel shape.
	var CAUTION_PANEL = {
		fontSize: '11px',
		lineHeight: 1.5,
		margin: '8px 0',
		padding: '8px 10px',
		background: '#fcf9e8',
		borderLeft: '3px solid #dba617',
		color: '#1e1e1e',
	};

	/**
	 * The cut-short-list caution, in the kind's own nouns. Offers the group filter only
	 * when it is shown.
	 *
	 * @param {string}  kind      Resolved-source kind.
	 * @param {boolean} hasFilter Whether the group filter is rendered.
	 * @return {string}
	 */
	function truncatedNote( kind, hasFilter ) {
		if ( 'post' === kind ) {
			return hasFilter
				? __( 'Not every post is listed. Search by title, or choose a post type to narrow the list.', 'generateblocks' )
				: __( 'Not every post is listed. Search by title to narrow the list.', 'generateblocks' );
		}
		if ( 'term' === kind ) {
			return hasFilter
				? __( 'Not every term is listed. Search, or choose a taxonomy to narrow the list.', 'generateblocks' )
				: __( 'Not every term is listed. Search to narrow the list.', 'generateblocks' );
		}
		return __( 'Not every entry is listed. Search to narrow the list.', 'generateblocks' );
	}

	/**
	 * The route path for one request — browse/search or resolve-by-id (D14's two modes).
	 *
	 * @param {Object} params { kind, mode, q, id }.
	 * @return {string}
	 */
	// The placeholder option's value while a list loads — never passed to onChange.
	var LOADING = '__bws_loading';

	function lookupPath( params ) {
		var qs = Object.keys( params )
			.filter( function ( k ) { return '' !== params[ k ] && undefined !== params[ k ] && null !== params[ k ]; } )
			.map( function ( k ) { return encodeURIComponent( k ) + '=' + encodeURIComponent( params[ k ] ); } )
			.join( '&' );
		return '/bws-dynamic-tags/v1/entities' + ( qs ? '?' + qs : '' );
	}

	/**
	 * EntityPickerControl — one ROOT ARGUMENT, one kind.
	 *
	 * `kind` is fixed per instance: the filter's groups are seeded on mount only, so a host
	 * that can change the kind keys the element by it (slot-fold-control.js does).
	 *
	 * @param {Object}   props
	 * @param {string}   props.kind     Resolved-source kind ('term').
	 * @param {string}   props.value    The root's argument as stored, verbatim ('' = none).
	 * @param {Function} props.onChange fn( nextArg: string ).
	 * @param {string}   props.label    What the argument means ("Term").
	 * @param {string}   [props.help]
	 */
	function EntityPickerControl( props ) {
		var kind     = props.kind || '';
		var value    = props.value || '';
		var onChange = props.onChange;

		var stateRows   = useState( [] );
		var rows        = stateRows[ 0 ];
		var setRows     = stateRows[ 1 ];
		// The filter's options are inlined (`window.bwsEntityGroups`, present-but-empty for a
		// user who may not browse) so the selector renders on mount. Only an ABSENT global
		// — the inline failed — falls back to the browse response's own `groups`.
		var inlined     = window.bwsEntityGroups ? ( window.bwsEntityGroups[ kind ] || [] ) : null;
		var stateGroups = useState( inlined || [] );
		var groups      = stateGroups[ 0 ];
		var setGroups   = stateGroups[ 1 ];
		var stateLoading = useState( true );
		var loading      = stateLoading[ 0 ];
		var setLoading   = stateLoading[ 1 ];
		var stateTrunc  = useState( false );
		var truncated   = stateTrunc[ 0 ];
		var setTruncated = stateTrunc[ 1 ];
		var stateFilter = useState( '' );
		var taxFilter   = stateFilter[ 0 ];
		var setTaxFilter = stateFilter[ 1 ];
		var stateQuery  = useState( '' );
		var query       = stateQuery[ 0 ];
		var setQuery    = stateQuery[ 1 ];
		// { id, label, unavailable } — the id guards against a previous value's label naming a new one;
		// unavailable = the route answered with no row: deleted, or not offered here (a trashed post,
		// an unreadable post type). The route cannot tell those apart; a failed request is neither.
		var stateLabel  = useState( { id: '', label: '', unavailable: false } );
		var resolved    = stateLabel[ 0 ].id === value ? stateLabel[ 0 ] : { label: '', unavailable: false };
		var resolvedLabel = resolved.label;
		var resolvedUnavailable = resolved.unavailable;
		var setResolvedLabel = stateLabel[ 1 ];

		// BROWSE/SEARCH (D17): re-fetched whenever the typed query or the group filter
		// changes, including the initial empty one — that empty fetch IS what "opens
		// browsable" means. The server caps each group's rows; the filter and the search
		// are how an author reaches the rest.
		useEffect( function () {
			var cancelled = false;
			setLoading( true );
			wp.apiFetch( { path: lookupPath( { kind: kind, mode: 'browse', q: query, group: taxFilter } ) } )
				.then( function ( res ) {
					if ( ! cancelled ) {
						setRows( ( res && res.rows ) || [] );
						setTruncated( !! ( res && res.truncated ) );
						setLoading( false );
						if ( ! inlined ) {
							setGroups( ( res && res.groups ) || [] );
						}
					}
				} )
				.catch( function () {
					if ( ! cancelled ) {
						setRows( [] );
						setTruncated( false );
						setLoading( false );
					}
				} );
			return function () { cancelled = true; };
		}, [ kind, query, taxFilter ] );

		// RESOLVE (the reopen case, D14/D20): the stored value's label, independent of
		// whatever the browse list currently holds — a selected entity that would not
		// currently match the typed search must still show its own name.
		useEffect( function () {
			if ( '' === value ) {
				setResolvedLabel( { id: '', label: '', unavailable: false } );
				return;
			}
			var cancelled = false;
			wp.apiFetch( { path: lookupPath( { kind: kind, mode: 'resolve', id: value } ) } )
				.then( function ( res ) {
					if ( ! cancelled ) {
						setResolvedLabel( { id: value, label: res && res.row ? res.row.label : '', unavailable: ! ( res && res.row ) } );
					}
				} )
				.catch( function () {
					if ( ! cancelled ) {
						setResolvedLabel( { id: value, label: '', unavailable: false } );
					}
				} );
			return function () { cancelled = true; };
		}, [ kind, value ] );

		// While the first rows for a list are in flight an empty option set would render
		// "No items found", which reads as a finding. A placeholder option says what is
		// happening instead; it is never a value (see onChange).
		var options = useMemo( function () {
			var mapped = ( rows || [] ).map( function ( r ) {
				return { value: String( r.id ), label: r.label };
			} );
			if ( loading && ! mapped.length ) {
				mapped.push( { value: LOADING, label: __( 'Loading…', 'generateblocks' ) } );
			}
			// A selection the capped/filtered list does not hold has no option, and
			// ComboboxControl renders an empty box for a value with no option. The resolved
			// label stands in as one; until the resolve request returns (or when it finds
			// nothing) the stored id itself, in the list's own `#id` label shape, so the
			// box is never empty. An id the route returns no row for says so, in the words the
			// editor tag preview uses for the same case.
			if ( value && ! mapped.some( function ( o ) { return o.value === value; } ) ) {
				mapped.unshift( { value: value, label: resolvedLabel || '#' + value + ( resolvedUnavailable ? ' ' + __( '(not available)', 'generateblocks' ) : '' ) } );
			}
			return mapped;
		}, [ rows, loading, value, resolvedLabel, resolvedUnavailable ] );

		return el( Fragment, null, [
			groups.length > 1
				? el( SelectControl, {
					key:    'taxfilter',
					// Groups are post types for a post, taxonomies for a term (the REST `scope`).
					label:  'post' === kind ? __( 'Post Type', 'generateblocks' )
						: 'term' === kind ? __( 'Taxonomy', 'generateblocks' )
						: __( 'Filter', 'generateblocks' ),
					value:  taxFilter,
					options: [ { value: '', label: __( 'All', 'generateblocks' ) } ].concat(
						groups.map( function ( g ) { return { value: g.scope, label: g.label }; } )
					),
					// The old group's rows and caution would be the wrong list while the new one loads.
					onChange: function ( g ) { setRows( [] ); setTruncated( false ); setTaxFilter( g ); },
					__nextHasNoMarginBottom: true,
				} )
				: null,
			// The server caps each group's rows; say so rather than let a cut-short list read
			// as the whole set. ABOVE the combobox, not below: the open list covers whatever
			// sits under the input. A caution panel, the field configuration note's shape in
			// the warning hue, so it does not read as the filter's help text.
			truncated
				? el( 'p', {
					key: 'truncated',
					style: CAUTION_PANEL,
				}, truncatedNote( kind, groups.length > 1 ) )
				: null,
			el( ComboboxControl, {
				key:         'combo',
				label:       props.label,
				help:        props.help,
				// D21: an empty picker is an incomplete root, and the placeholder says
				// what to do — never "ambient".
				placeholder: __( 'Search…', 'generateblocks' ),
				value:       value,
				options:     options,
				onFilterValueChange: setQuery,
				onChange: function ( v ) {
					if ( LOADING !== v ) {
						onChange( v || '' );
					}
				},
				allowReset: true,
				__nextHasNoMarginBottom: true,
			} ),
		] );
	}

	// NO NEW EXPORTS for the pure helpers above (#94) — entity-picker-control-test.js
	// reaches them the way field-combo-control-test.js reaches its own private
	// functions: by rendering this component against stubbed `wp.element` hooks and a
	// stubbed `wp.apiFetch`, and reading the tree and the request paths it produces.
	window.bwsEntityPickerControl = EntityPickerControl;

	// REGISTERED under the CONTROL NAME the root row declares (`arg.control`,
	// SourceInterface::get_root_argument()) — `slot-fold-control.js` looks a root's
	// argument control up by this name, not by testing whether this particular script
	// happens to be loaded. A future control (an integrator's own picker, a later
	// `bws-post-picker`) registers under its own key here without this file knowing it
	// exists, and a root naming a control nothing registered falls back to plain text
	// rather than silently mounting whichever picker happened to load.
	window.bwsRootArgControls = window.bwsRootArgControls || {};
	window.bwsRootArgControls[ 'bws-entity-picker' ] = EntityPickerControl;
} )();
