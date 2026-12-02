/**
 * Conditional option visibility for BWS dynamic tags.
 *
 * Hooks into GenerateBlocks' tagSpecificControls filter to show/hide
 * individual option controls based on the current values of other options.
 *
 * PHP option definitions can include show_if (AND) and/or show_if_any (OR):
 *
 *   'my_option' => [
 *       'type'        => 'text',
 *       'label'       => 'My Option',
 *       'show_if'     => [ 'other' => 'not_empty' ],      // ALL must pass
 *       'show_if_any' => [ 'src_1' => 'not_empty',        // ANY must pass
 *                          'key_1' => 'not_empty' ],
 *   ]
 *
 * Both properties may coexist; the element is shown only when both pass.
 *
 * A control that is visible from the start but has no effect under some other setting
 * is DISABLED, not hidden: hiding a control the author could see a moment ago reads as
 * a loss, where a grayed one reads as "not in play right now". `disable_if` lists the
 * reasons, so it is the opposite polarity of show_if: ANY condition that passes
 * disables the control (OR), and it takes the same condition syntax below.
 *
 *   'showMidnight' => [
 *       'type'       => 'checkbox',
 *       'disable_if' => [ 'as' => 'date' ],                // nothing to apply it to
 *   ]
 *
 * A control show_if has hidden is not disabled as well; show_if wins.
 *
 * Condition value syntax (used in both show_if and show_if_any):
 *   'not_empty'       — other option has any non-empty value
 *   'empty'           — other option is blank/unset
 *   'not:value'       — other option does NOT equal 'value'
 *   'in:v1,v2,...'    — other option equals any value in the comma-separated list
 *   'not_in:v1,v2,..' — other option equals none of the values in the list
 *   'chain_fans'      — other option holds a SOURCE CHAIN that steps (see below)
 *   'reads_range'     — the tag's own `key` / `use` read as a datetime range (an end was added)
 *   'slots_range'     — any `try_datetime` slot reads as a datetime range
 *   'not_chain_root:r1,r2' — other option's SOURCE CHAIN has a ROOT outside the list
 *                       (`media,57` and a bare `media` both root at `media`; a chain
 *                       that leads with a step has no root, so it passes)
 *   ['a', 'b', ...]   — ANY entry passes (OR). Entries are full conditions, not
 *                       only literals, so one key can carry a literal and a
 *                       predicate together: [ 'ref', 'chain_fans' ]
 *   'value'           — other option equals 'value' exactly
 *
 * Every condition but `chain_fans` compares a value to a literal. That is why the
 * list-mode options (`limit`, `sep`) hid the moment a source was spelled as a
 * chain: their predicate named the two TOKENS that used to be the only fanning
 * sources (`srcTermIn` not empty, `src` equal to `ref`), and chain wire is neither.
 * `chain_fans` asks the question those tokens were standing in for.
 *
 * @package BWS_Dynamic_Tags
 * @since   1.4.0
 */
( function () {
	'use strict';

	if ( ! window.wp || ! window.wp.hooks ) {
		return;
	}

	/**
	 * Whether a `src` value states a chain that HOPS — the JS half of the render
	 * path's fan question (bws_fold_chain_resolution()'s `fans`).
	 *
	 * Fanning is CAPACITY read from the wire, never a claim about a given render,
	 * so this is decidable with no query and no resolve. It has to be: a control's
	 * reveal predicate runs while the author is still typing the source.
	 *
	 * Mirrors the PHP rule exactly, including the two edges that look like
	 * oversights and are not: a bare fanning slug (`src:refs`) IS a one-step chain,
	 * and a step at position 0 counts only when its slug fans, because otherwise it
	 * is the chain's ROOT rather than a step.
	 *
	 * @param {*} raw The `src` option value.
	 * @return {boolean}
	 */
	function srcChainFans( raw ) {
		var api = window.bwsSlotFold;
		if ( ! api || 'function' !== typeof api.chainIsWire ) {
			return false;
		}
		var value = String( ( raw === null || raw === undefined ) ? '' : raw ).trim();
		// A value that is not chain wire is a plain root token: a legacy `src:ref`
		// or `srcTermIn` is matched by the literal beside this condition, not here.
		if ( ! api.chainIsWire( value ) ) {
			return false;
		}
		var chain = api.parseChain( value );
		if ( ! chain || chain.error ) {
			return false;   // Malformed wire falls back to the legacy reading.
		}
		return api.chainFans( chain );
	}

	/**
	 * Whether a `src` value's ROOT is one of a comma-separated list: `media,57` and a bare
	 * `media` both have the root `media`. A value that is not chain wire IS its own root token.
	 * A chain that leads with a step has no root ('').
	 *
	 * @param {*}      raw  The `src` option value.
	 * @param {string} list Comma-separated root tokens.
	 * @return {boolean}
	 */
	function chainRootIn( raw, list ) {
		var api   = window.bwsSlotFold;
		var value = String( ( raw === null || raw === undefined ) ? '' : raw ).trim();
		var root  = value;
		if ( api && 'function' === typeof api.chainIsWire && api.chainIsWire( value ) ) {
			var chain = api.parseChain( value );
			root = ( chain && ! chain.error && 'function' === typeof api.chainRoot ) ? api.chainRoot( chain ) : '';
		}
		return '' !== root && -1 !== list.split( ',' ).indexOf( root );
	}

	/**
	 * Whether a presence flag holds one of its OFF spellings ('0', or 'false' in any
	 * case), so `empty` / `not_empty` agree with the render. Mirrors bws_flag_is_on();
	 * its PHPDoc owns the rule. Flag keys only: a text option holding '0' stays non-empty.
	 *
	 * @param {string} key   Option key.
	 * @param {*}      value Its current value.
	 * @return {boolean}
	 */
	function isFlagOffSpelling( key, value ) {
		var api   = window.bwsSlotFold;
		var flags = ( api && api.grammar && api.grammar.flags ) || [];
		return -1 !== flags.indexOf( key )
			&& 'string' === typeof value
			&& ( '0' === value || 'false' === value.toLowerCase() );
	}

	/**
	 * Whether `{{datetime}}`'s own `key` / `use` make the tag a range (an End Date/Time was
	 * added). The editor's twin of the MODE clause of bws_normalize_datetime_options(), which
	 * owns the rule; the reads are counted by bwsSlotFold.datetimeReads(), the twin of
	 * bws_datetime_reads().
	 *
	 * @param {Object} state The current extraTagParams.
	 * @return {boolean}
	 */
	function readsMakeRange( state ) {
		var api = window.bwsSlotFold;
		return !! api && 'function' === typeof api.datetimeReads
			&& api.datetimeReads( state.key || '', state.use || '' ).length >= 2;
	}

	/**
	 * Whether ANY `try_datetime` slot reads as a range, by the rule above. A slot is stored under its
	 * spreadsheet-style key (`A`, `B`, ...), and one that carries the previous slot's read
	 * (`use(same)`) holds none of its own, so the slot that spelled the range is the one counted.
	 *
	 * @param {Object} state The current extraTagParams.
	 * @return {boolean}
	 */
	function slotsMakeRange( state ) {
		var api = window.bwsSlotFold;
		if ( ! api || 'function' !== typeof api.parseSlot ) {
			return false;
		}
		var slotKeyRe = new RegExp( api.grammar.slotKeyRe );
		return Object.keys( state ).some( function ( name ) {
			if ( ! slotKeyRe.test( name ) || 'string' !== typeof state[ name ] ) {
				return false;
			}
			var slot = api.parseSlot( state[ name ], 'try', true );
			return ! slot.error && !! slot.read && 'datetime' === slot.read.kind && slot.read.reads.length >= 2;
		} );
	}

	/**
	 * A disabled text or select input must LOOK disabled. WP's checkbox ships a disabled
	 * look (`#f0f0f0` fill, `#ddd` border, `components/style.css`, WP 7.0) but its text
	 * and select inputs ship none, so a disabled one blocks input yet reads as live.
	 * These are the checkbox's own two values, scoped to GB's tag modal.
	 */
	function ensureDisabledStyle() {
		if ( 'undefined' === typeof document || document.getElementById( 'bws-disabled-control-css' ) ) {
			return;
		}
		var styleEl = document.createElement( 'style' );
		styleEl.id  = 'bws-disabled-control-css';
		styleEl.textContent =
			'.gb-dynamic-tag-modal .components-text-control__input:disabled,' +
			'.gb-dynamic-tag-modal .components-select-control__input:disabled{' +
			'background:#f0f0f0;border-color:#ddd;cursor:default}';
		document.head.appendChild( styleEl );
	}
	ensureDisabledStyle();

	/**
	 * Evaluate a single condition against the current state.
	 *
	 * @param {string}          condKey   The option key whose value to test.
	 * @param {string|string[]} condValue The condition to apply.
	 * @param {Object}          state     The current extraTagParams (all option values).
	 * @return {boolean} true if condition passes.
	 */
	function evaluateCondition( condKey, condValue, state ) {
		var current = ( state && state[ condKey ] !== undefined ) ? state[ condKey ] : '';
		if ( isFlagOffSpelling( condKey, current ) ) {
			current = '';
		}

		// Array value: ANY entry passes (OR). Entries are full conditions, not just
		// literals, so one key can carry a literal and a predicate together —
		// `'src' => [ 'ref', 'chain_fans' ]`. That is not cosmetic: show_if_any is
		// keyed BY OPTION, so two rules about `src` cannot be two entries.
		// Back-compatible: a plain literal recurses straight to the equality arm.
		if ( Array.isArray( condValue ) ) {
			return condValue.some( function ( v ) { return evaluateCondition( condKey, v, state ); } );
		}

		if ( condValue === 'not_empty' ) {
			return current !== '' && current !== false && current !== null && current !== undefined;
		}
		if ( condValue === 'empty' ) {
			return current === '' || current === false || current === null || current === undefined;
		}
		if ( condValue === 'chain_fans' ) {
			return srcChainFans( current );
		}
		// Both read the WHOLE state, not `current`: the key they sit under only names the
		// option the rule hangs on (`key` on the tag, slot `A` on a try_ tag).
		if ( condValue === 'reads_range' ) {
			return readsMakeRange( state || {} );
		}
		if ( condValue === 'slots_range' ) {
			return slotsMakeRange( state || {} );
		}
		if ( String( condValue ).indexOf( 'not_chain_root:' ) === 0 ) {
			return ! chainRootIn( current, condValue.substring( 15 ) );
		}
		if ( String( condValue ).indexOf( 'not:' ) === 0 ) {
			return String( current ) !== String( condValue.substring( 4 ) );
		}
		if ( String( condValue ).indexOf( 'in:' ) === 0 ) {
			var inValues = condValue.substring( 3 ).split( ',' );
			return inValues.some( function ( v ) { return String( current ) === v; } );
		}
		if ( String( condValue ).indexOf( 'not_in:' ) === 0 ) {
			var notInValues = condValue.substring( 7 ).split( ',' );
			return notInValues.every( function ( v ) { return String( current ) !== v; } );
		}
		return String( current ) === String( condValue );
	}

	/**
	 * Filter handler: hide or show a tag option control based on show_if / show_if_any rules.
	 *
	 * show_if     — object of conditions; ALL must pass (AND).
	 * show_if_any — object of conditions; AT LEAST ONE must pass (OR).
	 * Both may be present; both must pass for the element to be shown.
	 *
	 * @param {Object|null} element    The React element GB rendered for this control.
	 * @param {Object}      allOptions The full options object for the selected tag.
	 * @param {Object}      context    { state: extraTagParams, setState: fn }
	 * @return {Object|null} The element to render, or null to hide it.
	 */
	function conditionalOptionsFilter( element, allOptions, context ) {
		if ( ! element || ! allOptions || ! context ) {
			return element;
		}

		var optionKey = element.key;
		if ( ! optionKey ) {
			return element;
		}

		var optionConfig = allOptions[ optionKey ];
		if ( ! optionConfig ) {
			return element;
		}

		var state = context.state || {};

		// A tag with a read axis is tested on its EFFECTIVE `use` (FW-142), the value the
		// `use` select displays: `{{content key:foo}}` is key-mode with no `use` stored,
		// and its field-key control must stay visible. use-read-control.js owns the rule.
		var useCfg = allOptions.use;
		if ( useCfg && useCfg.readTag && window.bwsUseRead ) {
			state = Object.assign( {}, state, { use: window.bwsUseRead.effective( useCfg.readTag, state ) } );
		}

		// AND conditions — all must pass.
		if ( optionConfig.show_if ) {
			var showIf = optionConfig.show_if;
			var keys   = Object.keys( showIf );
			for ( var i = 0; i < keys.length; i++ ) {
				if ( ! evaluateCondition( keys[ i ], showIf[ keys[ i ] ], state ) ) {
					return null;
				}
			}
		}

		// OR conditions — at least one must pass.
		if ( optionConfig.show_if_any ) {
			var showIfAny = optionConfig.show_if_any;
			var anyKeys   = Object.keys( showIfAny );
			var anyPassed = false;
			for ( var j = 0; j < anyKeys.length; j++ ) {
				if ( evaluateCondition( anyKeys[ j ], showIfAny[ anyKeys[ j ] ], state ) ) {
					anyPassed = true;
					break;
				}
			}
			if ( ! anyPassed ) {
				return null;
			}
		}

		// Disable conditions: any one passing grays the control out. The stored value is
		// kept, since disabling does not clear the key.
		if ( optionConfig.disable_if && window.wp.element && window.wp.element.cloneElement ) {
			var disableIf   = optionConfig.disable_if;
			var disableKeys = Object.keys( disableIf );
			var disabled    = disableKeys.some( function ( k ) {
				return evaluateCondition( k, disableIf[ k ], state );
			} );
			if ( disabled ) {
				return window.wp.element.cloneElement( element, { disabled: true } );
			}
		}

		return element;
	}

	wp.hooks.addFilter(
		'generateblocks.editor.tagSpecificControls',
		'bws/conditional-options',
		conditionalOptionsFilter
	);

} )();
