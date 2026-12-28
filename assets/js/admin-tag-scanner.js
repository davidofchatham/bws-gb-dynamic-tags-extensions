/**
 * Admin Tag Migration Scanner.
 *
 * Handles the Migration Tool section on the BWS Tag Extensions settings page:
 *   - Scan button: queries all posts for deprecated tags / option issues.
 *   - Per-post Migrate button: migrates a single post (with revision when supported).
 *   - Bulk Migrate Selected: paginated AJAX batch, progress bar.
 *
 * Expects window.bwsTagScanner localized by SettingsPage::enqueue_scripts().
 *
 * @package BWS_Dynamic_Tags
 * @since 1.6.0
 */
( function () {
	'use strict';

	var cfg       = window.bwsTagScanner || {};
	var ajaxUrl   = cfg.ajaxUrl   || '';
	var nonce     = cfg.nonce     || '';
	var batchSize = cfg.batchSize || 10;
	var i18n      = cfg.i18n     || {};

	// Scan results: array of post objects returned by PHP.
	var scanResults = [];

	// ============================================================
	// UTILITY
	// ============================================================

	function esc( str ) {
		return String( str )
			.replace( /&/g, '&amp;' )
			.replace( /</g, '&lt;' )
			.replace( />/g, '&gt;' )
			.replace( /"/g, '&quot;' );
	}

	/**
	 * Refresh the persisted pattern-cache line from an AJAX response (#99).
	 *
	 * The line is PHP-rendered at page load and goes stale the moment a scan or a migrate
	 * reconciles, because neither reloads the page. Both handlers return the freshly
	 * formatted line so the number on screen is the number from the run that just ran.
	 *
	 * PHP owns the wording; this only places it. Formatting it here would put a second copy
	 * of the three-branch rule in a second language, which is the drift the shared formatter
	 * exists to prevent.
	 */
	function setPatternCacheLine( data ) {
		if ( ! patternCacheEl || ! data || typeof data.patternCacheLine !== 'string' ) {
			return;
		}
		if ( data.patternCacheLine === '' ) {
			return;
		}
		patternCacheEl.textContent = data.patternCacheLine;
	}

	function post( action, data, onSuccess, onError ) {
		var body = new FormData();
		body.append( 'action', action );
		body.append( 'nonce',  nonce );
		Object.keys( data ).forEach( function ( k ) {
			body.append( k, typeof data[ k ] === 'object' ? JSON.stringify( data[ k ] ) : data[ k ] );
		} );

		fetch( ajaxUrl, { method: 'POST', body: body } )
			.then( function ( r ) { return r.json(); } )
			.then( function ( json ) {
				if ( json.success ) {
					onSuccess( json.data );
				} else {
					onError( ( json.data && json.data.message ) || 'Unknown error' );
				}
			} )
			.catch( function ( err ) { onError( String( err ) ); } );
	}

	// ============================================================
	// SCAN
	// ============================================================

	var scanBtn    = document.getElementById( 'bws-scan-btn' );
	var scanStatus = document.getElementById( 'bws-scan-status' );
	var patternCacheEl = document.getElementById( 'bws-pattern-cache-status' );
	var resultsWrap = document.getElementById( 'bws-scan-results' );
	var tbody       = document.getElementById( 'bws-results-tbody' );
	var selectAllCb = document.getElementById( 'bws-select-all' );
	var selectAllLbl = document.getElementById( 'bws-select-all-label' );
	var migrateSelBtn = document.getElementById( 'bws-migrate-selected-btn' );

	// The two non-conversion channels and the exemption disclosure (FW-39, D46).
	var declinedWrap = document.getElementById( 'bws-scan-declined' );
	var declinedList = document.getElementById( 'bws-declined-list' );
	var skippedWrap  = document.getElementById( 'bws-scan-skipped' );
	var skippedList  = document.getElementById( 'bws-skipped-list' );
	var exemptWrap   = document.getElementById( 'bws-scan-exemption' );
	var exemptLine   = document.getElementById( 'bws-scan-exemption-line' );

	/**
	 * Whether a scan row has anything the Migrate button would actually do.
	 *
	 * A deprecated tag counts only when its verdict is `convert`; an option migration always
	 * counts, because those never reach either channel. `status` is absent on a response from
	 * a pre-1.20.0 build, and an absent verdict reads as migratable — which is exactly what
	 * that build meant by listing the row.
	 */
	function hasMigratableWork( post ) {
		var tags = post.deprecated_tags || [];
		var migratable = tags.some( function ( t ) {
			return ! t.status || t.status === 'convert';
		} );

		return migratable || ( post.option_migrations || [] ).length > 0;
	}

	if ( scanBtn ) {
		scanBtn.addEventListener( 'click', function () {
			scanBtn.disabled = true;
			scanStatus.textContent = i18n.scanning || 'Scanning…';
			resultsWrap.style.display = 'none';
			tbody.innerHTML = '';
			scanResults = [];

			post(
				'bws_scan_tags',
				{},
				function ( data ) {
					scanBtn.disabled = false;
					scanResults = data.posts || [];

					// BEFORE the zero-result return, not after it (#99). A scan also
					// reconciles the pattern cache, and that reconcile is content-agnostic:
					// a run can repair five patterns while finding zero posts, which is
					// precisely the already-converted site this repair exists for. Leaving
					// this below the return printed "No deprecated tags found." and stopped,
					// so the one run that did real work reported none of it.
					setPatternCacheLine( data );
					// A failed migrate run can leave a widget backup this page has not shown.
					setWidgetBackup( data );

					// THE THREE CHANNELS RENDER BEFORE THE ZERO-RESULT RETURN, for the same
					// reason the pattern-cache line does: a site whose every finding is a
					// skip or a decline has results worth printing and no migratable post,
					// and leaving this below the return would report "no issues" over a list
					// of tags we deliberately left alone.
					renderChannels( data.channels || {} );

					if ( scanResults.length === 0 ) {
						scanStatus.textContent = i18n.noIssues || 'No issues found.';
						return;
					}

					// ONLY POSTS WITH SOMETHING TO CONVERT REACH THE TABLE. The table carries a
					// Migrate button per row, so a post whose every finding was declined or
					// skipped would offer work that cannot happen — the run would report "no
					// changes needed" and the owner would have no idea why. Those posts are
					// accounted for in the two channels below instead.
					var migratable = scanResults.filter( hasMigratableWork );

					if ( migratable.length === 0 ) {
						scanStatus.textContent = i18n.nothingToConvert || 'Nothing to convert.';
						return;
					}

					scanStatus.textContent = migratable.length + ' post' + ( migratable.length === 1 ? '' : 's' ) + ' found.';
					renderResults( migratable );
					resultsWrap.style.display = 'block';
				},
				function ( err ) {
					scanBtn.disabled = false;
					scanStatus.textContent = ( i18n.errorPrefix || 'Error:' ) + ' ' + err;
				}
			);
		} );
	}

	// ============================================================
	// RENDER THE TWO NON-CONVERSION CHANNELS (FW-39, D46)
	// ============================================================

	/**
	 * Place the declined list, the skipped list and the exemption line.
	 *
	 * EVERY SENTENCE ARRIVES COMPOSED. PHP owns each channel's vocabulary, keyed by reason
	 * and censused against its own enum, so a reason added without wording fails a harness
	 * instead of reaching here and printing an empty row. This function decides layout and
	 * nothing else — the one string it authors is the preview's label.
	 *
	 * A DECLINE GETS A CLAIM CONTROL; A SKIP GETS NOTHING. That asymmetry is the channels'
	 * whole point: a decline gates a rewrite and has an author action, a skip has neither.
	 */
	function renderChannels( channels ) {
		var declined = channels.declined || [];
		var skipped  = channels.skipped  || [];
		var optedIn  = channels.optedIn  || [];

		if ( exemptWrap && exemptLine ) {
			exemptLine.textContent = channels.exemptLine || '';
			exemptWrap.style.display = channels.exemptLine ? 'block' : 'none';
		}

		if ( declinedList && declinedWrap ) {
			declinedList.innerHTML = '';
			declined.forEach( function ( row ) {
				declinedList.appendChild( declinedRow( row, optedIn.indexOf( row.tag ) !== -1 ) );
			} );
			declinedWrap.style.display = declined.length ? 'block' : 'none';
		}

		if ( skippedList && skippedWrap ) {
			skippedList.innerHTML = '';
			skipped.forEach( function ( row ) {
				var li = document.createElement( 'li' );
				li.className = 'bws-channel-item bws-channel-skipped';
				li.innerHTML = statusDot( 'warn' ) +
					'<div class="bws-channel-body">' +
						'<p class="bws-channel-line">' + esc( row.line ) + '</p>' +
						foundHtml( row ) +
						previewHtml( row ) +
					'</div>';
				skippedList.appendChild( li );
			} );
			skippedWrap.style.display = skipped.length ? 'block' : 'none';
		}
	}

	/** A status dot, hidden from assistive tech: the row's own sentence says what it is. */
	function statusDot( tone ) {
		return '<span class="gp-status-dot gp-status-dot--' + tone + '" aria-hidden="true"></span>';
	}

	/**
	 * Where the row's tags were found: the first few posts, linked, then the rest as a count.
	 * PHP composes every label; this only places them.
	 */
	function foundHtml( row ) {
		var found = row.found || [];
		if ( ! found.length ) { return ''; }

		var links = found.map( function ( p ) {
			return p.url
				? '<a href="' + esc( p.url ) + '" target="_blank" rel="noopener">' + esc( p.title ) + '</a>'
				: esc( p.title );
		} ).join( ', ' );

		return '<p class="bws-channel-found">' +
			esc( row.foundLabel || '' ) + ' ' + links +
			( row.moreLabel ? ' ' + esc( row.moreLabel ) : '' ) +
			( row.countLabel ? ' <span class="bws-channel-count">(' + esc( row.countLabel ) + ')</span>' : '' ) +
			'</p>';
	}

	/** The stored example, so a count is something an owner can recognize (D37). */
	function previewHtml( row ) {
		if ( ! row.sample ) { return ''; }

		return '<p class="bws-channel-preview">' +
			esc( i18n.storedExample || 'Stored example:' ) + ' <code>' + esc( row.sample ) + '</code>' +
			'</p>';
	}

	/**
	 * Where in the post or widget to look (FW-73): block type and ordinal, then the stored tag.
	 * PHP composes the label ("2nd core/paragraph"); this places it, up to a cap.
	 */
	var MAX_LOCATIONS = 10;
	function locationsHtml( post ) {
		var locs = post.locations || [];
		if ( ! locs.length ) { return ''; }

		var items = locs.slice( 0, MAX_LOCATIONS ).map( function ( l ) {
			return '<li>' + esc( l.label ) + ' <code>' + esc( l.stored ) + '</code></li>';
		} ).join( '' );
		var more = locs.length > MAX_LOCATIONS
			? '<li>' + esc( ( i18n.locationsMore || 'and %d more' ).replace( '%d', locs.length - MAX_LOCATIONS ) ) + '</li>'
			: '';

		return '<p class="bws-location-lead">' + esc( i18n.locationsLead || 'Found in:' ) + '</p>' +
			'<ul class="bws-location-list">' + items + more + '</ul>';
	}

	function declinedRow( row, claimed ) {
		var li = document.createElement( 'li' );
		li.className = 'bws-channel-item bws-channel-declined';

		var action = row.action
			? '<p class="bws-channel-action">' + esc( row.action ) + '</p>'
			: '';

		li.innerHTML = statusDot( 'error' ) +
			'<div class="bws-channel-body">' +
				'<p class="bws-channel-line">' + esc( row.line ) + '</p>' +
				action +
				foundHtml( row ) +
				previewHtml( row ) +
				'<p class="bws-channel-claim"><label>' +
					'<input type="checkbox" class="bws-claim-cb"' + ( claimed ? ' checked' : '' ) + ' />' +
					' ' + esc( i18n.claimLabel || 'These tags are mine, convert them' ) +
				'</label> <span class="bws-claim-status" aria-live="polite"></span></p>' +
			'</div>';

		var cb     = li.querySelector( '.bws-claim-cb' );
		var status = li.querySelector( '.bws-claim-status' );

		// THE BOX REVERTS ON FAILURE rather than staying where the click left it. It is the
		// control that lifts the ownership guard, so a box showing "claimed" over an option
		// that was never written would read as a decision the site never recorded.
		cb.addEventListener( 'change', function () {
			var wanted = cb.checked;
			cb.disabled = true;
			status.textContent = i18n.saving || 'Saving…';

			post(
				'bws_ownership_optin',
				{ tag: row.tag, claim: wanted ? '1' : '0' },
				function () {
					cb.disabled = false;
					status.textContent = i18n.claimSaved || 'Saved. Scan again to pick up the change.';
				},
				function ( err ) {
					cb.checked  = ! wanted;
					cb.disabled = false;
					status.textContent = ( i18n.errorPrefix || 'Error:' ) + ' ' + err;
				}
			);
		} );

		return li;
	}

	// ============================================================
	// RENDER RESULTS TABLE
	// ============================================================

	function renderResults( posts ) {
		tbody.innerHTML = '';
		selectAllCb.checked = false;
		updateMigrateBtn();

		posts.forEach( function ( post ) {
			var row  = document.createElement( 'tr' );
			var isWidget = post.kind === 'widget';
			row.setAttribute( 'data-post-id', isWidget ? post.row_id : post.post_id );

			// Issues list — ONLY WHAT THIS ROW'S MIGRATE BUTTON WILL CONVERT. A declined or
			// skipped tag in the same post is reported in its own channel, with its own
			// reason; listing it here too would name it under a heading that says it is
			// about to change, and leave an owner comparing two accounts of one tag.
			var issueHtml = '<ul class="bws-issue-list">';
			( post.deprecated_tags || [] ).forEach( function ( t ) {
				if ( t.status && t.status !== 'convert' ) { return; }
				issueHtml += '<li class="bws-issue-tag"><span class="gp-status-dot gp-status-dot--error" aria-hidden="true"></span> <code>' + esc( t.tag ) + '</code>';
				if ( ! t.has_migration ) { issueHtml += ' <em>(no auto-convert)</em>'; }
				issueHtml += '</li>';
			} );
			( post.option_migrations || [] ).forEach( function ( m ) {
				issueHtml += '<li class="bws-issue-opt"><span class="gp-status-dot gp-status-dot--warn" aria-hidden="true"></span> ' + esc( m.label ) + '</li>';
			} );
			issueHtml += '</ul>';

			// No-revision warning.
			var revWarn = '';
			if ( ! isWidget && ! post.has_revision_support ) {
				revWarn = '<div class="bws-no-revision"><span class="gp-status-dot gp-status-dot--warn" aria-hidden="true"></span> ' + esc( i18n.noRevision || 'No undo' ) + '</div>';
			}

			// A name that says WHICH post, since every row's checkbox and button otherwise
			// read the same to a screen reader.
			function postLabel( template, fallback ) {
				return ( template || fallback ).replace( '%s', function () { return post.post_title; } );
			}
			var selectLabel  = postLabel( i18n.selectPost, 'Select %s' );
			var migrateLabel = postLabel( i18n.migratePost, 'Migrate %s' );

			// A widget row is selected and migrated by its `widget:N` id, where a post row uses
			// its integer ID; the server splits the two (TagConverter::parse_row_ids()). Its
			// Type cell names the sidebar, or "Inactive".
			var rowId    = isWidget ? post.row_id : post.post_id;
			var typeCell = isWidget
				? esc( post.placement )
				: '<code>' + esc( post.post_type ) + '</code>';

			row.innerHTML =
				'<td class="bws-cb-col">' +
					'<input type="checkbox" class="bws-row-cb" value="' + esc( rowId ) + '" aria-label="' + esc( selectLabel ) + '" /></td>' +
				'<td><a href="' + esc( post.edit_url ) + '" target="_blank" rel="noopener">' + esc( post.post_title ) + '</a>' + revWarn + '</td>' +
				'<td>' + typeCell + '</td>' +
				'<td>' + issueHtml + locationsHtml( post ) + '</td>' +
				'<td>' +
					'<button type="button" class="button bws-migrate-one-btn" data-post-id="' + esc( rowId ) + '" aria-label="' + esc( migrateLabel ) + '">' +
						'Migrate' +
					'</button>' +
					'<span class="bws-row-status"></span>' +
				'</td>';

			tbody.appendChild( row );

			// Per-row migrate button.
			row.querySelector( '.bws-migrate-one-btn' ).addEventListener( 'click', function () {
				migratePostIds( [ rowId ], [ row ] );
			} );

			// Track checkbox for select-all / migrate-selected.
			row.querySelector( '.bws-row-cb' ).addEventListener( 'change', updateMigrateBtn );
		} );
	}

	// ============================================================
	// SELECT ALL
	// ============================================================

	if ( selectAllCb ) {
		selectAllCb.addEventListener( 'change', function () {
			var all = tbody.querySelectorAll( '.bws-row-cb' );
			all.forEach( function ( cb ) { cb.checked = selectAllCb.checked; } );
			selectAllLbl.textContent = selectAllCb.checked
				? ( i18n.deselectAll || 'Deselect all' )
				: ( i18n.selectAll   || 'Select all' );
			updateMigrateBtn();
		} );
	}

	function updateMigrateBtn() {
		var checked = tbody.querySelectorAll( '.bws-row-cb:checked' ).length;
		if ( migrateSelBtn ) {
			migrateSelBtn.disabled = ( checked === 0 );
			migrateSelBtn.textContent = checked > 0
				? ( ( i18n.migrateAll || 'Migrate Selected' ) + ' (' + checked + ')' )
				: ( i18n.migrateAll || 'Migrate Selected' );
		}
	}

	// ============================================================
	// BULK MIGRATE SELECTED
	// ============================================================

	if ( migrateSelBtn ) {
		migrateSelBtn.addEventListener( 'click', function () {
			var checkedCbs = Array.from( tbody.querySelectorAll( '.bws-row-cb:checked' ) );
			if ( ! checkedCbs.length ) { return; }

			var ids  = checkedCbs.map( function ( cb ) {
				return /^widget:/.test( cb.value ) ? cb.value : parseInt( cb.value, 10 );
			} );
			var rows = checkedCbs.map( function ( cb ) { return cb.closest( 'tr' ); } );

			migratePostIds( ids, rows );
		} );
	}

	// ============================================================
	// MIGRATE ENGINE (shared by per-post and bulk)
	// ============================================================

	var progressWrap  = document.getElementById( 'bws-progress-wrap' );
	var progressFill  = document.getElementById( 'bws-progress-fill' );
	var progressLabel = document.getElementById( 'bws-progress-label' );

	function migratePostIds( ids, rows ) {
		var total     = ids.length;
		var processed = 0;

		// Build a map for fast row lookup.
		var rowMap = {};
		rows.forEach( function ( row ) {
			rowMap[ row.getAttribute( 'data-post-id' ) ] = row;
		} );

		// Disable controls during migration.
		setMigrating( true );
		showProgress( 0, total );

		function processBatch( offset ) {
			var batch    = ids.slice( offset, offset + batchSize );
			var batchRows = batch.map( function ( id ) { return rowMap[ id ]; } );
			var isFinal   = offset + batchSize >= total;

			batchRows.forEach( function ( row ) {
				if ( row ) {
					var btn = row.querySelector( '.bws-migrate-one-btn' );
					var st  = row.querySelector( '.bws-row-status' );
					if ( btn ) { btn.disabled = true; }
					if ( st  ) { st.textContent = '…'; st.className = 'bws-row-status'; }
				}
			} );

			post(
				'bws_migrate_tags',
				{ post_ids: batch, is_final: isFinal ? '1' : '0' },
				function ( data ) {
					( data.results || [] ).forEach( function ( result ) {
						var row = rowMap[ result.post_id ];
						if ( ! row ) { return; }

						var st  = row.querySelector( '.bws-row-status' );
						var btn = row.querySelector( '.bws-migrate-one-btn' );
						if ( btn ) { btn.disabled = true; }

						if ( st ) {
							if ( result.error ) {
								st.textContent = result.error;
								st.className = 'bws-row-status err';
								if ( btn ) { btn.disabled = false; }
							} else if ( result.changed ) {
								var parts = [];
								if ( result.tag_count > 0 )    { parts.push( result.tag_count + ' ' + ( i18n.tagsMigrated || 'tags migrated' ) ); }
								if ( result.option_count > 0 ) { parts.push( result.option_count + ' ' + ( i18n.optsMigrated || 'option fixes applied' ) ); }
								if ( ! result.has_revision && result.kind !== 'widget' ) { parts.push( 'no revision' ); }
								st.textContent = ( parts.length ? parts.join( ', ' ) : i18n.done || 'Done' );
								st.className = 'bws-row-status ok';
							} else {
								st.textContent = i18n.noChange || 'No changes needed';
								st.className = 'bws-row-status';
							}
						}
					} );

					processed += data.processed || batch.length;
					showProgress( processed, total );

					if ( offset + batchSize < total ) {
						processBatch( offset + batchSize );
					} else {
						setMigrating( false );
						scanStatus.textContent = i18n.bulkDone
							? i18n.bulkDone.replace( '%d', processed )
							: processed + ' posts processed.';
						// Only the final batch reconciles, so only it carries a line.
						setPatternCacheLine( data );
						setWidgetBackup( data );
					}
				},
				function ( err ) {
					setMigrating( false );
					// The server may have saved some of this batch before failing, so its
					// rows are unknown, not failed. Scan does the skipped end-of-run cleanup.
					batchRows.forEach( function ( row ) {
						if ( ! row ) { return; }
						var btn = row.querySelector( '.bws-migrate-one-btn' );
						var st  = row.querySelector( '.bws-row-status' );
						if ( btn ) { btn.disabled = false; }
						if ( st  ) { st.textContent = i18n.notConfirmed || 'Not confirmed'; st.className = 'bws-row-status err'; }
					} );
					scanStatus.textContent = ( i18n.bulkFailed || 'Migration stopped after %1$d of %2$d posts. Click Scan to see what is left. Error: %3$s' )
						.replace( '%1$d', processed )
						.replace( '%2$d', total )
						.replace( '%3$s', function () { return err; } );
				}
			);
		}

		processBatch( 0 );
	}

	// ============================================================
	// RESTORE BLOCK WIDGETS (FW-73)
	// ============================================================

	var restoreWrap   = document.getElementById( 'bws-widget-restore' );
	var restoreLine   = document.getElementById( 'bws-widget-restore-line' );
	var restoreBtn    = document.getElementById( 'bws-widget-restore-btn' );
	var restoreResult = document.getElementById( 'bws-widget-restore-result' );

	var deleteBtn     = document.getElementById( 'bws-widget-delete-btn' );
	var deleteConfirm = document.getElementById( 'bws-widget-delete-confirm' );
	var deleteText    = document.getElementById( 'bws-widget-delete-text' );
	var deleteYes     = document.getElementById( 'bws-widget-delete-yes' );
	var deleteNo      = document.getElementById( 'bws-widget-delete-no' );

	/**
	 * Show the Restore block only while PHP says a backup exists; PHP owns both sentences.
	 * `data` is any reply carrying widgetBackupLine and widgetBackupConfirm.
	 */
	function setWidgetBackup( data ) {
		var line = data && data.widgetBackupLine;
		if ( ! restoreWrap || typeof line !== 'string' ) { return; }
		if ( line !== '' ) { restoreLine.textContent = line; }
		if ( deleteText && typeof data.widgetBackupConfirm === 'string' ) { deleteText.textContent = data.widgetBackupConfirm; }
		restoreWrap.hidden = line === '';
	}

	if ( restoreBtn ) {
		restoreBtn.addEventListener( 'click', function () {
			restoreBtn.disabled = true;
			restoreResult.textContent = i18n.restoring || 'Restoring…';

			post(
				'bws_restore_widgets',
				{},
				function ( data ) {
					restoreBtn.disabled = false;
					var restored = ( data.restored || [] ).length;
					var text = ( i18n.restored || '%d block widgets restored.' ).replace( '%d', restored );
					var skipped = data.skipped || [];
					if ( skipped.length ) {
						// Each skipped instance is NAMED: one edited since the migrate is the
						// author's to look at, and a bare count would not say which.
						text += ' ' + ( i18n.restoreSkipped || 'Left as they are:' ) + ' ' + skipped.map( function ( s ) {
							return s.label + ' (' + ( s.reason === 'missing' ? ( i18n.reasonMissing || 'no longer exists' ) : ( i18n.reasonEdited || 'edited since the migration' ) ) + ')';
						} ).join( ', ' ) + '.';
					}
					restoreResult.textContent = '';
					var lead = document.createElement( 'p' );
					lead.textContent = text;
					restoreResult.appendChild( lead );
					// An edited widget's original, kept in the backup, shown for copying. textContent
					// only: it is stored block markup and must never render.
					skipped.forEach( function ( s ) {
						if ( typeof s.original !== 'string' ) { return; }
						var details = document.createElement( 'details' );
						details.className = 'bws-widget-original';
						var summary = document.createElement( 'summary' );
						summary.textContent = s.label + ': ' + ( i18n.originalContent || 'Original content' );
						var pre = document.createElement( 'pre' );
						pre.textContent = s.original;
						details.appendChild( summary );
						details.appendChild( pre );
						restoreResult.appendChild( details );
					} );
					setWidgetBackup( data );
				},
				function ( err ) {
					restoreBtn.disabled = false;
					restoreResult.textContent = ( i18n.errorPrefix || 'Error:' ) + ' ' + err;
				}
			);
		} );
	}

	if ( deleteBtn && deleteConfirm ) {
		deleteBtn.addEventListener( 'click', function () {
			deleteConfirm.hidden = false;
			deleteYes.focus();
		} );
		deleteNo.addEventListener( 'click', function () {
			deleteConfirm.hidden = true;
			deleteBtn.focus();
		} );
		deleteYes.addEventListener( 'click', function () {
			deleteYes.disabled = true;
			post(
				'bws_delete_widget_backup',
				{},
				function ( data ) {
					deleteYes.disabled = false;
					deleteConfirm.hidden = true;
					restoreResult.textContent = i18n.backupDeleted || 'Widget backup deleted.';
					setWidgetBackup( data );
				},
				function ( err ) {
					deleteYes.disabled = false;
					restoreResult.textContent = ( i18n.errorPrefix || 'Error:' ) + ' ' + err;
				}
			);
		} );
	}

	function showProgress( done, total ) {
		if ( ! progressWrap ) { return; }
		var pct = total > 0 ? Math.round( ( done / total ) * 100 ) : 0;
		progressWrap.style.display = 'flex';
		if ( progressFill )  { progressFill.style.width = pct + '%'; }
		if ( progressLabel ) {
			progressLabel.textContent = done + ' / ' + total;
		}
	}

	function setMigrating( active ) {
		if ( scanBtn )        { scanBtn.disabled = active; }
		if ( migrateSelBtn )  { migrateSelBtn.disabled = active; }
		if ( selectAllCb )    { selectAllCb.disabled = active; }
		if ( progressWrap && ! active ) { progressWrap.style.display = 'none'; }
	}
} )();
