/**
 * The stage API (handle fhe-stage, global window.FHEStage). Reveal styles
 * register here; core plays them. This file is the pinned API and the
 * built-in "plain" style; the page behaviour (reading data-fhe-view, the
 * Watch / Skip / Sound bar, the poll, #watch, the 3 s fall-back) is added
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
 *   opts  { reduced: bool, sound: { on: bool } }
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
}( typeof window !== 'undefined' ? window : this ) );
