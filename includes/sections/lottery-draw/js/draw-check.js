/**
 * FisHotel Lottery Draw — the public draw checker.
 *
 * A page anyone can open, paste a seed and a list of names into, and get
 * the winners and the ranked waitlist. It needs no draw record on the
 * site: everything it uses is on the screen. It exists for quick draws
 * (a forum contest, one fish) and for members re-running a draw posted
 * in a thread.
 *
 * The draw itself is NOT implemented here. This file reads the seed, the
 * name and the list exactly as the Lottery Draw admin screen saves them
 * (Store::parse_entrants() and WordPress's sanitize_text_field(), twinned
 * below and held to the same fixture as the PHP: tests/entry-lists.json),
 * turns them into one fish ({ name, stock, groupSize: 1, entrants }) and
 * hands it to draw.js's drawFish(). So a quick draw run here and the same
 * list typed into the admin screen as one fish give the same result.
 *
 * Everything pasted is untrusted: it only ever reaches the page through
 * textContent, never as HTML. Nothing is sent anywhere: a check link
 * keeps its data after the "#", which browsers never send to the site.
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

	/** Most lines a pasted list may have. More is refused, never cut. */
	var MAX_LINES = 5000;

	/** Most entries (tickets) a list may add up to. More is refused, never cut. */
	var MAX_TICKETS = 10000;

	/** Most winners. */
	var MAX_WINNERS = 1000;

	/** A check link longer than this gets a warning: some forums cut long links. */
	var LONG_LINK = 2000;

	/** How long typing must pause before the result is worked out again (ms). */
	var PAUSE = 300;

	/** Seed alphabet: no O/0, no I/1, so a seed read off a forum post cannot be mistyped. */
	var SEED_ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

	/**
	 * What PHP's preg "\s" matches with the /u modifier (Unicode white
	 * space). JavaScript's own \s differs by two characters (U+0085, U+FEFF).
	 */
	var PHP_SPACE = '[\\t\\n\\u000b\\f\\r \\u0085\\u00a0\\u1680\\u2000-\\u200a\\u2028\\u2029\\u202f\\u205f\\u3000]';

	/**
	 * The admin screen's "Name x2" rule, as PHP runs it
	 * (`/^(.*?)\s*[x×]\s*(\d+)\s*$/iu`; PHP's "." is any character but a
	 * line feed, and lines never hold one).
	 */
	var COUNT_RE = new RegExp( '^([\\s\\S]*?)' + PHP_SPACE + '*[x\\u00d7]' + PHP_SPACE + '*(\\p{Nd}+)' + PHP_SPACE + '*$', 'iu' );

	/* --- Reading text exactly as the admin screen does ---------------- */

	/** PHP's trim(): only these six characters. */
	function phpTrim( text ) {
		return String( text ).replace( /^[ \t\n\r\0\u000b]+|[ \t\n\r\0\u000b]+$/g, '' );
	}

	/** PHP's (int) on a run of digits: only leading ASCII digits count. */
	function phpInt( digits ) {
		var lead = /^[0-9]+/.exec( String( digits ) );
		return lead ? parseInt( lead[ 0 ], 10 ) : 0;
	}

	/** WordPress's esc_html() on a stray "<…" (no double encoding). */
	function escStray( text ) {
		return text
			.replace( /&(?!(?:[A-Za-z][A-Za-z0-9]*|#[0-9]+|#[xX][0-9A-Fa-f]+);)/g, '&amp;' )
			.replace( /</g, '&lt;' )
			.replace( />/g, '&gt;' )
			.replace( /"/g, '&quot;' )
			.replace( /'/g, '&#039;' );
	}

	/**
	 * WordPress's sanitize_text_field(), which the admin screen runs on the
	 * seed, the fish name and every entry line. A stray "<" becomes "&lt;",
	 * tags are removed, runs of spaces, tabs and line breaks become one
	 * space, the ends are trimmed, and "%" followed by two hex digits is
	 * removed. Held to WordPress's own output in tests/entry-lists.json.
	 *
	 * @param {*} value Raw text.
	 * @return {string}
	 */
	function sanitizeText( value ) {
		var text = String( value === undefined || value === null ? '' : value );

		if ( -1 !== text.indexOf( '<' ) ) {
			// wp_pre_kses_less_than(): a "<" with no ">" before the next "<" is text.
			text = text.replace( /<[^>]*?(?:(?=<)|>|$)/g, function ( m ) {
				return -1 === m.indexOf( '>' ) ? escStray( m ) : m;
			} );
			// wp_strip_all_tags(): script and style go with their contents, then every tag.
			text = text.replace( /<(script|style)[^>]*?>[\s\S]*?<\/\1>/gi, '' );
			text = text.replace( /<!--[\s\S]*?-->/g, '' );
			text = text.replace( /<(?![ \t\n\r\f\u000b])[^>]*>/g, '' );
			text = phpTrim( text );
		}

		text = phpTrim( text.replace( /[\r\n\t ]+/g, ' ' ) );

		var found = false;
		var match;
		while ( ( match = /%[a-f0-9]{2}/i.exec( text ) ) ) {
			text  = text.split( match[ 0 ] ).join( '' );
			found = true;
		}
		if ( found ) {
			text = phpTrim( text.replace( / +/g, ' ' ) );
		}

		return text;
	}

	/**
	 * Turn one pasted line into an entrant, or null for a blank line —
	 * Store::parse_entrants() for one line:
	 *   Sashaka            one entry
	 *   Sashaka x2         two entries (also "X2", "×2", "x 2")
	 * Everything else is part of the name, "@", "1." and "(2)" included.
	 *
	 * @param {string} line One line of the pasted list.
	 * @return {{name: string, want: number}|null}
	 */
	function parseLine( line ) {
		var text = phpTrim( line );
		var want = 1;

		if ( '' === text ) {
			return null;
		}

		var count = COUNT_RE.exec( text );
		if ( count ) {
			text = phpTrim( count[ 1 ] );
			want = phpInt( count[ 2 ] );
		}

		if ( '' === text ) {
			return null;
		}

		return { name: sanitizeText( text ), want: Math.max( 0, want ) };
	}

	/**
	 * Split the pasted text into lines (as the admin screen does).
	 *
	 * @param {string} text The pasted list.
	 * @return {Array<string>}
	 */
	function splitLines( text ) {
		return String( text || '' ).split( /\r\n|\r|\n/ );
	}

	/**
	 * Turn the pasted list into entrants, in the order they were pasted.
	 *
	 * The same name on two lines (any capitals) is one person with two
	 * entries, kept at the place they first appear — exactly how the
	 * admin draw merges a fish's entrant list (draw.normalizeEntrants).
	 *
	 * @param {string} text The pasted list, one name per line.
	 * @return {Array<{name: string, want: number}>}
	 */
	function parseEntries( text ) {
		var raw = [];

		splitLines( text ).forEach( function ( line ) {
			var entry = parseLine( line );
			if ( entry ) {
				raw.push( entry );
			}
		} );

		return draw.normalizeEntrants( raw );
	}

	/**
	 * Clamp a number of winners to a whole number from 1 to 1000 (for a
	 * number read from a link; the form itself refuses a bad number).
	 *
	 * @param {*} value Raw value.
	 * @return {number}
	 */
	function cleanWinners( value ) {
		var n = Math.floor( Number( value ) );
		if ( ! isFinite( n ) || n < 1 ) {
			return 1;
		}
		return Math.min( n, MAX_WINNERS );
	}

	/**
	 * A number of winners as typed, or null when it is not a whole number
	 * from 1 to 1000.
	 *
	 * @param {*} value Raw value.
	 * @return {number|null}
	 */
	function readWinners( value ) {
		var text = String( value === undefined || value === null ? '' : value ).trim();
		if ( ! /^[0-9]+$/.test( text ) ) {
			return null;
		}
		var n = parseInt( text, 10 );
		return n >= 1 && n <= MAX_WINNERS ? n : null;
	}

	/**
	 * Who counts as the same person for "each person can win only once":
	 * capitals, accents typed two ways and odd spaces do not make two people.
	 *
	 * @param {string} name Entrant name.
	 * @return {string}
	 */
	function personKey( name ) {
		var text = String( name );
		if ( text.normalize ) {
			text = text.normalize( 'NFC' );
		}
		return text.replace( /\s+/g, ' ' ).trim().toLowerCase();
	}

	/**
	 * Run a quick draw.
	 *
	 * Normal rule (the group-order rule): every entry is a ticket, and
	 * someone with two tickets can win twice. With onePerPerson, the
	 * tickets come out in the same shuffled order, but a person who has
	 * already won (or is already on the waitlist) is skipped — for a
	 * contest with several prizes where nobody should take two.
	 *
	 * A list or a number the page will not draw is never cut or changed:
	 * the result carries `problem` ('winners', 'too-many-lines',
	 * 'too-many-entries') and no winners.
	 *
	 * @param {Object}  input
	 * @param {string}  input.seed         The seed as posted.
	 * @param {string}  input.drawName     The fish (or draw) name as posted. Part of the shuffle.
	 * @param {number}  input.winners      How many winners.
	 * @param {string}  input.entries      The pasted list.
	 * @param {boolean} input.onePerPerson Each person can win only once.
	 * @return {Object} { seed, drawName, asked, lines, entrants, tickets, people, order, winners, waitlist, problem }
	 */
	function run( input ) {
		input = input || {};

		var lines  = splitLines( input.entries ).length;
		var result = {
			seed: sanitizeText( input.seed ),
			drawName: sanitizeText( input.drawName ),
			asked: readWinners( input.winners ),
			lines: lines,
			entrants: [],
			tickets: 0,
			people: 0,
			order: [],
			winners: [],
			waitlist: [],
			problem: ''
		};

		if ( lines > MAX_LINES ) {
			result.problem = 'too-many-lines';
			return result;
		}

		result.entrants = parseEntries( input.entries );
		result.entrants.forEach( function ( e ) {
			result.tickets += e.want;
			if ( e.want > 0 ) {
				result.people++;
			}
		} );

		if ( result.tickets > MAX_TICKETS ) {
			result.problem = 'too-many-entries';
			return result;
		}
		if ( null === result.asked ) {
			result.problem = 'winners';
			return result;
		}

		// Every ticket, shuffled. The slot count is applied below, so
		// ask drawFish for zero slots and take its whole list as order.
		result.order = draw.drawFish( result.seed, {
			name: result.drawName,
			stock: 0,
			groupSize: 1,
			entrants: result.entrants
		} ).waitlist;

		if ( ! input.onePerPerson ) {
			// Identical to the admin draw for this one fish.
			var same = draw.drawFish( result.seed, {
				name: result.drawName,
				stock: result.asked,
				groupSize: 1,
				entrants: result.entrants
			} );
			result.winners  = same.winners;
			result.waitlist = same.waitlist;
			return result;
		}

		var seen = Object.create( null );

		result.order.forEach( function ( name ) {
			var key = personKey( name );
			if ( seen[ key ] ) {
				return;
			}
			seen[ key ] = true;
			if ( result.winners.length < result.asked ) {
				result.winners.push( name );
			} else {
				result.waitlist.push( name );
			}
		} );

		return result;
	}

	/**
	 * Make a fresh seed of the form FH-YYYY-MM-DD-XXXXX with the browser's
	 * cryptographic generator. For practice and private draws; a public
	 * draw should take its seed from a public number nobody knows until
	 * entries close (see the page's "A fair seed").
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
	 * order, a double written "Name x2" (the admin screen's way). Reading
	 * this back gives the same entries; a name that itself ends like a
	 * count is written with " x1" so it is not read as one.
	 *
	 * @param {Array} entrants Parsed entrants.
	 * @return {string}
	 */
	function entriesText( entrants ) {
		return entrants.filter( function ( e ) { return e.want > 0; } ).map( function ( e ) {
			if ( e.want > 1 || COUNT_RE.test( e.name ) ) {
				return e.name + ' x' + e.want;
			}
			return e.name;
		} ).join( '\n' );
	}

	/**
	 * Build a link that opens this page with everything filled in. The data
	 * goes after the "#": browsers never send that part to the site, so it
	 * is not in the shop's logs and has no server length limit.
	 *
	 * @param {string} base     The page address (any "#…" is dropped; "?page_id=" is kept).
	 * @param {Object} input    Same shape as run()'s input.
	 * @param {Array}  entrants Parsed entrants.
	 * @return {string}
	 */
	function checkLink( base, input, entrants ) {
		var parts = [
			'seed=' + encodeURIComponent( sanitizeText( input.seed ) ),
			'draw=' + encodeURIComponent( sanitizeText( input.drawName ) ),
			'n=' + cleanWinners( input.winners )
		];
		if ( input.onePerPerson ) {
			parts.push( 'once=1' );
		}
		parts.push( 'e=' + encodeURIComponent( entriesText( entrants ) ) );

		return String( base ).split( '#' )[ 0 ] + '#' + parts.join( '&' );
	}

	/**
	 * Read a check link's part after the "#".
	 *
	 * @param {string} hash location.hash ("#seed=…&…").
	 * @return {Object|null} run()'s input, or null when it is not a check link.
	 */
	function readLink( hash ) {
		var text   = String( hash || '' ).replace( /^#/, '' );
		var values = Object.create( null );

		if ( ! text ) {
			return null;
		}

		text.split( '&' ).forEach( function ( pair ) {
			var at  = pair.indexOf( '=' );
			var key = at < 0 ? pair : pair.slice( 0, at );
			var val = at < 0 ? '' : pair.slice( at + 1 );
			try {
				values[ decodeURIComponent( key ) ] = decodeURIComponent( val );
			} catch ( e ) {
				values[ key ] = ''; // A broken % code: that box stays empty.
			}
		} );

		if ( ! ( 'seed' in values ) && ! ( 'e' in values ) ) {
			return null;
		}

		return {
			seed: values.seed || '',
			drawName: values.draw || '',
			winners: cleanWinners( values.n ),
			onePerPerson: '1' === values.once,
			entries: values.e || ''
		};
	}

	/**
	 * Whether a check link is long enough that a forum may cut it.
	 *
	 * @param {string} link The link.
	 * @return {boolean}
	 */
	function isLongLink( link ) {
		return String( link ).length > LONG_LINK;
	}

	/**
	 * The results as plain text for a forum post. The seed, the winners,
	 * the waitlist and the check link come first and the pasted entries
	 * last, so an entry cannot pose as a result line or as the link.
	 *
	 * @param {Object} input  run()'s input.
	 * @param {Object} result run()'s result.
	 * @param {string} link   checkLink().
	 * @return {string}
	 */
	function forumText( input, result, link ) {
		var lines = [];
		var asked = null === result.asked ? cleanWinners( input.winners ) : result.asked;
		var drawn = 'Winners drawn: ' + result.winners.length;

		if ( result.winners.length < asked ) {
			drawn += ' (' + asked + ' asked for; everyone in the hat won)';
		}
		if ( input.onePerPerson ) {
			drawn += ' (one win per person)';
		}

		if ( result.drawName ) {
			lines.push( 'Draw: ' + result.drawName );
		}
		lines.push( 'Seed: ' + result.seed );
		lines.push( drawn );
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
		lines.push( '' );
		lines.push( 'Entries, in posting order (' + result.tickets + ( 1 === result.tickets ? ' entry' : ' entries' ) + '):' );
		lines.push( entriesText( result.entrants ) );

		return lines.join( '\n' );
	}

	/** 5000 → "5,000". */
	function count( n ) {
		return String( n ).replace( /\B(?=(\d{3})+(?!\d))/g, ',' );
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
		var live     = q( 'live' );
		var newBtn   = q( 'new-seed' );

		if ( ! form || ! seed || ! entries || ! out ) {
			return;
		}

		// Prefill from a check link (the part after the "#").
		var fromLink = readLink( win.location && win.location.hash );
		if ( fromLink ) {
			seed.value     = fromLink.seed;
			drawName.value = fromLink.drawName;
			winners.value  = String( fromLink.winners );
			once.checked   = fromLink.onePerPerson;
			entries.value  = fromLink.entries;
		}

		// Built once and kept: re-working the result never replaces the
		// buttons, so a click or a Tab that arrives while a box is being
		// left is not lost. They act on the latest result.
		var body     = el( doc, 'div', 'fh-draw-check-body' );
		var actions  = el( doc, 'p', 'fh-draw-check-actions' );
		var copyPost = el( doc, 'button', 'fh-draw-check-button', 'Copy results for the forum' );
		var copyLink = el( doc, 'button', 'fh-draw-check-button', 'Copy a check link' );
		var longNote = el( doc, 'p', 'fh-draw-note fh-draw-check-long' );
		var post     = el( doc, 'textarea', 'fh-draw-check-post' );

		copyPost.type = 'button';
		copyLink.type = 'button';
		post.readOnly = true;
		post.rows     = 8;
		post.setAttribute( 'aria-label', 'Results as text for the forum' );
		actions.appendChild( copyPost );
		actions.appendChild( copyLink );
		out.textContent = '';
		out.appendChild( body );
		out.appendChild( actions );
		out.appendChild( longNote );
		out.appendChild( post );

		var latest = { text: '', link: '' };
		var shown  = null;
		var timer  = null;

		copyPost.addEventListener( 'click', function () { flush(); copy( win, latest.text, copyPost, 'Copied' ); } );
		copyLink.addEventListener( 'click', function () { flush(); copy( win, latest.link, copyLink, 'Copied' ); } );

		function readForm() {
			return {
				seed: seed.value,
				drawName: drawName.value,
				winners: winners.value,
				onePerPerson: !! once.checked,
				entries: entries.value
			};
		}

		function say( message ) {
			body.appendChild( el( doc, 'p', 'fh-draw-empty', message ) );
			if ( live ) {
				live.textContent = message;
			}
		}

		function render() {
			var input = readForm();
			var key   = JSON.stringify( input );

			if ( key === shown ) {
				return; // Nothing changed since the result on screen.
			}
			shown = key;

			body.textContent       = '';
			actions.hidden         = true;
			longNote.hidden        = true;
			post.hidden            = true;

			var result = run( input );

			if ( ! result.seed ) {
				say( 'Enter the seed to run the draw.' );
				return;
			}
			if ( 'too-many-lines' === result.problem ) {
				say( 'This list has ' + count( result.lines ) + ' lines. The checker takes up to ' + count( MAX_LINES ) + ' lines, so nothing was drawn.' );
				return;
			}
			if ( 'too-many-entries' === result.problem ) {
				say( 'This list adds up to ' + count( result.tickets ) + ' entries. The checker takes up to ' + count( MAX_TICKETS ) + ' entries, so nothing was drawn.' );
				return;
			}
			if ( ! result.tickets ) {
				say( 'Paste the names, one per line, to run the draw.' );
				return;
			}
			if ( 'winners' === result.problem ) {
				say( 'How many winners must be a whole number from 1 to ' + count( MAX_WINNERS ) + '. Nothing was drawn.' );
				return;
			}

			var link = checkLink( win.location.href, input, result.entrants );

			latest.text = forumText( input, result, link );
			latest.link = link;

			body.appendChild( el( doc, 'p', 'fh-draw-stock',
				result.people + ( 1 === result.people ? ' person, ' : ' people, ' ) +
				result.tickets + ( 1 === result.tickets ? ' entry' : ' entries' ) + ' in the hat.' ) );

			body.appendChild( el( doc, 'h4', 'fh-draw-subhead', 1 === result.winners.length ? 'Winner' : 'Winners' ) );
			var wl = el( doc, 'ol', 'fh-draw-winners' );
			result.winners.forEach( function ( name ) { wl.appendChild( el( doc, 'li', null, name ) ); } );
			body.appendChild( wl );

			body.appendChild( el( doc, 'h4', 'fh-draw-subhead', 'Waitlist' ) );
			if ( result.waitlist.length ) {
				var ol = el( doc, 'ol', 'fh-draw-waitlist' );
				result.waitlist.forEach( function ( name ) { ol.appendChild( el( doc, 'li', null, name ) ); } );
				body.appendChild( ol );
			} else {
				body.appendChild( el( doc, 'p', 'fh-draw-empty', 'Empty: everyone in the hat won.' ) );
			}

			actions.hidden = false;
			post.hidden    = false;
			post.value     = latest.text;

			if ( isLongLink( link ) ) {
				longNote.textContent = 'This check link is ' + count( link.length ) + ' characters long. Some forums cut long links; the copied results also list every entry, so anyone can paste them in by hand.';
				longNote.hidden      = false;
			}

			if ( live ) {
				var shownNames = result.winners.slice( 0, 10 ).join( ', ' ) + ( result.winners.length > 10 ? ' and ' + ( result.winners.length - 10 ) + ' more' : '' );
				live.textContent = ( 1 === result.winners.length ? 'Winner: ' : 'Winners: ' ) + shownNames + '. ' +
					result.waitlist.length + ' on the waitlist.';
			}
		}

		function flush() {
			if ( null !== timer ) {
				win.clearTimeout( timer );
				timer = null;
			}
			render();
		}

		function later() {
			if ( null !== timer ) {
				win.clearTimeout( timer );
			}
			timer = win.setTimeout( function () { timer = null; render(); }, PAUSE );
		}

		// Leaving a box ("change") only schedules the redraw: the mouse may
		// already be down on a copy button, and a result that grows at that
		// moment would move the button from under it. The buttons redraw
		// first themselves, so they always copy what is in the boxes.
		form.addEventListener( 'submit', function ( e ) { e.preventDefault(); flush(); } );
		[ seed, drawName, winners, once, entries ].forEach( function ( field ) {
			field.addEventListener( 'input', later );
			field.addEventListener( 'change', later );
		} );

		if ( newBtn ) {
			newBtn.addEventListener( 'click', function () {
				if ( seed.value && ! win.confirm( 'Replace the seed in the box with a new one?' ) ) {
					return;
				}
				seed.value = newSeed( win.crypto, new Date() );
				flush();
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
		MAX_LINES: MAX_LINES,
		MAX_TICKETS: MAX_TICKETS,
		sanitizeText: sanitizeText,
		parseLine: parseLine,
		parseEntries: parseEntries,
		cleanWinners: cleanWinners,
		readWinners: readWinners,
		personKey: personKey,
		run: run,
		newSeed: newSeed,
		entriesText: entriesText,
		checkLink: checkLink,
		readLink: readLink,
		isLongLink: isLongLink,
		forumText: forumText,
		boot: boot
	};
} ) );
