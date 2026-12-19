( function () {
	'use strict';

	var cfg = window.wpsfAdmin || {};

	function post( action, data ) {
		var body = new FormData();
		body.append( 'action', 'wpsf_' + action );
		body.append( 'nonce', cfg.nonce );
		Object.keys( data || {} ).forEach( function ( k ) {
			body.append( k, data[ k ] );
		} );
		return fetch( cfg.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body } ).then( function ( r ) {
			return r.json();
		} );
	}

	function initGenerate() {
		var root = document.querySelector( '.wpsf-generate' );
		if ( ! root ) {
			return;
		}
		var startBtn = document.getElementById( 'wpsf-start' );
		var cancelBtn = document.getElementById( 'wpsf-cancel' );
		var download = document.getElementById( 'wpsf-download' );
		var bar = document.getElementById( 'wpsf-bar' );
		var statusText = document.getElementById( 'wpsf-status-text' );
		var errorEl = document.getElementById( 'wpsf-error' );
		var logEl = document.getElementById( 'wpsf-log' );
		var outputSel = document.getElementById( 'wpsf-run-output' );
		var running = root.getAttribute( 'data-running' ) === '1';
		var timer = null;

		function downloadUrl( file ) {
			var nonce = download.getAttribute( 'data-nonce' );
			return download.getAttribute( 'data-base' ) + '&file=' + encodeURIComponent( file ) + ( nonce ? '&_wpnonce=' + encodeURIComponent( nonce ) : '' );
		}

		function render( p ) {
			if ( ! p ) {
				return;
			}
			var pct = parseInt( p.percent, 10 ) || 0;
			bar.style.width = pct + '%';
			if ( p.status && p.status !== 'idle' ) {
				statusText.textContent =
					p.status + ' · ' + ( p.phase || '' ) + ' · ' + pct + '% · pages ' + ( p.pages_done || 0 ) + '/' + ( p.pages_total || 0 ) +
					' (failed ' + ( p.pages_failed || 0 ) + ') · assets ' + ( p.assets_done || 0 ) + '/' + ( p.assets_total || 0 ) + ' (failed ' + ( p.assets_failed || 0 ) + ')';
			}
			if ( p.log && p.log.length ) {
				var atBottom = logEl.scrollTop + logEl.clientHeight >= logEl.scrollHeight - 20;
				logEl.textContent = p.log.join( '\n' );
				if ( atBottom ) {
					logEl.scrollTop = logEl.scrollHeight;
				}
			}
			if ( p.error ) {
				errorEl.hidden = false;
				errorEl.textContent = p.error;
			} else {
				errorEl.hidden = true;
			}
			var active = p.status === 'running' || p.status === 'cancelling';
			startBtn.disabled = active;
			cancelBtn.disabled = ! active;
			if ( p.zip_available && p.zip ) {
				download.hidden = false;
				download.setAttribute( 'href', downloadUrl( p.zip ) );
			} else {
				download.hidden = true;
			}
			return active;
		}

		function loop() {
			post( 'step' ).then( function ( res ) {
				if ( ! res || ! res.success ) {
					throw new Error( ( res && res.data && res.data.message ) || cfg.i18n.error );
				}
				var active = render( res.data );
				if ( active ) {
					timer = setTimeout( loop, 300 );
				} else {
					running = false;
				}
			} ).catch( function ( e ) {
				errorEl.hidden = false;
				errorEl.textContent = e.message || cfg.i18n.error;
				// Retry status polling; WP-Cron may continue the build.
				timer = setTimeout( function () {
					post( 'status' ).then( function ( res ) {
						if ( res && res.success && render( res.data ) ) {
							loop();
						}
					} );
				}, 5000 );
			} );
		}

		startBtn.addEventListener( 'click', function () {
			if ( running ) {
				return;
			}
			running = true;
			startBtn.disabled = true;
			statusText.textContent = cfg.i18n.starting;
			logEl.textContent = '';
			post( 'start', { output_mode: outputSel ? outputSel.value : '' } ).then( function ( res ) {
				if ( ! res || ! res.success ) {
					throw new Error( ( res && res.data && res.data.message ) || cfg.i18n.error );
				}
				if ( render( res.data ) ) {
					loop();
				} else {
					running = false;
				}
			} ).catch( function ( e ) {
				running = false;
				startBtn.disabled = false;
				errorEl.hidden = false;
				errorEl.textContent = e.message;
			} );
		} );

		cancelBtn.addEventListener( 'click', function () {
			if ( ! window.confirm( cfg.i18n.confirm ) ) {
				return;
			}
			clearTimeout( timer );
			post( 'cancel' ).then( function ( res ) {
				if ( res && res.success ) {
					render( res.data );
				}
				running = false;
			} );
		} );

		var initial = document.getElementById( 'wpsf-initial' );
		if ( initial ) {
			try {
				render( JSON.parse( initial.textContent ) );
			} catch ( e ) {}
		}
		if ( running ) {
			loop();
		}
	}

	function initRules() {
		var table = document.getElementById( 'wpsf-custom-rules' );
		var add = document.getElementById( 'wpsf-add-rule' );
		if ( ! table || ! add ) {
			return;
		}
		var tbody = table.querySelector( 'tbody' );
		var counter = tbody.querySelectorAll( 'tr' ).length + 100;

		add.addEventListener( 'click', function () {
			var rows = tbody.querySelectorAll( 'tr' );
			var clone = rows[ rows.length - 1 ].cloneNode( true );
			var idx = counter++;
			clone.querySelectorAll( '[name]' ).forEach( function ( el ) {
				el.name = el.name.replace( /custom_rules\[\d+\]/, 'custom_rules[' + idx + ']' );
				if ( el.tagName === 'INPUT' && el.type === 'text' ) {
					el.value = '';
				}
				if ( el.type === 'checkbox' ) {
					el.checked = true;
				}
			} );
			tbody.appendChild( clone );
		} );

		tbody.addEventListener( 'click', function ( e ) {
			if ( e.target && e.target.classList.contains( 'wpsf-remove-rule' ) ) {
				var row = e.target.closest( 'tr' );
				if ( tbody.querySelectorAll( 'tr' ).length > 1 ) {
					row.parentNode.removeChild( row );
				} else {
					row.querySelectorAll( 'input[type=text]' ).forEach( function ( el ) {
						el.value = '';
					} );
				}
			}
		} );
	}

	document.addEventListener( 'DOMContentLoaded', function () {
		initGenerate();
		initRules();
	} );
} )();
