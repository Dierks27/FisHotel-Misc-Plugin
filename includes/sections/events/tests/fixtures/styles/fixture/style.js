/**
 * The fixture style (tests only): a short shuffle of at most twelve name
 * rows that uses Math.random for its look only, then lands on
 * view.result.winners. It proves the style contract: { done, skip, destroy },
 * text only, at most 200 name elements, the landed names marked
 * data-fhe-landed, a 'winner' moment for each landed name.
 */
( function () {
	'use strict';

	function clear( root ) {
		while ( root.firstChild ) {
			root.removeChild( root.firstChild );
		}
	}

	function land( root, view ) {
		clear( root );
		var winners = view.result.winners;
		var cards   = [];
		for ( var i = 0; i < winners.length; i++ ) {
			var card = document.createElement( 'p' );
			card.className = 'fhe-fixture__winner';
			card.setAttribute( 'data-fhe-landed', '' );
			card.textContent = winners[ i ];
			root.appendChild( card );
			cards.push( card );
		}
		return cards;
	}

	function still( root, view ) {
		land( root, view );
	}

	function play( root, view, opts ) {
		var timer   = null;
		var steps   = 0;
		var settled = false;
		var resolveDone;
		var done = new Promise( function ( r ) { resolveDone = r; } );
		var ranked = view.result.ranked;
		var rows   = [];

		function finish() {
			if ( settled ) {
				return;
			}
			settled = true;
			if ( timer ) {
				clearTimeout( timer );
			}
			var cards = land( root, view );
			for ( var i = 0; i < cards.length; i++ ) {
				window.FHEStage.moment( 'winner', { name: view.result.winners[ i ], card: cards[ i ], big: i === cards.length - 1 } );
			}
			resolveDone();
		}

		if ( opts && opts.reduced ) {
			finish();
			return { done: done, skip: finish, destroy: finish };
		}
		clear( root );
		for ( var i = 0; i < Math.min( 12, ranked.length ); i++ ) {
			var row = document.createElement( 'p' );
			row.className = 'fhe-fixture__row';
			root.appendChild( row );
			rows.push( row );
		}
		function tick() {
			for ( var j = 0; j < rows.length; j++ ) {
				rows[ j ].textContent = ranked[ Math.floor( Math.random() * ranked.length ) % ranked.length ].name;
			}
			steps++;
			if ( steps >= 10 ) {
				finish();
				return;
			}
			timer = setTimeout( tick, 150 );
		}
		tick();
		return {
			done: done,
			skip: finish,
			destroy: function () {
				finish();
				clear( root );
			}
		};
	}

	window.FHEStage.register( 'fixture', { play: play, still: still } );
}() );
