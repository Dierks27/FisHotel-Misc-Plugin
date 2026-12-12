/**
 * Events — the drawing kind on a public contest page (handle
 * fhe-kind-drawing-public, needing fishotel-draw-check). On a page whose
 * stage holds a seeded record (.fhe-stage[data-fhe-view] with
 * result.proof.method 'seeded') it runs Lottery Draw's own draw again in
 * this visitor's browser, from the seed, the draw name and the list as
 * drawn, and compares it with the recorded order and lines:
 *
 *   green  "Checked in your browser: this winner and this order follow
 *           from this seed and this list."
 *   red    "Does not match: …" with the difference.
 *
 * It then fills "Check this draw yourself": a link that fills the Draw
 * Check page in (when the shop has set that page's address), else the
 * seed, the draw name and the list, each with a Copy button.
 *
 * Nothing is fetched and nothing is sent; names reach the page as text only.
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
		root.FHEDrawingPublic = api;
		if ( root.document ) {
			api.boot( root.document, root );
		}
	}
}( typeof globalThis !== 'undefined' ? globalThis : this, function () {
	'use strict';

	var OK      = 'Checked in your browser: this winner and this order follow from this seed and this list.';
	var MISSING = 'This page could not check the drawing in your browser (its check script did not load). You can still check it yourself below.';

	/**
	 * What Draw Check's run() takes for this record.
	 *
	 * @param {Object} proof The record's public proof.
	 * @return {Object}
	 */
	function inputOf( proof ) {
		return {
			seed: String( proof.seed || '' ),
			drawName: String( proof.draw_name || '' ),
			winners: 1,
			entries: String( proof.entries_text || '' ),
			onePerPerson: true
		};
	}

	function quote( s ) {
		return '“' + s + '”';
	}

	/**
	 * Run the draw again and compare it with the record.
	 *
	 * @param {Object} check FisHotelDrawCheck.
	 * @param {Object} view  The public view.
	 * @return {{ok: boolean, problems: Array<string>}}
	 */
	function compare( check, view ) {
		var r        = view && view.result;
		var proof    = ( r && r.proof ) || {};
		var problems = [];
		var got      = check.run( inputOf( proof ) );
		if ( got.problem ) {
			return { ok: false, problems: [ 'the list could not be drawn (' + got.problem + ').' ] };
		}
		var mine = got.winners.concat( got.waitlist );
		var rec  = ( r.ranked || [] ).map( function ( row ) { return String( row && row.name ); } );
		var n    = Math.max( mine.length, rec.length );
		for ( var i = 0; i < n; i++ ) {
			if ( mine[ i ] !== rec[ i ] ) {
				if ( undefined === rec[ i ] ) {
					problems.push( 'place ' + ( i + 1 ) + ' in the order: your browser draws ' + quote( mine[ i ] ) + ', the record has nobody there.' );
				} else if ( undefined === mine[ i ] ) {
					problems.push( 'place ' + ( i + 1 ) + ' in the order: the record has ' + quote( rec[ i ] ) + ', your browser draws nobody there.' );
				} else {
					problems.push( 'place ' + ( i + 1 ) + ' in the order: your browser draws ' + quote( mine[ i ] ) + ', the record says ' + quote( rec[ i ] ) + '.' );
				}
				break;
			}
		}
		// A drawing's lines take the order by position: line 1 is place 1, a winner picked again is the next place.
		( r.lines || [] ).forEach( function ( line, j ) {
			var name = String( line && line.name );
			if ( name !== rec[ j ] ) {
				problems.push( ( 0 === j ? 'the winner' : 'winner line ' + ( j + 1 ) ) + ' is ' + quote( name ) + ', but place ' + ( j + 1 ) + ' in the order is ' + quote( String( rec[ j ] ) ) + '.' );
			}
		} );
		return { ok: 0 === problems.length, problems: problems };
	}

	/**
	 * The link that fills the Draw Check page in ('' without its address).
	 *
	 * @param {Object} check FisHotelDrawCheck.
	 * @param {Object} proof The record's public proof.
	 * @return {string}
	 */
	function checkLinkFor( check, proof ) {
		var base = String( proof.check_base || '' );
		if ( ! /^https?:\/\//i.test( base ) ) {
			return '';
		}
		return check.checkLink( base, inputOf( proof ), check.parseEntries( String( proof.entries_text || '' ) ) );
	}

	/* --- The page --------------------------------------------------------- */

	function el( doc, tag, cls, text ) {
		var e = doc.createElement( tag );
		if ( cls ) {
			e.setAttribute( 'class', cls );
		}
		if ( undefined !== text ) {
			e.textContent = text;
		}
		return e;
	}

	function paint( lines, text, state ) {
		for ( var i = 0; i < lines.length; i++ ) {
			lines[ i ].textContent = text;
			lines[ i ].classList.remove( 'is-ok', 'is-bad' );
			if ( state ) {
				lines[ i ].classList.add( state );
				lines[ i ].style.color       = 'is-ok' === state ? '#14632b' : '#a3140b';
				lines[ i ].style.fontWeight  = 'bold';
			}
		}
	}

	function copyButton( doc, win, label, text ) {
		var b = el( doc, 'button', 'fhe-proof-yourself__copy', 'Copy' );
		b.setAttribute( 'type', 'button' );
		b.setAttribute( 'aria-label', 'Copy the ' + label );
		b.addEventListener( 'click', function () {
			var done = function ( ok ) {
				b.textContent = ok ? 'Copied' : 'Select it and copy';
				win.setTimeout( function () { b.textContent = 'Copy'; }, 2000 );
			};
			try {
				win.navigator.clipboard.writeText( text ).then( function () { done( true ); }, function () { done( false ); } );
			} catch ( e ) {
				done( false );
			}
		} );
		return b;
	}

	function fillYourself( doc, win, box, check, proof ) {
		while ( box.firstChild ) {
			box.removeChild( box.firstChild );
		}
		box.appendChild( el( doc, 'h3', 'fhe-proof-yourself__head', 'Check this draw yourself' ) );
		var link = check ? checkLinkFor( check, proof ) : '';
		if ( link ) {
			var p = el( doc, 'p' );
			var a = el( doc, 'a', 'fhe-proof-yourself__link', 'Check this draw yourself on the Draw Check page' );
			a.setAttribute( 'href', link );
			a.setAttribute( 'rel', 'noopener' );
			p.appendChild( a );
			box.appendChild( p );
			box.appendChild( el( doc, 'p', null, 'It opens with the seed, the draw name and the list filled in, one winner, each person winning once.' ) );
			if ( check.isLongLink( link ) ) {
				box.appendChild( el( doc, 'p', 'fhe-proof-yourself__long', 'The link is long; some forums cut it. The seed, draw name and list are also on this page.' ) );
			}
			return;
		}
		box.appendChild( el( doc, 'p', null, 'Paste these into the FisHotel Draw Check page, ask for 1 winner and tick "each person can win only once".' ) );
		[
			[ 'Seed', 'seed', String( proof.seed || '' ) ],
			[ 'Draw name', 'draw name', String( proof.draw_name || '' ) ],
			[ 'List of entries', 'list of entries', String( proof.entries_text || '' ) ]
		].forEach( function ( row ) {
			var wrap = el( doc, 'div', 'fhe-proof-yourself__row' );
			wrap.appendChild( el( doc, 'strong', null, row[ 0 ] + ' ' ) );
			wrap.appendChild( copyButton( doc, win, row[ 1 ], row[ 2 ] ) );
			var value = el( doc, 'list of entries' === row[ 1 ] ? 'pre' : 'code', 'fhe-proof-yourself__value', row[ 2 ] );
			value.style.whiteSpace   = 'pre-wrap';
			value.style.overflowWrap = 'anywhere';
			value.style.display      = 'block';
			value.style.maxHeight    = '16em';
			value.style.overflow     = 'auto';
			wrap.appendChild( value );
			box.appendChild( wrap );
		} );
	}

	function boot( doc, win ) {
		var start = function () {
			var stage = doc.querySelector( '.fhe-stage[data-fhe-view]' );
			var view  = null;
			try {
				view = stage ? JSON.parse( stage.getAttribute( 'data-fhe-view' ) || 'null' ) : null;
			} catch ( e ) {
				view = null;
			}
			if ( ! view || ! view.result || ! view.result.proof || 'seeded' !== view.result.proof.method ) {
				return;
			}
			var check = win.FisHotelDrawCheck;
			var lines = doc.querySelectorAll( '.fhe-proof-check' );
			var boxes = doc.querySelectorAll( '.fhe-proof-yourself' );
			if ( ! check || 'function' !== typeof check.run ) {
				paint( lines, MISSING, '' );
			} else {
				var c = compare( check, view );
				paint( lines, c.ok ? OK : 'Does not match: ' + c.problems.join( ' ' ), c.ok ? 'is-ok' : 'is-bad' );
			}
			for ( var i = 0; i < boxes.length; i++ ) {
				fillYourself( doc, win, boxes[ i ], check, view.result.proof );
			}
		};
		if ( 'loading' === doc.readyState ) {
			doc.addEventListener( 'DOMContentLoaded', start );
		} else {
			start();
		}
	}

	return {
		OK: OK,
		inputOf: inputOf,
		compare: compare,
		checkLinkFor: checkLinkFor,
		boot: boot
	};
} ) );
