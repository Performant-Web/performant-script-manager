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

	var data;
	var ticked = {};
	var boxes = {};
	var byKey = {};
	var offButton;
	var area;
	var statusLine;

	function key( item ) {
		return item.kind + ':' + item.handle;
	}

	// Not offered: handles a rule already switched off, and files we cannot tell apart.
	function selectable( item ) {
		if ( item.rule && ( 'applied' === item.rule.status || 'protected' === item.rule.status ) ) {
			return false;
		}
		return ! ( 'unknown' === item.owner.type && ! item.src );
	}

	function reload() {
		window.location.reload();
	}

	function post( path, body ) {
		return wp.apiFetch( { path: '/performant-script-manager/v1' + path, method: 'POST', data: body } );
	}

	function setStatus( text ) {
		statusLine.textContent = text;
	}

	function showError( err ) {
		setStatus( ( err && err.message ) || __( 'Could not save. Nothing changed.', 'performant-script-manager' ) );
	}

	function update() {
		offButton.disabled = ! Object.keys( ticked ).some( function ( k ) { return ticked[ k ]; } );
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
		var li = el( 'li', parts.join( ' · ' ) );
		if ( selectable( item ) ) {
			var box = el( 'input', '', { type: 'checkbox', 'aria-label': sprintf( __( 'Switch off %1$s (%2$s)', 'performant-script-manager' ), item.handle, item.kind ) } );
			box.checked = !! ticked[ key( item ) ];
			box.addEventListener( 'change', function () {
				ticked[ key( item ) ] = box.checked;
				update();
			} );
			boxes[ key( item ) ] = box;
			li.insertBefore( box, li.firstChild );
		}
		if ( item.rule && 'test' === item.rule.state && 'applied' === item.rule.status ) {
			var publish = el( 'button', __( 'Publish', 'performant-script-manager' ), { type: 'button', class: 'perfsm-publish' } );
			publish.addEventListener( 'click', function () {
				post( '/rules/' + item.rule.id + '/publish', {} ).then( function () {
					wp.a11y.speak( __( 'Published. If a page cache is on, purge it so visitors get the change.', 'performant-script-manager' ) );
					setStatus( __( 'Published. If a page cache is on, purge it so visitors get the change.', 'performant-script-manager' ) );
					window.setTimeout( reload, 1500 );
				}, showError );
			} );
			li.appendChild( publish );
		}
		return li;
	}

	function tickedItems() {
		return Object.keys( ticked ).filter( function ( k ) { return ticked[ k ]; } ).map( function ( k ) { return byKey[ k ]; } );
	}

	// Pairs of [dependent, needed] where the dependent stays on the page.
	function pairs() {
		var out = [];
		tickedItems().forEach( function ( item ) {
			item.needed_by.forEach( function ( dependent ) {
				var other = byKey[ item.kind + ':' + dependent ];
				if ( ! ( other && ticked[ key( other ) ] ) ) {
					out.push( [ dependent, item.handle ] );
				}
			} );
		} );
		return out;
	}

	function whereForm() {
		var form = el( 'form', '', { class: 'perfsm-where' } );
		var legend = el( 'fieldset' );
		legend.appendChild( el( 'legend', __( 'Where?', 'performant-script-manager' ) ) );
		var segment = data.path.split( '/' ).filter( Boolean )[ 0 ];
		var fields = {};
		var choices = [
			[ 'page', sprintf( __( 'This page (%s)', 'performant-script-manager' ), data.path ), null ],
			[ 'pattern', __( 'Pages matching', 'performant-script-manager' ), el( 'input', '', { type: 'text', value: segment ? '/' + segment + '/*' : '*', 'aria-label': __( 'Pattern', 'performant-script-manager' ) } ) ],
			[ 'post_type', __( 'Every', 'performant-script-manager' ), el( 'select', '', { 'aria-label': __( 'Post type', 'performant-script-manager' ) } ) ],
			[ 'except', __( 'Everywhere except', 'performant-script-manager' ), el( 'textarea', data.path, { rows: 3, 'aria-label': __( 'Pages to keep, one per line', 'performant-script-manager' ) } ) ],
		];
		data.postTypes.forEach( function ( type ) {
			var option = el( 'option', type.label, { value: type.name } );
			option.selected = type.name === data.postType;
			choices[ 2 ][ 2 ].appendChild( option );
		} );
		choices.forEach( function ( choice, index ) {
			var label = el( 'label', choice[ 1 ] + ' ' );
			var radio = el( 'input', '', { type: 'radio', name: 'perfsm-where', value: choice[ 0 ] } );
			radio.checked = 0 === index;
			label.insertBefore( radio, label.firstChild );
			fields[ choice[ 0 ] ] = choice[ 2 ];
			var line = el( 'div' );
			line.appendChild( label );
			if ( choice[ 2 ] ) {
				line.appendChild( choice[ 2 ] );
			}
			if ( 'pattern' === choice[ 0 ] ) {
				line.appendChild( el( 'small', ' ' + __( '* matches anything', 'performant-script-manager' ) ) );
			}
			legend.appendChild( line );
		} );
		form.appendChild( legend );
		form.appendChild( el( 'button', __( 'Save', 'performant-script-manager' ), { type: 'submit' } ) );
		form.addEventListener( 'submit', function ( event ) {
			event.preventDefault();
			var type = form.querySelector( 'input[name=perfsm-where]:checked' ).value;
			var scope = { type: type };
			if ( 'page' === type ) {
				scope.path = data.path;
			} else if ( 'pattern' === type ) {
				scope.pattern = fields.pattern.value.trim();
			} else if ( 'post_type' === type ) {
				scope.post_type = fields.post_type.value;
			} else {
				scope.paths = fields.except.value.split( '\n' ).map( function ( l ) { return l.trim(); } ).filter( Boolean );
			}
			check( scope );
		} );
		return form;
	}

	function check( scope ) {
		var list = pairs();
		if ( ! list.length ) {
			save( scope, '' );
			return;
		}
		var box = el( 'div', '', { role: 'alertdialog', 'aria-label': __( 'Other scripts need these', 'performant-script-manager' ), class: 'perfsm-warning' } );
		list.forEach( function ( pair ) {
			box.appendChild( el( 'p', sprintf( __( '%1$s needs %2$s', 'performant-script-manager' ), pair[ 0 ], pair[ 1 ] ) ) );
		} );
		var dependents = list.map( function ( pair ) { return pair[ 0 ]; } );
		var close = function () {
			box.remove();
		};
		[
			[ __( 'Switch these off too', 'performant-script-manager' ), function () {
				Object.keys( byKey ).forEach( function ( k ) {
					if ( -1 !== dependents.indexOf( byKey[ k ].handle ) && boxes[ k ] ) {
						boxes[ k ].checked = true;
						ticked[ k ] = true;
					}
				} );
				close();
				update();
			} ],
			[ __( 'Save anyway', 'performant-script-manager' ), function () {
				close();
				save( scope, sprintf( __( 'needed by %s', 'performant-script-manager' ), dependents.join( ', ' ) ) );
			} ],
			[ __( 'Cancel', 'performant-script-manager' ), close ],
		].forEach( function ( b ) {
			var button = el( 'button', b[ 0 ], { type: 'button' } );
			button.addEventListener( 'click', b[ 1 ] );
			box.appendChild( button );
		} );
		area.appendChild( box );
	}

	function save( scope, note ) {
		var body = {
			scope: scope,
			note: note,
			items: tickedItems().map( function ( i ) { return { handle: i.handle, kind: i.kind, owner: i.owner }; } ),
		};
		post( '/rules', body ).then( function () {
			wp.a11y.speak( __( 'Saved in test mode. Only you see the change.', 'performant-script-manager' ) );
			reload();
		}, showError );
	}

	function render() {
		var source = document.getElementById( 'perfsm-panel-data' );
		if ( ! source ) {
			return;
		}
		data = JSON.parse( source.textContent );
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

		data.items.forEach( function ( item ) {
			byKey[ key( item ) ] = item;
		} );
		offButton = el( 'button', __( 'Switch off', 'performant-script-manager' ), { type: 'button', disabled: 'disabled' } );
		area = el( 'div', '', { class: 'perfsm-area' } );
		statusLine = el( 'p', '', { role: 'status', class: 'perfsm-status' } );
		offButton.addEventListener( 'click', function () {
			area.textContent = '';
			area.appendChild( whereForm() );
		} );
		panel.appendChild( offButton );
		panel.appendChild( area );
		panel.appendChild( statusLine );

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
