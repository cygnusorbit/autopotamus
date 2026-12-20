/**
 * Autopotamus admin shell behaviour: remembers closed sidebar groups and runs the mobile drawer.
 * Plain JavaScript, no jQuery. Without it the sidebar still works (native <details>, always visible).
 */
( function () {
	'use strict';

	var shell = document.querySelector( '.ap-shell' );
	if ( ! shell ) {
		return;
	}
	shell.classList.add( 'ap-js' );

	var config = window.apShell || null;
	var timer = null;

	function closedGroups() {
		var closed = [];
		var groups = shell.querySelectorAll( 'details[data-ap-group]' );
		for ( var i = 0; i < groups.length; i++ ) {
			if ( ! groups[ i ].open ) {
				closed.push( groups[ i ].getAttribute( 'data-ap-group' ) );
			}
		}
		return closed;
	}

	function save() {
		if ( ! config || ! window.fetch ) {
			return;
		}
		var body = new URLSearchParams();
		body.append( 'action', config.action );
		body.append( 'nonce', config.nonce );
		closedGroups().forEach( function ( id ) {
			body.append( 'closed[]', id );
		} );
		window.fetch( config.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body } ).then( function ( response ) {
			if ( ! response.ok ) {
				console.warn( 'Autopotamus: the menu state was not saved (HTTP ' + response.status + ').' );
			}
		} ).catch( function ( error ) {
			console.warn( 'Autopotamus: the menu state was not saved.', error );
		} );
	}

	// The toggle event does not bubble, so listen in the capture phase.
	shell.addEventListener( 'toggle', function ( event ) {
		if ( event.target && event.target.matches && event.target.matches( 'details[data-ap-group]' ) ) {
			window.clearTimeout( timer );
			timer = window.setTimeout( save, 300 );
		}
	}, true );

	var button = shell.querySelector( '[data-ap-drawer]' );
	if ( ! button ) {
		return;
	}

	function setDrawer( open ) {
		shell.classList.toggle( 'is-drawer-open', open );
		button.setAttribute( 'aria-expanded', open ? 'true' : 'false' );
	}

	button.addEventListener( 'click', function () {
		setDrawer( ! shell.classList.contains( 'is-drawer-open' ) );
	} );

	document.addEventListener( 'keydown', function ( event ) {
		if ( 'Escape' === event.key && shell.classList.contains( 'is-drawer-open' ) ) {
			setDrawer( false );
			button.focus();
		}
	} );
}() );
