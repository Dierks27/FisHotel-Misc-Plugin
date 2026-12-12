/**
 * Events — the closest-guess kind on the owner's screen (handle
 * fhe-kind-closest-admin). Under the guesses box it shows how each saved
 * line was read, line by line, BEFORE the true weight locks the list: the
 * name as it will be shown, the guess in milligrams, and whether it counts
 * (or why not, and any word like "about" left out of the name).
 *
 * The reading is the server's (Reader::read(), sent in the Save form's
 * hidden read_back field as { total, rows }, each row
 * [ line, name, mg, counts, why, left ]; at most 500 rows, the rest counted);
 * nothing is read again here. When the box is changed, the table says it
 * shows the saved lines until Save is pressed. Everything is written as
 * text, never as HTML.
 *
 * @package FisHotel\Misc\Sections\Events
 */
( function ( root, factory ) {
	'use strict';

	var api = factory();

	if ( typeof module === 'object' && module.exports ) {
		module.exports = api;
		return; // Node (tests): no page.
	}
	if ( root ) {
		root.FHEClosestAdmin = api;
		if ( root.document ) {
			api.boot( root.document );
		}
	}
}( typeof globalThis !== 'undefined' ? globalThis : this, function () {
	'use strict';

	function named( root, tag, name ) {
		var all = root.querySelectorAll( tag );
		for ( var i = 0; i < all.length; i++ ) {
			if ( name === all[ i ].getAttribute( 'name' ) ) {
				return all[ i ];
			}
		}
		return null;
	}

	function val( el ) {
		return el ? String( null !== el.value && undefined !== el.value ? el.value : ( el.getAttribute( 'value' ) || '' ) ) : '';
	}

	/** 1234 → "1,234 mg". */
	function mg( n ) {
		return String( n ).replace( /\B(?=(\d{3})+(?!\d))/g, ',' ) + ' mg';
	}

	/**
	 * The rows as the table shows them.
	 *
	 * @param {Array} rows [ line, name, mg, counts, why, left ].
	 * @return {Array<Array<string>>} Line, Name, Guess, Counted.
	 */
	function cells( rows ) {
		return rows.map( function ( r ) {
			var note = r[ 3 ] ? 'Yes' : 'No: ' + r[ 4 ];
			if ( r[ 5 ] ) {
				note += ' ("' + r[ 5 ] + '" before the number is not part of the name)';
			}
			return [ String( r[ 0 ] ), r[ 1 ] || '—', 'number' === typeof r[ 2 ] ? mg( r[ 2 ] ) : '—', note ];
		} );
	}

	function bootForm( doc, form ) {
		var hidden = named( form, 'input', 'read_back' );
		var area   = named( form, 'textarea', 'entries' );
		var data   = null;
		try {
			data = JSON.parse( val( hidden ) || 'null' );
		} catch ( e ) {
			data = null;
		}
		var rows  = data && Array.isArray( data.rows ) ? data.rows : [];
		var total = data && 'number' === typeof data.total ? data.total : rows.length;
		if ( ! area || ! Array.isArray( rows ) || ! rows.length ) {
			return;
		}
		var saved = val( area );
		var box   = doc.createElement( 'div' );
		box.setAttribute( 'class', 'fhe-closest-readback' );
		var head = doc.createElement( 'p' );
		head.textContent = 'How each saved line was read (check the names before you enter the true weight):';
		box.appendChild( head );
		var table = doc.createElement( 'table' );
		table.setAttribute( 'class', 'fhe-closest-readback__table widefat striped' );
		table.style.overflowWrap = 'anywhere';
		table.style.maxWidth     = '100%';
		var tr = doc.createElement( 'tr' );
		[ 'Line', 'Name (as shown)', 'Guess', 'Counted' ].forEach( function ( h ) {
			var th = doc.createElement( 'th' );
			th.setAttribute( 'scope', 'col' );
			th.textContent = h;
			tr.appendChild( th );
		} );
		table.appendChild( tr );
		cells( rows ).forEach( function ( c, i ) {
			var row = doc.createElement( 'tr' );
			if ( ! rows[ i ][ 3 ] || rows[ i ][ 5 ] ) {
				row.setAttribute( 'class', 'is-warn' );
			}
			c.forEach( function ( v ) {
				var td = doc.createElement( 'td' );
				td.textContent = v;
				row.appendChild( td );
			} );
			table.appendChild( row );
		} );
		box.appendChild( table );
		if ( total > rows.length ) {
			var more = doc.createElement( 'p' );
			more.textContent = 'and ' + ( total - rows.length ) + ' more lines (fix any line the list above names).';
			box.appendChild( more );
		}
		var changed = doc.createElement( 'p' );
		changed.setAttribute( 'class', 'fhe-closest-readback__changed' );
		changed.setAttribute( 'role', 'status' );
		box.appendChild( changed );
		area.addEventListener( 'input', function () {
			changed.textContent = val( area ) === saved ? '' : 'The box was changed: this table shows the saved lines until you press Save the guesses.';
		} );
		var at = area.parentNode;
		at.insertBefore( box, area.nextSibling || null );
	}

	function boot( doc ) {
		var start = function () {
			var rows = doc.querySelectorAll( '[data-fhe-contest][data-fhe-kind="closest"]' );
			for ( var i = 0; i < rows.length; i++ ) {
				var forms = rows[ i ].querySelectorAll( 'form' );
				for ( var j = 0; j < forms.length; j++ ) {
					if ( 'save_entries' === val( named( forms[ j ], 'input', 'do' ) ) ) {
						bootForm( doc, forms[ j ] );
					}
				}
			}
		};
		if ( 'loading' === doc.readyState ) {
			doc.addEventListener( 'DOMContentLoaded', start );
		} else {
			start();
		}
	}

	return {
		cells: cells,
		boot: boot
	};
} ) );
