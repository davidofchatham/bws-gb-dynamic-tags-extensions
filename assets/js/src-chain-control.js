/**
 * Base-tag SOURCE CHAIN control (`bws-src-chain`, FW-56).
 *
 * Replaces the base tags' flat Source select with an editor for the whole chain: a
 * root plus ordered fanning steps, added one at a time. The engine has always been
 * able to run an arbitrary chain; until this control there was no way for an author
 * to write one, so "the office of the staff member this event references" was
 * inexpressible rather than merely awkward.
 *
 * WHAT IT DOES NOT OWN. The steps themselves are rendered by
 * `window.bwsSlotFoldRepeater.chainSteps` — the SAME component the folded-slot
 * control uses. A second renderer would be a second place for a hand-authored
 * spelling of `terms` to get in, which is exactly the drift the derived config
 * removed. Likewise every enum, label, noun and step vocabulary arrives on the PHP option
 * definition (bws_build_src_chain_option); nothing here is typed twice.
 *
 * The base tag keeps its own `use`/`key` controls: this edits the SOURCE only. That
 * is the difference from a folded slot, where source and read fold into one value.
 *
 * ── THE CONVERSION, AND WHY IT WRITES A NUMBER ──────────────────────────────
 *
 * A legacy tag stores its source as three separate keys (`src`, `ref`, `srcTermIn`).
 * On mount this control READS them as the chain they describe — display only, so a
 * cancelled modal leaves stored wire untouched. The first commit writes chain wire
 * and deletes the two flat siblings.
 *
 * That commit also limits the fanning steps to 1, in the step rows the author is looking
 * at. It is not a courtesy: since 1.17.0 the DEFAULT limit is selected by the source
 * spelling — flat wire bounds at one, chain wire does not — so a conversion that wrote
 * nothing would silently fan out the tag under the author's hands, adding values and
 * the anchors that come with them (linking is per item, FW-85). Writing the default
 * it is leaving behind keeps conversion a pure respelling, and writing it into the
 * step's own field makes the change evidence rather than a surprise — a `1` next to
 * `Terms in Taxonomy: Department` says which quantity it bounds, where a tag-level
 * number does not.
 *
 * One stored shape across every path. The scanner, the mount migrator and this
 * control all produce the identical tag; inline help instead of serialization would
 * produce a third variant on any author who did not act on it.
 *
 * @package BWS_Dynamic_Tags
 * @since   1.17.0
 */
( function () {
	'use strict';

	if ( ! window.wp || ! wp.hooks || ! wp.element || ! wp.components ) {
		return;
	}
	// Hard dependencies: the grammar owns the wire, the repeater owns the step rows, the
	// option-group wrapper owns the class names this control captions with.
	if ( ! window.bwsSlotFold || ! window.bwsSlotFoldRepeater || ! window.bwsOptionGroup ) {
		return;
	}

	var el       = wp.element.createElement;
	var Fragment = wp.element.Fragment;
	var __        = ( wp.i18n && wp.i18n.__ ) ? wp.i18n.__ : function ( s ) { return s; };
	var fold      = window.bwsSlotFold;
	var repeater  = window.bwsSlotFoldRepeater;

	// The BOX is drawn by the option-group wrapper (option-group.js), which also joins
	// `limit`/`sep` onto it — they are source properties and belong inside the same
	// border. This control contributes the caption and the steps, and nothing about how
	// the group is painted: a second declaration here is precisely what shipped, and it
	// is why the base tag's source box looked nothing like a `{{join}}` slot's.
	var CLS = window.bwsOptionGroup.CLS;

	/**
	 * The depth-0 chain a base tag's options describe — the JS half of
	 * bws_fold_chain_from_options().
	 *
	 * TWIN, and it has to be: the renderer reads this rule from PHP and the control
	 * writes wire against it, so a divergence stores a source the renderer reads
	 * differently. Every clause below mirrors one there, including the two that look
	 * like edge cases and are not:
	 *
	 * - An orphan `src:ref` (no `ref` field) still contributes a step. It is already
	 *   dead at render; keeping the incomplete step preserves that rather than
	 *   inventing a source out of the author's mistake.
	 * - A SITE root never takes the legacy term step. `srcTermIn` is registered
	 *   `show_if src: not:site`, so the pair is hand-edit only, and every arm has
	 *   always let the site read win. Folding it in would flip such a tag to empty.
	 *
	 * @param {Object} state The tag's extraTagParams.
	 * @return {Array} Parsed chain (grammar shape).
	 */
	function chainFromOptions( state ) {
		var raw = String( ( state && ( state.src || state.source ) ) || '' ).trim();
		var tax = String( ( state && state.srcTermIn ) || '' ).trim();
		var chain = null;

		if ( raw && chainIsWire( raw ) ) {
			var parsed = fold.parseChain( raw );
			if ( parsed && ! parsed.error ) {
				chain = parsed;
			}
		}

		if ( null === chain ) {
			// Malformed chain wire falls back to the legacy reading (the raw value as a
			// root token), which resolves the ambient entity — never a fabricated step.
			chain = [];
			if ( 'ref' === raw ) {
				chain.push( step( 'refs', String( ( state && state.ref ) || '' ).trim() || null ) );
			} else if ( raw ) {
				chain.push( step( raw ) );
			}
		}

		if ( tax && 'site' !== rootToken( chain ) ) {
			var hasTerms = chain.some( function ( link ) { return 'terms' === link.slug; } );
			if ( ! hasTerms ) {
				chain.push( step( 'terms', tax ) );
			}
		}

		return chain;
	}

	/**
	 * The chain the control SHOWS — the stored one, plus the root that absence spells.
	 *
	 * THE DISPLAYED CHAIN IS NOT THE STORED ONE, and the difference is one step. `src` is
	 * `_strip_default`, so an unset base tag holds no `src` at all and chainFromOptions()
	 * — faithfully, as the twin of the PHP reader — answers with an empty chain. The step
	 * editor then rendered its "no chain yet" seed picker, whose value is `''`: no option
	 * matches it, so the browser DISPLAYS the first row ("Current Context") while the control
	 * believes nothing is selected. Two reported bugs came out of that one gap. Picking
	 * the row already on screen fires no change event, so the source could not be set to
	 * Current Context at all until something else had been chosen first; and with no step in hand
	 * there was nothing to append to, so Add step never appeared on a fresh tag.
	 *
	 * Showing the root the tag actually resolves against fixes both and is the honest
	 * display besides. It lives HERE rather than in chainFromOptions() because that
	 * function is the twin of a PHP reader and must keep answering exactly what the
	 * renderer would; this is a display decision, and convertUpdate() strips the root
	 * back out on commit so the wire never learns about it.
	 *
	 * @param {Object} state       The tag's extraTagParams.
	 * @param {string} defaultRoot The root an absent `src` spells ('' = none registered).
	 * @return {Array} Chain to render (grammar shape).
	 */
	function displayChain( state, defaultRoot ) {
		var chain = chainFromOptions( state );
		return ( ! chain.length && defaultRoot ) ? [ step( defaultRoot ) ] : chain;
	}

	/** A chain step, in the grammar's shape. */
	function step( slug, arg, limit ) {
		return {
			slug: slug,
			arg: ( arg === undefined ) ? null : arg,
			limit: ( limit === undefined ) ? null : limit,
			extra: []
		};
	}

	// The three wire questions live in the GRAMMAR (assets/js/slot-fold-grammar.js),
	// which is the twinned owner of everything the wire means. Aliased rather than
	// re-implemented: three editor surfaces ask them, and three copies of a wire rule
	// is how the two languages come to disagree about what a stored value means.
	var chainIsWire = fold.chainIsWire;
	var rootToken   = fold.chainRoot;
	var chainFans   = fold.chainFans;

	/**
	 * The next option state for a committed chain — the whole conversion, as one
	 * pure function of (state, key, chain, legacy axes).
	 *
	 * Pure and exported because the decision it makes is not observable in anything
	 * the control renders: the author sees a number appear in a field, and a test
	 * that watched the rendered field would be asserting the `limit` control's
	 * behaviour rather than this one's.
	 *
	 * Three things happen together, and they have to:
	 *
	 * 1. The chain is written (or the key deleted — the delete-omit idiom, since an
	 *    absent `src` is the bare tag's genuine unset state).
	 * 2. The flat siblings whose meaning it absorbed are deleted. Leaving them beside
	 *    the chain would store one source two ways.
	 * 3. On the CONVERSION only, and only where the source fans, the limit the old
	 *    spelling implied is carried onto the STEPS. See the file header: chain wire
	 *    defaults to unlimited, so a conversion that wrote nothing would fan the tag
	 *    out under the author's hands. The mapping is the grammar's
	 *    (bws_fold_chain_apply_legacy_limit), shared with both migration paths — an
	 *    author-converted tag and a scanner-migrated one must be the same tag. It also
	 *    owns every case this used to state inline: an author's own tag-level number
	 *    MOVES onto the last fanning step rather than being left behind, a step the
	 *    author limited in the same commit wins outright, and a source with no fanning
	 *    step gets nothing, a limit there being noise a reader must decide is meaningless.
	 *
	 * @param {Object}   state       Current extraTagParams.
	 * @param {string}   key         The source option key (`src`).
	 * @param {Array}    chain       The committed chain.
	 * @param {string[]} flatAxes    Flat option names the chain replaces.
	 * @param {string}   defaultRoot The root an absent `src` spells (PHP-derived). A
	 *                               chain that is only this root is written as ABSENCE.
	 * @param {string[]} fixedReadRoots Roots whose item IS the read: committing one strips
	 *                               `use` and `key` (BWS_FOLD_FIXED_READ_ROOTS).
	 * @return {Object} The next extraTagParams.
	 */
	function convertUpdate( state, key, chain, flatAxes, defaultRoot, fixedReadRoots, retired ) {
		var upd  = Object.assign( {}, state );

		// An empty `flatAxes` means the keys beside `src` are a slot's, not this source's:
		// nothing is converted or carried over as this source's.
		var owns = ! flatAxes || flatAxes.length > 0;

		// THE LIMIT IS DECIDED BEFORE THE WIRE IS EMITTED, because it now lives INSIDE the
		// wire. This is the commit that changes the spelling, so it is the commit that
		// carries the old spelling's default across — and only this one: a tag already
		// on chain wire is not converting, and re-running the rule on every commit would
		// re-inject a limit the author had just cleared.
		var converting = owns && ! chainIsWire( String( state[ key ] || '' ) );
		// Depth 0 (a base tag's own `src`), so the third argument: an explicit `limit:0`
		// or `-1` is consumed and the key deleted below, rather than left on chain wire
		// where nothing can reach it now the tag-level control is gone (#62).
		var bound      = converting ? fold.applyLegacyLimit( chain, state.limit, true ) : { chain: chain, consumed: false };

		// Enclosing level 0 — a base tag's `src:` is the wrapper, so a step `limit`
		// prints one level inside it (`refs,office,limit[2]`). A slot's `src(...)`
		// passes 1. The caller that prints the wrapper owns this number; both shipped
		// bugs on this axis came from recomputing depth locally.
		var wire = fold.emitChain( bound.chain, 0 );

		// A chain that is JUST the default root already IS what an absent `src` means,
		// so it is stored as absence. The control DISPLAYS that root (see
		// SrcChainControl) because the tag really does resolve against the ambient
		// entity; serializing it would undo `_strip_default` for the one option that has
		// always been omitted when unset, and would do it to every tag an author merely
		// opened. Round-trips exactly: absence reads back as this root.
		if ( defaultRoot && 1 === chain.length && defaultRoot === chain[ 0 ].slug
			&& ! chain[ 0 ].arg && ! chain[ 0 ].limit ) {
			wire = '';
		}

		// {{join}}: an old `ref` or `same` in this key is flat slot 1's source. Slot 1 is
		// written out before the pick overwrites it, so it keeps reading what it read.
		var old = String( state[ key ] || '' ).trim();
		if ( ! owns && wire && ( 'ref' === old || 'same' === old ) ) {
			var slotA = fold.slotKey( 1 );
			// A `same` at slot 1 reads nothing, so it is dropped, not written.
			if ( 'ref' === old && ! upd[ slotA ] ) {
				var slot = fold.foldFromFlat( 1, state, true, true, retired ).slot;
				slot.chain.unshift( step( 'current' ) );
				upd[ slotA ] = fold.emitSlot( slot );
			}
			[ 'ref', 'srcTermIn', 'use', 'key', 'limit' ].forEach( function ( axis ) {
				delete upd[ axis ];
			} );
		}

		if ( wire ) {
			upd[ key ] = wire;
		} else if ( owns || fold.tagSource( state, retired ) ) {
			delete upd[ key ];
		}
		// A retired token in `src` is flat slot 1's: the default leaves it.
		// shortcut: picking a tag source overwrites it and slot 1 moves to that source;
		// only hand-typed wire can hold one, {{join}} being newer than the tokens.

		// The flat siblings go on EVERY commit, not only when the result happens to
		// be chain-shaped. A root-only commit (`src:current`, `src:site`, or a
		// cleared source) emits a plain token, and returning early there left
		// `srcTermIn` behind — which bws_fold_chain_from_options() then re-appends as
		// a `terms` step, so deleting a taxonomy step did not stick at render OR on
		// reopen. This control owns the whole source; anything it leaves beside the
		// value is a second spelling of the same source.
		( flatAxes || [] ).forEach( function ( axis ) {
			delete upd[ axis ];
		} );

		// A root whose item IS the read leaves `use`/`key` with nothing to do, and their
		// controls are hidden, so they are stripped here: switching away then shows the tag's
		// normal default (absent), not a stale pick the author can no longer see (FW-197).
		if ( owns && ( fixedReadRoots || [] ).indexOf( rootToken( chain ) ) !== -1 ) {
			delete upd.use;
			delete upd.key;
		}

		if ( ! wire ) {
			return upd;
		}
		if ( bound.consumed ) {
			// Either the author's own number MOVED onto a step — leaving it here as well
			// would store one limit twice, and the two spellings mean different
			// quantities — or it was an explicit `0`/`-1`, which chain wire already means
			// and which no control could reach once it survived the rewrite (#62).
			delete upd.limit;
		}
		return upd;
	}

	function SrcChainControl( props ) {
		var ctx      = props.context;
		var state    = ctx.state || {};
		var setState = ctx.setState;
		var key      = props.optionKey;
		var conf     = repeater.foldConfig( { fold: props.fold } );

		// Where no flat key is this control's, a flat-only `src` is a slot's and is not shown.
		var view = ( conf.flatAxes && ! conf.flatAxes.length )
			? { src: fold.tagSource( state, conf.retiredSrc ) }
			: state;
		var chain = displayChain( view, conf.defaultRoot );

		/** Commit a chain — the whole rule lives in convertUpdate(). */
		function writeChain( next ) {
			setState( convertUpdate( state, key, next, conf.flatAxes, conf.defaultRoot, conf.fixedReadRoots, conf.retiredSrc ) );
		}

		var stepNodes = repeater.chainSteps( {
			conf: conf,
			chain: chain,
			onChange: writeChain,
			// A base tag has no predecessor to carry over from, so an emptied chain
			// legitimately means the ambient entity rather than a carry-over.
			sameOnEmpty: false,
			slotNoun: __( 'tag', 'generateblocks' ),
			// Twin of `stepContext` in slot-fold-control.js: both must pass `picked` to `commitArg`.
			stepContext: function ( stepObj, commitArg ) {
				return {
					state: { key: stepObj.arg || '' },
					setState: function ( next, picked ) {
						commitArg( next && next.key ? next.key : '', picked );
					}
				};
			}
		} );

		// No box of our own: the option-group wrapper draws it around this element AND
		// around `limit`/`sep` below, so the whole source group reads as one box.
		return el( Fragment, null, [
			el( 'span', { key: 'caption', className: CLS.caption },
				chain.length > 1 ? __( 'Source path', 'generateblocks' ) : __( 'Source', 'generateblocks' ) )
		].concat( stepNodes ) );
	}

	wp.hooks.addFilter(
		'generateblocks.editor.tagSpecificControls',
		'bws/src-chain-control',
		function ( element, allOptions, context ) {
			// Compose: if a prior filter hid this control, keep it hidden regardless of
			// registration order.
			if ( ! element || ! allOptions || ! context ) {
				return element;
			}
			var cfg = allOptions[ element.key ];
			if ( ! cfg || 'bws-src-chain' !== cfg.type ) {
				return element;
			}
			return el( SrcChainControl, {
				key: element.key,
				optionKey: element.key,
				fold: cfg.fold || {},
				context: context
			} );
		}
	);

	// ── The group-end FANNING ADVISORY (`bws-fanning-advisory`, ADR 0007 pass two) ──
	//
	// One line at the END of the source control group, shown only when the tag's
	// chain actually fans. It exists because the field configuration note structurally
	// cannot carry this fact: a note is attached to a FIELD, while fanning is a
	// property of the CHAIN — a `terms` step has no field key for a note to attach to,
	// and a chain can fan with no multi-value field involved. One advisory at the
	// group's end covers both holes and the ordinary case alike, once per chain
	// rather than once per step.
	//
	// The COPY arrives on the option definition (`help`), never typed here; the
	// predicate is the grammar twin of bws_fold_chain_fanning_steps() — the same one
	// the limit help-forms and the migrator's stamp use — so the advisory can never
	// disagree with the render seam about whether a chain fans. It renders NOTHING on
	// a non-fanning chain (null, the conditional-options pattern), and it never
	// writes: `srcFanNote` has no value and is never serialized.
	var ADVISORY_STYLE = {
		fontSize: '11px',
		lineHeight: 1.5,
		margin: '6px 0 0',
		padding: '8px 10px',
		background: '#f0f0f0',
		borderLeft: '3px solid #c3c4c7',
		color: '#1e1e1e'
	};

	function FanningAdvisory( props ) {
		var state = ( props.context && props.context.state ) || {};
		if ( ! fold.chainFanningSteps( chainFromOptions( state ) ).length ) {
			return null;
		}
		return el( 'div', {
			className: 'bws-fanning-advisory',
			style: ADVISORY_STYLE
		}, props.text || '' );
	}

	wp.hooks.addFilter(
		'generateblocks.editor.tagSpecificControls',
		'bws/fanning-advisory',
		function ( element, allOptions, context ) {
			if ( ! element || ! allOptions || ! context ) {
				return element;
			}
			var cfg = allOptions[ element.key ];
			if ( ! cfg || 'bws-fanning-advisory' !== cfg.type ) {
				return element;
			}
			// The conditional lives HERE, not only in the component: the option-group
			// wrapper (priority 30) boxes any non-null element, so a component that
			// renders null would still leave an empty group member extending the
			// source box on every non-fanning chain. Null at the filter is the
			// conditional-options pattern, and the wrapper then skips it.
			if ( ! fold.chainFanningSteps( chainFromOptions( ( context && context.state ) || {} ) ).length ) {
				return null;
			}
			return el( FanningAdvisory, {
				key: element.key,
				text: cfg.help || '',
				context: context
			} );
		}
	);

	// Exported for the editor harness: these are the pure decisions (what the legacy
	// keys mean as a chain, whether a chain fans, what a conversion writes) that no
	// render assertion can reach.
	window.bwsSrcChain = {
		fanningAdvisory: FanningAdvisory,
		chainFromOptions: chainFromOptions,
		displayChain: displayChain,
		convertUpdate: convertUpdate,
		chainIsWire: chainIsWire,
		rootToken: rootToken,
		chainFans: chainFans,
		step: step
	};
}() );
