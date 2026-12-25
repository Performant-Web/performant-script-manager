( function () {
	var __ = wp.i18n.__;
	var sprintf = wp.i18n.sprintf;

	function el( tag, text, attrs ) {
		var node = document.createElement( tag );
		if ( text ) {
			node.textContent = text;
		}
		Object.keys( attrs || {} ).forEach( function ( key ) {
			node.setAttribute( key, attrs[ key ] );
		} );
		return node;
	}

	function ruleWords( rule ) {
		if ( ! rule ) {
			return '';
		}
		var detail = ( rule.detail || [] ).join( ', ' );
		switch ( rule.status ) {
			case 'applied':
				return 'test' === rule.state ? __( 'Test: only you see this', 'performant-script-manager' ) : __( 'Switched off', 'performant-script-manager' );
			case 'needed_by':
				return sprintf( __( 'Not applied: needed by %s', 'performant-script-manager' ), detail );
			case 'not_loaded':
				return __( 'Not applied: not loaded on this page', 'performant-script-manager' );
			case 'unknown_handle':
				return __( 'Not applied: this handle is not registered', 'performant-script-manager' );
			case 'protected':
				return __( 'Not applied: always kept', 'performant-script-manager' );
		}
		return '';
	}

	function row( item ) {
		var size = null === item.size ? __( 'unknown', 'performant-script-manager' ) : ( item.size / 1024 ).toFixed( 1 ) + ' KB';
		var parts = [
			item.handle,
			'script' === item.kind ? __( 'script', 'performant-script-manager' ) : __( 'style', 'performant-script-manager' ),
			size,
			'footer' === item.where ? __( 'footer', 'performant-script-manager' ) : __( 'head', 'performant-script-manager' ),
		];
		if ( item.needs.length ) {
			parts.push( sprintf( __( 'Needs: %s', 'performant-script-manager' ), item.needs.join( ', ' ) ) );
		}
		if ( item.needed_by.length ) {
			parts.push( sprintf( __( 'Needed by: %s', 'performant-script-manager' ), item.needed_by.join( ', ' ) ) );
		}
		if ( item.inline ) {
			parts.push( __( 'Carries inline code that goes with it', 'performant-script-manager' ) );
		}
		var words = ruleWords( item.rule );
		if ( words ) {
			parts.push( words );
		}
		return el( 'li', parts.join( ' · ' ) );
	}

	function render() {
		var source = document.getElementById( 'perfsm-panel-data' );
		if ( ! source ) {
			return;
		}
		var data = JSON.parse( source.textContent );
		var ctx = data.context;
		var printed = data.items;
		var scripts = data.items.filter( function ( i ) { return 'script' === i.kind; } ).length;
		var styles = data.items.length - scripts;

		var panel = el( 'section', '', { id: 'perfsm-panel', 'aria-label': data.inspectLabel } );
		panel.appendChild( el( 'a', __( 'Close', 'performant-script-manager' ), { href: data.closeUrl, class: 'perfsm-close' } ) );
		panel.appendChild( el( 'h2', sprintf( __( '%1$d scripts and %2$d styles on this page', 'performant-script-manager' ), scripts, styles ) ) );
		if ( ctx.safe ) {
			var safe = __( 'Safe mode is on: no rule applies.', 'performant-script-manager' );
			if ( 'constant' === ctx.safe_source ) {
				safe += ' ' + __( '(set in wp-config.php)', 'performant-script-manager' );
			}
			panel.appendChild( el( 'p', safe ) );
		}
		if ( ctx.without_rules ) {
			panel.appendChild( el( 'p', __( 'You are viewing this page without your rules.', 'performant-script-manager' ) ) );
		}
		panel.appendChild( el( 'p', '' ) ).appendChild(
			el( 'a', ctx.without_rules ? __( 'View with rules', 'performant-script-manager' ) : __( 'View this page without rules', 'performant-script-manager' ), { href: data.toggleUrl } )
		);

		var groups = [];
		var lists = {};
		printed.forEach( function ( item ) {
			var key = item.owner.type + ':' + item.owner.slug;
			if ( ! lists[ key ] ) {
				lists[ key ] = el( 'ul' );
				groups.push( [ item.owner.name, lists[ key ] ] );
			}
			lists[ key ].appendChild( row( item ) );
		} );
		groups.forEach( function ( group ) {
			panel.appendChild( el( 'h3', group[ 0 ] ) );
			panel.appendChild( group[ 1 ] );
		} );
		panel.appendChild( el( 'p', data.note, { class: 'perfsm-meta' } ) );
		document.body.appendChild( panel );
		wp.a11y.speak( sprintf( __( '%1$d scripts and %2$d styles on this page', 'performant-script-manager' ), scripts, styles ) );
	}

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', render );
	} else {
		render();
	}
}() );
