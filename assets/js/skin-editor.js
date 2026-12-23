/**
 * Skin editor: live preview only. It sets CSS variables on the two preview boxes while a person types or picks a colour. Nothing is sent anywhere.
 */
( function () {
	'use strict';
	var form = document.querySelector( '[data-ap-skin-editor]' );
	if ( ! form ) {
		return;
	}
	var panels = {
		light: form.querySelector( '[data-ap-prev="light"]' ),
		dark: form.querySelector( '[data-ap-prev="dark"]' )
	};

	function targets( scheme ) {
		if ( 'both' === scheme ) {
			return [ panels.light, panels.dark ];
		}
		return [ panels[ scheme ] ];
	}

	function apply( field ) {
		var token = field.getAttribute( 'data-ap-token' );
		var value = field.value.trim();
		if ( 'SELECT' === field.tagName ) {
			var option = field.options[ field.selectedIndex ];
			value = option ? option.getAttribute( 'data-ap-stack' ) || '' : '';
		}
		targets( field.getAttribute( 'data-ap-scheme' ) ).forEach( function ( panel ) {
			if ( ! panel ) {
				return;
			}
			if ( '' === value ) {
				panel.style.removeProperty( '--wee-' + token );
			} else {
				panel.style.setProperty( '--wee-' + token, value );
			}
		} );
	}

	form.querySelectorAll( '[data-ap-token]' ).forEach( function ( field ) {
		apply( field );
		field.addEventListener( 'input', function () {
			apply( field );
			var pick = field.parentNode.querySelector( '[data-ap-pick]' );
			if ( pick && /^#[0-9a-f]{6}$/i.test( field.value.trim() ) ) {
				pick.value = field.value.trim();
			}
		} );
		field.addEventListener( 'change', function () {
			apply( field );
		} );
	} );

	form.querySelectorAll( '[data-ap-pick]' ).forEach( function ( pick ) {
		pick.addEventListener( 'input', function () {
			var text = pick.parentNode.querySelector( '[data-ap-token]' );
			if ( text ) {
				text.value = pick.value;
				apply( text );
			}
		} );
	} );
}() );
