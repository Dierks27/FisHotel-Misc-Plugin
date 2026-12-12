<?php
/**
 * Events takes over from the old "FisHotel Events" plugin only once that
 * plugin is switched off: with the old plugin gone it registers the same
 * REST routes, the same /play/ address (plus /giveaways/), its page under
 * FisHotel Tools, flushes the rewrite rules once by a stored marker, and
 * adopts the old plugin's table and options in place.
 *
 * Run from the plugin root:  php includes/sections/events/tests/takeover-test.php
 */

require_once __DIR__ . '/wp-stubs.php';
require_once FISHOTEL_MISC_PATH . 'includes/sections/events/class-events.php';

use FisHotel\Misc\Sections\Events\Events;
use FisHotel\Misc\Sections\Events\Store;

global $wpdb;

echo "1. The old plugin's table already holds scores\n";
$wpdb->create_scores_table();
$wpdb->insert( 'wp_fhe_scores', array( 'event' => 'fishmas', 'name' => 'ReefDad42', 'score' => 880, 'ip_hash' => str_repeat( 'a', 64 ), 'created' => '2026-12-01 10:00:00' ) );
update_option( 'fhe_closed', array( 'frenzy' => 1 ) );
update_option( 'fhe_wheel_finale', array( 'entries' => array( array( 'name' => 'CoralCathy', 'entries' => 2 ) ), 'result' => null ) );

check( 'the old plugin is not there', false === Events::old_plugin_active() );
$GLOBALS['fh_option_writes'] = array();
$GLOBALS['fh_is_admin']      = true;
Events::boot();
do_action( 'init' );
do_action( 'rest_api_init' );
$GLOBALS['fh_is_admin'] = true;
do_action( 'admin_init' );

$fh_ns = 'fishotel-events/v1/(?P<event>[a-z0-9-]+)';
check( 'the same five REST routes, in the same namespace (and the contest view of events as modules)', array( $fh_ns . '/board', $fh_ns . '/start', $fh_ns . '/submit', $fh_ns . '/wheel', $fh_ns . '/spin', 'fishotel-events/v1/contest/(?P<id>c\\d+)/view' ) === array_keys( $GLOBALS['fh_routes'] ), implode( ', ', array_keys( $GLOBALS['fh_routes'] ) ) );
check( 'board, start, submit and wheel are open to everyone; spin is not', '__return_true' === $GLOBALS['fh_routes'][ $fh_ns . '/board' ]['permission_callback'] && '__return_true' === $GLOBALS['fh_routes'][ $fh_ns . '/submit' ]['permission_callback'] && '__return_true' !== $GLOBALS['fh_routes'][ $fh_ns . '/spin' ]['permission_callback'] );
$GLOBALS['fh_caps'] = array();
check( '… spin asks for manage_options (nobody logged in: refused)', false === call_user_func( $GLOBALS['fh_routes'][ $fh_ns . '/spin' ]['permission_callback'] ) );
$GLOBALS['fh_caps'] = array( 'manage_options' );
check( '… the owner may', true === call_user_func( $GLOBALS['fh_routes'][ $fh_ns . '/spin' ]['permission_callback'] ) );
$GLOBALS['fh_caps'] = array();
check( 'the same play address /play/<slug>/ and the same query var', isset( $GLOBALS['fh_rules']['^play/([a-z0-9-]+)/?$'] ) && 'index.php?fhe_event=$matches[1]' === $GLOBALS['fh_rules']['^play/([a-z0-9-]+)/?$'] );
check( 'the Giveaways addresses /giveaways/ and /giveaways/<record>/', isset( $GLOBALS['fh_rules']['^giveaways/?$'], $GLOBALS['fh_rules']['^giveaways/([a-z0-9-]+)/?$'] ) );
check( 'the query vars are registered', array_intersect( array( 'fhe_event', 'fhe_giveaways' ), apply_filters( 'query_vars', array() ) ) === array( 'fhe_event', 'fhe_giveaways' ) );
check( 'the [fishotel_giveaways] shortcode exists', isset( $GLOBALS['fh_shortcodes']['fishotel_giveaways'] ) );

echo "2. The rewrite rules are flushed once, by a stored marker\n";
check( 'flushed on the first admin load', 1 === $GLOBALS['fh_flushes'] );
check( '… and the marker says so', Events::RULES_VERSION === get_option( Events::RULES_OPTION ) );
do_action( 'admin_init' );
check( 'not again on the next admin load', 1 === $GLOBALS['fh_flushes'] );

echo "3. Adopted in place, nothing created twice\n";
check( 'the table already existed: dbDelta was not run', array() === $GLOBALS['fh_dbdelta'] );
check( 'the same table name', 'wp_fhe_scores' === Store::table() );
check( 'the old score is read (under the old slug fishmas, for frenzy)', 1 === count( Store::standings( 'frenzy', 0 ) ) && 'ReefDad42' === Store::standings( 'frenzy', 0 )[0]['name'] );
check( 'the closed list is the old option, read in place', false === Store::is_open( 'frenzy' ) && true === Store::is_open( 'finale' ) );
check( 'the wheel is the old option, read in place', 'CoralCathy' === Store::wheel( 'finale' )['entries'][0]['name'] );
check( 'none of the old options was rewritten by the takeover', array() === array_values( array_intersect( (array) $GLOBALS['fh_option_writes'], array( 'fhe_closed', 'fhe_wheel_finale', 'fhe_db_version' ) ) ), implode( ',', (array) $GLOBALS['fh_option_writes'] ) );

echo "4. A site without the table gets it, once\n";
$wpdb->pdo->exec( 'DROP TABLE wp_fhe_scores' );
check( 'the table is missing', false === Store::table_exists() );
Store::ensure_table();
check( 'created with the old plugin\'s own definition', 1 === count( $GLOBALS['fh_dbdelta'] ) && false !== strpos( $GLOBALS['fh_dbdelta'][0], 'KEY event_score (event, score)' ) && false !== strpos( $GLOBALS['fh_dbdelta'][0], 'ip_hash char(64)' ) );
Store::ensure_table();
check( 'not again once it is there', 1 === count( $GLOBALS['fh_dbdelta'] ) );

echo "5. How the old plugin is recognised\n";
update_option( 'active_plugins', array( 'fishotel-events/fishotel-events.php' ) );
check( 'its plugin file active (any folder name) counts as the old plugin', true === Events::old_plugin_active() );
update_option( 'active_plugins', array( 'fishotel-events-main/fishotel-events.php' ) );
check( '… under another folder name too', true === Events::old_plugin_active() );
update_option( 'active_plugins', array( 'something-else/fishotel-eventsx.php' ) );
check( 'another plugin does not', false === Events::old_plugin_active() );

echo "6. The page under FisHotel Tools\n";
Events::register_menu();
check( 'one page under FisHotel Tools, for the owner', 1 === count( $GLOBALS['fh_menus'] ) && 'fishotel-misc' === $GLOBALS['fh_menus'][0][0] && Events::MENU_SLUG === $GLOBALS['fh_menus'][0][1] && 'manage_options' === $GLOBALS['fh_menus'][0][2] );
check( 'no page under Tools (the old plugin\'s place)', 0 === count( array_filter( $GLOBALS['fh_menus'], function ( $m ) { return 'tools.php' === $m[0]; } ) ) );

fh_finish();
