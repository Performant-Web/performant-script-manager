( function () {
	var config = window.perfsmScreen;
	var apiFetch = window.wp.apiFetch;
	var errorBox = document.getElementById( 'perfsm-error' );

	function fail( message ) {
		errorBox.querySelector( 'p' ).textContent = message || config.failed;
		errorBox.hidden = false;
	}

	function busy( button, on ) {
		var spinner = button.nextElementSibling;
		button.disabled = on;
		if ( on ) {
			spinner = document.createElement( 'span' );
			spinner.className = 'spinner is-active perfsm-spinner';
			button.after( spinner );
		} else if ( spinner && spinner.classList.contains( 'perfsm-spinner' ) ) {
			spinner.remove();
		}
	}

	function run( button, request, done ) {
		errorBox.hidden = true;
		busy( button, true );
		apiFetch( request ).then( done ).catch( function ( error ) {
			busy( button, false );
			fail( error && error.message );
		} );
	}

	function reload( published ) {
		var url = new URL( window.location.href );
		url.searchParams.delete( 'perfsm_saved' );
		url.searchParams.delete( 'perfsm_published' );
		url.searchParams.delete( 'perfsm_imported' );
		if ( published ) {
			url.searchParams.set( 'perfsm_published', '1' );
		}
		window.location.href = url.toString();
	}

	document.addEventListener( 'click', function ( event ) {
		var button = event.target.closest( '[data-perfsm-path]' );
		if ( ! button ) {
			return;
		}
		var question = button.getAttribute( 'data-perfsm-confirm' );
		if ( question && ! window.confirm( question ) ) {
			return;
		}
		var data = button.getAttribute( 'data-perfsm-data' );
		var request = { path: '/' + config.namespace + '/' + button.getAttribute( 'data-perfsm-path' ), method: button.getAttribute( 'data-perfsm-method' ) };
		if ( data ) {
			request.data = JSON.parse( data );
		}
		run( button, request, function () {
			reload( button.classList.contains( 'perfsm-publish' ) );
		} );
	} );

	var open = document.getElementById( 'perfsm-open' );
	if ( open ) {
		open.addEventListener( 'click', function () {
			var url = document.getElementById( 'perfsm-url' ).value;
			run( open, { path: '/' + config.namespace + '/inspect?url=' + encodeURIComponent( url ) }, function ( result ) {
				window.location = result.url;
			} );
		} );
	}

	var exportButton = document.getElementById( 'perfsm-export' );
	if ( exportButton ) {
		exportButton.addEventListener( 'click', function () {
			run( exportButton, { path: '/' + config.namespace + '/export' }, function ( result ) {
				var blob = new Blob( [ JSON.stringify( result.file, null, 2 ) + '\n' ], { type: 'application/json' } );
				var link = document.createElement( 'a' );
				link.href = URL.createObjectURL( blob );
				link.download = result.filename;
				document.body.appendChild( link );
				link.click();
				link.remove();
				URL.revokeObjectURL( link.href );
				busy( exportButton, false );
			} );
		} );
	}

	var importButton = document.getElementById( 'perfsm-import' );
	if ( importButton ) {
		importButton.addEventListener( 'click', function () {
			var file = document.getElementById( 'perfsm-import-file' ).files[ 0 ];
			if ( ! file ) {
				fail( config.noFile );
				return;
			}
			errorBox.hidden = true;
			busy( importButton, true );
			file.text().then( function ( content ) {
				return apiFetch( { path: '/' + config.namespace + '/import', method: 'POST', data: { content: content } } );
			} ).then( function ( result ) {
				var url = new URL( window.location.href );
				url.searchParams.delete( 'perfsm_saved' );
				url.searchParams.delete( 'perfsm_published' );
				url.searchParams.set( 'perfsm_imported', result.added + ',' + result.skipped );
				window.location.href = url.toString();
			} ).catch( function ( error ) {
				busy( importButton, false );
				fail( error && error.message );
			} );
		} );
	}

	// The text is selected either way, so a failed copy still leaves the owner one keystroke away.
	function copyDiagnostics( area ) {
		area.select();
		if ( navigator.clipboard && window.isSecureContext ) {
			return navigator.clipboard.writeText( area.value );
		}
		return new Promise( function ( resolve, reject ) {
			if ( document.execCommand( 'copy' ) ) {
				resolve();
			} else {
				reject();
			}
		} );
	}

	var copy = document.getElementById( 'perfsm-copy' );
	if ( copy ) {
		copy.addEventListener( 'click', function () {
			copyDiagnostics( document.getElementById( 'perfsm-diagnostics' ) ).then( function () {
				window.wp.a11y.speak( config.copied );
			}, function () {
				fail( config.copyFailed );
			} );
		} );
	}
}() );
