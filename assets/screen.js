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
}() );
