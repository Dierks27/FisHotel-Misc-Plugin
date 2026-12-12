/**
 * The Lobby Board: a reveal style (FHEStage.register( 'lobby-board' )).
 *
 * Every entrant is a room key on the hotel's lobby board. The lights go
 * down, a spotlight hops across the keys, slows and stops on the winner's
 * key; the key flies up into the gold name plate, the name flips in letter
 * by letter, a light sweeps the plate and gold confetti bursts.
 *
 * It picks nothing. It is handed the finished record (view.result) and
 * only shows it: the name that lands is view.result.winners, always.
 * Math.random only decides which keys the light passes over and how the
 * confetti flies.
 *
 * The rules it keeps (core/js/stage.js):
 *   - names reach the page through textContent only;
 *   - at most 60 keys on the board: every key up to 120 entrants (a
 *     scrolling window past 48), above that the keys around the winner's
 *     (in A to Z order, the winner's place in them fixed by the name, not
 *     the middle) and "and 2,940 more";
 *   - each landed name sits in an element carrying data-fhe-landed; a
 *     'winner' moment is sent for it with its plate as the card, big for
 *     the last;
 *   - skip(): the result at once, every timer stopped, done settled;
 *     reduced motion: the finished result at once, as still() draws it;
 *   - destroy() before landing: stops, lands nothing, empties root;
 *   - nothing is drawn outside root (so core's Skip / Sound bar is never
 *     dimmed or covered); the confetti canvas is data-ht-keepclear and
 *     sits under the plate; no request of any kind;
 *   - sound only while opts.sound.on (read before every sound), made in
 *     the browser, no sound files.
 */
( function () {
	'use strict';

	var ID       = 'lobby-board';
	var ALL_UPTO = 120; // up to this many entrants every key is on the board
	var WINDOW   = 48;  // more than this many keys: the board scrolls
	var SAMPLE   = 60;  // above ALL_UPTO: this many keys, around the winner's
	var GOLDS    = [ '#c9963a', '#deb96a', '#eddfa8', '#f6ecc9', '#a87a2a' ];
	var FLAPS    = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789';

	/* ------------------------------------------------------------ helpers */

	function el( tag, cls, text ) {
		var e = document.createElement( tag );
		if ( cls ) {
			e.className = cls;
		}
		if ( text !== undefined && text !== null ) {
			e.textContent = String( text );
		}
		return e;
	}

	function clear( box ) {
		while ( box.firstChild ) {
			box.removeChild( box.firstChild );
		}
	}

	function deco( e ) {
		e.setAttribute( 'aria-hidden', 'true' );
		return e;
	}

	/** 3000 → "3,000", as text, the same in every browser. */
	function thousands( n ) {
		var s = String( Math.max( 0, Math.floor( +n || 0 ) ) );
		return s.replace( /\B(?=(\d{3})+(?!\d))/g, ',' );
	}

	function winnersOf( view ) {
		var w = view && view.result && Array.isArray( view.result.winners ) ? view.result.winners : [];
		return w.map( String ).filter( function ( n ) { return n !== ''; } );
	}

	function rankedNames( view ) {
		var r = view && view.result && Array.isArray( view.result.ranked ) ? view.result.ranked : [];
		return r.map( function ( row ) { return row && typeof row === 'object' ? String( row.name || '' ) : String( row || '' ); } ).filter( function ( n ) { return n !== ''; } );
	}

	/**
	 * The note each name carries in the ranked order, when the contest gives
	 * one (a drawing: "2 tickets"), by name; a name without a note is left out.
	 */
	function notesOf( view ) {
		var r   = view && view.result && Array.isArray( view.result.ranked ) ? view.result.ranked : [];
		var out = {};
		r.forEach( function ( row ) {
			if ( row && typeof row === 'object' && typeof row.note === 'string' && row.note.trim() !== '' && ! Object.prototype.hasOwnProperty.call( out, String( row.name || '' ) ) ) {
				out[ String( row.name || '' ) ] = row.note.trim();
			}
		} );
		return out;
	}

	/** A small number from a name (FNV-1a), so the sample is the same every time for one record. */
	function nameNumber( s ) {
		var h = 2166136261;
		for ( var i = 0; i < s.length; i++ ) {
			h ^= s.charCodeAt( i );
			h = Math.imul( h, 16777619 ) >>> 0;
		}
		return h;
	}

	function byName( a, b ) {
		var x = a.toLowerCase();
		var y = b.toLowerCase();
		if ( x !== y ) {
			return x < y ? -1 : 1;
		}
		return a < b ? -1 : ( a > b ? 1 : 0 );
	}

	/**
	 * The keys on the board: every entrant in A to Z order (so no key's
	 * place tells who won), or, above ALL_UPTO, SAMPLE keys in a row of
	 * that order holding every winner. Each key: { name, no } (no = its
	 * place among ALL the keys).
	 */
	function boardKeys( names, winners ) {
		var all = names.slice();
		winners.forEach( function ( w ) {
			if ( all.indexOf( w ) < 0 ) {
				all.push( w );
			}
		} );
		all.sort( byName );
		var keys = all.map( function ( n, i ) { return { name: n, no: i + 1 }; } );
		if ( keys.length <= ALL_UPTO || ! winners.length ) {
			return { keys: keys, total: keys.length };
		}
		var at    = all.indexOf( winners[ 0 ] );
		var place = 4 + ( nameNumber( winners[ 0 ] ) % ( SAMPLE - 8 ) );
		var start = Math.max( 0, Math.min( all.length - SAMPLE, at - place ) );
		var shown = keys.slice( start, start + SAMPLE );
		winners.slice( 1 ).forEach( function ( w ) {
			if ( ! shown.some( function ( k ) { return k.name === w; } ) ) {
				for ( var j = shown.length - 1; j >= 0; j-- ) {
					if ( winners.indexOf( shown[ j ].name ) < 0 ) {
						shown[ j ] = keys[ all.indexOf( w ) ];
						break;
					}
				}
			}
		} );
		shown.sort( function ( a, b ) { return a.no - b.no; } );
		return { keys: shown, total: keys.length };
	}

	function countLine( view, total ) {
		var c       = view.result && view.result.counts ? view.result.counts : {};
		var people  = +c.people > 0 ? +c.people : total;
		var entries = +c.entries > 0 ? +c.entries : people;
		return thousands( people ) + ( people === 1 ? ' person entered' : ' people entered' ) + ( entries !== people ? ' (' + thousands( entries ) + ' entries)' : '' ) + '.';
	}

	/** The lines of the record that were set aside (Pick another), in words. */
	function asideLines( view ) {
		var lines = view.result && Array.isArray( view.result.lines ) ? view.result.lines : [];
		return lines.filter( function ( l ) {
			return l && String( l.reason || '' ).trim() !== '';
		} ).map( function ( l ) {
			return 'Called first: ' + String( l.name ) + '. Set aside: ' + String( l.reason ).trim() + '. The next one in the drawn order was called.';
		} );
	}

	function calledAt( view, name ) {
		var lines = view.result && Array.isArray( view.result.lines ) ? view.result.lines : [];
		for ( var i = lines.length - 1; i >= 0; i-- ) {
			if ( lines[ i ] && String( lines[ i ].name ) === name && String( lines[ i ].reason || '' ).trim() === '' && lines[ i ].at ) {
				return 'Called ' + String( lines[ i ].at );
			}
		}
		return view.result && view.result.decided ? 'Called ' + String( view.result.decided ) : '';
	}

	/* -------------------------------------------------------- the board */

	/** Draws the stage for a view with a result; nothing is landed yet. */
	function build( box, view ) {
		var winners = winnersOf( view );
		var board   = boardKeys( rankedNames( view ), winners );
		var notes   = notesOf( view );
		var m       = { view: view, winners: winners, plates: [], names: [], keys: [] };

		clear( box );
		var wrap = el( 'div', 'fhe-lobby' );
		m.wrap   = wrap;
		wrap.appendChild( deco( el( 'div', 'fhe-lobby__rays' ) ) );
		wrap.appendChild( deco( el( 'div', 'fhe-lobby__veil' ) ) );

		var head = el( 'div', 'fhe-lobby__head' );
		head.appendChild( el( 'p', 'fhe-lobby__eyebrow', view.contest && view.contest.title ? view.contest.title : 'The lobby board' ) );
		m.title  = head.appendChild( el( 'p', 'fhe-lobby__title', 'The lobby board' ) );
		m.status = head.appendChild( el( 'p', 'fhe-lobby__status', '' ) );
		m.status.setAttribute( 'role', 'status' );
		m.status.setAttribute( 'aria-live', 'polite' );
		wrap.appendChild( head );

		var plates = el( 'ol', 'fhe-lobby__plates' );
		plates.setAttribute( 'data-ht-keepout', '' );
		winners.forEach( function ( w, i ) {
			var plate = el( 'li', 'fhe-lobby__plate is-waiting' );
			[ 'tl', 'tr', 'bl', 'br' ].forEach( function ( c ) {
				plate.appendChild( deco( el( 'span', 'fhe-lobby__corner fhe-lobby__corner--' + c ) ) );
			} );
			plate.appendChild( el( 'span', 'fhe-lobby__plateno', winners.length > 1 ? 'Winner No. ' + ( i + 1 ) : 'The winner' ) );
			var name = plate.appendChild( el( 'span', 'fhe-lobby__name', '' ) );
			var meta = plate.appendChild( el( 'span', 'fhe-lobby__platemeta', 'Waiting for the call' ) );
			plates.appendChild( plate );
			m.plates.push( { li: plate, name: name, meta: meta, landed: false, sent: false } );
		} );
		wrap.appendChild( plates );

		m.aside = wrap.appendChild( el( 'div', 'fhe-lobby__aside' ) );
		m.aside.hidden = true;

		var bw = el( 'div', 'fhe-lobby__boardwrap' );
		var bh = el( 'p', 'fhe-lobby__boardhead' );
		bh.appendChild( el( 'span', 'fhe-lobby__boardtitle', board.keys.length < board.total ? 'Some of the keys on the board' : 'Every entry, a key on the board' ) );
		bh.appendChild( el( 'span', 'fhe-lobby__count', countLine( view, board.total ) ) );
		bw.appendChild( bh );
		var frame = el( 'div', 'fhe-lobby__frame' + ( board.keys.length > WINDOW ? ' is-many' : '' ) );
		m.frame   = frame;
		m.spot    = frame.appendChild( deco( el( 'div', 'fhe-lobby__spot' ) ) );
		var ol    = el( 'ol', 'fhe-lobby__board' );
		ol.setAttribute( 'aria-label', board.keys.length < board.total ? 'Keys around the winner\'s, A to Z' : 'Every entry, A to Z' );
		board.keys.forEach( function ( k ) {
			var li = el( 'li', 'fhe-lobby__key' );
			li.appendChild( deco( el( 'span', 'fhe-lobby__hole' ) ) );
			li.appendChild( el( 'span', 'fhe-lobby__keyno', 'No. ' + thousands( k.no ) ) );
			li.appendChild( el( 'span', 'fhe-lobby__keyname', k.name ) );
			if ( Object.prototype.hasOwnProperty.call( notes, k.name ) ) {
				// Small, under the name, and only on the keys that have one (e.g. "2 tickets").
				li.appendChild( el( 'span', 'fhe-lobby__keynote', notes[ k.name ] ) );
			}
			ol.appendChild( li );
			m.keys.push( { name: k.name, li: li } );
		} );
		frame.appendChild( ol );
		bw.appendChild( frame );
		if ( board.keys.length < board.total ) {
			bw.appendChild( el( 'p', 'fhe-lobby__more', 'and ' + thousands( board.total - board.keys.length ) + ' more keys on the board, A to Z.' ) );
		}
		wrap.appendChild( bw );
		box.appendChild( wrap );
		return m;
	}

	function keyOf( m, name ) {
		for ( var i = 0; i < m.keys.length; i++ ) {
			if ( m.keys[ i ].name === name ) {
				return m.keys[ i ].li;
			}
		}
		return null;
	}

	/** Puts the name on its plate as plain text and marks it landed (no moment). */
	function landPlate( m, i ) {
		var p    = m.plates[ i ];
		var name = m.winners[ i ];
		p.name.textContent = name;
		p.name.removeAttribute( 'aria-label' );
		p.name.setAttribute( 'data-fhe-landed', '' );
		p.li.classList.remove( 'is-waiting' );
		p.li.classList.add( 'is-landed' );
		p.meta.textContent = calledAt( m.view, name );
		var key = keyOf( m, name );
		if ( key ) {
			key.classList.add( 'is-won' );
			key.setAttribute( 'aria-label', name + ', the winner' );
		}
		p.landed = true;
	}

	/** The finished look: every name landed, words for what happened, the board lit up. */
	function settle( m ) {
		for ( var i = 0; i < m.plates.length; i++ ) {
			if ( ! m.plates[ i ].landed ) {
				landPlate( m, i );
			}
			m.plates[ i ].li.classList.remove( 'is-calling', 'is-lit' );
		}
		m.wrap.classList.remove( 'is-dark', 'is-final', 'is-calling', 'is-running' );
		m.wrap.classList.add( 'is-done' );
		m.spot.classList.remove( 'is-on' );
		m.keys.forEach( function ( k ) { k.li.classList.remove( 'is-lit', 'is-chosen' ); } );
		m.title.textContent = m.winners.length > 1 ? 'All ' + m.winners.length + ' winners are called' : 'The winner is called';
		m.status.textContent = ( m.winners.length > 1 ? 'The winners: ' : 'The winner: ' ) + m.winners.join( ', ' ) + '.';
		var aside = asideLines( m.view );
		clear( m.aside );
		aside.forEach( function ( line ) { m.aside.appendChild( el( 'p', 'fhe-lobby__asideline', line ) ); } );
		m.aside.hidden = aside.length === 0;
	}

	function still( box, view ) {
		if ( ! box ) {
			return;
		}
		if ( ! winnersOf( view ).length ) {
			clear( box );
			return;
		}
		settle( build( box, view ) );
	}

	/* -------------------------------------------------------------- play */

	function play( box, view, opts ) {
		opts = opts || {};
		var resolveDone;
		var done    = new Promise( function ( r ) { resolveDone = r; } );
		var timers  = [];
		var frames  = [];
		var stopped = false;
		var landedAll = false;
		var audio   = null;
		var conf    = { canvas: null, ctx: null, parts: [], raf: 0, idle: null };

		if ( ! box || ! winnersOf( view ).length ) {
			if ( box ) {
				clear( box );
			}
			resolveDone();
			return { done: done, skip: function () {}, destroy: function () { if ( box ) { clear( box ); } } };
		}

		var m = build( box, view );

		function wait( ms ) {
			return new Promise( function ( res ) {
				if ( stopped ) {
					return;
				}
				var id = setTimeout( function () {
					timers.splice( timers.indexOf( id ), 1 );
					if ( ! stopped ) {
						res();
					}
				}, ms );
				timers.push( id );
			} );
		}

		function frame( fn ) {
			var id = requestAnimationFrame( function ( t ) {
				frames.splice( frames.indexOf( id ), 1 );
				if ( ! stopped || fn === confettiFrame ) {
					fn( t );
				}
			} );
			frames.push( id );
			return id;
		}

		function stopAll() {
			stopped = true;
			timers.forEach( function ( id ) { clearTimeout( id ); } );
			frames.forEach( function ( id ) { cancelAnimationFrame( id ); } );
			timers = [];
			frames = [];
			conf.parts = [];
			conf.raf   = 0;
			if ( conf.canvas && conf.canvas.parentNode ) {
				conf.canvas.parentNode.removeChild( conf.canvas );
			}
			conf.canvas = null;
			if ( audio && typeof audio.close === 'function' ) {
				try {
					audio.close();
				} catch ( e ) {}
			}
			audio = null;
		}

		/* ---- sound: read opts.sound.on before every sound ---- */

		function sound() {
			if ( ! ( opts.sound && opts.sound.on ) ) {
				return null;
			}
			if ( ! audio ) {
				var AC = window.AudioContext || window.webkitAudioContext;
				if ( ! AC ) {
					return null;
				}
				try {
					audio = new AC();
				} catch ( e ) {
					return null;
				}
			}
			return audio;
		}

		function tone( freq, start, dur, gain, type ) {
			var a = sound();
			if ( ! a ) {
				return;
			}
			try {
				var o = a.createOscillator();
				var v = a.createGain();
				var t = a.currentTime + ( start || 0 );
				o.type = type || 'sine';
				o.frequency.value = freq;
				v.gain.setValueAtTime( 0.0001, t );
				v.gain.exponentialRampToValueAtTime( gain, t + 0.01 );
				v.gain.exponentialRampToValueAtTime( 0.0001, t + dur );
				o.connect( v );
				v.connect( a.destination );
				o.start( t );
				o.stop( t + dur + 0.05 );
			} catch ( e ) {}
		}
		function tick() {
			tone( 2100, 0, 0.04, 0.025, 'triangle' );
		}
		function bell() {
			tone( 1318, 0, 1.8, 0.16 );
			tone( 1976, 0, 1.2, 0.07 );
			tone( 2637, 0, 0.8, 0.04 );
		}
		function fanfare() {
			[ 523, 659, 784, 1046 ].forEach( function ( f, i ) { tone( f, i * 0.12, 0.9, 0.08, 'triangle' ); } );
		}

		/* ---- confetti: one canvas inside the stage, under the plate ---- */

		function burst( plate, big ) {
			if ( ! conf.canvas ) {
				conf.canvas = el( 'canvas', 'fhe-lobby__confetti' );
				deco( conf.canvas );
				conf.canvas.setAttribute( 'data-ht-keepclear', '' );
				m.wrap.appendChild( conf.canvas );
				conf.ctx = conf.canvas.getContext ? conf.canvas.getContext( '2d' ) : null;
			}
			if ( ! conf.ctx ) {
				return;
			}
			var wr  = m.wrap.getBoundingClientRect();
			var pr  = plate.getBoundingClientRect();
			var dpr = Math.min( window.devicePixelRatio || 1, 2 );
			conf.w  = wr.width || 390;
			conf.h  = wr.height || 600;
			conf.canvas.width  = Math.round( conf.w * dpr );
			conf.canvas.height = Math.round( conf.h * dpr );
			if ( conf.ctx.setTransform ) {
				conf.ctx.setTransform( dpr, 0, 0, dpr, 0, 0 );
			}
			var x = ( pr.left - wr.left ) + pr.width / 2;
			var y = ( pr.top - wr.top ) + pr.height / 2;
			var n = Math.round( ( conf.w < 600 ? 70 : 150 ) * ( big ? 1.4 : 1 ) );
			for ( var i = 0; i < n; i++ ) {
				var ang = Math.random() * Math.PI * 2;
				var sp  = 3 + Math.random() * ( big ? 10 : 7 );
				conf.parts.push( {
					x: x + Math.cos( ang ) * pr.width * 0.3, y: y, vx: Math.cos( ang ) * sp, vy: Math.sin( ang ) * sp - 4,
					r: Math.random() * Math.PI, vr: ( Math.random() - 0.5 ) * 0.4,
					w: 4 + Math.random() * 6, h: 2 + Math.random() * 4,
					star: Math.random() < 0.25,
					c: GOLDS[ Math.floor( Math.random() * GOLDS.length ) % GOLDS.length ], life: 0, max: 110 + Math.random() * 80
				} );
			}
			if ( ! conf.raf ) {
				conf.raf = frame( confettiFrame );
			}
		}

		function confettiFrame() {
			var cx = conf.ctx;
			if ( ! cx || ! conf.canvas ) {
				conf.raf = 0;
				return;
			}
			cx.clearRect( 0, 0, conf.w, conf.h );
			conf.parts = conf.parts.filter( function ( p ) { return p.life < p.max; } );
			conf.parts.forEach( function ( p ) {
				p.life++;
				p.vx *= 0.985;
				p.vy  = p.vy * 0.985 + 0.18;
				p.x  += p.vx;
				p.y  += p.vy;
				p.r  += p.vr;
				cx.save();
				cx.globalAlpha = Math.max( 0, 1 - p.life / p.max );
				cx.translate( p.x, p.y );
				cx.rotate( p.r );
				cx.fillStyle = p.c;
				if ( p.star ) {
					cx.beginPath();
					cx.moveTo( 0, -p.w );
					cx.lineTo( p.h * 0.5, 0 );
					cx.lineTo( 0, p.w );
					cx.lineTo( -p.h * 0.5, 0 );
					cx.closePath();
					cx.fill();
				} else {
					cx.fillRect( -p.w / 2, -p.h / 2, p.w, p.h * Math.abs( Math.sin( p.life / 8 + p.r ) ) + 0.6 );
				}
				cx.restore();
			} );
			if ( conf.parts.length && ! stopped ) {
				conf.raf = frame( confettiFrame );
				return;
			}
			cx.clearRect( 0, 0, conf.w, conf.h );
			conf.raf = 0;
			if ( conf.idle ) {
				var go = conf.idle;
				conf.idle = null;
				go();
			}
		}

		/** Resolves once the confetti has fallen (at once when there is none). */
		function confettiDone() {
			if ( ! conf.raf ) {
				return Promise.resolve();
			}
			return new Promise( function ( res ) { conf.idle = res; } );
		}

		/* ---- the light ---- */

		function light( key ) {
			m.keys.forEach( function ( k ) { k.li.classList.remove( 'is-lit' ); } );
			if ( ! key ) {
				m.spot.classList.remove( 'is-on' );
				return;
			}
			key.classList.add( 'is-lit' );
			var fr = m.frame.getBoundingClientRect();
			var kr = key.getBoundingClientRect();
			if ( m.frame.scrollHeight > m.frame.clientHeight + 2 ) { // a long board scrolls inside its frame: keep the lit key in view
				if ( kr.top < fr.top + 8 ) {
					m.frame.scrollTop -= fr.top + 8 - kr.top + kr.height;
				} else if ( kr.bottom > fr.bottom - 8 ) {
					m.frame.scrollTop += kr.bottom - fr.bottom + 8 + kr.height;
				}
				kr = key.getBoundingClientRect();
			}
			m.spot.style.transform = 'translate(' + Math.round( kr.left - fr.left + m.frame.scrollLeft + kr.width / 2 ) + 'px,' + Math.round( kr.top - fr.top + m.frame.scrollTop + kr.height / 2 ) + 'px)';
			m.spot.classList.add( 'is-on' );
		}

		/* ---- a name flips onto its plate ---- */

		function flap( node, name, ms ) {
			var chars = Array.from ? Array.from( name ) : name.split( '' );
			var spans = [];
			clear( node );
			node.setAttribute( 'aria-label', name );
			var row = deco( el( 'span', 'fhe-lobby__flaps' ) );
			chars.forEach( function () {
				var s = el( 'span', 'fhe-lobby__flap', ' ' );
				row.appendChild( s );
				spans.push( s );
			} );
			node.appendChild( row );
			var start = window.performance && performance.now ? performance.now() : Date.now();
			return new Promise( function ( res ) {
				function step( now ) {
					var t = ( now - start ) / ms;
					spans.forEach( function ( s, k ) {
						var settleAt = 0.25 + 0.75 * ( k / Math.max( 1, chars.length - 1 ) );
						if ( t >= settleAt ) {
							if ( ! s.classList.contains( 'is-set' ) ) {
								s.textContent = chars[ k ];
								s.classList.add( 'is-set' );
							}
						} else if ( t > k * 0.02 ) {
							s.textContent = FLAPS.charAt( Math.floor( Math.random() * FLAPS.length ) % FLAPS.length );
						}
					} );
					if ( t < 1 ) {
						frame( step );
					} else {
						res();
					}
				}
				frame( step );
			} );
		}

		/** The moment one name lands: the plate is the card. */
		function announce( i ) {
			var p = m.plates[ i ];
			if ( p.sent ) {
				return;
			}
			p.sent = true;
			window.FHEStage.moment( 'winner', { name: m.winners[ i ], card: p.li, big: i === m.plates.length - 1 } );
		}

		function finish() {
			if ( landedAll ) {
				return;
			}
			landedAll = true;
			stopAll();
			settle( m );
			for ( var i = 0; i < m.plates.length; i++ ) {
				announce( i );
			}
			resolveDone();
		}

		async function call( i ) {
			var last   = i === m.winners.length - 1;
			var name   = m.winners[ i ];
			var target = keyOf( m, name );
			var p      = m.plates[ i ];
			m.wrap.classList.toggle( 'is-final', last && m.winners.length > 1 );
			m.title.textContent  = last ? ( m.winners.length > 1 ? 'Final call' : 'Calling the winner' ) : 'Calling winner No. ' + ( i + 1 ) + ' of ' + m.winners.length;
			m.status.textContent = last ? 'The light runs across the keys and slows…' : 'The light runs across the keys…';

			var free = m.keys.filter( function ( k ) { return k.li !== target && ! k.li.classList.contains( 'is-won' ); } ).map( function ( k ) { return k.li; } );
			var hops = free.length ? ( last ? 28 : 20 ) : 1;
			var prev = null;
			for ( var h = 0; h < hops; h++ ) {
				var pick = target;
				if ( h < hops - 1 || ! target ) {
					pick = free[ Math.floor( Math.random() * free.length ) % free.length ];
					if ( pick === prev && free.length > 1 ) {
						pick = free[ ( free.indexOf( pick ) + 1 ) % free.length ];
					}
				}
				if ( h === hops - 1 && target ) {
					pick = target;
				}
				prev = pick;
				light( pick );
				tick();
				await wait( 50 + ( last ? 540 : 400 ) * Math.pow( h / hops, 2.7 ) );
			}
			if ( target ) {
				target.classList.add( 'is-chosen' );
			}
			m.status.textContent = 'The light stops.';
			await wait( last ? 1100 : 700 );

			if ( target ) {
				target.classList.remove( 'is-chosen' );
			}
			m.wrap.classList.add( 'is-calling' );
			p.li.classList.remove( 'is-waiting' );
			p.li.classList.add( 'is-calling' );
			p.meta.textContent = '';
			m.title.textContent = last && m.winners.length > 1 ? 'Final call' : ( m.winners.length > 1 ? 'Winner No. ' + ( i + 1 ) : 'And the winner is…' );
			if ( target && p.li.animate ) {
				var kr = target.getBoundingClientRect();
				var pr = p.li.getBoundingClientRect();
				var dx = ( kr.left + kr.width / 2 ) - ( pr.left + pr.width / 2 );
				var dy = ( kr.top + kr.height / 2 ) - ( pr.top + pr.height / 2 );
				p.li.animate( [
					{ transform: 'translate(' + Math.round( dx ) + 'px,' + Math.round( dy ) + 'px) scale(.2)', opacity: 0.2 },
					{ transform: 'translate(0,0) scale(1.05)', opacity: 1, offset: 0.75 },
					{ transform: 'none', opacity: 1 }
				], { duration: 800, easing: 'cubic-bezier(.2,.8,.2,1)' } );
			}
			await wait( 600 );
			await flap( p.name, name, last ? 1700 : 1200 );
			if ( stopped ) {
				return;
			}
			landPlate( m, i );
			light( null );
			p.li.classList.add( 'is-lit' );
			announce( i );
			burst( p.li, last );
			bell();
			if ( last ) {
				fanfare();
			}
			m.status.textContent = ( m.winners.length > 1 ? 'Winner No. ' + ( i + 1 ) + ': ' : 'The winner: ' ) + name + '.';
			await wait( last ? 2800 : 2000 );
			p.li.classList.remove( 'is-calling', 'is-lit' );
			m.wrap.classList.remove( 'is-calling' );
			await wait( 500 );
		}

		async function show() {
			m.wrap.classList.add( 'is-running' );
			m.title.textContent  = 'The lobby board';
			m.status.textContent = m.keys.length + ( m.keys.length === 1 ? ' key' : ' keys' ) + ' on the board. The concierge is ready.';
			await wait( 500 );
			m.wrap.classList.add( 'is-dark' );
			m.title.textContent  = 'Lights down in the lobby';
			m.status.textContent = 'The concierge takes the first key…';
			bell();
			await wait( 1400 );
			for ( var i = 0; i < m.winners.length; i++ ) {
				await call( i );
			}
			m.wrap.classList.remove( 'is-dark', 'is-final' );
			await confettiDone();
			finish();
		}

		if ( opts.reduced ) {
			finish();
		} else {
			show().catch( function () {
				finish();
			} );
		}

		return {
			done: done,
			skip: finish,
			destroy: function () {
				stopAll();
				clear( box );
			}
		};
	}

	if ( window.FHEStage ) {
		window.FHEStage.register( ID, { play: play, still: still } );
	}
}() );
