<?php
/**
 * A little more WordPress for the public-facts and Coming Soon moment
 * tests, on top of wp-stubs.php: post meta that fires added / updated /
 * deleted_post_meta, a cron list (single and recurring events), post
 * types and titles, the request kind (wp-admin, AJAX, cron, logged in),
 * has_action / did_action, the product-cache calls (counted), the
 * queried object, get_posts over the meta, and a $wpdb that throws on
 * any query (so a test can prove a read runs none).
 *
 * Helper, not a test: exits cleanly when run directly.
 *
 * @package FisHotel\Misc\Sections\Clean_Room
 */

if ( ! empty( $_SERVER['SCRIPT_FILENAME'] ) && realpath( $_SERVER['SCRIPT_FILENAME'] ) === __FILE__ ) {
	exit( 0 );
}

$GLOBALS['fh_meta']       = array(); // post id => key => value.
$GLOBALS['fh_cron']       = array(); // list of { hook, ts, args, recurrence }.
$GLOBALS['fh_post_types'] = array(); // post id => type.
$GLOBALS['fh_titles']     = array(); // post id => title.
$GLOBALS['fh_request']    = array(
	'admin'     => true,
	'ajax'      => false,
	'cron'      => false,
	'logged_in' => true,
	'singular'  => false,
	'queried'   => 0,
);
$GLOBALS['fh_purged']     = array( 'transients' => array(), 'breeze' => 0, 'varnish' => 0 );

function get_post_meta( $post_id, $key = '', $single = false ) {
	$value = $GLOBALS['fh_meta'][ (int) $post_id ][ $key ] ?? '';
	return $single ? $value : ( '' === $value ? array() : array( $value ) );
}

function update_post_meta( $post_id, $key, $value ) {
	$had = isset( $GLOBALS['fh_meta'][ (int) $post_id ][ $key ] );
	if ( $had && (string) $GLOBALS['fh_meta'][ (int) $post_id ][ $key ] === (string) $value ) {
		return false; // As WordPress: an unchanged value fires nothing.
	}
	$GLOBALS['fh_meta'][ (int) $post_id ][ $key ] = $value;
	do_action( $had ? 'updated_post_meta' : 'added_post_meta', 1, (int) $post_id, $key, $value );
	return true;
}

function delete_post_meta( $post_id, $key, $value = '' ) {
	if ( ! isset( $GLOBALS['fh_meta'][ (int) $post_id ][ $key ] ) ) {
		return false;
	}
	unset( $GLOBALS['fh_meta'][ (int) $post_id ][ $key ] );
	do_action( 'deleted_post_meta', array( 1 ), (int) $post_id, $key, $value );
	return true;
}

function wp_schedule_single_event( $ts, $hook, $args = array() ) {
	$GLOBALS['fh_cron'][] = array( 'hook' => $hook, 'ts' => (int) $ts, 'args' => array_values( (array) $args ), 'recurrence' => false );
	return true;
}

function wp_schedule_event( $ts, $recurrence, $hook, $args = array() ) {
	$GLOBALS['fh_cron'][] = array( 'hook' => $hook, 'ts' => (int) $ts, 'args' => array_values( (array) $args ), 'recurrence' => $recurrence );
	return true;
}

function fh_cron_find( $hook, $args = null ) {
	$out = array();
	foreach ( $GLOBALS['fh_cron'] as $event ) {
		if ( $event['hook'] === $hook && ( null === $args || $event['args'] === array_values( (array) $args ) ) ) {
			$out[] = $event;
		}
	}
	return $out;
}

if ( ! function_exists( 'wp_next_scheduled' ) ) {
	function wp_next_scheduled( $hook, $args = array() ) {
		$found = fh_cron_find( $hook, $args );
		return $found ? $found[0]['ts'] : false;
	}
}

function wp_clear_scheduled_hook( $hook, $args = array() ) {
	$GLOBALS['fh_cron'] = array_values(
		array_filter(
			$GLOBALS['fh_cron'],
			static function ( $event ) use ( $hook, $args ) {
				return ! ( $event['hook'] === $hook && $event['args'] === array_values( (array) $args ) );
			}
		)
	);
	return 1;
}

function has_action( $hook, $callback = false ) {
	return ! empty( $GLOBALS['fh_actions'][ $hook ] );
}

function did_action( $hook ) {
	return 1;
}

function get_post_type( $post_id = 0 ) {
	return $GLOBALS['fh_post_types'][ (int) $post_id ] ?? false;
}

if ( ! function_exists( 'get_the_title' ) ) {
	function get_the_title( $post_id = 0 ) {
		return $GLOBALS['fh_titles'][ (int) $post_id ] ?? '';
	}
}

function is_admin() {
	return ! empty( $GLOBALS['fh_request']['admin'] );
}

function wp_doing_ajax() {
	return ! empty( $GLOBALS['fh_request']['ajax'] );
}

function wp_doing_cron() {
	return ! empty( $GLOBALS['fh_request']['cron'] );
}

function is_user_logged_in() {
	return ! empty( $GLOBALS['fh_request']['logged_in'] );
}

function is_singular( $type = '' ) {
	return ! empty( $GLOBALS['fh_request']['singular'] );
}

function get_queried_object_id() {
	return (int) $GLOBALS['fh_request']['queried'];
}

function wc_delete_product_transients( $post_id = 0 ) {
	$GLOBALS['fh_purged']['transients'][] = (int) $post_id;
}

function clean_post_cache( $post_id ) {
}

function get_permalink( $post_id = 0 ) {
	return 'https://example.test/?p=' . (int) $post_id;
}

function get_posts( $args = array() ) {
	$out = array();
	$key = $args['meta_query'][0]['key'] ?? '';
	$min = (int) ( $args['meta_query'][0]['value'] ?? 0 );
	foreach ( $GLOBALS['fh_meta'] as $id => $meta ) {
		if ( isset( $meta[ $key ] ) && (int) $meta[ $key ] > $min && 'product' === ( $GLOBALS['fh_post_types'][ $id ] ?? '' ) ) {
			$out[] = (int) $id;
		}
	}
	return $out;
}

/**
 * Breeze and Varnish, as two hooked actions that count.
 */
function fh_hook_breeze() {
	add_action(
		'breeze_clear_all_cache',
		static function () {
			$GLOBALS['fh_purged']['breeze']++;
		}
	);
	add_action(
		'breeze_clear_varnish',
		static function () {
			$GLOBALS['fh_purged']['varnish']++;
		}
	);
}

/**
 * A $wpdb that throws on every call: a read that runs a query fails.
 */
class Fh_No_Query_Db {
	public $prefix = 'wp_';
	public $posts  = 'wp_posts';
	public function __call( $name, $args ) {
		throw new \RuntimeException( 'query: ' . $name );
	}
}
