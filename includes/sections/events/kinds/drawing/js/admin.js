/**
 * Events — the drawing kind on the owner's screen (handle fhe-kind-drawing-admin,
 * needing fishotel-draw-check). It finds each drawing's row by
 * [data-fhe-contest][data-fhe-kind="drawing"] and its data-fhe-state
 * (phase, input, commit — the owner's page only), and:
 *
 *   - shows how every line of the pasted list reads (name, tickets, the
 *     old wheel's "Bob, 2" saved as "Bob x2", a person over "Most tickets
 *     per person", anything that looks like an e-mail address, one person
 *     typed two ways), read by Lottery Draw's own draw-check.js;
 *   - fills the hidden browser_tickets of the Save and Draw forms (the
 *     names, each repeated by its tickets; at Save of the list as it will
 *     be saved) so the server can refuse a list the browser reads
 *     differently BEFORE anything is written;
 *   - makes the seed choice follow what is typed (the screen names the
 *     fields k[pieces], k[typed_seed], k[seed_from]; fieldsNamed() finds
 *     them): text in a box ticks its choice, emptying it ticks the site's;
 *   - once the drawing has started, runs the draw twice with
 *     FisHotelDrawCheck.run(), and only when both agree fills the form's
 *     one payload field and sends "Finish the drawing" by itself — once per
 *     tab (sessionStorage), so a refused finish can never loop; the button
 *     stays as the fallback.
 *
 * The draw itself is never here: it is lottery-draw/js/draw.js. Names only
 * ever reach the page as text.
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
		root.FHEDrawingAdmin = api;
		if ( root.document ) {
			api.boot( root.document, root );
		}
	}
}( typeof globalThis !== 'undefined' ? globalThis : this, function () {
	'use strict';

	var MISSING = 'The draw script did not load, so the drawing cannot finish here. Try another browser or switch off script combining for admin pages.';

	/** Show at most this many lines of the read-back (the rest are counted). */
	var SHOW = 200;

	/**
	 * The tickets: each name repeated by its tickets, in order (the server's
	 * Seeded::tickets() of the same list).
	 *
	 * @param {Object} check FisHotelDrawCheck.
	 * @param {string} text  The list.
	 * @return {Array<string>}
	 */
	function ticketsOf( check, text ) {
		var out = [];
		check.parseEntries( text ).forEach( function ( e ) {
			for ( var i = 0; i < e.want; i++ ) {
				out.push( e.name );
			}
		} );
		return out;
	}

	/** PHP's trim(): spaces, tabs, line ends, NUL and vertical tab only. */
	function phpTrim( s ) {
		return String( s ).replace( /^[ \t\n\r\0\x0B]+|[ \t\n\r\0\x0B]+$/g, '' );
	}

	/**
	 * The old wheel's "Bob, 2" as this list reads it, "Bob x2" (the server's
	 * Seeded::old_wheel_lines(): the list is saved that way).
	 *
	 * @param {string} text The list as typed.
	 * @return {{text: string, changed: Object}} changed: line number → { was, now }.
	 */
	function oldWheel( text ) {
		var changed = {};
		var lines   = String( text || '' ).split( /\r\n|\r|\n/ ).map( function ( line, i ) {
			var m = /^([\s\S]*?)\s*,\s*(\d+)$/.exec( phpTrim( line ) );
			if ( ! m || '' === phpTrim( m[ 1 ] ) ) {
				return line;
			}
			var now = phpTrim( m[ 1 ] ) + ' x' + m[ 2 ];
			changed[ i + 1 ] = { was: phpTrim( line ), now: now };
			return now;
		} );
		return { text: lines.join( '\n' ), changed: changed };
	}

	/**
	 * How every line reads.
	 *
	 * @param {Object} check FisHotelDrawCheck.
	 * @param {string} text  The list as typed.
	 * @param {number} max   Most tickets per person (0 or none: no limit).
	 * @return {{rows: Array, people: number, tickets: number}}
	 */
	function readBack( check, text, max ) {
		var rows   = [];
		var byKey  = Object.create( null );
		var byName = Object.create( null );
		var wheel  = oldWheel( text );
		var want   = Object.create( null );
		max        = Math.max( 0, parseInt( max, 10 ) || 0 );
		check.parseEntries( wheel.text ).forEach( function ( e ) {
			want[ e.name.toLowerCase() ] = e.want;
		} );
		wheel.text.split( '\n' ).forEach( function ( line, i ) {
			var e = check.parseLine( line );
			if ( ! e ) {
				return;
			}
			var warn = [];
			var was  = wheel.changed[ i + 1 ];
			if ( was ) {
				warn.push( 'Typed "' + was.was + '" (the old wheel\'s way): saved as "' + was.now + '".' );
			}
			var t = line.replace( /\s+$/, '' );
			var m = /^(.*?)\t\s*(\d+)$/.exec( t );
			if ( m ) {
				warn.push( 'A number after a tab is part of the name: for ' + m[ 2 ] + ' tickets write "' + m[ 1 ].trim() + ' x' + m[ 2 ] + '".' );
			}
			if ( /[^\s@]+@[^\s@]+\.[^\s@]+/.test( e.name ) ) {
				warn.push( 'This looks like an e-mail address. The list is shown on the public page; use forum names only.' );
			}
			var lower = e.name.toLowerCase();
			var key   = check.personKey( e.name );
			if ( byName[ lower ] ) {
				warn.push( 'The same name as line ' + byName[ lower ] + ': its tickets are added there.' );
			} else if ( byKey[ key ] ) {
				warn.push( 'Looks like the same person as line ' + byKey[ key ] + ' (typed another way): one person, who can win only once.' );
			}
			if ( ! byName[ lower ] ) {
				byName[ lower ] = i + 1;
				if ( max > 0 && ( want[ lower ] || 0 ) > max ) {
					warn.push( e.name + ' has ' + want[ lower ] + ' tickets; most tickets per person is ' + max + '. Saving is refused until it is ' + max + ' or fewer.' );
				}
			}
			if ( ! byKey[ key ] ) {
				byKey[ key ] = i + 1;
			}
			rows.push( { line: i + 1, raw: line, name: e.name, tickets: e.want, warn: warn } );
		} );
		var tickets = 0;
		var people  = 0;
		check.parseEntries( wheel.text ).forEach( function ( e ) {
			tickets += e.want;
			people  += e.want > 0 ? 1 : 0;
		} );
		return { rows: rows, people: people, tickets: tickets };
	}

	/**
	 * The finish payload: the draw run twice on the commit; only when both
	 * runs agree and nothing is wrong.
	 *
	 * @param {Object} check  FisHotelDrawCheck.
	 * @param {Object} commit The commit (seed, draw_name, entries_text, n).
	 * @return {{payload: Object|null, error: string}}
	 */
	function buildPayload( check, commit ) {
		if ( ! commit || 'string' !== typeof commit.seed || 'string' !== typeof commit.entries_text ) {
			return { payload: null, error: 'The drawing\'s details are not on this page. Reload it.' };
		}
		var input = { seed: commit.seed, drawName: commit.draw_name || '', winners: 1, entries: commit.entries_text, onePerPerson: true };
		var a     = check.run( input );
		var b     = check.run( input );
		if ( a.problem || b.problem ) {
			return { payload: null, error: 'The list could not be drawn here (' + ( a.problem || b.problem ) + ').' };
		}
		var same = function ( k ) { return JSON.stringify( a[ k ] ) === JSON.stringify( b[ k ] ); };
		if ( ! same( 'order' ) || ! same( 'winners' ) || ! same( 'waitlist' ) ) {
			return { payload: null, error: 'The drawing came out differently when run twice in this browser, so it was not finished. Try another browser.' };
		}
		return {
			payload: {
				seed: commit.seed,
				drawName: commit.draw_name || '',
				n: 'number' === typeof commit.n ? commit.n : 1,
				entries_text: commit.entries_text,
				order: a.order,
				ranked: a.winners.concat( a.waitlist )
			},
			error: ''
		};
	}

	/* --- The page --------------------------------------------------------- */

	function val( el ) {
		return el ? String( null !== el.value && undefined !== el.value ? el.value : ( el.getAttribute( 'value' ) || '' ) ) : '';
	}

	function savedText( el ) {
		if ( ! el ) {
			return '';
		}
		return String( undefined !== el.defaultValue && null !== el.defaultValue ? el.defaultValue : el.textContent || '' );
	}

	function note( doc, row, text, cls ) {
		var p = row.querySelector( '.fhe-drawing-note' );
		if ( ! p ) {
			p = doc.createElement( 'p' );
			p.setAttribute( 'class', 'fhe-drawing-note' );
			p.setAttribute( 'role', 'status' );
			row.insertBefore( p, row.firstChild || null );
		}
		p.textContent = text;
		if ( cls ) {
			p.classList.add( cls );
		}
		return p;
	}

	function storage( win ) {
		try {
			var s = win.sessionStorage;
			return s && 'function' === typeof s.getItem ? s : null;
		} catch ( e ) {
			return null;
		}
	}

	/**
	 * The fields of a kind setting on the page, by the setting's name: the
	 * contest's Save form names them k[<name>] (a plain <name> is found too).
	 * No attribute selector with brackets: every input is looked at.
	 *
	 * @param {Object} root A document or a form.
	 * @param {string} name The setting's name.
	 * @return {Array}
	 */
	function fieldsNamed( root, name ) {
		var out = [];
		var all = root.querySelectorAll( 'input, textarea, select' );
		for ( var i = 0; i < all.length; i++ ) {
			var n = all[ i ].getAttribute( 'name' ) || '';
			if ( n === name || n === 'k[' + name + ']' ) {
				out.push( all[ i ] );
			}
		}
		return out;
	}

	function drawReadBack( doc, check, area ) {
		var box = area.parentNode ? area.parentNode.querySelector( '.fhe-drawing-readback' ) : null;
		if ( ! box ) {
			box = doc.createElement( 'div' );
			box.setAttribute( 'class', 'fhe-drawing-readback' );
			box.setAttribute( 'aria-live', 'polite' );
			if ( area.parentNode ) {
				area.parentNode.insertBefore( box, area.nextSibling || null );
			}
		}
		while ( box.firstChild ) {
			box.removeChild( box.firstChild );
		}
		var maxField = fieldsNamed( doc, 'max_tickets' )[ 0 ];
		var rb       = readBack( check, val( area ), maxField ? val( maxField ) : 0 );
		var sum = doc.createElement( 'p' );
		sum.textContent = 'Read as ' + rb.people + ( 1 === rb.people ? ' person, ' : ' people, ' ) + rb.tickets + ( 1 === rb.tickets ? ' ticket.' : ' tickets.' );
		box.appendChild( sum );
		if ( ! rb.rows.length ) {
			return;
		}
		var table = doc.createElement( 'table' );
		table.setAttribute( 'class', 'fhe-drawing-readback__table' );
		table.style.overflowWrap = 'anywhere';
		table.style.maxWidth     = '100%';
		var head = doc.createElement( 'tr' );
		[ 'Line', 'Name', 'Tickets', 'Note' ].forEach( function ( h ) {
			var th = doc.createElement( 'th' );
			th.setAttribute( 'scope', 'col' );
			th.textContent = h;
			head.appendChild( th );
		} );
		table.appendChild( head );
		var shown = rb.rows.filter( function ( r ) { return r.warn.length; } ).concat( rb.rows.filter( function ( r ) { return ! r.warn.length; } ) ).slice( 0, SHOW );
		shown.sort( function ( x, y ) { return x.line - y.line; } );
		shown.forEach( function ( r ) {
			var tr = doc.createElement( 'tr' );
			if ( r.warn.length ) {
				tr.setAttribute( 'class', 'is-warn' );
			}
			[ String( r.line ), r.name, String( r.tickets ), r.warn.join( ' ' ) ].forEach( function ( v ) {
				var td = doc.createElement( 'td' );
				td.textContent = v;
				tr.appendChild( td );
			} );
			table.appendChild( tr );
		} );
		box.appendChild( table );
		if ( rb.rows.length > shown.length ) {
			var more = doc.createElement( 'p' );
			more.textContent = 'and ' + ( rb.rows.length - shown.length ) + ' more lines with nothing to note.';
			box.appendChild( more );
		}
	}

	function bootRow( row, doc, win ) {
		var state = {};
		try {
			state = JSON.parse( row.getAttribute( 'data-fhe-state' ) || '{}' ) || {};
		} catch ( e ) {
			state = {};
		}
		var check  = win.FisHotelDrawCheck;
		var forms  = row.querySelectorAll( 'form' );
		var byDo   = {};
		for ( var i = 0; i < forms.length; i++ ) {
			byDo[ val( forms[ i ].querySelector( '[name="do"]' ) ) ] = forms[ i ];
		}
		var saveForm = byDo.save_entries;
		var input    = state.input && 'object' === typeof state.input ? state.input : {};
		var saved    = 'string' === typeof input.entries_text ? input.entries_text : savedText( saveForm && saveForm.querySelector( '[name="entries"]' ) );

		if ( ! check ) {
			if ( byDo.finish || byDo.draw ) {
				note( doc, row, MISSING, 'is-bad' );
			}
			if ( byDo.finish ) {
				byDo.finish.addEventListener( 'submit', function ( e ) {
					e.preventDefault();
					note( doc, row, MISSING, 'is-bad' );
				} );
			}
			return;
		}

		var fill = function ( form, text, typed ) {
			var bt = form && form.querySelector( '[name="browser_tickets"]' );
			if ( bt ) {
				// What is typed is saved with "Bob, 2" written "Bob x2"; the saved list is drawn as it is.
				bt.value = JSON.stringify( ticketsOf( check, typed ? oldWheel( text ).text : text ) );
			}
		};

		if ( saveForm ) {
			var area  = saveForm.querySelector( '[name="entries"]' );
			var timer = null;
			fill( saveForm, val( area ), true );
			if ( area ) {
				drawReadBack( doc, check, area );
				area.addEventListener( 'input', function () {
					fill( saveForm, val( area ), true );
					if ( timer ) {
						win.clearTimeout( timer );
					}
					timer = win.setTimeout( function () {
						timer = null;
						drawReadBack( doc, check, area );
					}, 300 );
				} );
			}
			saveForm.addEventListener( 'submit', function () {
				fill( saveForm, val( area ), true );
			} );
		}
		if ( byDo.draw ) {
			fill( byDo.draw, saved );
			byDo.draw.addEventListener( 'submit', function () {
				fill( byDo.draw, saved );
			} );
		}

		var finish = byDo.finish;
		if ( finish ) {
			var ready = function () {
				var built = buildPayload( check, state.commit );
				if ( built.error ) {
					note( doc, row, built.error, 'is-bad' );
					return false;
				}
				var field = finish.querySelector( '[name="payload"]' );
				if ( ! field ) {
					note( doc, row, 'This page has no place for the drawing\'s result, so it cannot finish here.', 'is-bad' );
					return false;
				}
				field.value = JSON.stringify( built.payload );
				return true;
			};
			finish.addEventListener( 'submit', function ( e ) {
				if ( ! ready() ) {
					e.preventDefault();
				}
			} );
			if ( 'started' === state.phase && state.commit ) {
				var store = storage( win );
				var key   = 'fhe-drawing-finish-' + row.getAttribute( 'data-fhe-contest' ) + '-' + String( state.commit.seed || '' );
				var tried = null;
				try {
					tried = store ? store.getItem( key ) : '1';
				} catch ( e ) {
					tried = '1';
				}
				if ( tried ) {
					note( doc, row, 'The drawing started but was not finished. Press "Finish the drawing".' );
				} else if ( ready() ) {
					try {
						store.setItem( key, '1' );
					} catch ( e ) {
						note( doc, row, 'The drawing started but was not finished. Press "Finish the drawing".' );
						return;
					}
					note( doc, row, 'Finishing the drawing in this browser…' );
					finish.submit();
				}
			}
		}
	}

	/**
	 * The seed choice follows what is typed: text in the seed pieces box
	 * ticks "Seed pieces from members", text in the typed seed ticks "One
	 * seed I type"; emptying the box whose choice is ticked ticks the other
	 * box's choice when it holds text, else "Let the site make it". The
	 * server refuses "the site makes it" beside a filled box anyway.
	 */
	function bindSeedChoice( doc ) {
		var pairs = [ [ 'pieces', 'pieces' ], [ 'typed_seed', 'typed' ] ];
		pairs.forEach( function ( pair, p ) {
			fieldsNamed( doc, pair[ 0 ] ).forEach( function ( box ) {
				var follow = function () {
					var form = box.closest ? box.closest( 'form' ) : null;
					if ( ! form ) {
						return;
					}
					var radios = fieldsNamed( form, 'seed_from' );
					var ticked = '';
					radios.forEach( function ( r ) {
						if ( r.checked ) {
							ticked = r.getAttribute( 'value' );
						}
					} );
					var want = '';
					if ( '' !== val( box ).trim() ) {
						want = pair[ 1 ];
					} else if ( ticked === pair[ 1 ] ) {
						var other = fieldsNamed( form, pairs[ 1 - p ][ 0 ] )[ 0 ];
						want      = other && '' !== val( other ).trim() ? pairs[ 1 - p ][ 1 ] : 'site';
					}
					if ( '' === want ) {
						return;
					}
					radios.forEach( function ( r ) {
						r.checked = want === r.getAttribute( 'value' );
					} );
				};
				box.addEventListener( 'input', follow );
				box.addEventListener( 'change', follow );
			} );
		} );
	}

	function boot( doc, win ) {
		var start = function () {
			var rows = doc.querySelectorAll( '[data-fhe-contest][data-fhe-kind="drawing"]' );
			for ( var i = 0; i < rows.length; i++ ) {
				bootRow( rows[ i ], doc, win );
			}
			bindSeedChoice( doc );
		};
		if ( 'loading' === doc.readyState ) {
			doc.addEventListener( 'DOMContentLoaded', start );
		} else {
			start();
		}
	}

	return {
		MISSING: MISSING,
		ticketsOf: ticketsOf,
		oldWheel: oldWheel,
		readBack: readBack,
		buildPayload: buildPayload,
		boot: boot
	};
} ) );
