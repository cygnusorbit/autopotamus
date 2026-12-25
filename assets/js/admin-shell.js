/**
 * Autopotamus admin shell: the module sidebar. A chevron opens or closes the views of an item; the Menu button shows or hides the sidebar on small screens.
 * No libraries. Works in Chrome, Safari, Firefox and Edge.
 */
( function () {
	'use strict';

	if ( document.querySelector( '.ap-shell[data-module] .ap-tabs' ) ) {
		document.body.classList.add( 'ap-has-sidebar' );
	}

	/**
	 * Tables: label every cell for the phone card layout, and let a click on a header sort the rows. Only plain tables are touched: one header row,
	 * no merged cells, every row with the same number of cells. A table with the class ap-table--plain is left alone.
	 */
	function plainTable( table ) {
		var head = table.querySelectorAll( 'thead tr' );
		var rows = table.querySelectorAll( 'tbody tr' );
		if ( 1 !== head.length || rows.length < 1 ) {
			return null;
		}
		var cols = head[0].children.length;
		if ( cols < 2 || table.querySelector( '[colspan], [rowspan]' ) ) {
			return null;
		}
		for ( var i = 0; i < rows.length; i++ ) {
			if ( rows[ i ].children.length !== cols ) {
				return null;
			}
		}
		return { head: head[0], rows: rows, cols: cols };
	}

	function cellValue( row, index ) {
		var cell = row.children[ index ];
		var text = cell ? ( cell.getAttribute( 'data-sort' ) || cell.textContent ).trim() : '';
		var number = text.replace( /[\s,$%]/g, '' );
		return /^-?\d+(\.\d+)?$/.test( number ) ? { n: parseFloat( number ), t: text } : { n: null, t: text };
	}

	function sortBy( table, info, index, ascending ) {
		var body = table.tBodies[0];
		var list = Array.prototype.slice.call( info.rows );
		list.sort( function ( a, b ) {
			var x = cellValue( a, index );
			var y = cellValue( b, index );
			var order = ( null !== x.n && null !== y.n ) ? x.n - y.n : x.t.localeCompare( y.t, undefined, { numeric: true, sensitivity: 'base' } );
			return ascending ? order : -order;
		} );
		list.forEach( function ( row ) {
			body.appendChild( row );
		} );
	}

	function setupTable( table ) {
		if ( table.classList.contains( 'ap-table--plain' ) || table.getAttribute( 'data-ap-ready' ) ) {
			return;
		}
		var info = plainTable( table );
		if ( ! info ) {
			return;
		}
		table.setAttribute( 'data-ap-ready', '1' );
		var heads = info.head.children;
		var labels = [];
		var i;
		for ( i = 0; i < info.cols; i++ ) {
			labels.push( heads[ i ].textContent.trim() );
		}
		if ( info.cols >= 3 ) {
			table.classList.add( 'ap-table--cards' );
			Array.prototype.forEach.call( info.rows, function ( row ) {
				for ( var c = 0; c < info.cols; c++ ) {
					var cell = row.children[ c ];
					var holder = document.createElement( 'span' );
					holder.className = 'ap-cell';
					while ( cell.firstChild ) {
						holder.appendChild( cell.firstChild );
					}
					cell.appendChild( holder );
					cell.setAttribute( 'data-label', labels[ c ] );
				}
			} );
		}
		if ( info.rows.length < 2 ) {
			return;
		}
		Array.prototype.forEach.call( heads, function ( th, index ) {
			if ( '' === labels[ index ] ) {
				return;
			}
			th.classList.add( 'ap-sortable' );
			th.setAttribute( 'tabindex', '0' );
			th.setAttribute( 'role', 'columnheader' );
			th.setAttribute( 'aria-sort', 'none' );
			var run = function () {
				var ascending = 'ascending' !== th.getAttribute( 'aria-sort' );
				Array.prototype.forEach.call( heads, function ( other ) {
					other.setAttribute( 'aria-sort', 'none' );
				} );
				th.setAttribute( 'aria-sort', ascending ? 'ascending' : 'descending' );
				sortBy( table, info, index, ascending );
			};
			th.addEventListener( 'click', run );
			th.addEventListener( 'keydown', function ( event ) {
				if ( 'Enter' === event.key || ' ' === event.key ) {
					event.preventDefault();
					run();
				}
			} );
		} );
	}

	function setupTables() {
		Array.prototype.forEach.call( document.querySelectorAll( '.ap-page .ap-table' ), setupTable );
	}

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', setupTables );
	} else {
		setupTables();
	}

	document.addEventListener( 'click', function ( event ) {
		var target = event.target;
		if ( ! target || ! target.closest ) {
			return;
		}
		var group = target.closest( '.ap-tabs__group' );
		if ( group ) {
			var section = group.closest( '.ap-tabs__section' );
			var willOpen = section ? section.classList.contains( 'is-collapsed' ) : false;
			if ( section ) {
				section.classList.toggle( 'is-collapsed', ! willOpen );
			}
			group.setAttribute( 'aria-expanded', willOpen ? 'true' : 'false' );
			return;
		}
		var chev = target.closest( '.ap-tabs__chev' );
		if ( chev ) {
			var open = 'true' === chev.getAttribute( 'aria-expanded' );
			var item = chev.closest( '.ap-tabs__item' );
			var sub = item ? item.querySelector( '.ap-tabs__sub' ) : null;
			chev.setAttribute( 'aria-expanded', open ? 'false' : 'true' );
			if ( sub ) {
				sub.hidden = open;
			}
			if ( item ) {
				item.classList.toggle( 'is-expanded', ! open );
			}
			return;
		}
		var toggle = target.closest( '.ap-tabs__toggle' );
		if ( toggle ) {
			var nav = toggle.closest( '.ap-tabs' );
			var shown = nav ? nav.classList.toggle( 'is-open' ) : false;
			toggle.setAttribute( 'aria-expanded', shown ? 'true' : 'false' );
		}
	} );

	/**
	 * Profile fields (P130, Brand Voice and Setup Wizard): quick-pick words, help for the chosen option, character counts, and the live "What the AI receives" list.
	 */
	function words( value ) {
		return value.split( /[,\n]+/ ).map( function ( word ) {
			return word.trim();
		} ).filter( Boolean );
	}

	function lower( word ) {
		return word.toLowerCase();
	}

	function syncChips( control ) {
		if ( ! control.id ) {
			return;
		}
		var chips = document.querySelectorAll( '.ap-chip[data-ap-target="' + control.id + '"]' );
		if ( ! chips.length ) {
			return;
		}
		var current = words( control.value ).map( lower );
		chips.forEach( function ( chip ) {
			chip.setAttribute( 'aria-pressed', current.indexOf( lower( chip.getAttribute( 'data-ap-chip' ) ) ) > -1 ? 'true' : 'false' );
		} );
	}

	function liveFacts( form, id ) {
		var list = document.getElementById( id );
		if ( ! list ) {
			return;
		}
		var empty = document.querySelector( '[data-ap-empty-for="' + id + '"]' );
		list.querySelectorAll( 'li:not([data-ap-static])' ).forEach( function ( item ) {
			item.parentNode.removeChild( item );
		} );
		form.querySelectorAll( '[data-ap-fact]' ).forEach( function ( control ) {
			var value = 'SELECT' === control.tagName ? ( control.value ? control.options[ control.selectedIndex ].textContent : '' ) : control.value;
			value = value.trim();
			if ( ! value ) {
				return;
			}
			var item = document.createElement( 'li' );
			item.className = 'ap-live-line';
			item.textContent = control.getAttribute( 'data-ap-fact' ) + ': ' + value;
			list.appendChild( item );
		} );
		var has = list.children.length > 0;
		list.hidden = ! has;
		if ( empty ) {
			empty.hidden = has;
		}
	}

	function refreshField( control ) {
		var holder = control.closest ? control.closest( '.ap-profile-field' ) : null;
		if ( ! holder ) {
			return;
		}
		var count = holder.querySelector( '.ap-count' );
		if ( count ) {
			count.textContent = control.value.length + ' / ' + count.getAttribute( 'data-ap-max' );
		}
		syncChips( control );
		var help = holder.querySelector( '.ap-fieldhelp' );
		if ( help && 'SELECT' === control.tagName ) {
			var option = control.options[ control.selectedIndex ];
			help.textContent = ( option && option.getAttribute( 'data-help' ) ) || help.getAttribute( 'data-ap-help-default' ) || '';
		}
		var live = control.form ? control.form.getAttribute( 'data-ap-live' ) : null;
		if ( live ) {
			liveFacts( control.form, live );
		}
	}

	document.addEventListener( 'input', function ( event ) {
		refreshField( event.target );
	} );

	document.addEventListener( 'change', function ( event ) {
		refreshField( event.target );
	} );

	document.addEventListener( 'click', function ( event ) {
		var chip = event.target.closest ? event.target.closest( '.ap-chip' ) : null;
		var control = chip ? document.getElementById( chip.getAttribute( 'data-ap-target' ) ) : null;
		if ( ! control ) {
			return;
		}
		var word = chip.getAttribute( 'data-ap-chip' );
		var list = words( control.value );
		var at = list.map( lower ).indexOf( lower( word ) );
		var next;
		if ( at > -1 ) {
			list.splice( at, 1 );
			next = list.join( ', ' );
		} else {
			next = list.length ? control.value.replace( /[,\s]+$/, '' ) + ', ' + word : word;
		}
		if ( control.maxLength > 0 && next.length > control.maxLength ) {
			return;
		}
		control.value = next;
		control.dispatchEvent( new Event( 'input', { bubbles: true } ) );
	} );

	document.querySelectorAll( '.ap-profile-field input, .ap-profile-field select, .ap-profile-field textarea' ).forEach( refreshField );

	/* Repeating fields: a form marked data-ap-repeat grows with data-ap-add and shrinks with data-ap-remove. */
	function renumber( form ) {
		var rows = form.querySelectorAll( '[data-ap-repeat-row]' );
		rows.forEach( function ( row, index ) {
			var label = row.querySelector( 'label' );
			var input = row.querySelector( 'input' );
			input.id = input.id.replace( /\d+$/, index + 1 );
			label.htmlFor = input.id;
			label.textContent = label.getAttribute( 'data-ap-label' ).replace( '%d', index + 1 );
			row.querySelector( '[data-ap-remove]' ).hidden = rows.length < 2;
		} );
	}

	document.querySelectorAll( 'form[data-ap-repeat]' ).forEach( function ( form ) {
		form.querySelector( '[data-ap-add]' ).hidden = false;
		renumber( form );
		form.addEventListener( 'click', function ( event ) {
			var add = event.target.closest( '[data-ap-add]' );
			var remove = event.target.closest( '[data-ap-remove]' );
			if ( ! add && ! remove ) {
				return;
			}
			var rows = form.querySelectorAll( '[data-ap-repeat-row]' );
			if ( add ) {
				var last = rows[ rows.length - 1 ];
				var copy = last.cloneNode( true );
				copy.querySelector( 'input' ).value = '';
				last.parentNode.insertBefore( copy, last.nextSibling );
				renumber( form );
				copy.querySelector( 'input' ).focus();
			} else if ( rows.length > 1 ) {
				remove.closest( '[data-ap-repeat-row]' ).remove();
				renumber( form );
			}
		} );
	} );

	/* A row marked data-ap-row opens or closes wherever it is clicked; its buttons and the open leads keep their own clicks. */
	document.addEventListener( 'click', function ( event ) {
		var head = event.target.closest ? event.target.closest( '.ap-row__head' ) : null;
		if ( ! head || event.target.closest( 'a, button, input, select, textarea, label, dialog' ) ) {
			return;
		}
		var link = head.querySelector( '[data-ap-row-link]' );
		if ( link ) {
			link.click();
		}
	} );

	/* Popups: data-ap-open names a dialog, data-ap-close closes the one it is in. Escape is built into the dialog. */
	document.addEventListener( 'click', function ( event ) {
		if ( ! event.target.closest ) {
			return;
		}
		var opener = event.target.closest( '[data-ap-open]' );
		var box = opener ? document.getElementById( opener.getAttribute( 'data-ap-open' ) ) : null;
		if ( box && box.showModal ) {
			box.showModal();
			return;
		}
		var closer = event.target.closest( '[data-ap-close]' );
		if ( closer && closer.closest( 'dialog' ) ) {
			closer.closest( 'dialog' ).close();
		}
	} );

	/* A drop-down marked data-ap-picker shows the one card whose data-ap-pick matches it. */
	document.addEventListener( 'change', function ( event ) {
		var picker = event.target;
		if ( ! picker.hasAttribute || ! picker.hasAttribute( 'data-ap-picker' ) ) {
			return;
		}
		document.querySelectorAll( '[data-ap-pick]' ).forEach( function ( card ) {
			card.hidden = card.getAttribute( 'data-ap-pick' ) !== picker.value;
		} );
	} );
}() );
