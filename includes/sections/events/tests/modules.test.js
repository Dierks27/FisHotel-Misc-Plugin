/**
 * The module runner (node): every events/{kinds,styles,themes}/<id>/tests/
 * *.test.js runs as its own node process, and any exit code but 0 fails
 * this test, so a new folder's tests run in CI with no edit anywhere.
 *
 * It first proves itself: run on a planted folder (FHE_MODULES_BASE), a
 * failing test makes it fail and a passing one does not.
 *
 * Run from the plugin root:  node includes/sections/events/tests/modules.test.js
 */
'use strict';

var fs    = require( 'fs' );
var os    = require( 'os' );
var path  = require( 'path' );
var child = require( 'child_process' );

var given = process.env.FHE_MODULES_BASE || '';
var self  = given === '';
var base  = self ? path.join( __dirname, '..' ) : given;
var fail  = 0;
var runs  = 0;

function run( file, env ) {
	var r = child.spawnSync( process.execPath, [ file ], { env: Object.assign( {}, process.env, env || {} ), encoding: 'utf8' } );
	return { code: r.status === null ? 1 : r.status, out: ( r.stdout || '' ) + ( r.stderr || '' ) };
}

if ( self ) {
	console.log( '0. The runner catches a failing folder test' );
	var tmp = fs.mkdtempSync( path.join( os.tmpdir(), 'fhe-modules-' ) );
	var dir = path.join( tmp, 'styles', 'planted', 'tests' );
	fs.mkdirSync( dir, { recursive: true } );
	fs.writeFileSync( path.join( dir, 'good.test.js' ), 'console.log( "fine" );\n' );
	var good = run( __filename, { FHE_MODULES_BASE: tmp } );
	fs.writeFileSync( path.join( dir, 'bad.test.js' ), 'process.exit( 1 );\n' );
	var bad = run( __filename, { FHE_MODULES_BASE: tmp } );
	fs.rmSync( tmp, { recursive: true, force: true } );
	var ok1 = good.code === 0 && good.out.indexOf( path.join( 'styles', 'planted', 'tests', 'good.test.js' ) ) >= 0;
	console.log( ( ok1 ? '  ok   ' : '  FAIL ' ) + 'a passing planted test: the runner passes' );
	var ok2 = bad.code === 1 && bad.out.indexOf( 'FAIL ' + path.join( 'styles', 'planted', 'tests', 'bad.test.js' ) ) >= 0;
	console.log( ( ok2 ? '  ok   ' : '  FAIL ' ) + 'a failing planted test: the runner fails and names it' );
	fail += ( ok1 ? 0 : 1 ) + ( ok2 ? 0 : 1 );
	console.log( "1. Every module folder's node tests" );
}

var files = [];
[ 'kinds', 'styles', 'themes' ].forEach( function ( what ) {
	var d = path.join( base, what );
	if ( ! fs.existsSync( d ) ) {
		return;
	}
	fs.readdirSync( d ).sort().forEach( function ( id ) {
		var t = path.join( d, id, 'tests' );
		if ( ! fs.existsSync( t ) || ! fs.statSync( t ).isDirectory() ) {
			return;
		}
		fs.readdirSync( t ).sort().forEach( function ( name ) {
			if ( /\.test\.js$/.test( name ) ) {
				files.push( path.join( t, name ) );
			}
		} );
	} );
} );
files.forEach( function ( file ) {
	runs++;
	var rel = path.relative( base, file );
	var r   = run( file );
	if ( r.code === 0 ) {
		console.log( '  ok   ' + rel );
		return;
	}
	fail++;
	console.log( '  FAIL ' + rel + ' (exit ' + r.code + ')\n' + r.out.replace( /^/gm, '       ' ) );
} );
if ( ! runs ) {
	console.log( '  (no module folder has node tests yet)' );
}
console.log( '\n' + ( fail ? fail + ' FAILED' : 'All passed (' + runs + ' folder test files)' ) );
process.exit( fail ? 1 : 0 );
