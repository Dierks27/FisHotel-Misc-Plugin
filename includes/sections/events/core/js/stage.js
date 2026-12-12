/**
 * The stage API (handle fhe-stage, global window.FHEStage). Reveal styles
 * register here; core plays them. This file is the pinned API and the
 * built-in "plain" style; the page behaviour (reading data-fhe-view, the
 * Watch again / Skip bar, the poll, #watch, the 3 s fall-back) is added
 * below the API by the public pages, keeping the API as it is.
 *
 *   FHEStage.register( id, { play: function ( root, view, opts ) { return { done, skip, destroy }; },
 *                            still: function ( root, view ) {} } )  → true / false
 *   FHEStage.get( id )                → the registered style, or null
 *   FHEStage.moment( kind, detail )   → document.dispatchEvent( new CustomEvent( 'fh:moment',
 *                                        { detail: { kind, name, card, big } } ) ); kind ∈ start | winner | done | clear
 *   FHEStage.reduced()                → whether the visitor asked for reduced motion
 *   FHEStage.places / FHEStage.shows  → core's seven places; names | guesses | scores
 *
 *   root  an empty div.fhe-stage__show with the class fhe-style-<id>
 *   view  the public view (View::build()) with result set
 *   opts  { reduced: bool, sound: { on: bool } }  (no Sound button yet: sound.on is always false)
 *
 * The style contract: text only (textContent, never innerHTML with a
 * name); at most 200 elements holding names at any time; lands exactly
 * on view.result.winners, each landed winner in an element carrying
 * data-fhe-landed, in page order; sends a 'winner' moment for each landed
 * name (big for the last); after skip() `done` settles at once with the
 * result shown; destroy() before landing stops, lands nothing and sends
 * no winner moment; still() / play() of a view without a result draw
 * nothing; Math.random for looks only; no request of any kind.
 */
( function ( root ) {
	'use strict';

	var STYLE_ID = /^[a-z][a-z0-9-]*$/;
	var MOMENTS  = [ 'start', 'winner', 'done', 'clear' ];
	var styles   = {};

	function register( id, style ) {
		if ( typeof id !== 'string' || ! STYLE_ID.test( id ) || ( id === 'plain' && styles.plain ) ) {
			return false;
		}
		if ( ! style || typeof style.play !== 'function' || typeof style.still !== 'function' ) {
			return false;
		}
		styles[ id ] = { play: style.play, still: style.still };
		return true;
	}

	function get( id ) {
		return Object.prototype.hasOwnProperty.call( styles, id ) ? styles[ id ] : null;
	}

	function moment( kind, detail ) {
		if ( MOMENTS.indexOf( kind ) < 0 || ! root.document ) {
			return false;
		}
		detail = detail || {};
		var payload = { kind: kind, name: detail.name ? String( detail.name ) : '', card: detail.card || null, big: !! detail.big };
		var Ev      = root.CustomEvent;
		root.document.dispatchEvent( new Ev( 'fh:moment', { detail: payload } ) );
		return true;
	}

	function reduced() {
		try {
			return !! ( root.matchMedia && root.matchMedia( '(prefers-reduced-motion: reduce)' ).matches );
		} catch ( e ) {
			return false;
		}
	}

	/* ---- the built-in plain style ----------------------------------------- */

	function el( tag, cls, text ) {
		var e = root.document.createElement( tag );
		if ( cls ) {
			e.className = cls;
		}
		if ( text !== undefined ) {
			e.textContent = text;
		}
		return e;
	}

	function empty( box ) {
		while ( box.firstChild ) {
			box.removeChild( box.firstChild );
		}
	}

	function counts( view ) {
		var c = view.result && view.result.counts ? view.result.counts : null;
		if ( ! c || ! c.people ) {
			return '';
		}
		return 'Picked from ' + c.people + ( c.people === 1 ? ' person' : ' people' ) + ( c.entries && c.entries !== c.people ? ' (' + c.entries + ' entries)' : '' ) + '.';
	}

	/** The finished result, no motion: the winners, each in a [data-fhe-landed] card (nothing without a result). */
	function landPlain( box, view ) {
		empty( box );
		var winners = view && view.result && view.result.winners ? view.result.winners : [];
		var cards   = [];
		if ( ! winners.length ) {
			return cards;
		}
		box.appendChild( el( 'p', 'fhe-plain__title', winners.length > 1 ? 'The winners' : 'The winner' ) );
		for ( var i = 0; i < winners.length; i++ ) {
			var card = el( 'p', 'fhe-plain__winner', winners[ i ] );
			card.setAttribute( 'data-fhe-landed', '' );
			box.appendChild( card );
			cards.push( card );
		}
		var line = counts( view );
		if ( line ) {
			box.appendChild( el( 'p', 'fhe-plain__counts', line ) );
		}
		return cards;
	}

	function stillPlain( box, view ) {
		landPlain( box, view );
	}

	/**
	 * A short roll of names in one line (a sample of at most 40 of the
	 * ranked names; Math.random picks which, for the look only), then the
	 * winners land. About 2.5 seconds.
	 */
	function playPlain( box, view, opts ) {
		var timer   = null;
		var settled = false;
		var resolveDone;
		var done    = new Promise( function ( r ) { resolveDone = r; } );
		var ranked  = view && view.result && view.result.ranked ? view.result.ranked : [];
		var sample  = ranked.slice( 0, 40 ).map( function ( r ) { return r.name; } );
		var steps   = 0;
		var spin;

		function finish() {
			if ( settled ) {
				return;
			}
			settled = true;
			if ( timer ) {
				root.clearTimeout( timer );
				timer = null;
			}
			var cards = landPlain( box, view );
			for ( var i = 0; i < cards.length; i++ ) {
				moment( 'winner', { name: cards[ i ].textContent, card: cards[ i ], big: i === cards.length - 1 } );
			}
			resolveDone();
		}

		/** Torn down before it landed: stop, land nothing, send no winner moment (done stays unsettled). */
		function stop() {
			settled = true;
			if ( timer ) {
				root.clearTimeout( timer );
				timer = null;
			}
		}

		if ( ( opts && opts.reduced ) || ! sample.length ) {
			finish();
		} else {
			empty( box );
			box.appendChild( el( 'p', 'fhe-plain__title', 'And the winner is…' ) );
			spin = el( 'p', 'fhe-plain__spin', '' );
			spin.setAttribute( 'aria-hidden', 'true' );
			box.appendChild( spin );
			( function tick() {
				spin.textContent = sample[ Math.floor( Math.random() * sample.length ) % sample.length ];
				steps++;
				if ( steps >= 20 ) {
					finish();
					return;
				}
				timer = root.setTimeout( tick, 60 + steps * 6 );
			}() );
		}
		return {
			done: done,
			skip: finish,
			destroy: function () {
				stop();
				empty( box );
			}
		};
	}

	register( 'plain', { play: playPlain, still: stillPlain } );

	var api = {
		register: register,
		get: get,
		moment: moment,
		reduced: reduced,
		places: [ 'head', 'foot', 'stage-frame', 'card-corner', 'contests', 'days', 'aside' ],
		shows: [ 'names', 'guesses', 'scores' ]
	};
	root.FHEStage = api;
	if ( typeof module === 'object' && module.exports ) {
		module.exports = api;
	}

	/* ---- the page: the stage on a contest page ------------------------------
	 *
	 * <section class="fhe-stage" id="watch" data-fhe-view="…json…" data-fhe-poll="…"
	 *          [data-fhe-nonce="…" for the owner]>
	 *   <div class="fhe-stage__card" data-ht-keepout><div class="fhe-stage__show"></div></div>
	 *   <p class="fhe-stage__status"></p>
	 *   <div class="fhe-stage__bar" data-ht-keepout>[data-fhe-act="watch"] [data-fhe-act="skip"]</div>
	 * </section>
	 *
	 * With a result: still() by default; play() on Watch, on #watch, or when
	 * the poll turns the result up. Reduced motion: still() only. The poll
	 * asks every 10 s while the contest is closed or its drawing started and
	 * the tab is visible; it stops once a result is in. A page opened before
	 * the closing time (data-fhe-closes-in="<seconds>") sets one timer for
	 * it, then asks and polls the same way. The view's style, or plain when
	 * it has not registered within 3 s. Core sends start before play(), done
	 * when it is done, clear on skip and on a replay. When a poll brings a
	 * new phase, the rest of the page is made true too: the stage's class,
	 * this contest's band in the days strip, and — once there is a result —
	 * a link to reload for the record (built by the server). Text only.
	 */

	var POLL_MS     = 10000;
	var WAIT_MS     = 3000;
	var WAIT_TRY    = 100;
	var CLOSE_SLACK = 2000;               // Ask this long after the closing time.
	var CLOSE_MAX   = 20 * 24 * 3600;     // A timer longer than this is not set (setTimeout's limit is about 24 days).

	/** The words under the card for a phase a poll can bring (PHP writes the same: Event_Pages::status_line()). */
	function statusText( view ) {
		var c = view && view.contest ? view.contest : {};
		switch ( view && view.phase ) {
			case 'closed':
				return 'Closed — winner to be announced ' + ( c.announce ? c.announce : 'soon' ) + '. Keep this page open to watch it live.';
			case 'started':
				return 'Drawing started — the winner shows here in a moment. Keep this page open.';
			case 'decided':
				return 'Winner picked' + ( view.result && view.result.decided ? ' ' + view.result.decided : '' ) + '.';
		}
		return null;
	}

	/** The words of a contest's band in the days strip (PHP writes the same: Event_Pages::strip()). */
	function bandText( view ) {
		switch ( view && view.phase ) {
			case 'closed':
				return 'Closed — winner to be announced';
			case 'started':
				return 'Drawing started';
			case 'decided':
				return view.result && view.result.winners ? 'Winner: ' + view.result.winners.join( ', ' ) : 'Winner';
		}
		return null;
	}

	/** A class list with one "<prefix><phase>" class swapped for another. */
	function swapPhase( el, prefix, phase ) {
		if ( ! el ) {
			return;
		}
		var keep = ( el.getAttribute( 'class' ) || '' ).split( /\s+/ ).filter( function ( c ) {
			return c && ! ( c.indexOf( prefix ) === 0 && /^(upcoming|open|closed|started|decided)$/.test( c.slice( prefix.length ) ) );
		} );
		keep.push( prefix + phase );
		el.setAttribute( 'class', keep.join( ' ' ) );
	}

	function Stage( sec ) {
		var doc     = root.document;
		var self    = this;
		var view    = null;
		try {
			view = JSON.parse( sec.getAttribute( 'data-fhe-view' ) || 'null' );
		} catch ( e ) {
			view = null;
		}
		if ( ! view || typeof view !== 'object' ) {
			return;
		}
		var show    = sec.querySelector( '.fhe-stage__show' );
		var status  = sec.querySelector( '.fhe-stage__status' );
		var watch   = sec.querySelector( '[data-fhe-act="watch"]' );
		var skipBtn = sec.querySelector( '[data-fhe-act="skip"]' );
		var opts    = { reduced: reduced(), sound: { on: false } };
		var current = null;
		var pollT   = null;
		var asking  = false;
		var waited  = false;
		var armed   = false;               // the closing time has passed while this page was open
		var closeIn = parseInt( sec.getAttribute( 'data-fhe-closes-in' ) || '', 10 );
		if ( ! show ) {
			return;
		}

		function hide( b, on ) {
			if ( ! b ) {
				return;
			}
			if ( on ) {
				b.setAttribute( 'hidden', '' );
			} else {
				b.removeAttribute( 'hidden' );
			}
		}

		function setStatus() {
			var t = statusText( view );
			if ( status && t !== null ) {
				status.textContent = t;
			}
			hide( watch, ! view.result );
		}

		/** The style to use, once it is known (the view's, or plain after 3 s). */
		function withStyle( fn ) {
			var id    = typeof view.style === 'string' ? view.style : 'plain';
			var tries = 0;
			( function look() {
				var s = get( id );
				if ( s || waited || id === 'plain' ) {
					waited = true;
					fn( s || get( 'plain' ), s ? id : 'plain' );
					return;
				}
				if ( tries * WAIT_TRY >= WAIT_MS ) {
					waited = true;
					fn( get( 'plain' ), 'plain' );
					return;
				}
				tries++;
				root.setTimeout( look, WAIT_TRY );
			}() );
		}

		function fresh( id ) {
			empty( show );
			var keep = ( show.getAttribute( 'class' ) || '' ).split( /\s+/ ).filter( function ( c ) { return c && c.indexOf( 'fhe-style-' ) !== 0; } );
			keep.push( 'fhe-style-' + id );
			show.setAttribute( 'class', keep.join( ' ' ) );
		}

		function stopCurrent() {
			if ( current ) {
				var c = current;
				current = null;
				try {
					c.destroy();
				} catch ( e ) {}
				moment( 'clear' );
			}
			hide( skipBtn, true );
		}

		function still() {
			withStyle( function ( s, id ) {
				stopCurrent();
				fresh( id );
				try {
					s.still( show, view );
				} catch ( e ) {
					if ( id !== 'plain' ) {
						fresh( 'plain' );
						get( 'plain' ).still( show, view );
					}
				}
			} );
		}

		function play() {
			if ( ! view.result ) {
				return;
			}
			if ( opts.reduced ) {
				still();
				return;
			}
			withStyle( function ( s, id ) {
				stopCurrent();
				fresh( id );
				moment( 'start' );
				var h;
				try {
					h = s.play( show, view, opts );
				} catch ( e ) {
					h = null;
				}
				if ( ! h || ! h.done || typeof h.done.then !== 'function' ) {
					fresh( 'plain' );
					h = get( 'plain' ).play( show, view, opts );
				}
				current = h;
				hide( skipBtn, false );
				h.done.then( function () {
					if ( current === h ) {
						current = null;
						hide( skipBtn, true );
						moment( 'done' );
					}
				} );
			} );
		}

		function skip() {
			if ( ! current ) {
				return;
			}
			var h = current;
			moment( 'clear' );
			try {
				h.skip();
			} catch ( e ) {}
		}

		function wantsPoll() {
			var waiting = view.phase === 'closed' || view.phase === 'started' || ( armed && ( view.phase === 'open' || view.phase === 'upcoming' ) );
			return ! view.result && waiting && !! sec.getAttribute( 'data-fhe-poll' );
		}

		/** The rest of the page, made true for the view a poll brought (no reload). */
		function refreshPage() {
			swapPhase( sec, 'fhe-stage--', view.phase );
			var band = doc.querySelector( '.fhe-bands__band.is-here' );
			var said = bandText( view );
			if ( band && said !== null ) {
				swapPhase( band, 'is-', view.phase );
				var sub = band.querySelector( '.fhe-bands__sub' );
				if ( sub ) {
					sub.textContent = said;
				}
			}
			if ( view.result && ! doc.querySelector( '.fhe-ev-record, .fhe-stage__reload' ) && sec.parentNode ) {
				// The record (how the winner was picked, and the check) is built by the server.
				var p = doc.createElement( 'p' );
				p.className = 'fhe-ev-panel fhe-stage__reload';
				var a = doc.createElement( 'a' );
				a.setAttribute( 'href', view.contest && view.contest.url ? String( view.contest.url ) : '' );
				a.textContent = 'Reload this page to see how the winner was picked.';
				p.appendChild( a );
				sec.parentNode.insertBefore( p, sec.nextSibling );
			}
		}

		function schedule() {
			if ( pollT ) {
				root.clearTimeout( pollT );
				pollT = null;
			}
			if ( wantsPoll() && doc.visibilityState === 'visible' ) {
				pollT = root.setTimeout( ask, POLL_MS );
			}
		}

		function took( next ) {
			if ( ! next || typeof next !== 'object' || ! next.contest ) {
				return;
			}
			var had   = !! view.result;
			var phase = view.phase;
			view      = next;
			setStatus();
			if ( phase !== view.phase || ( ! had && view.result ) ) {
				refreshPage();
			}
			if ( ! had && view.result ) {
				play();
			}
		}

		function ask() {
			pollT = null;
			if ( asking || ! wantsPoll() || typeof root.fetch !== 'function' || doc.visibilityState !== 'visible' ) {
				return;
			}
			asking = true;
			var headers = { Accept: 'application/json' };
			var nonce   = sec.getAttribute( 'data-fhe-nonce' );
			if ( nonce ) {
				headers[ 'X-WP-Nonce' ] = nonce;
			}
			root.fetch( sec.getAttribute( 'data-fhe-poll' ), { cache: 'no-store', credentials: 'same-origin', headers: headers } )
				.then( function ( r ) { return r && r.ok ? r.json() : null; } )
				.then( function ( next ) { took( next ); }, function () {} )
				.then( function () {
					asking = false;
					schedule();
				} );
		}

		/**
		 * Watch the reveal again sits under the board: on a long board the
		 * winner card is off the screen when it is pressed, so the reveal
		 * (and a theme's show, which plays only where it is seen) would
		 * happen out of sight. Bring the stage to the top first (its CSS
		 * scroll-margin keeps it below a sticky header); not when the card
		 * is already in view. Reduced motion: no smooth scroll.
		 */
		function bringIntoView() {
			var card = sec.querySelector( '.fhe-stage__card' ) || show;
			if ( ! card || typeof card.getBoundingClientRect !== 'function' || typeof sec.scrollIntoView !== 'function' ) {
				return;
			}
			var r      = card.getBoundingClientRect();
			var margin = 0;
			try {
				margin = parseFloat( root.getComputedStyle( sec ).scrollMarginTop ) || 0;
			} catch ( e ) {
				margin = 0;
			}
			var high = root.innerHeight || ( doc.documentElement && doc.documentElement.clientHeight ) || 0;
			if ( r.top >= margin && ( ! high || r.bottom <= high ) ) {
				return;
			}
			try {
				sec.scrollIntoView( { block: 'start', behavior: opts.reduced ? 'auto' : 'smooth' } );
			} catch ( e ) {
				sec.scrollIntoView( true );
			}
		}

		if ( watch ) {
			watch.addEventListener( 'click', function () {
				bringIntoView();
				play();
			} );
		}
		if ( skipBtn ) {
			skipBtn.addEventListener( 'click', skip );
		}
		doc.addEventListener( 'visibilitychange', function () {
			if ( doc.visibilityState === 'visible' ) {
				if ( wantsPoll() && ! pollT ) {
					ask();
				}
			} else if ( pollT ) {
				root.clearTimeout( pollT );
				pollT = null;
			}
		} );
		if ( root.addEventListener ) {
			root.addEventListener( 'hashchange', function () {
				if ( root.location && root.location.hash === '#watch' ) {
					play();
				}
			} );
		}

		setStatus();
		if ( view.result ) {
			if ( root.location && root.location.hash === '#watch' ) {
				play();
			} else {
				still();
			}
		}
		if ( ( view.phase === 'open' || view.phase === 'upcoming' ) && closeIn >= 0 && closeIn <= CLOSE_MAX ) {
			// One timer for the closing time; from then on the page asks as a closed one does.
			root.setTimeout( function () {
				armed = true;
				if ( ! pollT ) {
					ask();
				}
			}, closeIn * 1000 + CLOSE_SLACK );
		}
		schedule();
		self.play = play;
		self.skip = skip;
	}

	/** Copy buttons: [data-fhe-copy="<textarea id>"] (the owner's forum text). */
	function bindCopy( doc ) {
		doc.addEventListener( 'click', function ( e ) {
			var b = e.target && e.target.closest ? e.target.closest( '[data-fhe-copy]' ) : null;
			if ( ! b ) {
				return;
			}
			var ta = doc.getElementById( b.getAttribute( 'data-fhe-copy' ) );
			if ( ! ta ) {
				return;
			}
			var text  = String( ta.value || '' );
			var label = b.getAttribute( 'data-fhe-label' ) || b.textContent;
			b.setAttribute( 'data-fhe-label', label );
			function said( ok2 ) {
				// "Copied" for a moment, then the button reads as before.
				b.textContent = ok2 ? 'Copied' : 'Select the text and copy it';
				root.clearTimeout( b.fheCopyT );
				b.fheCopyT = root.setTimeout( function () {
					b.textContent = label;
				}, ok2 ? 2000 : 6000 );
			}
			if ( root.navigator && root.navigator.clipboard && root.navigator.clipboard.writeText ) {
				root.navigator.clipboard.writeText( text ).then( function () { said( true ); }, function () { said( false ); } );
				return;
			}
			try {
				ta.focus();
				ta.select();
				said( !! doc.execCommand( 'copy' ) );
			} catch ( x ) {
				said( false );
			}
		} );
	}

	function boot() {
		var doc = root.document;
		if ( ! doc || ! doc.querySelectorAll ) {
			return;
		}
		var list = doc.querySelectorAll( '.fhe-stage[data-fhe-view]' );
		for ( var i = 0; i < list.length; i++ ) {
			if ( ! list[ i ].getAttribute( 'data-fhe-ready' ) ) {
				list[ i ].setAttribute( 'data-fhe-ready', '1' );
				new Stage( list[ i ] ); // eslint-disable-line no-new
			}
		}
		bindCopy( doc );
	}

	api.page = { boot: boot, statusText: statusText };

	if ( root.document && root.document.addEventListener ) {
		if ( root.document.readyState === 'loading' ) {
			root.document.addEventListener( 'DOMContentLoaded', boot );
		} else {
			root.setTimeout( boot, 0 );
		}
	}
}( typeof window !== 'undefined' ? window : this ) );
