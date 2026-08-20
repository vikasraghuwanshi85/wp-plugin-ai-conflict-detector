( function ( $ ) {
	'use strict';

	var lastScanContext = null;

	function escapeHtml( str ) {
		return $( '<div>' ).text( str ).html();
	}

	function renderEnvironment( env ) {
		var rows = '';
		rows += '<tr><td><strong>WordPress</strong></td><td>' + escapeHtml( env.wp_version ) + '</td></tr>';
		rows += '<tr><td><strong>PHP</strong></td><td>' + escapeHtml( env.php_version ) + '</td></tr>';
		rows += '<tr><td><strong>Theme</strong></td><td>' + escapeHtml( env.theme ) + '</td></tr>';
		rows += '<tr><td><strong>Multisite</strong></td><td>' + escapeHtml( env.multisite ) + '</td></tr>';
		rows += '<tr><td><strong>Debug logging</strong></td><td>' + escapeHtml( env.debug_enabled ) + '</td></tr>';
		$( '#vracd-env-table tbody' ).html( rows );
	}

	function renderPlugins( plugins ) {
		var items = '';
		plugins.forEach( function ( p ) {
			items += '<li>' + escapeHtml( p.name ) + ' <code>v' + escapeHtml( p.version ) + '</code></li>';
		} );
		$( '#vracd-plugin-list' ).html( items );
		$( '#vracd-plugin-count' ).text( plugins.length );
	}

	function renderConflicts( conflicts ) {
		if ( ! conflicts.length ) {
			$( '#vracd-conflicts-list' ).html( '<p>No overlaps detected by the static scan. (This doesn\'t rule out a conflict — click "Analyze with AI" for a deeper look at the error log.)</p>' );
			$( '#vracd-conflict-count' ).text( '0' ).removeClass( 'vracd-badge-alert' );
			return;
		}

		var html = '';
		conflicts.forEach( function ( c ) {
			html += '<div class="vracd-conflict-item severity-' + escapeHtml( c.severity ) + '">';
			html += '<span class="vracd-conflict-type">' + escapeHtml( c.type.replace( '_', ' ' ) ) + ' &middot; ' + escapeHtml( c.severity ) + '</span>';
			html += escapeHtml( c.description );
			html += '</div>';
		} );
		$( '#vracd-conflicts-list' ).html( html );
		$( '#vracd-conflict-count' ).text( conflicts.length ).addClass( 'vracd-badge-alert' );
	}

	function renderLog( available, message, lines ) {
		if ( ! available ) {
			$( '#vracd-log-status' ).html( '<p>' + escapeHtml( message ) + '</p>' );
			$( '#vracd-log-lines' ).text( '' );
			return;
		}
		$( '#vracd-log-status' ).html( '<p>Showing last ' + lines.length + ' log lines.</p>' );

		if ( ! lines.length ) {
			$( '#vracd-log-lines' ).text( 'No errors logged recently — good sign.' );
			return;
		}

		var html = '';
		lines.forEach( function ( l ) {
			html += '<div class="vracd-log-line-' + escapeHtml( l.severity ) + '">' + escapeHtml( l.text ) + '</div>';
		} );
		$( '#vracd-log-lines' ).html( html );
	}

	$( document ).on( 'click', '#vracd-run-scan', function () {
		var $btn = $( this );
		$btn.prop( 'disabled', true );
		$( '#vracd-scan-spinner' ).addClass( 'is-active' );
		$( '#vracd-ai-section' ).hide();
		$( '#vracd-ai-response' ).empty();

		$.post( vracdData.ajaxUrl, {
			action: 'vracd_run_scan',
			nonce: vracdData.nonce,
			force_refresh: 0
		} ).done( function ( res ) {
			if ( ! res.success ) {
				window.alert( 'Scan failed: ' + ( res.data && res.data.message ? res.data.message : 'Unknown error' ) );
				return;
			}

			lastScanContext = res.data;

			renderEnvironment( res.data.environment );
			renderPlugins( res.data.plugins );
			renderConflicts( res.data.conflicts );
			renderLog( res.data.log_available, res.data.log_message, res.data.log_lines );

			$( '#vracd-results' ).show();
			$( '#vracd-analyze-btn' ).prop( 'disabled', false );
		} ).fail( function () {
			window.alert( 'Scan request failed — check your network connection and try again.' );
		} ).always( function () {
			$btn.prop( 'disabled', false );
			$( '#vracd-scan-spinner' ).removeClass( 'is-active' );
		} );
	} );

	$( document ).on( 'click', '#vracd-analyze-btn', function () {
		if ( ! lastScanContext ) {
			window.alert( 'Run a scan first.' );
			return;
		}

		var $btn = $( this );
		$btn.prop( 'disabled', true );
		$( '#vracd-ai-section' ).show();
		$( '#vracd-ai-loading' ).show();
		$( '#vracd-ai-response' ).empty();

		$.post( vracdData.ajaxUrl, {
			action: 'vracd_analyze',
			nonce: vracdData.nonce,
			context: JSON.stringify( lastScanContext )
		} ).done( function ( res ) {
			if ( ! res.success ) {
				var msg = escapeHtml( res.data && res.data.message ? res.data.message : 'Unknown error' );
				$( '#vracd-ai-response' ).html( '<p style="color:#d63638;">' + msg + '</p>' );
				return;
			}
			$( '#vracd-ai-response' ).text( res.data.ai_response );
		} ).fail( function () {
			$( '#vracd-ai-response' ).html( '<p style="color:#d63638;">Request failed — check your network connection and try again.</p>' );
		} ).always( function () {
			$btn.prop( 'disabled', false );
			$( '#vracd-ai-loading' ).hide();
		} );
	} );

	$( document ).on( 'click', '#vracd-save-settings', function () {
		var $btn = $( this );
		$btn.prop( 'disabled', true );

		$.post( vracdData.ajaxUrl, {
			action: 'vracd_save_settings',
			nonce: vracdData.nonce,
			ai_provider: $( '#vracd-provider' ).val(),
			api_key: $( '#vracd-api-key' ).val(),
			log_line_limit: $( '#vracd-log-limit' ).val()
		} ).done( function ( res ) {
			if ( res.success ) {
				$( '#vracd-settings-status' ).text( 'Saved!' ).show();
				setTimeout( function () {
					$( '#vracd-settings-status' ).fadeOut();
				}, 2000 );
			}
		} ).always( function () {
			$btn.prop( 'disabled', false );
		} );
	} );

	$( document ).on( 'click', '.vracd-resolve-btn', function () {
		var $btn = $( this );
		var scanId = $btn.data( 'scan-id' );

		$.post( vracdData.ajaxUrl, {
			action: 'vracd_dismiss_scan',
			nonce: vracdData.nonce,
			scan_id: scanId
		} ).done( function ( res ) {
			if ( res.success ) {
				window.location.reload();
			}
		} );
	} );

} )( jQuery );
