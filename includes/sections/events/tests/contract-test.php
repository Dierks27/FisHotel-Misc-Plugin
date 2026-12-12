<?php
/**
 * The contract every module folder keeps (ARCHITECTURE §7), checked over
 * EVERY folder on disk — events/{kinds,styles,themes}/* and the fixtures
 * in tests/fixtures/ — so a new folder is held to it without an edit here:
 *
 *   - every folder on disk is found by the registry and none is skipped
 *     (a folder the registry would skip fails here, by name)
 *   - kinds: the manifest rules (id = folder, the namespace from the id,
 *     a label, shows, ranked_grows, PUBLIC_PROOF_KEYS with 'method');
 *     every field type known; public_proof() of a sample proof keeps only
 *     PUBLIC_PROOF_KEYS; the view of a record holds no by / who / e-mail /
 *     IP; facts() in closed / started hold no truth and no seed; the
 *     record HTML escapes names; forum text names nobody who pressed;
 *     actions are well formed; assets() name files inside the folder
 *   - styles and themes: the manifest rules (the JS side, contract.test.js,
 *     checks their files, behaviour and colours)
 *
 * Run from the plugin root:  php includes/sections/events/tests/contract-test.php
 */

require_once __DIR__ . '/core-fixtures.php';

use FisHotel\Misc\Sections\Events\Core\Clock;
use FisHotel\Misc\Sections\Events\Core\Kind;
use FisHotel\Misc\Sections\Events\Core\Kind_Base;
use FisHotel\Misc\Sections\Events\Core\Record;
use FisHotel\Misc\Sections\Events\Core\Registry;
use FisHotel\Misc\Sections\Events\Core\View;
use FisHotel\Misc\Sections\Events\Events;

fh_core_fixtures();
fh_zone( 'America/Chicago' );

/** Every key at any depth. */
function fh_keys_deep( $a ) {
	$out = array();
	if ( is_array( $a ) ) {
		foreach ( $a as $k => $v ) {
			$out[] = (string) $k;
			$out   = array_merge( $out, fh_keys_deep( $v ) );
		}
	}
	return $out;
}

$fh_bases = array( Events::path(), __DIR__ . '/fixtures/' );
$fh_disk  = array(
	'kinds'  => array(),
	'styles' => array(),
	'themes' => array(),
);
foreach ( $fh_bases as $fh_base ) {
	foreach ( array_keys( $fh_disk ) as $fh_what ) {
		foreach ( (array) glob( $fh_base . $fh_what . '/*', GLOB_ONLYDIR ) as $fh_dir ) {
			$fh_disk[ $fh_what ][ basename( $fh_dir ) ] = $fh_dir . '/';
		}
	}
}

echo "0. Every folder on disk is found, none skipped\n";
$fh_found = array(
	'kinds'  => Registry::kinds(),
	'styles' => Registry::styles(),
	'themes' => Registry::themes(),
);
check( 'nothing skipped', array() === Registry::skipped(), json_encode( Registry::skipped() ) );
foreach ( $fh_disk as $fh_what => $fh_dirs ) {
	foreach ( $fh_dirs as $fh_id => $fh_dir ) {
		check( "$fh_what/$fh_id is found", isset( $fh_found[ $fh_what ][ $fh_id ] ), json_encode( Registry::skipped() ) );
	}
	check( "$fh_what: the registry finds nothing that is not on disk", array() === array_diff( array_keys( $fh_found[ $fh_what ] ), array_keys( $fh_dirs ) ) );
}
check( 'the fixtures are among them (so the checks below really run)', isset( $fh_found['kinds']['fixture'], $fh_found['styles']['fixture'], $fh_found['themes']['fixture'] ) );

$fh_types    = array( 'text', 'number', 'select', 'radio', 'textarea', 'date', 'datetime-local', 'checkbox', 'url', 'hidden' );
$fh_reserved = array( 'todo', 'event', 'contest', 'do', 'payload', 'seen', '_wpnonce', 'action' );
check( 'Registry::FIELD_TYPES is this list (hidden included: a field the page fills, never shown)', $fh_types === Registry::FIELD_TYPES );

/**
 * Whether a list of fields keeps the rules: keyed by a field name (lower
 * case, never one core posts itself), each with a label and a known type,
 * options when it chooses, hidden_until as link text.
 */
function fh_fields_ok( $fields, array $types, array $reserved ) {
	if ( ! is_array( $fields ) ) {
		return false;
	}
	foreach ( $fields as $name => $f ) {
		if ( ! is_string( $name ) || 1 !== preg_match( '/^[a-z][a-z0-9_]*$/', $name ) || in_array( $name, $reserved, true ) || ! is_array( $f ) || ! isset( $f['label'], $f['type'] ) || ! in_array( $f['type'], $types, true ) ) {
			return false;
		}
		if ( in_array( $f['type'], array( 'select', 'radio' ), true ) && ( empty( $f['options'] ) || ! is_array( $f['options'] ) ) ) {
			return false;
		}
		if ( isset( $f['hidden_until'] ) && ( ! is_string( $f['hidden_until'] ) || '' === $f['hidden_until'] ) ) {
			return false;
		}
	}
	return true;
}
check( 'the field rules refuse a field named payload, a list without names and an unknown type', ! fh_fields_ok( array( 'payload' => array( 'label' => 'x', 'type' => 'hidden' ) ), $fh_types, $fh_reserved ) && ! fh_fields_ok( array( array( 'label' => 'x', 'type' => 'text' ) ), $fh_types, $fh_reserved ) && ! fh_fields_ok( array( 'a' => array( 'label' => 'x', 'type' => 'colour' ) ), $fh_types, $fh_reserved ) && fh_fields_ok( array( 'a' => array( 'label' => 'x', 'type' => 'hidden' ) ), $fh_types, $fh_reserved ) );
$fh_c     = array(
	'id'           => 'c9',
	'event'        => 'e9',
	'n'            => 2,
	'title'        => 'Weigh-in',
	'short'        => 'weigh-in',
	'kind'         => '',
	'style'        => 'plain',
	'prize'        => 'A test prize',
	'how_to_enter' => 'Post your guess.',
	'from'         => '2031-01-05',
	'to'           => '2031-01-07',
	'closes_at'    => '2031-01-07 21:00',
	'announce_on'  => '2031-01-08',
	'replaces'     => '',
	'settings'     => array(),
);
$fh_e     = array(
	'id'    => 'e9',
	'title' => 'Winter Fun',
	'short' => 'winter-fun',
	'theme' => 'fishotel',
);
$fh_now   = Clock::at( '2031-01-08 09:00' );
$fh_urls  = array( 'contest' => 'https://shop.test/giveaways/winter-fun/weigh-in/', 'watch' => 'https://shop.test/giveaways/winter-fun/weigh-in/#watch', 'event' => 'https://shop.test/giveaways/winter-fun/', 'check_page' => '' );
$fh_ctx   = new \FisHotel\Misc\Sections\Events\Core\Ctx( $fh_now, 'Secret Presser', function ( $a, $b ) { return $a; } );
$fh_secret_seed  = 'SEED-NEVER-SHOWN-7Q';
$fh_secret_truth = 987654321;

foreach ( $fh_found['kinds'] as $fh_id => $fh_k ) {
	echo "1. kinds/$fh_id\n";
	$fh_ns = implode( '_', array_map( 'ucfirst', explode( '-', $fh_id ) ) );
	check( 'the folder name is a lower-case id', 1 === preg_match( '/^[a-z][a-z0-9-]*$/', $fh_id ) );
	check( 'the class is Kinds\\' . $fh_ns . '\\Kind, extending Kind_Base', 'FisHotel\\Misc\\Sections\\Events\\Kinds\\' . $fh_ns . '\\Kind' === get_class( $fh_k ) && $fh_k instanceof Kind_Base && $fh_k instanceof Kind );
	check( 'id() is the folder name', $fh_id === $fh_k->id() );
	check( 'a label in words', is_string( $fh_k->label() ) && '' !== trim( $fh_k->label() ) );
	check( 'shows is names, guesses or scores', in_array( $fh_k->shows(), array( 'names', 'guesses', 'scores' ), true ) );
	check( 'ranked_grows() is a bool', is_bool( $fh_k->ranked_grows() ) );
	$fh_keys = constant( get_class( $fh_k ) . '::PUBLIC_PROOF_KEYS' );
	check( 'PUBLIC_PROOF_KEYS: strings, with method, without by / who / e-mail / IP', is_array( $fh_keys ) && in_array( 'method', $fh_keys, true ) && array() === array_filter( $fh_keys, function ( $k ) { return ! is_string( $k ) || in_array( $k, array( 'by', 'who', 'set_aside_by', 'ip', 'ip_hash', 'email' ), true ); } ) );
	check( 'every field: a known type, a label, options when it chooses, a name core does not use', fh_fields_ok( $fh_k->fields(), $fh_types, $fh_reserved ), json_encode( $fh_k->fields() ) );
	$fh_clean = $fh_k->clean( array(), array(), false );
	check( 'clean() answers settings and errors', is_array( $fh_clean ) && array_key_exists( 'settings', $fh_clean ) && array_key_exists( 'errors', $fh_clean ) && is_array( $fh_clean['settings'] ) && is_array( $fh_clean['errors'] ) );
	$fh_read = $fh_k->read_entries( "Line one\nLine two", array() );
	check( 'read_entries() answers rows and problems', is_array( $fh_read ) && isset( $fh_read['rows'], $fh_read['problems'] ) && is_array( $fh_read['rows'] ) && is_array( $fh_read['problems'] ) );
	check( 'entries_help() is text', is_string( $fh_k->entries_help() ) );
	$fh_sample = array_fill_keys( $fh_keys, 'public-value' );
	$fh_sample = array_merge( $fh_sample, array( 'by' => 'x', 'who' => 'x', 'ip_hash' => 'x', 'email' => 'a@b.c', 'not_listed_key' => 'x', 'tickets' => array( 'x' ), 'order' => array( 'x' ) ) );
	$fh_pp     = $fh_k->public_proof( $fh_sample );
	check( 'public_proof() of a sample proof keeps only PUBLIC_PROOF_KEYS', is_array( $fh_pp ) && array() === array_diff( array_keys( $fh_pp ), $fh_keys ), json_encode( $fh_pp ) );
	$fh_c['kind'] = $fh_id;

	$fh_states = array(
		'open'    => array( 'input' => array( 'truth' => $fh_secret_truth, 'entries_text' => 'Hidden Entrant' ), 'commit' => null, 'record' => null, 'phase' => 'open' ),
		'closed'  => array( 'input' => array( 'truth' => $fh_secret_truth, 'entries_text' => 'Hidden Entrant', 'data' => array( 'truth' => $fh_secret_truth ) ), 'commit' => null, 'record' => null, 'phase' => 'closed' ),
		'started' => array( 'input' => array( 'entries_text' => 'Hidden Entrant' ), 'commit' => array( 'seed' => $fh_secret_seed, 'entries_text' => 'Hidden Entrant', 'who' => 'Secret Presser' ), 'record' => null, 'phase' => 'started' ),
	);
	foreach ( $fh_states as $fh_ph => $fh_st ) {
		$fh_facts = $fh_k->facts( $fh_c, $fh_st, $fh_ph );
		check( "facts() in $fh_ph: plain sentences, no truth, no seed", is_array( $fh_facts ) && array() === array_filter( $fh_facts, function ( $f ) { return ! is_string( $f ); } ) && false === strpos( json_encode( $fh_facts ), (string) $fh_secret_truth ) && false === strpos( json_encode( $fh_facts ), $fh_secret_seed ), json_encode( $fh_facts ) );
		$fh_v = View::build( $fh_c, $fh_e, $fh_st, $fh_now );
		check( "the view in $fh_ph: no result, no truth, no seed, no entry list", null === $fh_v['result'] && false === strpos( json_encode( $fh_v ), (string) $fh_secret_truth ) && false === strpos( json_encode( $fh_v ), $fh_secret_seed ) && false === strpos( json_encode( $fh_v ), 'Hidden Entrant' ) );
		$fh_acts = $fh_k->actions( $fh_c, $fh_st, $fh_ctx );
		$fh_ok   = is_array( $fh_acts );
		foreach ( (array) $fh_acts as $fh_a ) {
			$fh_ok = $fh_ok && is_array( $fh_a ) && isset( $fh_a['do'], $fh_a['label'] ) && 1 === preg_match( '/^[a-z][a-z0-9_]*$/', $fh_a['do'] ) && '' !== trim( (string) $fh_a['label'] )
				&& fh_fields_ok( $fh_a['fields'] ?? array(), $fh_types, $fh_reserved );
		}
		check( "actions() in $fh_ph: each has do and label; its fields keyed by name, with the rules of fields() (no payload: core posts that)", $fh_ok, json_encode( $fh_acts ) );
	}

	$fh_rec = Record::make( 'c9', $fh_id, array( '<b>BoldBo</b>', 'SumpThing', 'person@example.test' ), array_merge( $fh_sample, array( 'method' => 'contract' ) ), array( 'people' => 3, 'entries' => 3 ), '2031-01-08T15:00:00Z', 'Secret Presser <owner@shop.test>' );
	$fh_rec = Record::set_aside( $fh_rec, 'Did not answer', '2031-01-09T15:00:00Z', 'Secret Presser', $fh_k->ranked_grows() ? 'SumpThing' : null )['record'];
	$fh_dec = array( 'input' => array(), 'commit' => array( 'seed' => $fh_secret_seed, 'who' => 'Secret Presser' ), 'record' => $fh_rec, 'phase' => 'decided' );
	$fh_v   = View::build( $fh_c, $fh_e, $fh_dec, $fh_now );
	$fh_ok  = is_array( $fh_k->actions( $fh_c, $fh_dec, $fh_ctx ) );
	foreach ( (array) $fh_k->actions( $fh_c, $fh_dec, $fh_ctx ) as $fh_a ) {
		$fh_ok = $fh_ok && is_array( $fh_a ) && isset( $fh_a['do'], $fh_a['label'] ) && fh_fields_ok( $fh_a['fields'] ?? array(), $fh_types, $fh_reserved );
	}
	check( 'actions() in decided: well formed too', $fh_ok );
	$fh_deep = fh_keys_deep( $fh_v );
	check( 'the view of a record: no by / who / set_aside_by / ip / ip_hash / email key at any depth', array() === array_intersect( array( 'by', 'who', 'set_aside_by', 'ip', 'ip_hash', 'email' ), $fh_deep ) );
	check( '… nobody who pressed, no owner e-mail', false === strpos( json_encode( $fh_v ), 'Secret Presser' ) && false === strpos( json_encode( $fh_v ), 'owner@shop.test' ) );
	check( '… proof keys within PUBLIC_PROOF_KEYS', array() === array_diff( array_keys( (array) $fh_v['result']['proof'] ), $fh_keys ) );
	check( '… the label is the kind\'s one honest line', is_string( $fh_v['result']['label'] ) && '' !== trim( $fh_v['result']['label'] ) );
	$fh_html = $fh_k->record_html( $fh_c, $fh_v );
	check( 'record_html(): names escaped once, never as markup', is_string( $fh_html ) && false === strpos( $fh_html, '<b>BoldBo' ) && false === strpos( $fh_html, '&amp;lt;b' ) && false === strpos( $fh_html, 'Secret Presser' ) );
	foreach ( array( 'opening', 'result' ) as $fh_when ) {
		$fh_t = $fh_k->forum_text( $fh_c, 'opening' === $fh_when ? View::build( $fh_c, $fh_e, $fh_states['open'], Clock::at( '2031-01-06 10:00' ) ) : $fh_v, $fh_urls, $fh_when );
		check( "forum_text( $fh_when ): plain text with the page link, nobody who pressed, no seed before a record", is_string( $fh_t ) && false !== strpos( $fh_t, 'https://shop.test/giveaways/winter-fun/' ) && false === strpos( $fh_t, 'Secret Presser' ) && false === strpos( $fh_t, 'owner@shop.test' ) && ( 'result' === $fh_when || false === strpos( $fh_t, $fh_secret_seed ) ) && false === strpos( $fh_t, '&lt;' ) );
	}
	$fh_as = $fh_k->assets();
	$fh_ok = is_array( $fh_as ) && array() === array_diff( array_keys( $fh_as ), array( 'admin', 'public', 'deps' ) );
	foreach ( array( 'admin', 'public' ) as $fh_side ) {
		foreach ( (array) ( $fh_as[ $fh_side ] ?? array() ) as $fh_file ) {
			$fh_ok = $fh_ok && is_string( $fh_file ) && false === strpos( $fh_file, '..' ) && '.js' === substr( $fh_file, -3 ) && is_file( $fh_disk['kinds'][ $fh_id ] . $fh_file );
		}
	}
	check( 'assets(): admin / public / deps only, files inside the folder', $fh_ok, json_encode( $fh_as ) );
	check( 'a README in the folder', is_file( $fh_disk['kinds'][ $fh_id ] . 'README.md' ) );
}

foreach ( $fh_found['styles'] as $fh_id => $fh_s ) {
	echo "2. styles/$fh_id (manifest; the JS side checks the rest)\n";
	check( 'id = folder, a label, fits within names / guesses / scores, js inside the folder', $fh_id === $fh_s['id'] && '' !== $fh_s['label'] && array() === array_diff( $fh_s['fits'], array( 'names', 'guesses', 'scores' ) ) && is_file( $fh_s['dir'] . $fh_s['js'] ) && ( '' === $fh_s['css'] || is_file( $fh_s['dir'] . $fh_s['css'] ) ) );
	check( 'a README in the folder', is_file( $fh_s['dir'] . 'README.md' ) );
}
foreach ( $fh_found['themes'] as $fh_id => $fh_t ) {
	echo "3. themes/$fh_id (manifest; the JS side checks the colours)\n";
	check( 'places are core\'s', array() === array_diff( array_keys( $fh_t['places'] ), Registry::PLACES ) );
	check( 'a theme.css and a README', is_file( $fh_t['dir'] . 'theme.css' ) && is_file( $fh_t['dir'] . 'README.md' ) );
}

echo "4. The base class's defaults hold for a kind that keeps them\n";
check( 'Kind_Base::PUBLIC_PROOF_KEYS is only method', array( 'method' ) === Kind_Base::PUBLIC_PROOF_KEYS );

fh_finish();
