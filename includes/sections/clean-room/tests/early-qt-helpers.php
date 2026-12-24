<?php
/**
 * Helpers the tests of "the QT runs before the count" (0.46.42) share: a
 * fish order typed and saved as the order page posts it, its check-in as
 * the page's button makes it — on the tests' clock —, and what every
 * screen reads of a room, with the names of groups taken out so that a
 * room whose fish are not counted yet and its twin, checked in at once,
 * can be compared line by line. They need missed-helpers.php before them.
 *
 * @package FisHotel\Misc\Sections\Clean_Room
 */

use FisHotel\Misc\Sections\Clean_Room\Admin_Temp;
use FisHotel\Misc\Sections\Clean_Room\Admin_Workbook;
use FisHotel\Misc\Sections\Clean_Room\Dose;
use FisHotel\Misc\Sections\Clean_Room\Early_Qt;
use FisHotel\Misc\Sections\Clean_Room\Early_Qt_Order;
use FisHotel\Misc\Sections\Clean_Room\Medications;
use FisHotel\Misc\Sections\Clean_Room\Missed;
use FisHotel\Misc\Sections\Clean_Room\Orders;
use FisHotel\Misc\Sections\Clean_Room\Protocol;
use FisHotel\Misc\Sections\Clean_Room\Qt_Start;
use FisHotel\Misc\Sections\Clean_Room\Replay;
use FisHotel\Misc\Sections\Clean_Room\Shelf_Need;
use FisHotel\Misc\Sections\Clean_Room\Splits;
use FisHotel\Misc\Sections\Clean_Room\Unpack_Bag;

// Helper, not a test: the CI job runs every tests/*.php with php.
if ( ! empty( $_SERVER['SCRIPT_FILENAME'] ) && realpath( $_SERVER['SCRIPT_FILENAME'] ) === __FILE__ ) {
	exit( 0 );
}

/** A fish order as typed: lines [ species, ordered, tank number (0 = auto) ]. */
function eq_order( $store, $ref, array $lines, $received, $building = 0, $supplier = 'Reef Supply Co' ) {
	$id  = $store->save_order( Orders::normalize_order( array( 'ref' => $ref, 'supplier' => $supplier, 'status' => 'ordered', 'received_date' => $received ) + ( $building ? array( 'building_id' => $building ) : array() ) ) );
	$out = array();
	foreach ( $lines as $line ) {
		$out[] = Orders::normalize_line( array( 'species' => $line[0], 'qty_ordered' => $line[1], 'unit_price' => 10, 'worth' => 40, 'per_box' => 6 ) + ( ! empty( $line[2] ) ? array( 'tank_id' => tank_id( $store, $line[2] ) ) : array() ) );
	}
	$store->save_order_lines( $id, $out );
	return $id;
}

// The template helpers the order page echoes with (wp-stubs.php has the returning ones).
if ( ! function_exists( 'esc_html_e' ) ) {
	function esc_html_e( $text, $domain = null ) {
		echo esc_html( $text );
	}
	function esc_attr_e( $text, $domain = null ) {
		echo esc_attr( $text );
	}
	function esc_textarea( $text ) {
		return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
	}
	function eq_attribute( $name, $on, $echo ) {
		$out = $on ? ' ' . $name . '="' . $name . '"' : '';
		if ( $echo ) {
			echo $out; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a fixed attribute.
		}
		return $out;
	}
	function selected( $a, $b = true, $echo = true ) {
		return eq_attribute( 'selected', (string) $a === (string) $b, $echo );
	}
	function checked( $a, $b = true, $echo = true ) {
		return eq_attribute( 'checked', (string) $a === (string) $b, $echo );
	}
	function disabled( $a, $b = true, $echo = true ) {
		return eq_attribute( 'disabled', (string) $a === (string) $b, $echo );
	}
	function wp_nonce_field( $action = -1, $name = '_wpnonce', $referer = true, $echo = true ) {
		echo '<input type="hidden" name="' . esc_attr( $name ) . '" value="nonce">';
	}
}

/**
 * The order page as wp-admin draws it, and what its script posts from it (nothing typed): only what the drawn boxes hold.
 *
 * @return array{post: array, tanks: array, checkin: bool, row: string, running: string} post = the Save's fields; tanks =
 *         line id => the choices of its Tank box (number or "auto" => value), for the lines that have one; checkin = whether
 *         Check in received fish can be pressed; row = the QT row's words; running = the day the page knows it runs from.
 */
function eq_page( $store, $id, $today ) {
	global $settings;
	static $last = array( '', null ); // Drawn again only when something was written since.
	$key = md5( serialize( array( $id, $today, $store->orders, $store->lines, $store->stays, $store->events, $store->setups, count( $store->logs ), $GLOBALS['fh_options'], isset( $GLOBALS['fh_page'] ) ? $GLOBALS['fh_page'] : null ) ) );
	if ( $key === $last[0] ) {
		return $last[1];
	}
	$_GET['order'] = (string) $id;
	ob_start();
	Admin_Workbook::render(
		'arrivals',
		array(
			'store'        => $store,
			'settings'     => $settings,
			'today'        => $today,
			'tables_ok'    => true,
			'can_settings' => true,
			'labels_url'   => '',
		)
	);
	unset( $_GET['order'] );
	$html = (string) ob_get_clean();
	$html = substr( $html, (int) strpos( $html, '<form id="fh-cr-order"' ) );
	$html = (string) preg_replace( '#<template\b.*?</template>#s', '', substr( $html, 0, (int) strpos( $html, '</form>' ) + 7 ) );
	$dom  = new DOMDocument();
	libxml_use_internal_errors( true );
	$dom->loadHTML( '<?xml encoding="utf-8"?>' . $html );
	libxml_clear_errors();
	$named = array(); // The form's fields, in the page's order.
	$marks = array(); // Class or id => elements.
	foreach ( $dom->getElementsByTagName( '*' ) as $el ) {
		if ( $el->hasAttribute( 'name' ) && in_array( $el->nodeName, array( 'input', 'select', 'textarea' ), true ) && ! $el->hasAttribute( 'disabled' ) ) {
			$named[] = $el;
		}
		foreach ( array_filter( explode( ' ', $el->getAttribute( 'class' ) . ' ' . $el->getAttribute( 'id' ) ) ) as $mark ) {
			$marks[ $mark ][] = $el;
		}
	}
	$of = static function ( $mark ) use ( $marks ) {
		return $marks[ $mark ] ?? array();
	};
	$post  = array();
	$tanks = array();
	// serializeArray(): every named field that is not disabled, a box only when it is ticked.
	foreach ( $named as $el ) {
		$type = strtolower( $el->getAttribute( 'type' ) );
		if ( in_array( $type, array( 'file', 'submit', 'button' ), true ) || ( in_array( $type, array( 'checkbox', 'radio' ), true ) && ! $el->hasAttribute( 'checked' ) ) ) {
			continue;
		}
		$name  = $el->getAttribute( 'name' );
		$value = 'textarea' === $el->nodeName ? $el->textContent : $el->getAttribute( 'value' );
		if ( 'select' === $el->nodeName ) {
			$value   = null;
			$choices = array();
			foreach ( $el->getElementsByTagName( 'option' ) as $option ) {
				$choices[ $option->textContent ] = $option->getAttribute( 'value' );
				$value                           = null === $value || $option->hasAttribute( 'selected' ) ? $option->getAttribute( 'value' ) : $value;
			}
			if ( preg_match( '/^lines\[(\d+)\]\[tank_id\]$/', $name, $m ) ) {
				$tanks[ (int) $post['lines'][ $m[1] ]['id'] ] = $choices;
			}
		}
		if ( preg_match( '/^lines\[(\d+)\]\[(\w+)\]$/', $name, $m ) ) {
			$post['lines'][ (int) $m[1] ][ $m[2] ] = (string) $value;
		} else {
			$post[ $name ] = (string) $value;
		}
	}
	// What the script adds: Start QT late (qtLatePost()) and Where these fish are now (earlyWherePost()).
	$tick    = $of( 'fh-cr-qtlate-tick' )[0] ?? null;
	$running = '';
	if ( $tick ) {
		$on      = $tick->hasAttribute( 'checked' );
		$running = $of( 'fh-cr-qtlate' )[0]->getAttribute( 'data-running' );
		$post   += array(
			'qt_late_save'  => '1',
			'qt_late_tick'  => $on ? '1' : '0',
			'qt_late_day'   => $on ? $of( 'fh-cr-qtlate-date' )[0]->getAttribute( 'value' ) : '',
			'qt_late_drawn' => $tick->getAttribute( 'data-pending' ),
		);
	}
	$boxes = $of( 'fh-cr-where-box' );
	if ( $boxes ) {
		$where = array();
		foreach ( $boxes as $box ) {
			if ( $box->hasAttribute( 'checked' ) ) {
				$where[] = $box->getAttribute( 'value' );
			}
		}
		$post += array(
			'early_where_save'  => '1',
			'early_where_drawn' => implode( ',', $where ),
			'early_gen'         => $of( 'fh-cr-where' )[0]->getAttribute( 'data-gen' ),
			'early_where'       => $where,
		);
	}
	$row  = $of( 'fh-cr-early' ) ? $of( 'fh-cr-early' )[0]->getElementsByTagName( 'p' )->item( 0 ) : null;
	$last = array(
		$key,
		array(
			'post'    => $post,
			'tanks'   => $tanks,
			'checkin' => ! $of( 'fh-cr-checkin' )[0]->hasAttribute( 'disabled' ),
			'row'     => $row ? trim( $row->textContent ) : '',
			'running' => $running,
		),
	);
	return $last[1];
}

/**
 * The order's Save from the page as it is drawn. $post: qt (the day in "QT starts on"; null = the tick is off; absent =
 * as drawn), where (ticked buildings; absent = as drawn), then, header, lines (line id => fields typed: only boxes the
 * page has, and in a Tank box only a tank it offers), control (false = a page without Start QT late), gen (a page left
 * open), old_page (true = `lines` is what a page drawn earlier still posts).
 */
function eq_save( $store, $id, $today, array $post = array() ) {
	$page  = eq_page( $store, $id, $today );
	$raw   = $page['post'];
	$typed = $post['lines'] ?? array();
	foreach ( $raw['lines'] as $n => $line ) {
		$line_id = (int) $line['id'];
		foreach ( empty( $post['old_page'] ) ? ( $typed[ $line_id ] ?? array() ) : array() as $field => $value ) {
			if ( ! isset( $line[ $field ] ) || ( 'tank_id' === $field && ! in_array( (string) $value, $page['tanks'][ $line_id ], true ) ) ) {
				check( "the page has a box to type $field = $value on line $line_id", false );
				return array( 'error' => 'no such box' );
			}
		}
		$raw['lines'][ $n ] = array_merge( $line, $typed[ $line_id ] ?? array() );
	}
	if ( false === ( $post['control'] ?? true ) ) {
		$raw = array_diff_key( $raw, array_flip( array( 'qt_late_save', 'qt_late_tick', 'qt_late_day', 'qt_late_drawn', 'early_where_save', 'early_where_drawn', 'early_where', 'early_gen' ) ) );
	} else {
		if ( array_key_exists( 'qt', $post ) ) {
			$raw = array_merge( $raw, array( 'qt_late_save' => '1', 'qt_late_tick' => null === $post['qt'] ? '0' : '1', 'qt_late_day' => (string) $post['qt'] ) );
		}
		if ( isset( $post['where'] ) && ! isset( $raw['early_where'] ) ) {
			check( 'the page has boxes to tick a building in', false );
			return array( 'error' => 'no such box' );
		}
		if ( isset( $post['where'] ) || isset( $post['gen'] ) ) {
			$raw = array_merge( $raw, array( 'early_where_save' => '1', 'early_where_drawn' => $raw['early_where_drawn'] ?? '', 'early_where' => array_map( 'strval', $post['where'] ?? $raw['early_where'] ?? array() ), 'early_gen' => (string) ( $post['gen'] ?? $raw['early_gen'] ) ) );
		}
	}
	return Admin_Workbook::save_order( $store, array_merge( $raw, isset( $post['then'] ) ? array( 'then' => $post['then'] ) : array(), $post['header'] ?? array() ), $id, $today );
}

/**
 * "Check in received fish" as the page does it: the counts saved first (then = checkin), then the check-in. $counts:
 * line id => [ received, doa, tank number ]. $qt: the day the page posts ('' = none). What it writes "now" is put on the
 * tests' clock (the code asks the machine's). $page: a page left open — the press of the QT record it was drawn with
 * (null = the page as it is now); its Save posts the tick and the day it was drawn with ($qt), as a real page does.
 */
function eq_checkin( $store, $id, $today, array $counts, $qt = '', $page = null ) {
	global $settings;
	$drawn = eq_page( $store, $id, $today );
	$gen   = null !== $page ? $page : ( $drawn['post']['early_gen'] ?? null ); // Without the boxes a page knows of no record.
	$lines = array();
	foreach ( $counts as $line_id => $count ) {
		$lines[ $line_id ] = array( 'qty_received' => (string) $count[0], 'qty_doa' => (string) ( $count[1] ?? 0 ) ) + ( ! empty( $count[2] ) ? array( 'tank_id' => (string) tank_id( $store, $count[2] ) ) : array() );
	}
	$saved = eq_save( $store, $id, $today, array( 'lines' => $lines, 'then' => 'checkin' ) + ( null !== $page ? array( 'gen' => $page ) : array() ) + ( null !== $page && '' !== $qt ? array( 'qt' => $qt, 'header' => array( 'qt_late_drawn' => $qt ) ) : array() ) );
	if ( ! empty( $saved['error'] ) ) {
		return $saved;
	}
	$gen  = $saved['early_gen'] ?? $gen;
	$from = $store->events ? max( array_keys( $store->events ) ) : 0;
	$out  = Admin_Workbook::checkin_request( $store, $store->order( $id ), array( 'different' => array_keys( $counts ) ) + ( '' !== $qt ? array( 'qt_start' => $qt ) : array() ) + ( null !== $gen ? array( 'early_gen' => (string) $gen ) : array() ), $today, $settings, 8 );
	$now  = gmdate( 'Y-m-d' );
	$hit  = array();
	foreach ( $store->events as $event_id => $event ) {
		if ( $event_id > $from && $now === substr( (string) $event['event_at'], 0, 10 ) && $now !== $today ) {
			$store->events[ $event_id ]['event_at'] = (string) $store->clock;
			$hit[ (int) $event['stay_id'] ]         = true;
		}
	}
	foreach ( array_keys( $hit ) as $stay_id ) {
		$store->replay( $stay_id, $today, $settings );
	}
	return $out;
}

/** The groups' and stand-ins' names taken out of a sentence. */
function eq_plain( $text ) {
	$one = '(?:\d+ × [^;:,]+, Tank \d+|\d+ groups? of fish order [^ ();,.]+(?: \(Tank [0-9, ]+\))?|fish order [^ ();,.]+ \(not checked in yet\))';
	return (string) preg_replace( '/' . $one . '(?:; ' . $one . ')*/', '<fish>', (string) $text );
}

/**
 * What every screen says of the waters of a room on a day, whoever is counted: per water the To do lines (without the
 * feeding's tanks), the day, the moved bath, the hold; the missed lines with their answers and fingerprints; the runs of
 * each order's fish; the Not checked reasons; the doses the sheet has due.
 */
function eq_view( $store, $today, array $waters = array(), $need = false ) {
	global $settings, $protocols, $fk;
	$room = $store->room( $today, $settings, $protocols );
	$list = $room['todo'];
	$out  = array( 'todo' => array(), 'missed' => array(), 'runs' => array(), 'apart' => array(), 'due' => array() );
	$missed = (array) ( $list['missed'] ?? array() );
	$owner  = array();
	foreach ( (array) ( $store->room_seen()['history']['early'] ?? array() ) as $one ) {
		$owner[ $one['id'] ] = $one['batch_order_ref'] . '@' . $one['water'];
	}
	foreach ( $store->stays as $stay_id => $row ) {
		$stay = $store->stay( $stay_id, $today, $settings );
		if ( $stay && (int) $stay['tank_id'] > 0 ) {
			$owner[ $stay_id ] = ( '' !== (string) ( $stay['batch_order_ref'] ?? '' ) ? $stay['batch_order_ref'] : $stay['species'] ) . '@' . Missed::tank_water( $store->tank( $stay['tank_id'] ) );
		}
	}
	// Two groups on one QT day whose dose words differ (one is not checked for missed steps): the line says the words of
	// the first by tank, as on 0.46.41 — fish not counted have no tank. So the words of every group of the water are compared.
	$words = array();
	foreach ( (array) ( $missed['todo_steps'] ?? array() ) as $id => $steps ) {
		foreach ( (array) $steps as $step ) {
			$words[ explode( '@', $owner[ $id ] )[1] ][ Protocol::tick_key( $step['label'] ) ][ (string) $step['note'] ] = true;
		}
	}
	foreach ( $list['blocks'] as $block ) {
		$water = 'temp' === $block['type'] ? 's' . $block['setup_id'] : 'b' . $block['building_id'];
		if ( ( $waters && ! in_array( $water, $waters, true ) ) || 'clean' === $block['area'] ) {
			continue;
		}
		$items = array();
		foreach ( $block['items'] as $item ) {
			$said = $words[ $water ][ $item['key'] ] ?? array();
			if ( count( $said ) > 0 && 1 < count( $said + array( $item['note'] => true ) ) ) {
				ksort( $said );
				$item['note'] = implode( ' / ', array_keys( $said ) );
			}
			$items[] = 'feed' === $item['kind'] ? array( 'feed', $item['key'] ) : array( $item['key'], $item['label'], $item['kind'], $item['note'], $item['dose'], $item['days'], $item['for'], $item['done'], $item['scope'] );
		}
		$out['todo'][ $water ] = array( 'items' => $items, 'days' => $block['days'], 'day_text' => $block['day_text'], 'moved' => eq_plain( $block['moved']['text'] ?? '' ), 'flag' => $block['flag'], 'open' => Admin_Temp::reading_owed( $block, (array) ( $list['missed'] ?? array() ) ) );
	}
	foreach ( (array) ( $missed['items'] ?? array() ) as $item ) {
		if ( $waters && ! in_array( $item['water'], $waters, true ) ) {
			continue;
		}
		$who = array_values( array_unique( array_map( static function ( $id ) use ( $owner ) { return $owner[ $id ] ?? '?'; }, $item['groups'] ) ) );
		sort( $who );
		$out['missed'][] = array( eq_item_id( $item ), eq_plain( $item['text'] ), $item['kind'], $item['due'], $item['at'] ?? '', $item['log_ok'] ?? null, $who, array_column( Missed::offers( $item, $today, $settings ), 'verb' ) );
	}
	foreach ( (array) ( $missed['waters'] ?? array() ) as $water => $info ) {
		foreach ( $waters && ! in_array( $water, $waters, true ) ? array() : (array) $info['courses'] as $med => $run ) {
			foreach ( $run['per_group'] as $id => $walk ) {
				$out['runs'][ $owner[ $id ] . '|' . $med ][ json_encode( array( $walk['state'], $walk['n'], $walk['needed'], $walk['run_no'], $walk['last'], $walk['next_due'], $walk['shift'], $walk['projected_last'], counted( $walk ) ) ) ] = true;
			}
		}
	}
	foreach ( array( 'shift', 'moves', 'finished', 'todo_steps' ) as $part ) {
		foreach ( (array) ( $missed[ $part ] ?? array() ) as $id => $value ) {
			if ( ! $waters || in_array( explode( '@', $owner[ $id ] ?? '@' )[1], $waters, true ) ) {
				$out['runs'][ $owner[ $id ] . '|' . $part ][ json_encode( $value ) ] = true;
			}
		}
	}
	foreach ( (array) ( $missed['held'] ?? array() ) as $id ) {
		if ( ! $waters || in_array( explode( '@', $owner[ $id ] )[1], $waters, true ) ) {
			$out['runs'][ $owner[ $id ] . '|held' ] = true;
		}
	}
	ksort( $out['runs'] );
	foreach ( (array) ( $missed['not_checked'] ?? array() ) as $entry ) {
		if ( ! $waters || in_array( explode( '@', $owner[ $entry['id'] ] )[1], $waters, true ) ) {
			// (The batches a joiner came into are named in the order of their tanks: which come first is no difference.)
			$reason = (string) preg_replace_callback( '/where (.+?) (was|were) already/', static function ( $m ) {
				$names = preg_split( '/, | and /', $m[1] );
				sort( $names );
				return 'where ' . implode( ', ', $names ) . ' already';
			}, $entry['reason'] );
			$out['apart'][ $owner[ $entry['id'] ] . '|' . $entry['ref'] . '|' . $reason ] = true;
		}
	}
	ksort( $out['apart'] );
	foreach ( array( 5 => 511, 6 => 611 ) as $building => $number ) {
		if ( ! $waters || in_array( 'b' . $building, $waters, true ) ) {
			$due = array_map( 'json_encode', Dose::waters( $store, $store->tank_by_number( $number ), $today, $settings, $protocols )['system']['items'] );
			$due = array_values( array_unique( $due ) );
			sort( $due );
			$out['due'][ 'b' . $building ] = $due;
		}
	}
	if ( $need ) {
		$out['need'] = Shelf_Need::look( $store->room_seen(), $today, $settings, $protocols, true, array( 'metro', $fk, 'formalin', 'copper' ), Medications::from_settings( $settings ) );
	}
	return $out;
}

/** A line's id without the group it names (a hold's line is named after its first group). */
function eq_item_id( array $item ) {
	return 'copper_start' === $item['kind'] ? implode( '|', array_slice( explode( '|', $item['id'] ), 0, 3 ) ) : (string) $item['id'];
}

/** The first difference of two views, in words ('' = none). */
function eq_diff( array $a, array $b, $path = '' ) {
	foreach ( array_unique( array_merge( array_keys( $a ), array_keys( $b ) ) ) as $key ) {
		$x = $a[ $key ] ?? '(none)';
		$y = $b[ $key ] ?? '(none)';
		if ( $x === $y ) {
			continue;
		}
		return is_array( $x ) && is_array( $y ) && 'apart' !== $key ? eq_diff( $x, $y, $path . '/' . $key ) : $path . '/' . $key . ': ' . json_encode( $x, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) . ' <> ' . json_encode( $y, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
	}
	return '';
}

/** Everything stored of the fish and the orders (what nothing may write before the count). */
function eq_stored( $store ) {
	return array(
		'stays'  => $store->stays,
		'events' => $store->events,
		'lines'  => $store->lines,
		'orders' => $store->orders,
		'shares' => $store->box_shares ?? null,
	);
}

/** The early lines of a day's list: water => texts. */
function eq_grey( $store, $today ) {
	global $settings, $protocols;
	$out = array();
	foreach ( $store->room( $today, $settings, $protocols )['todo']['blocks'] as $block ) {
		foreach ( (array) ( $block['early'] ?? array() ) as $line ) {
			$out[ 'temp' === $block['type'] ? 's' . $block['setup_id'] : 'b' . $block['building_id'] ][] = $line['text'];
		}
	}
	return $out;
}

/* ------------------------------------------------------------------ */
/*  One fish order, press by press                                     */
/* ------------------------------------------------------------------ */

/** A new room on a day; the undo hook of the site on its store. */
function od_room( $today ) {
	Qt_Start::keep_pending( 1, '' );
	foreach ( array( Early_Qt::OPTION, Qt_Start::PENDING_OPTION, Qt_Start::ORDER_DAYS_OPTION, Splits::OPTION ) as $option ) {
		delete_option( $option );
	}
	$s        = fresh();
	$s->clock = $today . ' 14:14:00';
	od_hook( $s );
	return $s;
}
/** The undo hook of the site, on a store. */
function od_hook( $s ) {
	$GLOBALS['fh_actions']['fishotel_cleanroom_event_recorded'] = array(
		array(
			static function ( $stay_id, $event_id, $data ) use ( $s ) {
				if ( 'arrival' === (string) $data['type'] && 0 === strpos( (string) $data['note'], Replay::NOTE_UNDO ) ) {
					Early_Qt_Order::given_back( $s, $stay_id, substr( (string) $s->clock, 0, 10 ), 8 );
				}
			},
			3,
		),
	);
}
function od_day( $s, $day ) {
	$s->clock = $day . ' 15:00:00';
	return $day;
}
/** The three lines of the design's order. */
function od_lines( $tank = 0 ) {
	return array( array( 'Test Goby', 10, $tank ), array( 'Test Blenny', 6, $tank ), array( 'Test Wrasse', 4, $tank ) );
}
function od_ids( $s, $id ) {
	return array_map( 'intval', array_column( $s->order( $id )['lines'], 'id' ) );
}
/** To do's lines of a water that are open or done, without the feeding: "label" / "label*" (done). */
function od_todo( $s, $day, $water ) {
	$out = array();
	foreach ( eq_view( $s, $day, array( $water ) )['todo'][ $water ]['items'] ?? array() as $item ) {
		if ( 'feed' !== $item[0] ) {
			$out[] = $item[1] . ( $item[7] ? '*' : '' );
		}
	}
	return $out;
}
function od_missed( $s, $day ) {
	return array_map( 'eq_plain', texts( m( $s, $day ) ) );
}
function od_panel( $s, $id, $today ) {
	global $settings;
	$order = $s->order( $id );
	return Early_Qt_Order::panel( $s, $order, Orders::emptied_lines( $s, $order['lines'], $today, $settings ), array( $s->building( 5 ), $s->building( 6 ) ), $today, $settings );
}
function od_press( $s, $id, $op, $today, array $raw = array() ) {
	global $settings;
	return Early_Qt_Order::press( $s, $s->order( $id ), $op, $raw + array( 'early_gen' => od_panel( $s, $id, $today )['gen'] ), $today, $settings, 8 );
}
function od_notes( $s ) {
	return array_values( array_filter( array_map( static function ( $row ) { return 'note' === $row['kind'] ? Early_Qt::strip( $row['note'] ) : ''; }, $s->logs ) ) );
}
/** Copper on the first day, a test a day, metro on its days: a building's work from a start through a day. */
function od_work( $s, $bid, $start, $through ) {
	perfect( $s, $bid, $start, $start, $through );
}
/** A group's arrival taken back, as the Undo on History or on its tank does. */
function od_undo( $s, $line, $today ) {
	global $base, $settings;
	$stay = $s->stay( (int) $line['stay_id'], $today, $settings );
	foreach ( array_reverse( (array) $s->events( (int) $stay['id'] ) ) as $event ) {
		if ( 'arrival' === (string) $event['type'] && (int) $event['qty'] > 0 ) {
			return (bool) $s->undo_event( $stay, $event, $base, $today, $settings );
		}
	}
	return false;
}
/** One more bag of a line, put in with the phone, on the tests' clock (the code asks the machine's): its answer in words. */
function od_bag( $s, $o, $line, $qty, $day, $key, $tank = 611 ) {
	global $settings;
	$from = $s->events ? max( array_keys( $s->events ) ) : 0;
	$out  = Unpack_Bag::put( $s, $o, array( 'line_id' => $line, 'qty' => $qty, 'dead' => 0, 'parts' => array( array( 'tank' => $tank, 'qty' => $qty ) ), 'key' => $key, 'different' => 1, 'late' => 1 ), array( 'actor_id' => 8 ), $day, $settings );
	foreach ( array_keys( $s->events ) as $id ) {
		if ( $id > $from ) {
			$s->events[ $id ]['event_at'] = (string) $s->clock;
			$s->replay( (int) $s->events[ $id ]['stay_id'], $day, $settings );
		}
	}
	return (string) ( $out['error'] ?? $out['message'] );
}
/** The last arrival (or loss) of a line that still stands taken back, and the line's counts worked out again, as every Undo does it. */
function od_undo_last( $s, $o, $line, $day, $type = 'arrival' ) {
	global $base, $settings;
	$at     = array_column( $s->order( $o )['lines'], null, 'id' )[ $line ];
	$stay   = $s->stay( (int) $at['stay_id'], $day, $settings );
	$events = (array) $s->events( (int) $stay['id'] );
	foreach ( array_reverse( $events ) as $event ) {
		if ( $type === (string) $event['type'] && 0 !== strpos( (string) $event['note'], Replay::NOTE_UNDO ) && ! Replay::is_undone( $events, (int) $event['id'] ) ) {
			$done = (bool) $s->undo_event( $stay, $event, $base, $day, $settings );
			Unpack_Bag::after_event( $s, (int) $stay['id'], $day, $settings );
			return $done;
		}
	}
	return false;
}
/** The tank number each line's group stands in, species => number (0 = no group). */
function od_where( $s, $id, $today ) {
	global $settings;
	$out = array();
	foreach ( $s->order( $id )['lines'] as $line ) {
		$stay                             = $line['stay_id'] ? $s->stay( (int) $line['stay_id'], $today, $settings ) : null;
		$out[ (string) $line['species'] ] = $stay && (int) $stay['qty_live'] > 0 ? (int) $s->tank( $stay['tank_id'] )['number'] : 0;
	}
	return $out;
}
