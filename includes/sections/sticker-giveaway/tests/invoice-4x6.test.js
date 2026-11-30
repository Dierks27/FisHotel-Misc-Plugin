/**
 * The 4x6 invoice's buttons → straight to the Print Watcher's folder
 * (js/invoice-4x6.js), without a browser: which links are print links,
 * which file names may go in the folder, and send() — the click's work —
 * against stand-ins for Batch Manager's Print Watcher script (the folder
 * kept from Ship Day, its permission, writeWhole()) and for the server's
 * answer. Also the orders list's request (bulk action).
 *
 * Every order number here is invented.
 *
 * Run from the plugin root:  node includes/sections/sticker-giveaway/tests/invoice-4x6.test.js
 */
'use strict';

var path = require( 'path' );
var api  = require( path.join( __dirname, '..', 'js', 'invoice-4x6.js' ) );

var checks   = 0;
var failures = 0;
function check( label, ok, detail ) {
	checks++;
	if ( ok ) {
		console.log( '  ok   ' + label );
		return;
	}
	failures++;
	console.log( '  FAIL ' + label + ( detail ? '\n       ' + detail : '' ) );
}

var BASE = 'https://shop.example.test/wp-admin/post.php?post=41234&action=edit';
var LINK = 'https://shop.example.test/wp-admin/admin-post.php?action=fishotel_sticker_invoice&orders=41234&_wpnonce=abc123';

/** A stand-in for Batch's FisHotelPrintWatcher: a folder, its permission, the files written. */
function watcher( opts ) {
	opts = opts || {};
	var log = { asked: [], written: [] };
	var dir = opts.noFolder ? null : { name: 'FisHotel-PrintQueue' };
	return {
		log: log,
		supported: function () { return opts.unsupported ? false : true; },
		handleStore: function () {
			return { get: function () { return Promise.resolve( dir ); } };
		},
		permission: function ( d, ask ) {
			log.asked.push( ask );
			return Promise.resolve( opts.permission || 'granted' );
		},
		writeWhole: function ( d, name, bytes ) {
			if ( opts.writeError ) {
				var e = new Error( 'no' );
				e.name = opts.writeError;
				return Promise.reject( e );
			}
			log.written.push( { dir: d, name: name, size: bytes.length } );
			return Promise.resolve( 'renamed' );
		}
	};
}

/** A stand-in for fetch(): the server's answer. */
function server( answer ) {
	var log = [];
	var fn  = function ( url, init ) {
		log.push( { url: url, init: init } );
		if ( answer.throws ) {
			return Promise.reject( new TypeError( 'Failed to fetch' ) );
		}
		var headers = answer.headers || {};
		return Promise.resolve( {
			ok: answer.status ? answer.status < 400 : true,
			url: answer.url || url,
			headers: { get: function ( k ) { return headers[ k ] || null; } },
			arrayBuffer: function () { return Promise.resolve( new Uint8Array( answer.size || 5 ).buffer ); }
		} );
	};
	fn.log = log;
	return fn;
}

var PDF = { headers: { 'Content-Type': 'application/pdf', 'Content-Disposition': 'attachment; filename="RX106HD_sticker_41234.pdf"' }, size: 2048 };

( async function () {
	console.log( '1. Which links print' );
	check( 'a print link of one order, or several', api.isPrintUrl( LINK, BASE ) && api.isPrintUrl( '/wp-admin/admin-post.php?action=fishotel_sticker_invoice&orders=41001,41234&_wpnonce=x', BASE ) );
	check( 'another admin-post action, another page, no orders, nonsense orders: not a print link', ! api.isPrintUrl( LINK.replace( 'fishotel_sticker_invoice', 'fst_letter_label' ), BASE ) && ! api.isPrintUrl( LINK.replace( 'admin-post.php', 'admin.php' ), BASE ) && ! api.isPrintUrl( 'https://shop.example.test/wp-admin/admin-post.php?action=fishotel_sticker_invoice', BASE ) && ! api.isPrintUrl( LINK.replace( 'orders=41234', 'orders=41234%3Bx' ), BASE ) && ! api.isPrintUrl( 'http://[bad', BASE ) );

	console.log( '2. Which files may go in the Print Watcher\'s folder' );
	check( 'the server\'s name, quoted or not', 'RX106HD_sticker_41234.pdf' === api.fileNameOf( 'attachment; filename="RX106HD_sticker_41234.pdf"' ) && 'RX106HD_sticker_41001-41234.pdf' === api.fileNameOf( 'attachment; filename=RX106HD_sticker_41001-41234.pdf' ) );
	check( 'nothing else (another printer, a path, another kind of file, none)', '' === api.fileNameOf( 'attachment; filename="BROTHER_sticker_1.pdf"' ) && '' === api.fileNameOf( 'attachment; filename="../RX106HD_sticker_1.pdf"' ) && '' === api.fileNameOf( 'attachment; filename="RX106HD_sticker_1.exe"' ) && '' === api.fileNameOf( null ) );

	console.log( '3. A click with the folder chosen on Ship Day' );
	var pw  = watcher();
	var get = server( PDF );
	var r   = await api.send( { pw: pw, win: {}, fetch: get }, { url: LINK }, true );
	check( 'the file is fetched from the print link and written into the folder under the server\'s name, whole', 'sent' === r.result && 'RX106HD_sticker_41234.pdf' === r.name && 1 === get.log.length && LINK === get.log[0].url && 1 === pw.log.written.length && 'RX106HD_sticker_41234.pdf' === pw.log.written[0].name && 2048 === pw.log.written[0].size && 'FisHotel-PrintQueue' === pw.log.written[0].dir.name );
	check( '... a click may let the browser ask for the folder\'s permission', true === pw.log.asked[0] );
	pw = watcher( { writeError: 'FileThereError' } );
	r  = await api.send( { pw: pw, win: {}, fetch: server( PDF ) }, { url: LINK }, true );
	check( 'the same file still waiting in the folder: not sent again (no double print)', 'there' === r.result && 'RX106HD_sticker_41234.pdf' === r.name );
	pw = watcher( { writeError: 'NotAllowedError' } );
	r  = await api.send( { pw: pw, win: {}, fetch: server( PDF ) }, { url: LINK }, true );
	check( 'the folder cannot be written: the file comes back to be downloaded instead', 'unwritten' === r.result && 2048 === r.bytes.length && 'RX106HD_sticker_41234.pdf' === r.name );

	console.log( '4. When the server answers with no file' );
	r = await api.send( { pw: watcher(), win: {}, fetch: server( { status: 403, headers: { 'Content-Type': 'text/html' } } ) }, { url: LINK }, true );
	check( 'a refusal (the plain-words page): shown, nothing written', 'page' === r.result && LINK === r.url );
	r = await api.send( { pw: watcher(), win: {}, fetch: server( { url: 'https://shop.example.test/wp-admin/edit.php?post_type=shop_order&fh_sticker_4x6_many=60', headers: { 'Content-Type': 'text/html' } } ) }, { url: LINK }, true );
	check( 'too many orders (the list again, with its message): that page is shown', 'page' === r.result && /fh_sticker_4x6_many=60/.test( r.url ) );
	pw = watcher();
	r  = await api.send( { pw: pw, win: {}, fetch: server( { headers: { 'Content-Type': 'application/pdf', 'Content-Disposition': 'attachment; filename="other.pdf"' } } ) }, { url: LINK }, true );
	check( 'a PDF under another name is never put in the folder', 'page' === r.result && 0 === pw.log.written.length );
	r = await api.send( { pw: watcher(), win: {}, fetch: server( { throws: true } ) }, { url: LINK }, true );
	check( 'no connection: the usual way (the download)', 'nofolder' === r.result );

	console.log( '5. When this browser cannot put it in the folder: the usual download' );
	get = server( PDF );
	check( 'no Print Watcher script on the site (no Batch Manager 10.36+)', 'nofolder' === ( await api.send( { pw: null, win: {}, fetch: get }, { url: LINK }, true ) ).result && 0 === get.log.length && false === api.canSend( null, {} ) );
	check( 'a browser that cannot be given a folder (a phone)', 'nofolder' === ( await api.send( { pw: watcher( { unsupported: true } ), win: {}, fetch: get }, { url: LINK }, true ) ).result && 0 === get.log.length );
	check( 'no folder chosen on Ship Day in this browser', 'nofolder' === ( await api.send( { pw: watcher( { noFolder: true } ), win: {}, fetch: get }, { url: LINK }, true ) ).result && 0 === get.log.length );
	pw = watcher( { permission: 'prompt' } );
	r  = await api.send( { pw: pw, win: {}, fetch: get }, { url: LINK }, false );
	check( 'no permission, and no click to ask with (the notice after a save): nothing asked, nothing fetched', 'nofolder' === r.result && false === pw.log.asked[0] && 0 === get.log.length );
	check( 'permission refused', 'nofolder' === ( await api.send( { pw: watcher( { permission: 'denied' } ), win: {}, fetch: get }, { url: LINK }, true ) ).result );

	console.log( '6. The orders list\'s bulk action' );
	var fields = [ [ 'post_type', 'shop_order' ], [ '_wpnonce', 'n1' ], [ 'action', 'fishotel_sticker_invoice' ], [ 'post[]', '41001' ], [ 'post[]', '41234' ], [ 'action2', '-1' ] ];
	var req    = api.formRequest( fields, 'get', 'https://shop.example.test/wp-admin/edit.php?post_type=shop_order&paged=2' );
	check( 'a GET list (legacy, HPOS): the same address the browser would go to, its fields in the query', 'https://shop.example.test/wp-admin/edit.php?post_type=shop_order&_wpnonce=n1&action=fishotel_sticker_invoice&post%5B%5D=41001&post%5B%5D=41234&action2=-1' === req.url && 'same-origin' === req.init.credentials );
	req = api.formRequest( fields, 'POST', 'https://shop.example.test/wp-admin/admin.php', function ( list ) { return { made: list.length }; } );
	check( 'a POST list: the fields in the body', 'POST' === req.init.method && 6 === req.init.body.made && 'https://shop.example.test/wp-admin/admin.php' === req.url );

	function form( action, action2, ticked ) {
		return {
			querySelector: function ( sel ) {
				if ( 'select[name="action"]' === sel ) {
					return { value: action };
				}
				if ( 'select[name="action2"]' === sel ) {
					return { value: action2 };
				}
				return ticked ? {} : null;
			}
		};
	}
	check( 'the top Apply with "Print 4x6 invoice" and orders ticked: ours', null !== api.bulkPick( form( api.ACTION, '-1', true ), { id: 'doaction' } ) );
	check( 'the bottom Apply (a phone) with it chosen in the bottom menu: ours', null !== api.bulkPick( form( '-1', api.ACTION, true ), { id: 'doaction2' } ) );
	check( 'another bulk action, nothing ticked, the filter button, no button: left to WordPress', null === api.bulkPick( form( 'mark_completed', '-1', true ), { id: 'doaction' } ) && null === api.bulkPick( form( api.ACTION, '-1', false ), { id: 'doaction' } ) && null === api.bulkPick( form( api.ACTION, '-1', true ), { id: 'post-query-submit' } ) && null === api.bulkPick( form( api.ACTION, '-1', true ), null ) );

	console.log( '7. Words the owner reads' );
	check( 'sent, already waiting, downloaded (and why), could not write', /Print Watcher/.test( api.WORDS.sent( 'RX106HD_sticker_41234.pdf' ) ) && /not sent again/.test( api.WORDS.there( 'x' ) ) && /Downloads folder/.test( api.WORDS.download ) && /Ship Day/.test( api.WORDS.download ) && /downloaded instead/.test( api.WORDS.unwritten( 'x' ) ) );

	console.log( '\n' + ( failures ? failures + ' of ' + checks + ' checks FAILED' : 'All ' + checks + ' checks passed' ) );
	process.exit( failures ? 1 : 0 );
}() ).catch( function ( e ) {
	console.log( 'FAIL ' + ( e && e.stack ? e.stack : e ) );
	process.exit( 1 );
} );
