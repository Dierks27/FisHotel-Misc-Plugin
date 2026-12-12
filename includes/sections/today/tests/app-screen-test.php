<?php
/**
 * The Shop App's Today screen — App_Screen: what the Today page shows,
 * for a phone, built from the SAME model the page uses (Admin::pull_block(),
 * Collector::get(), Model::header_line(), Admin::extra_groups(),
 * Admin::chip_defs(), Admin::block_title(), Admin::further_out()), never a
 * second copy of its rules. Checked against views/page.php rendered for the
 * same seeded moment: the same blocks in the same order — Pull today, the
 * ship-day line, the lines under their headings (Fish room with its
 * "Action needed" lines, Customers, Shipping, Site, Other), each delivery
 * date with its chips, "Needs attention" and its orders, then "Further
 * out" — with the same words.
 *
 * Invented people and places only. No WordPress, no WooCommerce.
 *
 * Run from the plugin root:  php includes/sections/today/tests/app-screen-test.php
 */

require_once __DIR__ . '/wp-stubs.php';
require_once FISHOTEL_MISC_PATH . 'includes/sections/today/class-admin.php';
require_once FISHOTEL_MISC_PATH . 'includes/class-section-manager.php'; // Loaded by the plugin itself on every request.
if ( is_file( FISHOTEL_MISC_PATH . 'includes/sections/today/class-app-screen.php' ) ) {
	require_once FISHOTEL_MISC_PATH . 'includes/sections/today/class-app-screen.php';
}

use FisHotel\Misc\Sections\Today\Admin;
use FisHotel\Misc\Sections\Today\App_Screen;
use FisHotel\Misc\Sections\Today\Collector;
use FisHotel\Misc\Sections\Today\Model;
use FisHotel\Misc\Sections\Today\Settings;

if ( ! function_exists( 'esc_html_e' ) ) {
	function esc_html_e( $text, $domain = null ) {
		echo esc_html( $text );
	}
}
if ( ! function_exists( 'esc_attr_e' ) ) {
	function esc_attr_e( $text, $domain = null ) {
		echo esc_attr( $text );
	}
}
if ( ! function_exists( '_n' ) ) {
	function _n( $single, $plural, $number, $domain = null ) {
		return 1 === (int) $number ? $single : $plural;
	}
}
if ( ! function_exists( 'current_user_can' ) ) {
	function current_user_can( $cap ) {
		return true;
	}
}
defined( 'FISHOTEL_MISC_VERSION' ) || define( 'FISHOTEL_MISC_VERSION', 'test' );

$has = class_exists( App_Screen::class );
check( 'the App_Screen class is there (includes/sections/today/class-app-screen.php)', $has );
if ( ! $has ) {
	fh_finish();
}

$GLOBALS['fh_now'] = '2026-12-09 08:00:00';
$tz                = new DateTimeZone( 'America/Chicago' );

/* ------------------------------------------------------------------ */
/*  The seeded moment: a ship day with fish to pull, action needed     */
/* ------------------------------------------------------------------ */

$pull = array(
	'fish'         => 8,
	'tanks'        => 3,
	'boxes'        => 3,
	'left'         => 6,
	'unknown'      => 1,
	'text'         => '8 fish from 3 tanks for 3 boxes',
	'left_text'    => '6 not shipped yet',
	'unknown_text' => '1 fish has no known tank',
	'url'          => 'https://example.test/wp-admin/admin.php?page=fishotel-misc-clean-room&tab=todo#fh-pull-today',
);
add_filter( Model::PULL_FILTER, static function ( $value ) use ( $pull ) {
	return null !== $value ? $value : $pull;
} );

$lines = array(
	array( 'key' => 'requests', 'group' => 'customers', 'text' => 'Requests: 2 need you', 'detail' => 'Invented Asker wants a tang', 'url' => 'https://example.test/wp-admin/admin.php?page=fishotel-misc-requests', 'tone' => 'todo', 'count' => 2 ),
	array( 'key' => 'clean-room-todo', 'group' => 'fish-room', 'text' => 'Tanks: 3 things to do', 'detail' => '1 copper warning', 'url' => 'https://example.test/wp-admin/admin.php?page=fishotel-misc-clean-room&tab=todo', 'tone' => 'bad', 'count' => 3 ),
	array( 'key' => 'clean-room-pastdue-41', 'group' => 'fish-room', 'text' => 'Action needed: Invented Goby, tank 521: Clean Room move was due 11-28-26', 'detail' => 'Move the fish to a Clean Room tank.', 'url' => 'https://example.test/wp-admin/admin.php?page=fishotel-misc-clean-room&tab=stays&tank=521#fh-cr-stay-41', 'tone' => 'bad', 'count' => 1, 'tank' => 521 ),
	array( 'key' => 'health', 'group' => 'site', 'text' => 'Site health: 1 problem found', 'url' => 'https://example.test/wp-admin/admin.php?page=fishotel-misc-health', 'tone' => 'bad' ),
	array( 'key' => 'invoices', 'group' => 'customers', 'text' => 'Invoices: 1 published and not paid · $120.00', 'url' => 'https://example.test/wp-admin/edit.php?post_type=product', 'tone' => 'todo' ),
	array( 'key' => 'stickers', 'group' => 'customers', 'text' => 'Stickers to mail: 1', 'url' => '', 'links' => array( array( 'text' => '4x6 invoice #1201', 'url' => 'https://example.test/wp-admin/admin.php?page=x&order=1201' ) ) ),
	array( 'key' => 'mystery', 'text' => 'Something else <b>bold</b>' ),
);
add_filter( Model::EXTRA_LINES_FILTER, static function ( $value ) use ( $lines ) {
	return array_merge( (array) $value, $lines );
} );

function at_destination( $id, $number, $customer, $place, array $more = array() ) {
	return array_merge(
		array(
			'order_id'       => $id,
			'number'         => (string) $number,
			'label'          => 'Order #' . $number,
			'edit_url'       => 'https://example.test/wp-admin/post.php?post=' . $id . '&action=edit',
			'is_fulfillment' => false,
			'sources'        => array(),
			'customer'       => $customer,
			'place'          => $place,
			'status_label'   => 'Processing',
			'fish'           => 3,
			'dry'            => 0,
			'weather'        => array( 'status' => 'checked', 'action' => 'heat_pack', 'high' => 41, 'alerts' => array(), 'at_line' => false, 'summary' => '' ),
			'invoice'        => array( 'done' => true ),
			'tracking'       => array( 'done' => false, 'count' => 0, 'status_label' => '' ),
			'has_note'       => false,
		),
		$more
	);
}
$columns = array( 'weather' => true, 'invoice' => true, 'tracking' => true );
$block_a = array(
	'date'         => '2026-12-10',
	'ship'         => '2026-12-09',
	'destinations' => array(
		at_destination( 501, 1201, 'Invented Customer One', 'Springfield, ZZ', array( 'weather' => array( 'status' => 'checked', 'action' => 'hold_cold', 'high' => 12, 'alerts' => array( 'WIND ADVISORY' ), 'at_line' => false, 'summary' => '' ) ) ),
		at_destination( 502, 1202, 'Invented Customer Two', 'Shelbyville, ZZ', array( 'dry' => 2, 'has_note' => true ) ),
	),
);
$block_b = array(
	'date'         => '2026-12-11',
	'ship'         => '2026-12-10',
	'destinations' => array( at_destination( 503, 1203, 'Invented Customer Three', 'Ogdenville, ZZ', array( 'invoice' => array( 'done' => false ) ) ) ),
);
foreach ( array( &$block_a, &$block_b ) as &$fh_block ) {
	$due                   = strcmp( $fh_block['ship'], '2026-12-09' ) <= 0;
	$fh_block['chips']     = Model::chips( $fh_block['destinations'], $columns, $due );
	$fh_block['attention'] = Model::needs_attention( $fh_block['destinations'], $columns, $due );
}
unset( $fh_block );
$data = array(
	'today'        => '2026-12-09',
	'lookahead'    => 21,
	'dates_shown'  => 2,
	'window'       => array(),
	'counts'       => array( '2026-12-10' => 2, '2026-12-11' => 1, '2026-12-14' => 4 ),
	'blocks'       => array( '2026-12-10' => $block_a, '2026-12-11' => $block_b ),
	'chips'        => array( '2026-12-10' => $block_a['chips'], '2026-12-11' => $block_b['chips'], '2026-12-14' => array( 'orders' => 4 ) ),
	'plan'         => Model::ship_plan( '2026-12-09', array( '2026-12-10', '2026-12-11', '2026-12-14' ) ),
	'columns'      => $columns,
	'generated_at' => time() - 120,
	'cached'       => false,
);

// The window as Collector::get() finds it: in its cache, built for today with these settings.
$settings = Settings::get();
set_transient(
	Collector::TRANSIENT,
	array(
		'key'  => Model::cache_key( Collector::today(), $settings ),
		'data' => $data,
	),
	300
);
check( 'Collector::get() hands out the seeded window (the page and the screen read the same)', '2026-12-09' === Collector::get( $settings )['today'] && true === Collector::get( $settings )['cached'] );

/* ------------------------------------------------------------------ */
echo "1. The Today page, rendered for this moment\n";

function at_page() {
	$settings     = Settings::get();
	$tz           = Collector::timezone();
	$data         = Collector::get( $settings );
	$header       = Model::header_line( $data['today'], $data['plan'], $data['chips'], $data['lookahead'], $tz );
	$weather_on   = false;
	$ship_day_url = '';
	$can_settings = true;
	ob_start();
	include FISHOTEL_MISC_PATH . 'includes/sections/today/views/page.php';
	return (string) ob_get_clean();
}
$html = at_page();

/** The page's blocks, in order, as [kind, words]. */
function at_page_blocks( $html ) {
	$out = array();
	preg_match_all( '/<(?:p class="fh-today-pull__count"|p class="fh-today-headline"|h2 class="fh-today-linehead"|p class="fh-today-line[^"]*"|h2 class="fh-today-block__title"|p class="fh-today-more"|div class="fishotel-misc-empty")[^>]*>.*?<\/(?:p|h2|div)>/s', $html, $m );
	foreach ( $m[0] as $piece ) {
		$kind = '';
		if ( 0 === strpos( $piece, '<p class="fh-today-pull__count"' ) ) {
			$kind = 'pull';
		} elseif ( 0 === strpos( $piece, '<p class="fh-today-headline"' ) ) {
			$kind = 'header';
		} elseif ( 0 === strpos( $piece, '<h2 class="fh-today-linehead"' ) ) {
			$kind = 'heading';
		} elseif ( 0 === strpos( $piece, '<p class="fh-today-line' ) ) {
			$kind = 'line';
			// The line itself, without its detail or its small links.
			$piece = preg_replace( '/<span class="fh-today-line__(?:detail|links)">.*?<\/span>\s*(?:<\/span>)?/s', '', $piece );
		} elseif ( 0 === strpos( $piece, '<h2 class="fh-today-block__title"' ) ) {
			$kind  = 'date';
			$piece = preg_replace( '/<span class="fh-today-pill">.*?<\/span>/s', '', $piece );
		} elseif ( 0 === strpos( $piece, '<p class="fh-today-more"' ) ) {
			$kind = 'more';
		} else {
			$kind = 'empty';
		}
		$words = trim( (string) preg_replace( '/\s+/', ' ', html_entity_decode( strip_tags( str_replace( '&rarr;', '', $piece ) ), ENT_QUOTES, 'UTF-8' ) ) );
		$out[] = array( $kind, $words );
	}
	return $out;
}
$page_blocks = at_page_blocks( $html );
check( 'the page has Pull today, the ship-day line, the headings, the lines, two dates and "Further out"', count( $page_blocks ) >= 12, $page_blocks );

/* ------------------------------------------------------------------ */
echo "2. The screen: the same blocks, the same order, the same words\n";

$screen = App_Screen::collect();
check( 'App_Screen::collect() answers the screen', is_array( $screen ) && isset( $screen['items'] ) );

/** The screen's blocks, in order, as [kind, words]. */
function at_screen_blocks( array $screen ) {
	$out = array();
	foreach ( (array) $screen['items'] as $item ) {
		switch ( $item['kind'] ) {
			case 'pull':
				$out[] = array( 'pull', $item['text'] );
				break;
			case 'header':
				$out[] = array( 'header', $item['text'] );
				break;
			case 'group':
				$out[] = array( 'heading', $item['title'] );
				foreach ( $item['lines'] as $line ) {
					$out[] = array( 'line', $line['text'] );
				}
				break;
			case 'date':
				$out[] = array( 'date', $item['title'] );
				break;
			case 'more':
				$out[] = array( 'more', $item['text'] );
				break;
			case 'empty':
				$out[] = array( 'empty', $item['text'] );
				break;
		}
	}
	return $out;
}
check_same_blocks( 'Pull today first, then the ship-day line, the lines under their headings, the dates, "Further out" — as on the page', $page_blocks, at_screen_blocks( $screen ) );

function check_same( $label, $expected, $actual ) {
	check( $label, $expected === $actual, array( 'expected' => $expected, 'actual' => $actual ) );
}
function check_same_blocks( $label, $a, $b ) {
	check( $label, $a === $b, array( 'page' => $a, 'screen' => $b ) );
}

$items = array_column( (array) $screen['items'], null, 'kind' );
check( 'Pull today: the count, still to pull, the fish with no known tank, done or not', '6 not shipped yet' === ( $items['pull']['left'] ?? '' ) && '1 fish has no known tank' === ( $items['pull']['unknown'] ?? '' ) && false === ( $items['pull']['done'] ?? null ) && 'Pull today' === ( $items['pull']['title'] ?? '' ) );
check( 'the ship-day line knows it is a ship day', true === ( $items['header']['shipDay'] ?? null ) && 0 === strpos( (string) ( $items['header']['text'] ?? '' ), 'Today, Wed Dec 9 — ship day for Thu Dec 10 delivery' ) );
check( 'how fresh it is, as the page says it', Admin::freshness_label( Collector::get( Settings::get() ) ) === ( $screen['fresh'] ?? '' ) );

$fish_room = null;
foreach ( $screen['items'] as $item ) {
	if ( 'group' === $item['kind'] && 'fish-room' === $item['group'] ) {
		$fish_room = $item;
	}
}
check( 'the Fish room heading comes first among the lines, with the to-do line and the "Action needed" line', $fish_room && 'Fish room' === $fish_room['title'] && 'clean-room-todo' === $fish_room['lines'][0]['key'] && 0 === strpos( $fish_room['lines'][1]['text'], 'Action needed:' ) );
check( '… the "Action needed" line knows its tank (521), for the app to open', 521 === (int) ( $fish_room['lines'][1]['tank'] ?? 0 ) );
check( '… a line\'s detail, tone and link travel with it', '1 copper warning' === $fish_room['lines'][0]['detail'] && 'bad' === $fish_room['lines'][0]['tone'] && false !== strpos( $fish_room['lines'][0]['url'], 'tab=todo' ) );
check( 'a line\'s words are plain text (as the page cleans them)', false !== strpos( (string) json_encode( $screen ), 'Something else bold' ) );

$dates = array_values( array_filter( $screen['items'], static function ( $item ) { return 'date' === $item['kind']; } ) );
check( 'two dates, each with the page\'s chips (same words, same numbers)', 2 === count( $dates ) );
preg_match_all( '/<section class="fh-today-block[^"]*" data-date="([0-9-]+)">(.*?)<\/section>/s', $html, $sections, PREG_SET_ORDER );
foreach ( $sections as $i => $section ) {
	preg_match_all( '/<span class="fh-today-chip[^"]*">\s*<strong>(\d+)<\/strong>\s*([^<]+?)\s*<\/span>/', $section[2], $chips, PREG_SET_ORDER );
	$page_chips = array();
	foreach ( $chips as $chip ) {
		$page_chips[] = $chip[1] . ' ' . trim( $chip[2] );
	}
	$app_chips = array();
	foreach ( (array) ( $dates[ $i ]['chips'] ?? array() ) as $chip ) {
		$app_chips[] = (int) $chip['n'] . ' ' . $chip['label'];
	}
	check( 'date ' . $section[1] . ': the chips', $page_chips === $app_chips, array( $page_chips, $app_chips ) );
	preg_match_all( '/<li class="fh-today-attention__item[^"]*">.*?<\/li>/s', $section[2], $att );
	$page_att = array();
	foreach ( $att[0] as $li ) {
		$page_att[] = trim( (string) preg_replace( '/\s+/', ' ', html_entity_decode( strip_tags( $li ), ENT_QUOTES, 'UTF-8' ) ) );
	}
	$app_att = array();
	foreach ( (array) ( $dates[ $i ]['attention'] ?? array() ) as $a ) {
		$app_att[] = '#' . $a['number'] . ' ' . implode( ' · ', $a['reasons'] );
	}
	check( 'date ' . $section[1] . ': "Needs attention", the same orders and reasons', $page_att === $app_att, array( $page_att, $app_att ) );
	preg_match_all( '/<tr data-order-id="(\d+)">/', $section[2], $rows );
	check( 'date ' . $section[1] . ': the same orders in the same order', array_map( 'intval', $rows[1] ) === array_map( 'intval', array_column( (array) ( $dates[ $i ]['orders'] ?? array() ), 'id' ) ) );
}
check( 'the first date ships today', true === ( $dates[0]['shipsToday'] ?? null ) && 'Ship Wednesday, Dec 9' === ( $dates[0]['sub'] ?? '' ) );
$first = $dates[0]['orders'][0] ?? array();
check( 'an order row: number, customer, place, fish, the weather badge as the page names it', is_array( $first ) && '1201' === (string) ( $first['number'] ?? '' ) && 'Invented Customer One' === ( $first['customer'] ?? '' ) && 'Springfield, ZZ' === ( $first['place'] ?? '' ) && 'hold' === ( $first['weather']['key'] ?? '' ) && Model::badge( $block_a['destinations'][0]['weather'] )['label'] === ( $first['weather']['label'] ?? '' ) );

/* ------------------------------------------------------------------ */
echo "3. The lines a caller hands in (the app on the shop floor)\n";

$floor = App_Screen::collect( array( $lines[1], $lines[2] ) );
$floor_lines = array();
foreach ( $floor['items'] as $item ) {
	if ( 'group' === $item['kind'] ) {
		foreach ( $item['lines'] as $line ) {
			$floor_lines[] = $line['key'];
		}
	}
}
check_same( 'given lines: only those, under the page\'s headings, in the same order', array( 'clean-room-todo', 'clean-room-pastdue-41' ), $floor_lines );
check( '… the rest of the screen as before', 'pull' === $floor['items'][0]['kind'] && 'header' === $floor['items'][1]['kind'] );

/* ------------------------------------------------------------------ */
echo "4. Nothing to ship, nothing to pull\n";

$GLOBALS['fh_transients'] = array();
$empty_data = array_merge( $data, array( 'counts' => array(), 'blocks' => array(), 'chips' => array(), 'plan' => Model::ship_plan( '2026-12-09', array() ) ) );
set_transient( Collector::TRANSIENT, array( 'key' => Model::cache_key( Collector::today(), $settings ), 'data' => $empty_data ), 300 );
remove_all_filters( Model::PULL_FILTER );
$html_empty   = at_page();
$screen_empty = App_Screen::collect();
check_same_blocks( 'no pull, no dates: the same blocks as the page (the "No open orders" sentence included)', at_page_blocks( $html_empty ), at_screen_blocks( $screen_empty ) );
check( '… no Pull today block at all', ! in_array( 'pull', array_column( $screen_empty['items'], 'kind' ), true ) );

/* ------------------------------------------------------------------ */
echo "5. The page itself is unchanged by the shared helpers\n";

check( 'the page still shows its chips, its table and its footnote', false !== strpos( $html, 'fh-today-chip' ) && false !== strpos( $html, 'fh-today-table' ) && false !== strpos( $html, 'fh-today-footnote' ) );
check( 'Admin::chip_defs(): the chips the page shows for these columns', array( 'orders', 'fish', 'dry', 'holds', 'ups_store', 'at_line', 'unavailable', 'needs_weather', 'needs_invoice', 'needs_tracking' ) === array_keys( Admin::chip_defs( $columns ) ) && array( 'orders', 'fish', 'dry' ) === array_keys( Admin::chip_defs( array() ) ) );

/* ------------------------------------------------------------------ */
echo "6. One rule each for a date's \"ships today\", the empty-day sentence and a date's links\n";

$page_src = (string) file_get_contents( FISHOTEL_MISC_PATH . 'includes/sections/today/views/page.php' );
$app_src  = (string) file_get_contents( FISHOTEL_MISC_PATH . 'includes/sections/today/class-app-screen.php' );
check( 'the page and the app both ask Admin::ships_today() whether a date ships today (no rule of their own)', false !== strpos( $page_src, 'Admin::ships_today(' ) && false !== strpos( $app_src, 'Admin::ships_today(' ) && false === strpos( $page_src, "['delivery']" ) && false === strpos( $app_src, "['delivery']" ) );
check( 'both take the "No open orders …" sentence from Admin::no_orders_text()', false !== strpos( $page_src, 'Admin::no_orders_text(' ) && false !== strpos( $app_src, 'Admin::no_orders_text(' ) && false === strpos( $page_src, 'No open orders deliver' ) && false === strpos( $app_src, 'No open orders deliver' ) );
check( 'both take a date\'s links (Weather overview, Ship Day pick list) from Admin::date_links()', false !== strpos( $page_src, 'Admin::date_links(' ) && false !== strpos( $app_src, 'Admin::date_links(' ) );

if ( method_exists( Admin::class, 'ships_today' ) && method_exists( Admin::class, 'no_orders_text' ) && method_exists( Admin::class, 'date_links' ) ) {
	check( 'Admin::ships_today(): on a ship day only the date it ships for', true === Admin::ships_today( $data, '2026-12-10' ) && false === Admin::ships_today( $data, '2026-12-11' ) && false === Admin::ships_today( $data, '2026-12-14' ) );
	check( '… and no date at all on a day nothing ships', false === Admin::ships_today( array_merge( $data, array( 'plan' => array( 'ships_today' => false, 'delivery' => '2026-12-10' ) ) ), '2026-12-10' ) );
	check_same( 'Admin::no_orders_text(): the page\'s sentence', 'No open orders deliver in the next 21 days.', Admin::no_orders_text( array( 'lookahead' => 21 ) ) );
	check_same( 'Admin::date_links(): nothing with the Weather section off and no Ship Day page', array(), Admin::date_links( '2026-12-10', false, '' ) );

	// The page and the app, for the same moment, with both links on.
	$GLOBALS['fh_transients'] = array();
	set_transient( Collector::TRANSIENT, array( 'key' => Model::cache_key( Collector::today(), $settings ), 'data' => $data ), 300 );
	$GLOBALS['fh_options']['fishotel_misc_enabled_sections'] = array( 'today', 'weather' );
	$ship_url = 'https://example.test/wp-admin/admin.php?page=fishotel-ship-day';
	$page6    = ( static function () use ( $ship_url ) {
		$settings     = Settings::get();
		$tz           = Collector::timezone();
		$data         = Collector::get( $settings );
		$header       = Model::header_line( $data['today'], $data['plan'], $data['chips'], $data['lookahead'], $tz );
		$weather_on   = true;
		$ship_day_url = $ship_url;
		$can_settings = true;
		ob_start();
		include FISHOTEL_MISC_PATH . 'includes/sections/today/views/page.php';
		return (string) ob_get_clean();
	} )();
	$data6   = Collector::get( Settings::get() );
	$screen6 = App_Screen::build( Admin::pull_block(), $data6, 'x', array(), Collector::timezone(), array( 'weather_on' => true, 'ship_day_url' => $ship_url ) );
	$dates6  = array_values( array_filter( $screen6['items'], static function ( $item ) { return 'date' === $item['kind']; } ) );
	preg_match_all( '/<section class="fh-today-block[^"]*" data-date="([0-9-]+)">(.*?)<\/section>/s', $page6, $secs6, PREG_SET_ORDER );
	check( 'two dates on the page and in the app', 2 === count( $secs6 ) && 2 === count( $dates6 ) );
	foreach ( $secs6 as $i => $sec ) {
		check( 'date ' . $sec[1] . ': "ships today" on the page exactly when the app says so', ( false !== strpos( $sec[2], 'fh-today-pill' ) ) === ( true === ( $dates6[ $i ]['shipsToday'] ?? null ) ) );
		preg_match( '/<p class="fh-today-links">(.*?)<\/p>/s', $sec[2], $lp );
		preg_match_all( '/<a href="([^"]*)">([^<]*?)\s*(?:&rarr;)?<\/a>/', $lp[1] ?? '', $la, PREG_SET_ORDER );
		$page_links = array();
		foreach ( $la as $a ) {
			$page_links[] = array( 'text' => trim( html_entity_decode( $a[2], ENT_QUOTES, 'UTF-8' ) ), 'url' => html_entity_decode( $a[1], ENT_QUOTES, 'UTF-8' ) );
		}
		check_same( 'date ' . $sec[1] . ': the same links (Weather overview for this date, Ship Day pick list)', $page_links, (array) ( $dates6[ $i ]['links'] ?? null ) );
	}
	check( '… the weather link is the date\'s own', false !== strpos( (string) ( $dates6[1]['links'][0]['url'] ?? '' ), 'date=2026-12-11' ) && 'Weather overview for this date' === ( $dates6[1]['links'][0]['text'] ?? '' ) );
	$collected6 = App_Screen::collect();
	$cdates     = array_values( array_filter( $collected6['items'], static function ( $item ) { return 'date' === $item['kind']; } ) );
	check( 'App_Screen::collect() finds the links the page would show this person (Weather on; no Ship Day page here)', 1 === count( (array) ( $cdates[0]['links'] ?? array() ) ) && 'Weather overview for this date' === ( $cdates[0]['links'][0]['text'] ?? '' ) );
	$GLOBALS['fh_options']['fishotel_misc_enabled_sections'] = array( 'today' );
} else {
	check( 'Admin::ships_today(), Admin::no_orders_text() and Admin::date_links() are there', false );
}

fh_finish();
