<?php
/**
 * What the shelf's tests share (0.46.40): the owner's schedule with three
 * invented medications, a room on a day of it, the desk's page drawn and
 * read, and the posts of its buttons. Needs wp-stubs.php and
 * missed-helpers.php (its $settings, d(), group(), …) first.
 *
 * @package FisHotel\Misc\Sections\Clean_Room
 */

use FisHotel\Misc\Sections\Clean_Room\Admin;
use FisHotel\Misc\Sections\Clean_Room\Admin_Temp;
use FisHotel\Misc\Sections\Clean_Room\Clean_Room;
use FisHotel\Misc\Sections\Clean_Room\Dose;
use FisHotel\Misc\Sections\Clean_Room\Front_Desk;
use FisHotel\Misc\Sections\Clean_Room\Medications;
use FisHotel\Misc\Sections\Clean_Room\Missed;
use FisHotel\Misc\Sections\Clean_Room\Protocol;
use FisHotel\Misc\Sections\Clean_Room\Settings;
use FisHotel\Misc\Sections\Clean_Room\Shelf_Book;

// Helper, not a test: the CI job runs every tests/*.php with php.
if ( ! empty( $_SERVER['SCRIPT_FILENAME'] ) && realpath( $_SERVER['SCRIPT_FILENAME'] ) === __FILE__ ) {
	exit( 0 );
}

// What WordPress has and the stubs do not: enough to draw the tab here (as todo-dose-test.php).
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
foreach ( array( 'selected', 'checked', 'disabled' ) as $fh_word ) {
	if ( ! function_exists( $fh_word ) ) {
		eval( 'function ' . $fh_word . '( $a, $b = true, $echo = true ) { $o = (string) $a === (string) $b ? " ' . $fh_word . '=\"' . $fh_word . '\"" : ""; if ( $echo ) { echo $o; } return $o; }' ); // phpcs:ignore Squiz.PHP.Eval.Discouraged -- three one-line template stubs.
	}
}

// Who pressed: a user that is not in memory costs the real get_userdata() two queries, so its calls are counted.
if ( ! function_exists( 'get_userdata' ) ) {
	function get_userdata( $id ) {
		$GLOBALS['fh_userdata_calls'] = ( $GLOBALS['fh_userdata_calls'] ?? 0 ) + 1;
		return (object) array( 'ID' => (int) $id, 'display_name' => 'Test Keeper' );
	}
}

/** The stand-in store with a database that can fail: no row with an id of fail_after or higher is written. */
class Shelf_Store extends Lines_Store {
	public $fail_after = 0;
	/** How often each read that is a query of its own on the real Store ran. */
	public $calls = array();
	public function tanks( $include_offline = true ) {
		$this->calls['tanks'] = ( $this->calls['tanks'] ?? 0 ) + 1;
		return parent::tanks( $include_offline );
	}
	public function buildings() {
		$this->calls['buildings'] = ( $this->calls['buildings'] ?? 0 ) + 1;
		return parent::buildings();
	}
	public function day_logs( $date ) {
		$this->calls['day_logs'] = ( $this->calls['day_logs'] ?? 0 ) + 1;
		return parent::day_logs( $date );
	}
	public function shelf_rows( $from, array $ids = array() ) {
		$this->calls['shelf_rows'] = ( $this->calls['shelf_rows'] ?? 0 ) + 1;
		return parent::shelf_rows( $from, $ids );
	}
	public function next_id() {
		return $this->last_log_id() + 1;
	}
	public function log_tank( $tank_id, array $log ) {
		return $this->fail_after > 0 && $this->next_id() >= $this->fail_after ? false : parent::log_tank( $tank_id, $log );
	}
	public function log_building( $building_id, array $log ) {
		return $this->fail_after > 0 && $this->next_id() >= $this->fail_after ? false : parent::log_building( $building_id, $log );
	}
}

Settings::save_protocols(
	array(
		'default'   => 'Owner',
		'templates' => array(
			'Owner' => array(
				Protocol::feed_step(),
				Protocol::step( 'Copper Power to 2.0', 'dose', 1, 0, null, 'spa', '' ),
				Protocol::step( 'Copper test', 'test', 2, 4, 15, 'spa', '' ),
				Protocol::step( 'Metronidazole', 'dose', 2, 2, 12, 'spa', '' ),
				Protocol::step( $fname . ' 1', 'dose', 8, 0, null, 'any', '' ),
				Protocol::step( $fname . ' 2', 'dose', 14, 0, null, 'any', '' ),
				Protocol::step( 'Bath, then move to the Clean Room', 'water_change', 16, 0, null, 'spa', '' ),
			),
			'Three' => array( Protocol::feed_step(), Protocol::step( 'Metronidazole + Testaway + Kanamycin', 'dose', 1, 0, null, 'any', '' ) ),
			'Named' => array( Protocol::feed_step(), Protocol::step( Medications::seed()['chloroquine']['label'] . ' 40 mg/gal', 'dose', 1, 0, null, 'any', '' ) ),
			'Trifecta' => Protocol::templates()['Trifecta'], // As it is seeded: the combo on day 1, "25 % water change, then the combo" on days 3 to 15.
			'Apart' => array( Protocol::feed_step(), Protocol::step( 'Metronidazole', 'dose', 1, 0, null, 'any', '' ), Protocol::step( 'Testaway', 'dose', 1, 0, null, 'any', '' ), Protocol::step( 'The combo again', 'other', 2, 0, null, 'any', '' ), Protocol::step( '10 % water change, then Metronidazole', 'water_change', 3, 0, null, 'any', '' ), Protocol::step( '50 % water change', 'water_change', 3, 0, null, 'any', '' ) ),
			'Drops' => array( Protocol::feed_step(), Protocol::step( 'Dropaway', 'dose', 1, 1, 5, 'any', '' ) ),
		),
	)
);
$settings['medications'] = array_merge(
	array_values( Medications::seed() ),
	array(
		array( 'key' => 'testaway', 'label' => 'Testaway', 'unit' => 'g', 'mode' => 'per_gallon', 'rate' => 0.01, 'per' => 1 ),
		array( 'key' => 'dropaway', 'label' => 'Dropaway', 'unit' => 'ml', 'mode' => 'per_gallon', 'rate' => 0.001, 'per' => 1 ),
	)
);
update_option( Clean_Room::OPTION_KEY, $settings );
$settings  = Settings::get();
$protocols = Settings::protocols();

/** A room on day $day of the owner's schedule (day 1 = 12-01-26, 09:00 at the shop), everything before it done. */
function shelf_room( $day, array $how = array() ) {
	$how  += array( 'tank' => 521, 'copper' => true );
	$was   = fresh();
	unset( $was );
	$s     = new Shelf_Store();
	$s->clock = '2026-11-20 18:00:00';
	group( $s, $how['tank'], 'Test Goby', 2, d( 1 ) );
	$b = (int) $s->tank_by_number( $how['tank'] )['building_id'];
	for ( $n = 1; $n < $day; $n++ ) {
		$s->clock = d( $n ) . ' 18:00:00';
		if ( 1 === $n && $how['copper'] ) {
			cu_dose( $s, $b, d( 1 ) );
		}
		if ( in_array( $n, array( 2, 6, 10, 14 ), true ) ) {
			cu_read( $s, $b, d( $n ) );
		}
		if ( $n >= 2 && $n <= 12 && 0 === $n % 2 ) {
			metro( $s, $b, d( $n ) );
		}
		if ( 8 === $n || 14 === $n ) {
			fluke( $s, $b, d( $n ) );
		}
	}
	$s->clock = d( $day ) . ' 15:00:00';
	return $s;
}

/** A temporary tank set up in slot 901 on a schedule. */
function shelf_temp( Shelf_Store $s, $template, $gallons, $start ) {
	global $protocols;
	return $s->insert_setup( array( 'tank_id' => tank_id( $s, 901 ), 'slot' => 1, 'name' => 'Hospital', 'kind' => 'quarantine', 'purpose' => 'test', 'gallons' => $gallons, 'template' => $template, 'steps' => $protocols['templates'][ $template ], 'start_date' => $start ) );
}

/** The desk's list as the tab draws it, one line of it by its label ("b5" = Building id 5, "s1" = setup 1). */
function shelf_line( Shelf_Store $s, $today, $water, $label ) {
	global $settings, $protocols;
	$list = Admin_Temp::desk_doses( $s, Front_Desk::todo_screen( $s->room( $today, $settings, $protocols )['todo'], $settings ), $today, $settings );
	foreach ( $list['blocks'] as $block ) {
		if ( $water === ( 'temp' === $block['type'] ? 's' . $block['setup_id'] : 'b' . $block['building_id'] ) ) {
			foreach ( $block['items'] as $item ) {
				if ( $label === $item['label'] ) {
					return $item;
				}
			}
		}
	}
	return null;
}

function shelf_page( Shelf_Store $s, $today ) {
	global $settings;
	ob_start();
	Admin_Temp::render_todo( array( 'store' => $s, 'settings' => $settings, 'today' => $today, 'tables_ok' => true, 'can_settings' => true ) );
	return (string) ob_get_clean();
}
function shelf_dom( $html ) {
	$dom = new DOMDocument();
	libxml_use_internal_errors( true );
	$dom->loadHTML( '<?xml encoding="utf-8"?>' . $html );
	libxml_clear_errors();
	return new DOMXPath( $dom );
}
function shelf_words( $node ) {
	return trim( (string) preg_replace( '/\s+/', ' ', (string) $node->textContent ) );
}

/** A post of the desk's To do. */
function shelf_post( Shelf_Store $s, $today, array $raw ) {
	global $settings;
	return Admin_Temp::request( $s, $raw + array( 'nonce' => wp_create_nonce( Admin::NONCE_AJAX ) ), $today, $settings );
}
/** What the line's form posts (js/temp-tanks-admin.js, amountFields()). */
function shelf_dose_post( $water, array $line, array $amounts, array $more = array() ) {
	$raw = array( 'act' => 'todo_amount', 'scope' => 'b' === $water[0] ? 'system' : 'tank', 'building' => (string) $line['building_id'], 'tank' => (string) $line['tank'], 'key' => $line['key'], 'label' => $line['label'], 'amounts' => $amounts, 'shown' => array(), 'seen' => array() );
	foreach ( $line['amounts'] as $box ) {
		$raw['shown'][ $box['med'] ] = trim( $box['amount'] . ' ' . $box['unit'] );
		$raw['seen'][ $box['med'] ]  = $box['seen'];
	}
	return $raw + $more;
}
function press_dose( Shelf_Store $s, $today, $water, array $line, array $amounts, array $more = array() ) {
	return shelf_post( $s, $today, shelf_dose_post( $water, $line, $amounts, $more ) );
}
/** Done on a line, as the desk posts it. */
function press_done( Shelf_Store $s, $today, $water, array $line ) {
	$shown = array();
	foreach ( (array) ( $line['amounts'] ?? array() ) as $box ) {
		$shown[ $box['med'] ] = trim( $box['amount'] . ' ' . $box['unit'] );
	}
	return shelf_post( $s, $today, array( 'act' => 'todo_tick', 'scope' => 'b' === $water[0] ? 'system' : 'tank', 'building' => (string) $line['building_id'], 'tick_tank' => (string) $line['tank'], 'key' => $line['key'], 'kind' => (string) ( $line['kind'] ?? 'dose' ), 'label' => $line['label'], 'shown' => $shown ) );
}
/** A press on the panel, from the page as it is now. */
function press_shelf( Shelf_Store $s, $today, $verb, $item, array $more = array() ) {
	$option = Shelf_Book::option();
	return shelf_post( $s, $today, $more + array( 'act' => 'todo_shelf', 'verb' => $verb, 'item' => $item, 'rev' => (string) ( $option['items'][ $item ]['rev'] ?? 0 ) ) );
}

/** Everything that reads doses, ticks and missed steps on a day, as one text (without what the shelf adds). */
function shelf_everything( Shelf_Store $s, $today ) {
	global $settings, $protocols;
	$opt    = get_option( Missed::OPTION );
	$room   = $s->room( $today, $settings, $protocols );
	$desk   = Admin_Temp::desk_doses( $s, Front_Desk::todo_screen( $room['todo'], $settings ), $today, $settings );
	$tank   = $s->tank_by_number( 521 );
	$phone  = Front_Desk::screen_from( $s, 521, $settings, $today );
	unset( $phone['shelf'] );
	$out    = json_encode( array( $room, $desk, m( $s, $today ), Dose::waters( $s, $tank, $today, $settings ), $phone, $s->tank_logs( 0, 500 ), $s->tank_logs( (int) $tank['id'], 500 ) ) );
	update_option( Missed::OPTION, $opt );
	return $out;
}
