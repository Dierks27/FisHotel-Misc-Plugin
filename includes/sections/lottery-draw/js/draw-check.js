/**
 * FisHotel Lottery Draw — the public draw checker.
 *
 * A page anyone can open, paste a seed and a list of names into, and get
 * the winners and the ranked waitlist. It needs no draw record on the
 * site: everything it uses is on the screen. It exists for quick draws
 * (a forum contest, one fish) and for members re-running a draw posted
 * in a thread.
 *
 * The draw itself is NOT implemented here. This file only turns the
 * pasted text into the same input the Lottery Draw admin uses for one
 * fish ({ name, stock, groupSize: 1, entrants }) and hands it to
 * draw.js's drawFish(). So a quick draw run here and the same draw set
 * up as one fish on the admin screen give the same result, and nothing
 * here can drift from the algorithm members already verify against.
 *
 * Everything pasted is untrusted: it only ever reaches the page through
 * textContent, never innerHTML.
 *
 * @package FisHotel\Misc\Sections\Lottery_Draw
 */
( function ( root, factory ) {
	'use strict';

	var draw = ( typeof module === 'object' && module.exports )
		? require( './draw.js' )
		: root.FisHotelDraw;

	var api = factory( draw );

	if ( typeof module === 'object' && module.exports ) {
		module.exports = api;
		return; // Node (tests): no page to start.
	}

	if ( root ) {
		root.FisHotelDrawCheck = api;
		if ( root.document ) {
			api.boot( root.document, root );
		}
	}
}( typeof globalThis !== 'undefined' ? globalThis : this, function ( draw ) {
	'use strict';

	/** Most lines a pasted list may have. Keeps a runaway paste from hanging a phone. */
	var MAX_LINES = 5000;

	/** Most entries one line may ask for with "(N)". */
	var MAX_WANT = 100;

	/** Seed alphabet: no O/0, no I/1, so a seed read off a forum post cannot be mistyped. */
	var SEED_ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

	/**
	 * Turn one pasted line into an entrant, or null for a blank line.
	 *
	 * Accepted, so a list copied back out of a forum post reads the same:
	 *   Sashaka            one entry
	 *   Sashaka (2)        two entries (the way results print a double)
	 *   1. Sashaka         a numbered line; the number is dropped
	 *   - Sashaka          a bullet (-, *, •); the bullet is dropped
	 *   @Sashaka           a forum mention; the @ is dropped
	 *
	 * @param {string} line One line of the pasted list.
	 * @return {{name: string, want: number}|null}
	 */
	function parseLine( line ) {
		var text = String( line ).replace( / /g, ' ' ).trim();

		text = text.replace( /^(?:\d{1,4}[.)]\s+|[-*•]\s+)/, '' ).trim();
		text = text.replace( /^@+/, '' ).trim();

		if ( ! text ) {
			return null;
		}

		var want  = 1;
		var count = /^(.*\S)\s*\((\d{1,3})\)$/.exec( text );

		if ( count ) {
			text = count[ 1 ];
			want = Math.min( MAX_WANT, Math.max( 0, parseInt( count[ 2 ], 10 ) ) );
		}

		return { name: text, want: want };
	}

	/**
	 * Turn the pasted list into entrants, in the order they were pasted.
	 *
	 * The same name on two lines (any capitals) is one person with two
	 * entries, kept at the place they first appear — exactly how the
	 * admin screen merges a fish's entrant list (draw.normalizeEntrants).
	 *
	 * @param {string} text The pasted list, one name per line.
	 * @return {Array<{name: string, want: number}>}
	 */
	function parseEntries( text ) {
		var lines = String( text || '' ).split( /\r\n|\r|\n/ ).slice( 0, MAX_LINES );
		var raw   = [];

		lines.forEach( function ( line ) {
			var entry = parseLine( line );
			if ( entry ) {
				raw.push( entry );
			}
		} );

		return draw.normalizeEntrants( raw );
	}

	/**
	 * Clamp the number of winners to a whole number from 1 to 1000.
	 *
	 * @param {*} value Raw value.
	 * @return {number}
	 */
	function cleanWinners( value ) {
		var n = Math.floor( Number( value ) );
		if ( ! isFinite( n ) || n < 1 ) {
			return 1;
		}
		return Math.min( n, 1000 );
	}

	/**
	 * Run a quick draw.
	 *
	 * Normal rule (the group-order rule): every entry is a ticket, and
	 * someone with two tickets can win twice. With onePerPerson, the
	 * tickets come out in the same shuffled order, but a name that has
	 * already won (or is already on the waitlist) is skipped — for a
	 * contest with several prizes where nobody should take two.
	 *
	 * @param {Object}  input
	 * @param {string}  input.seed         The seed, exactly as posted.
	 * @param {string}  input.drawName     The draw's name, exactly as posted. Part of the shuffle.
	 * @param {number}  input.winners      How many winners.
	 * @param {string}  input.entries      The pasted list.
	 * @param {boolean} input.onePerPerson Each person can win only once.
	 * @return {{entrants: Array, tickets: number, people: number, order: Array<string>, winners: Array<string>, waitlist: Array<string>}}
	 */
	function run( input ) {
		var winners  = cleanWinners( input && input.winners );
		var entrants = parseEntries( input && input.entries );
		var fish     = {
			name: String( ( input && input.drawName ) || '' ).trim(),
			stock: winners,
			groupSize: 1,
			entrants: entrants
		};

		// Every ticket, shuffled. The slot count is applied below, so
		// ask drawFish for zero slots and take its whole list as order.
		var shuffled = draw.drawFish( String( ( input && input.seed ) || '' ), {
			name: fish.name,
			stock: 0,
			groupSize: 1,
			entrants: entrants
		} ).waitlist;

		var result = {
			entrants: entrants,
			tickets: shuffled.length,
			people: entrants.filter( function ( e ) { return e.want > 0; } ).length,
			order: shuffled,
			winners: [],
			waitlist: []
		};

		if ( ! ( input && input.onePerPerson ) ) {
			// Identical to the admin draw for this one fish.
			var same = draw.drawFish( String( ( input && input.seed ) || '' ), fish );
			result.winners  = same.winners;
			result.waitlist = same.waitlist;
			return result;
		}

		var seen = Object.create( null );

		shuffled.forEach( function ( name ) {
			var key = name.toLowerCase();
			if ( seen[ key ] ) {
				return;
			}
			seen[ key ] = true;
			if ( result.winners.length < winners ) {
				result.winners.push( name );
			} else {
				result.waitlist.push( name );
			}
		} );

		return result;
	}

	/**
	 * Make a fresh seed of the form FH-YYYY-MM-DD-XXXXX.
	 *
	 * Uses the browser's cryptographic generator. Only for making a seed
	 * to post BEFORE entries close; it plays no part in the draw.
	 *
	 * @param {Object} cryptoObj window.crypto (or a stand-in in tests).
	 * @param {Date}   now       Today.
	 * @return {string}
	 */
	function newSeed( cryptoObj, now ) {
		var bytes = new Uint8Array( 5 );
		cryptoObj.getRandomValues( bytes );

		var block = '';
		for ( var i = 0; i < bytes.length; i++ ) {
			block += SEED_ALPHABET[ bytes[ i ] % SEED_ALPHABET.length ];
		}

		var d   = now || new Date();
		var pad = function ( n ) { return ( n < 10 ? '0' : '' ) + n; };

		return 'FH-' + d.getFullYear() + '-' + pad( d.getMonth() + 1 ) + '-' + pad( d.getDate() ) + '-' + block;
	}

	/**
	 * The entry list as it should be posted: one name per line, posting
	 * order, a double written "Name (2)". Pasting this back in gives the
	 * same draw.
	 *
	 * @param {Array} entrants Parsed entrants.
	 * @return {string}
	 */
	function entriesText( entrants ) {
		return entrants.filter( function ( e ) { return e.want > 0; } ).map( function ( e ) {
			return e.want > 1 ? e.name + ' (' + e.want + ')' : e.name;
		} ).join( '\n' );
	}

	/**
	 * Build a link that opens this page with everything filled in.
	 *
	 * @param {string} base  The page address, without a query.
	 * @param {Object} input Same shape as run()'s input.
	 * @param {Array}  entrants Parsed entrants.
	 * @return {string}
	 */
	function checkLink( base, input, entrants ) {
		var parts = [
			'seed=' + encodeURIComponent( String( input.seed || '' ) ),
			'draw=' + encodeURIComponent( String( input.drawName || '' ).trim() ),
			'n=' + cleanWinners( input.winners )
		];
		if ( input.onePerPerson ) {
			parts.push( 'once=1' );
		}
		parts.push( 'e=' + encodeURIComponent( entriesText( entrants ) ) );

		return base + '?' + parts.join( '&' );
	}

	/**
	 * The results as plain text for a forum post.
	 *
	 * @param {Object} input  run()'s input.
	 * @param {Object} result run()'s result.
	 * @param {string} link   checkLink().
	 * @return {string}
	 */
	function forumText( input, result, link ) {
		var lines = [];
		var name  = String( input.drawName || '' ).trim();

		if ( name ) {
			lines.push( 'Draw: ' + name );
		}
		lines.push( 'Seed: ' + String( input.seed || '' ) );
		lines.push( 'Winners drawn: ' + cleanWinners( input.winners ) + ( input.onePerPerson ? ' (one win per person)' : '' ) );
		lines.push( '' );
		lines.push( 'Entries, in posting order (' + result.tickets + ( 1 === result.tickets ? ' entry' : ' entries' ) + '):' );
		lines.push( entriesText( result.entrants ) );
		lines.push( '' );
		lines.push( 1 === result.winners.length ? 'Winner:' : 'Winners:' );
		result.winners.forEach( function ( w, i ) {
			lines.push( ( i + 1 ) + '. ' + w );
		} );
		if ( result.waitlist.length ) {
			lines.push( '' );
			lines.push( 'Waitlist, in order:' );
			result.waitlist.forEach( function ( w, i ) {
				lines.push( ( i + 1 ) + '. ' + w );
			} );
		}
		lines.push( '' );
		lines.push( 'Check it yourself: ' + link );

		return lines.join( '\n' );
	}

	/* --- Page ---------------------------------------------------------- */

	function el( doc, tag, className, text ) {
		var node = doc.createElement( tag );
		if ( className ) {
			node.className = className;
		}
		if ( text !== undefined && text !== null ) {
			node.textContent = String( text );
		}
		return node;
	}

	function copy( win, text, button, done ) {
		var label = button.textContent;
		var after = function ( ok ) {
			button.textContent = ok ? done : 'Select and copy it by hand';
			win.setTimeout( function () { button.textContent = label; }, 2000 );
		};

		if ( win.navigator && win.navigator.clipboard && win.navigator.clipboard.writeText ) {
			win.navigator.clipboard.writeText( text ).then( function () { after( true ); }, function () { after( false ); } );
			return;
		}
		after( false );
	}

	function bootOne( rootEl, doc, win ) {
		var q = function ( role ) { return rootEl.querySelector( '[data-fh-role="' + role + '"]' ); };

		var form     = q( 'form' );
		var seed     = q( 'seed' );
		var drawName = q( 'name' );
		var winners  = q( 'winners' );
		var once     = q( 'once' );
		var entries  = q( 'entries' );
		var out      = q( 'result' );
		var newBtn   = q( 'new-seed' );

		if ( ! form || ! seed || ! entries || ! out ) {
			return;
		}

		// Prefill from a check link.
		try {
			var params = new win.URLSearchParams( win.location.search );
			if ( params.has( 'seed' ) ) { seed.value = params.get( 'seed' ); }
			if ( params.has( 'draw' ) ) { drawName.value = params.get( 'draw' ); }
			if ( params.has( 'n' ) ) { winners.value = cleanWinners( params.get( 'n' ) ); }
			if ( params.has( 'once' ) ) { once.checked = '1' === params.get( 'once' ); }
			if ( params.has( 'e' ) ) { entries.value = params.get( 'e' ); }
		} catch ( e ) {
			// An old browser without URLSearchParams just starts empty.
		}

		function render() {
			var input = {
				seed: seed.value,
				drawName: drawName.value,
				winners: winners.value,
				onePerPerson: !! once.checked,
				entries: entries.value
			};

			out.textContent = '';

			if ( ! String( input.seed ).length ) {
				out.appendChild( el( doc, 'p', 'fh-draw-empty', 'Enter the seed to run the draw.' ) );
				return;
			}

			var result = run( input );

			if ( ! result.tickets ) {
				out.appendChild( el( doc, 'p', 'fh-draw-empty', 'Paste the names, one per line, to run the draw.' ) );
				return;
			}

			var base = win.location.origin + win.location.pathname;
			var link = checkLink( base, input, result.entrants );

			out.appendChild( el( doc, 'p', 'fh-draw-stock',
				result.people + ( 1 === result.people ? ' person, ' : ' people, ' ) +
				result.tickets + ( 1 === result.tickets ? ' entry' : ' entries' ) + ' in the hat.' ) );

			out.appendChild( el( doc, 'h4', 'fh-draw-subhead', 1 === result.winners.length ? 'Winner' : 'Winners' ) );
			var wl = el( doc, 'ol', 'fh-draw-winners' );
			result.winners.forEach( function ( name ) { wl.appendChild( el( doc, 'li', null, name ) ); } );
			out.appendChild( wl );

			out.appendChild( el( doc, 'h4', 'fh-draw-subhead', 'Waitlist' ) );
			if ( result.waitlist.length ) {
				var ol = el( doc, 'ol', 'fh-draw-waitlist' );
				result.waitlist.forEach( function ( name ) { ol.appendChild( el( doc, 'li', null, name ) ); } );
				out.appendChild( ol );
			} else {
				out.appendChild( el( doc, 'p', 'fh-draw-empty', 'Empty: everyone in the hat won.' ) );
			}

			var actions = el( doc, 'p', 'fh-draw-check-actions' );
			var copyPost = el( doc, 'button', 'fh-draw-check-button', 'Copy results for the forum' );
			var copyLink = el( doc, 'button', 'fh-draw-check-button', 'Copy a check link' );
			copyPost.type = 'button';
			copyLink.type = 'button';
			copyPost.addEventListener( 'click', function () { copy( win, forumText( input, result, link ), copyPost, 'Copied' ); } );
			copyLink.addEventListener( 'click', function () { copy( win, link, copyLink, 'Copied' ); } );
			actions.appendChild( copyPost );
			actions.appendChild( copyLink );
			out.appendChild( actions );

			var pre = el( doc, 'textarea', 'fh-draw-check-post', forumText( input, result, link ) );
			pre.readOnly = true;
			pre.rows = 8;
			pre.setAttribute( 'aria-label', 'Results as text for the forum' );
			out.appendChild( pre );
		}

		form.addEventListener( 'submit', function ( e ) { e.preventDefault(); render(); } );
		[ seed, drawName, winners, once, entries ].forEach( function ( field ) {
			field.addEventListener( 'input', render );
			field.addEventListener( 'change', render );
		} );

		if ( newBtn ) {
			newBtn.addEventListener( 'click', function () {
				if ( seed.value && ! win.confirm( 'Replace the seed in the box with a new one?' ) ) {
					return;
				}
				seed.value = newSeed( win.crypto, new Date() );
				render();
			} );
		}

		render();
	}

	function boot( doc, win ) {
		var start = function () {
			var roots = doc.querySelectorAll( '[data-fh-draw-check]' );
			for ( var i = 0; i < roots.length; i++ ) {
				bootOne( roots[ i ], doc, win );
			}
		};

		if ( 'loading' === doc.readyState ) {
			doc.addEventListener( 'DOMContentLoaded', start );
		} else {
			start();
		}
	}

	return {
		parseLine: parseLine,
		parseEntries: parseEntries,
		cleanWinners: cleanWinners,
		run: run,
		newSeed: newSeed,
		entriesText: entriesText,
		checkLink: checkLink,
		forumText: forumText,
		boot: boot
	};
} ) );
