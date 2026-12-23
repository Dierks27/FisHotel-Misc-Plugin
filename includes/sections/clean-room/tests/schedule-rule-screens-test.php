<?php
/**
 * A step's day by a rule (0.46.41) on its screens: the schedule editor in
 * Settings (what it draws, what it posts, who may, what is refused), and a
 * temporary tank's own copy — its days, its editor on the Board, the
 * phone's −1 / +1 day and Remove, its To do, its log.
 *
 * Run from the plugin root:  php includes/sections/clean-room/tests/schedule-rule-screens-test.php
 */

require_once __DIR__ . '/wp-stubs.php';
require_once __DIR__ . '/missed-helpers.php';
require_once __DIR__ . '/schedule-rule-helpers.php';

use FisHotel\Misc\Sections\Clean_Room\Admin;
use FisHotel\Misc\Sections\Clean_Room\Admin_Temp;
use FisHotel\Misc\Sections\Clean_Room\Clean_Room;
use FisHotel\Misc\Sections\Clean_Room\Front_Desk;
use FisHotel\Misc\Sections\Clean_Room\Missed;
use FisHotel\Misc\Sections\Clean_Room\Protocol;
use FisHotel\Misc\Sections\Clean_Room\Settings;
use FisHotel\Misc\Sections\Clean_Room\Store;
use FisHotel\Misc\Sections\Clean_Room\Temp_Tanks;

// What WordPress has and the stubs do not: enough to draw the two editors here.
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
if ( ! function_exists( 'wp_nonce_field' ) ) {
	function wp_nonce_field( $action = -1 ) {
		echo '<input type="hidden" name="_wpnonce" value="' . esc_attr( wp_create_nonce( $action ) ) . '">';
	}
}
foreach ( array( 'selected', 'checked', 'disabled' ) as $fh_word ) {
	if ( ! function_exists( $fh_word ) ) {
		eval( 'function ' . $fh_word . '( $a, $b = true, $echo = true ) { $o = (string) $a === (string) $b ? " ' . $fh_word . '=\"' . $fh_word . '\"" : ""; if ( $echo ) { echo $o; } return $o; }' ); // phpcs:ignore Squiz.PHP.Eval.Discouraged -- three one-line template stubs.
	}
}

$one   = $fname . ' 1';
$two   = $fname . ' 2';
$rule  = rr_owner_steps();
$plain = Settings::protocols();

/** The Treatment schedules form of the Settings tab, for one schedule. */
function form_of( array $protocol, $template_name = '14 Day CM' ) {
	$view  = (string) file_get_contents( dirname( __DIR__ ) . '/views/settings.php' );
	$from  = strpos( $view, '<?php /* ── Protocol ' );
	$to    = strpos( $view, '<?php /* ── Missed steps' );
	preg_match_all( '/^use [^;]+;$/m', $view, $uses );
	$protocols = array( 'default' => $template_name, 'templates' => array( $template_name => $protocol ) );
	$used_for  = array();
	ob_start();
	eval( implode( "\n", $uses[0] ) . ' ?>' . substr( $view, $from, $to - $from ) ); // phpcs:ignore Squiz.PHP.Eval.Discouraged -- the tab's own markup, one card of it.
	return (string) ob_get_clean();
}
function dom_of( $html ) {
	$dom = new DOMDocument();
	libxml_use_internal_errors( true );
	$dom->loadHTML( '<?xml encoding="utf-8"?>' . $html );
	libxml_clear_errors();
	return new DOMXPath( $dom );
}
/** What a table of steps would post, as drawn, no script run: name (or data-field) => value per row. */
function rows_of( DOMXPath $x, $attr ) {
	$rows = array();
	foreach ( $x->query( '//table[contains(@class,"fh-cr-steps")]/tbody/tr' ) as $i => $tr ) {
		foreach ( $x->query( './/input|.//select', $tr ) as $field ) {
			$name = $field->getAttribute( $attr );
			if ( 'name' === $attr ) {
				check( 'the row\'s place is in the name', 1 === preg_match( '/^steps\[' . $i . '\]\[(\w+)\]$/', $name, $m ) );
				$name = $m[1];
			}
			if ( 'select' === $field->nodeName ) {
				$picked = $x->query( './/option[@selected]', $field );
				$first  = $x->query( './/option', $field );
				$value  = ( $picked->length ? $picked->item( 0 ) : $first->item( 0 ) )->getAttribute( 'value' );
			} else {
				$value = $field->getAttribute( 'value' );
			}
			$rows[ $i ][ $name ] = $value;
		}
	}
	return $rows;
}

echo "1. Settings: the form as drawn, without a script, posts back what it was drawn from\n";
ob_start(); // (One line per field: only their count is of interest.)
$x    = dom_of( form_of( $rule ) );
$rows = rows_of( $x, 'name' );
$told = ob_get_clean();
check( 'every field of every row names its own row', false === strpos( $told, 'FAIL' ) && substr_count( $told, '  ok' ) >= 88, (string) substr_count( $told, '  ok' ) );
$read = Protocol::from_form( $rows );
check( 'the owner\'s rules: the same steps, byte for byte', array() === $read['errors'] && serialize( $rule ) === serialize( $read['steps'] ), json_encode( $read['errors'] ) );
ob_start();
$mine      = rows_of( dom_of( form_of( Protocol::seed() ) ), 'name' );
$mine_rows = $mine;
ob_end_clean();
check( 'a schedule without a rule: the same, byte for byte', serialize( Protocol::seed() ) === serialize( Protocol::from_form( $mine )['steps'] ) );
$long = Protocol::normalize( array( Protocol::step( 'Up', 'other', 2, 3, 9 ), array( 'label' => 'Me <b>"', 'kind' => 'test', 'day' => 1, 'every' => 2, 'rule' => array( 'type' => 'after', 'days' => 4, 'step' => 'up', 'for' => 5 ) ) ) );
ob_start();
$back = Protocol::from_form( rows_of( dom_of( form_of( $long ) ), 'name' ) );
ob_end_clean();
check( 'a repeat with a last day, a name with < and quotes: the same', $long === $back['steps'], json_encode( $back ) );
$tr = $x->query( '//table[@id="fh-cr-protocol-table"]/tbody/tr' );
check( 'the choice of each row is on the row (what the page shows of it)', 'day' === $tr->item( 0 )->getAttribute( 'data-when' ) && 'weekday' === $tr->item( 5 )->getAttribute( 'data-when' ) && 'after' === $tr->item( 6 )->getAttribute( 'data-when' ) );
check( '"6 days after" offers only the steps above it, by name', array( 'choose a step', 'Feed', 'Copper Power to 2.0', 'Copper Power to 2.4', 'Copper test', 'Metronidazole', $one ) === array_map( static function ( $option ) {
	return trim( $option->textContent );
}, iterator_to_array( $x->query( './/select[contains(@class,"fh-cr-stepday__after")]/option', $tr->item( 6 ) ) ) ) );
check( 'every box of the choice has a name for a screen reader', 0 === $x->query( '//div[@class="fh-cr-stepday"]//*[self::input or self::select][not(@aria-label)]' )->length );
$line = "$one, $two — QT start Mon: day 3 and day 9 (Wed, Tue) · Tue: day 2 and day 8 · Wed: day 8 and day 14 · Thu: day 7 and day 13 · Fri: day 6 and day 12 · Sat: day 5 and day 11 · Sun: day 4 and day 10";
check( 'the quiet line under the table, read out when it changes', $line === trim( $x->query( '//p[contains(@class,"fh-cr-week-line")][@aria-live="polite"]' )->item( 0 )->textContent ) );
check( '…empty for a schedule without a rule', false !== strpos( form_of( Protocol::seed() ), 'aria-live="polite"></p>' ) );
$when_text = static function ( $steps ) {
	$x = dom_of( form_of( $steps ) );
	return array_map( static function ( $tr ) {
		return $tr->getAttribute( 'data-once' );
	}, iterator_to_array( $x->query( '//table[@id="fh-cr-protocol-table"]/tbody/tr' ) ) );
};
check( '"days in all" stands by a step that repeats only (the row says which is done once)', array( '1', '0' ) === $when_text( Protocol::normalize( array(
	array( 'label' => 'Once', 'kind' => 'test', 'day' => 1, 'rule' => array( 'type' => 'weekday', 'weekday' => 3 ) ),
	array( 'label' => 'Again', 'kind' => 'test', 'day' => 1, 'every' => 2, 'rule' => array( 'type' => 'weekday', 'weekday' => 3, 'for' => 5 ) ),
) ) ) );
check( 'a place by the Save button for what it answered', 1 === $x->query( '//p[contains(@class,"fh-cr-protocol-said")][@role="status"]' )->length );
check( 'no code of a rule is on the page for a person to read', 0 === preg_match( '/>[^<]*(weekday|after_days|"type")[^<]*</', str_replace( 'first weekday after', '', form_of( $rule ) ) ) );
check( 'the run\'s sentence: a full run, for every QT start day', array( $fname . ': 2 on this schedule — a full run.' ) === array_values( array_filter( Missed::template_sentences( $rule, Missed::option() ), static function ( $text ) use ( $fname ) {
	return 0 === strpos( $text, $fname );
} ) ) && Missed::template_sentences( Protocol::seed(), Missed::option() ) === Missed::template_sentences( $rule, Missed::option() ) );
$odd          = Protocol::seed();
$odd[5]['rule'] = array( 'type' => 'weekday', 'weekday' => 3 ); // The second stays on day 14.
$odd          = Missed::template_sentences( Protocol::normalize( $odd ), Missed::option() );
check( 'days that make a run only for some QT start days say for which', 1 === count( preg_grep( '/^QT start Wed: .* a full run\.$/', $odd ) ) && 1 === count( preg_grep( '/^QT start Mon: .* here is 11 days apart/', $odd ) ), json_encode( $odd ) );

echo "2. Settings: Save, the line before Save, and who may\n";
$save = static function ( array $rows ) use ( $plain ) {
	return Settings::apply_protocol_op( $plain, 'save', array( 'template' => '14 Day CM', 'steps' => $rows ) );
};
$r = $save( $rows );
check( 'saved: the rule is in the schedule, the other schedules untouched', empty( $r['error'] ) && $rule === $r['protocols']['templates']['14 Day CM'] && array_diff_key( $plain['templates'], array( '14 Day CM' => 1 ) ) === array_diff_key( $r['protocols']['templates'], array( '14 Day CM' => 1 ) ) );
$bad       = $rows;
unset( $bad[5] );
$r = $save( $bad );
check( 'the followed step removed: refused, nothing saved', "\"$two\" follows a step that is not in the list any more. Choose the step it follows, or give it a day number. Nothing was saved." === ( $r['error'] ?? '' ), json_encode( $r ) );
$bad               = $rows;
$bad[5]['label']   = 'First treatment';
$r                 = $save( $bad );
check( 'the followed step renamed in the same save: the chain goes with it', empty( $r['error'] ) && 'First treatment' === $r['protocols']['templates']['14 Day CM'][6]['rule']['step'] );
$bad               = $rows;
$bad[6]['after']   = '6';
check( 'a chain to itself: refused', ! empty( $save( $bad )['error'] ) );
$mine              = $plain;
$mine['templates']['14 Day CM'] = $rule;
$r                 = Settings::apply_protocol_op( $mine, 'reset', array( 'template' => '14 Day CM' ) );
check( 'Reset to the workbook\'s schedule: the seed, with no rule', Protocol::seed() === $r['protocols']['templates']['14 Day CM'] );
$r                 = Settings::apply_protocol_op( $mine, 'rename', array( 'template' => '14 Day CM', 'name' => 'Mine' ) );
check( 'renamed: the schedule keeps its rules', $rule === $r['protocols']['templates']['Mine'] );
$ajax = static function ( array $post, $user = 8, $nonce = null ) {
	$was                               = $GLOBALS['fh_current_user'];
	$GLOBALS['fh_current_user']        = $user;
	$_POST                             = $post + array( 'action' => 'fishotel_cleanroom_protocol' );
	$_REQUEST                          = array( '_wpnonce' => null === $nonce ? wp_create_nonce( Settings::NONCE_ACTION ) : $nonce );
	$before                            = serialize( array( get_option( Protocol::OPTION_KEY, null ), get_option( Missed::OPTION, null ) ) );
	$answer                            = null;
	try {
		( new ReflectionClass( Settings::class ) )->newInstanceWithoutConstructor()->save_protocol();
	} catch ( Fh_Test_Json $reply ) {
		$answer = $reply;
	}
	$GLOBALS['fh_current_user'] = $was;
	$_POST                      = array();
	$_REQUEST                   = array();
	return array( $answer, $before === serialize( array( get_option( Protocol::OPTION_KEY, null ), get_option( Missed::OPTION, null ) ) ) );
};
$GLOBALS['fh_user_caps'][ Clean_Room::SETTINGS_CAPABILITY ] = array( 8 );
list( $reply, $same ) = $ajax( array( 'op' => 'preview', 'template' => '14 Day CM', 'steps' => $rows ) );
check( 'the line before Save: worked out by the server, nothing written', $reply->success && true === $reply->data['ok'] && $line === $reply->data['line'] && $same );
list( $reply, $same ) = $ajax( array( 'op' => 'preview', 'steps' => array_diff_key( $rows, array( 5 => 1 ) ) ) );
check( '…what is wrong, in the words a save says', $reply->success && false === $reply->data['ok'] && false !== strpos( $reply->data['line'], 'not in the list any more' ) && $same );
check( '…not without the right, nor with a wrong nonce', 403 === $ajax( array( 'op' => 'preview', 'steps' => $rows ), 9 )[0]->status && 403 === $ajax( array( 'op' => 'preview', 'steps' => $rows ), 8, 'x' )[0]->status );
list( $reply, $same ) = $ajax( array( 'op' => 'save', 'template' => '14 Day CM', 'steps' => array_diff_key( $rows, array( 5 => 1 ) ) ) );
$GLOBALS['wpdb'] = (object) array( 'prefix' => 'wp_' );
$first_reply = $ajax( array( 'op' => 'save', 'template' => '14 Day CM', 'steps' => $rows ) )[0];
$first_save = $first_reply->data['message'];
$again      = $ajax( array( 'op' => 'save', 'template' => '14 Day CM', 'steps' => $rows ) )[0]->data['message'];
$tomorrow   = 'A first dose that this change puts on today is asked from tomorrow: to keep it on today, give it and log it today.';
check( 'a rule saved: the message says what becomes of a dose that falls on today', '"14 Day CM" saved: ' . count( $rule ) . ' steps. ' . Settings::plan_words( 'save' ) . ' ' . $tomorrow === $first_save, $first_save );
check( '…not when nothing changed', false === strpos( $again, $tomorrow ), $again );
check( '…and hands back the sentences above the table, as they are now', Missed::template_sentences( $rule, Missed::option() ) === ( $first_reply->data['runs'] ?? null ) && array() !== $first_reply->data['runs'] );
Settings::save_protocols( $plain );
$as_ever = $ajax( array( 'op' => 'save', 'template' => '14 Day CM', 'steps' => $mine_rows ) )[0]->data['message'];
check( '…nor for a schedule of day numbers: the words of before', '"14 Day CM" saved: ' . count( $rule ) . ' steps. ' . Settings::plan_words( 'save' ) === $as_ever, $as_ever );
Settings::save_protocols( $plain );
unset( $GLOBALS['wpdb'] );
$by_hand = 'Fish on To do\'s list "Not checked for missed steps" go by the new days alone: when they had their first dose and not yet the second, the second can be asked too soon, or not at all. Count its days by hand from the first dose.';
/** What a save of the owner's rule says on the day of a batch's first dose; $joined: the batch came into a quarantine already running ('tank': into a temporary tank; 'other': the building runs another schedule). */
$said_with = static function ( array $was, array $now, $joined ) use ( $plain ) {
	$protocols = Settings::save_protocols( $plain );
	$s         = fresh( array( 'since' => '2026-11-01' ) );
	$s->clock  = '2026-12-01 12:00:00';
	if ( true === $joined || 'other' === $joined ) {
		group( $s, 511, 'Test Goby', 2, '2026-12-01' );
	}
	$s->buildings[5]['schedule'] = 'other' === $joined ? 'Trifecta' : '';
	$s->clock                    = '2026-12-07 12:00:00';
	if ( 'tank' === $joined ) {
		$s->insert_setup( array( 'tank_id' => tank_id( $s, 901 ), 'slot' => 1, 'name' => 'Hospital', 'kind' => 'quarantine', 'purpose' => 'test', 'gallons' => 30, 'template' => '14 Day CM', 'steps' => Protocol::seed(), 'start_date' => '2026-12-07' ) );
	}
	$who = group( $s, 'tank' === $joined ? 901 : 512, 'Test Wrasse', 2, '2026-12-07' );
	check( 'the batch is on the list, or not', (bool) $joined === isset( not_checked_of( m( $s, '2026-12-14' ) )[ $who ] ) );
	$protocols['templates']['14 Day CM'] = $now;
	return Settings::save_words( $s, 'save', $was, $now, $protocols, '2026-12-14' );
};
$words = Settings::plan_words( 'save' ) . ' ' . $tomorrow;
check_same( 'a batch that is not checked for missed steps is in quarantine: the message says to count its second dose by hand', $words . ' ' . $by_hand, $said_with( Protocol::seed(), $rule, true ) );
check_same( '…none is: not a word of it', $words, $said_with( Protocol::seed(), $rule, false ) );
check_same( '…one in a temporary tank, or in a building on another schedule: this change does not reach it, not a word', array( $words, $words ), array( $said_with( Protocol::seed(), $rule, 'tank' ), $said_with( Protocol::seed(), $rule, 'other' ) ) );
check_same( '…nothing changed, or a schedule of day numbers: the words of before', array( Settings::plan_words( 'save' ), Settings::plan_words( 'save' ) ), array( $said_with( $rule, $rule, true ), $said_with( $rule, Protocol::seed(), true ) ) );
Settings::save_protocols( $plain );
check( 'a refused save: 400, the sentence, nothing written', ! $reply->success && 400 === $reply->status && false !== strpos( $reply->data['message'], 'Nothing was saved.' ) && $same );

echo "3. A temporary tank: its own copy, on its own treatment start\n";
$protocols = Settings::save_protocols( $mine );
$start     = '2026-12-11'; // A Friday: Wednesday is day 6, the Tuesday after it day 12.
$set_up    = static function ( $steps = null ) use ( $start ) {
	global $protocols;
	$s        = fresh();
	$s->clock = $start . ' 15:00:00';
	$s->insert_setup( array( 'tank_id' => tank_id( $s, 901 ), 'slot' => 1, 'name' => 'Hospital', 'kind' => 'quarantine', 'purpose' => 'test', 'gallons' => 30, 'template' => '14 Day CM', 'steps' => null === $steps ? Temp_Tanks::copy_steps( '14 Day CM', $protocols ) : $steps, 'start_date' => $start ) );
	return $s;
};
$s = $set_up();
check( 'the copy carries the rule (stored as the table stores it)', $rule === $s->setup( 1 )['steps'] );
$asked = static function ( $s, $from, $days = 24 ) {
	global $settings, $protocols, $fname;
	$out = array();
	for ( $n = 0; $n < $days; $n++ ) {
		$today = FisHotel\Misc\Sections\Clean_Room\Replay::add_days( $from, $n );
		foreach ( $s->room( $today, $settings, $protocols )['todo']['blocks'] as $block ) {
			foreach ( 'temp' === $block['type'] ? $block['items'] : array() as $item ) {
				if ( 0 === strpos( $item['label'], $fname ) ) {
					$out[] = $today;
				}
			}
		}
	}
	return $out;
};
check( 'its To do: 12-16 (Wed) and 12-22 (Tue)', array( '2026-12-16', '2026-12-22' ) === $asked( $s, $start ), json_encode( $asked( $s, $start ) ) );
$screen = Front_Desk::slot_screen( $s->tank_by_number( 901 ), $start )['setup']['steps'];
check( 'the phone: the day here, and the rule in words', 6 === $screen[5]['day'] && 'day 6 · first Wednesday after treatment start' === $screen[5]['when'] && 'day 12 · 6 days after ' . $one === $screen[6]['when'] && 'day 16' === $screen[7]['when'], json_encode( array_column( $screen, 'when' ) ) );
$shown = Temp_Tanks::preview( $mine['templates']['14 Day CM'] );
check( 'the set-up sheet, before there is a day 1: the rule, on ITS treatment start', 'first Wednesday after treatment start' === array_column( $shown, 'when', 'label' )[ $one ] );
Temp_Tanks::edit( $s, $s->setup( 1 ), array( 'start_date' => '2026-12-14' ), array( 'today' => '2026-12-14' ) );
check( 'the treatment start moved to Monday 12-14: the days are that start\'s', array( '2026-12-16', '2026-12-22' ) === $asked( $s, '2026-12-14' ) && 3 === Front_Desk::slot_screen( $s->tank_by_number( 901 ), $start )['setup']['steps'][5]['day'] );
$s = $set_up();
$s->log_tank( tank_id( $s, 901 ), array( 'kind' => 'dose', 'value' => 0.3, 'note' => Protocol::dose_text( $fk, 0.3, 'g' ), 'logged_at' => Store::site_noon_utc( '2026-12-16' ) ) );
$ran = Temp_Tanks::history( $s, $s->setup( 1 ) );
check( 'its log: the dose of 12-16 is on the step\'s day 6', false !== strpos( json_encode( $ran, JSON_UNESCAPED_UNICODE ), '"when":"day 6 · first Wednesday after treatment start","done":[6]' ), json_encode( $ran, JSON_UNESCAPED_UNICODE ) );

echo "4. Moved by hand: an ordinary day number, and the page says so\n";
$step = static function ( $s, $op, array $raw ) {
	$done = Temp_Tanks::change_steps( $s, $s->setup( 1 ), $op, $raw );
	return $done['ok'] ? $done['message'] : 'ERROR ' . implode( ' ', $done['errors'] );
};
$s    = $set_up();
$said = $step( $s, 'move', array( 'index' => 5, 'days' => 1 ) );
check( '+1 day on the first dose: day 7, no rule any more', 7 === $s->setup( 1 )['steps'][5]['day'] && ! isset( $s->setup( 1 )['steps'][5]['rule'] ) );
check( '…the second still follows it, so it moves too — all of it said', "Now day number 7; $two moves too. $one no longer goes by \"first Wednesday after treatment start\". $two comes 6 days after $one: day 13 now. For this tank only." === $said, $said );
check( '…and To do asks them there', array( '2026-12-17', '2026-12-23' ) === $asked( $s, $start ) );
$s    = $set_up();
$said = $step( $s, 'move', array( 'index' => 6, 'days' => -2 ) );
check( 'the second moved alone: day 10, no chain any more; the first stays', "Now day number 10. $two no longer goes by \"6 days after $one\". For this tank only." === $said && array( '2026-12-16', '2026-12-20' ) === $asked( $s, $start ), $said );
$s    = $set_up();
$said = $step( $s, 'remove', array( 'index' => 5 ) );
check( 'the first removed: the second stays on its day, as a day number', "Removed: $one, for this tank only. $two followed it and stays on day 12." === $said && 12 === $s->setup( 1 )['steps'][5]['day'] && ! isset( $s->setup( 1 )['steps'][5]['rule'] ) && array( '2026-12-22' ) === $asked( $s, $start ), $said );
$chain = rr_owner_steps();
$chain = Protocol::normalize( array_merge( array_slice( $chain, 0, 7 ), array( array( 'label' => 'Rinse', 'kind' => 'other', 'day' => 1, 'every' => 2, 'rule' => array( 'type' => 'after', 'days' => 1, 'step' => $two, 'for' => 5 ) ) ) ) );
$s     = $set_up( $chain );
$said  = $step( $s, 'move', array( 'index' => 5, 'days' => 1 ) );
check( 'a chain on a chain: every step that moved is named, the new part first', "Now day number 7; $two and Rinse move too. $one no longer goes by \"first Wednesday after treatment start\". $two comes 6 days after $one: day 13 now. Rinse comes 1 day after $two, every 2 days for 5 days: days 14, 16, 18 now. For this tank only." === $said, $said );
$said  = $step( $s, 'move', array( 'index' => 7, 'days' => 1 ) );
check( 'a repeat moved by hand: its day numbers', "Now by day number: days 15, 17, 19. Rinse no longer goes by \"1 day after $two, every 2 days for 5 days\". For this tank only." === $said, $said );
$said  = $step( $s, 'move', array( 'index' => 5, 'days' => 1 ) );
check( 'a day number that another step follows: that first too', "Now day 8; $two moves too. $two comes 6 days after $one: day 14 now. For this tank only." === $said, $said );
$far  = Protocol::normalize( array( Protocol::step( 'Up', 'other', 2 ), array( 'label' => 'Me', 'kind' => 'other', 'day' => 1, 'rule' => array( 'type' => 'after', 'days' => 118, 'step' => 'Up' ) ) ) );
$s    = $set_up( $far );
check( 'a move that would push the one that follows past day 120: refused, nothing changes', 'ERROR Me follows it and would fall after day 120.' === $step( $s, 'move', array( 'index' => 0, 'days' => 1 ) ) && $far === $s->setup( 1 )['steps'] );
$s    = $set_up( Protocol::seed() );
check( 'a schedule without a rule: the words and the steps as before', "$one is now day 9, for this tank only." === $step( $s, 'move', array( 'index' => 5, 'days' => 1 ) ) && "Removed: $one, for this tank only." === $step( $s, 'remove', array( 'index' => 5 ) ) );

$far  = Protocol::normalize( array( Protocol::step( 'Up', 'other', 2 ), array( 'label' => 'Me', 'kind' => 'other', 'day' => 1, 'rule' => array( 'type' => 'after', 'days' => 8, 'step' => 'Up' ) ), array( 'label' => 'Too', 'kind' => 'other', 'day' => 1, 'rule' => array( 'type' => 'after', 'days' => 110, 'step' => 'Me' ) ) ) );
$s    = $set_up( $far );
check( '…also when it is the one after that: named, nothing changes', 'ERROR Too follows it and would fall after day 120.' === $step( $s, 'move', array( 'index' => 0, 'days' => 1 ) ) && $far === $s->setup( 1 )['steps'] );

echo "5. The tank's own editor on the Board\n";
$s     = $set_up();
$board = static function ( $s, $today ) {
	global $settings, $protocols;
	$room       = $s->room( $today, $settings, $protocols );
	$temp       = Admin_Temp::board( $s, $room['tanks'], $protocols, $today );
	$sizes      = array();
	$fh_species = '';
	$origins    = array();
	$todo       = $room['todo'];
	ob_start();
	include dirname( __DIR__ ) . '/views/board-temp.php';
	return (string) ob_get_clean();
};
$html = $board( $s, $start );
$x    = dom_of( $html );
$rows = rows_of( $x, 'data-field' );
check( 'the page says what the rules come to in this tank', false !== strpos( html_entity_decode( $html, ENT_QUOTES ), "In this tank: $one day 6 (Wed 12-16-26) · $two day 12 (Tue 12-22-26)" ) );
check( 'its rows, as drawn, are its steps (a tank is its own place: "anywhere", as ever)', array_map( static function ( $one_step ) {
	return array_merge( $one_step, array( 'where' => 'any' ) );
}, $rule ) === Protocol::from_form( $rows )['steps'], json_encode( Protocol::from_form( $rows )['errors'] ) );
check( 'it counts from its treatment start, and says so — never "QT start"', false === strpos( $x->query( '//form[@data-panel="steps"]' )->item( 0 )->textContent, 'QT start' ) && 0 < substr_count( $x->query( '//form[@data-panel="steps"]' )->item( 0 )->textContent, 'after treatment start' ) );
$post = static function ( $s, array $rows ) use ( $start ) {
	global $settings;
	$setup = $s->setup( 1 );
	return Admin_Temp::request( $s, array( 'nonce' => wp_create_nonce( Admin::NONCE_AJAX ), 'act' => 'setup_steps', 'op' => 'save', 'tank' => 901, 'setup_id' => 1, 'seen' => Temp_Tanks::seen( $setup ), 'steps' => $rows ), $start, $settings );
};
$new                    = $rows;
$new[5]['weekday']      = '4'; // Thursday.
$new[6]['after_days']   = '7';
$r                      = $post( $s, $new );
check( 'saved: the first Thursday, 7 days later — for this tank only', ! empty( $r['ok'] ) && array( '2026-12-17', '2026-12-24' ) === $asked( $s, $start ) && $rule === Settings::protocols()['templates']['14 Day CM'], json_encode( $r ) );
$new = $rows;
unset( $new[5] );
$was = $s->setup( 1 )['steps'];
$r   = $post( $s, $new );
check( 'the followed row removed: refused in words, nothing changes', empty( $r['ok'] ) && false !== strpos( json_encode( $r ), 'not in the list any more' ) && $was === $s->setup( 1 )['steps'], json_encode( $r ) );
$look = static function ( $s, array $rows, $nonce = null ) use ( $start ) {
	global $settings;
	return Admin_Temp::request( $s, array( 'nonce' => null === $nonce ? wp_create_nonce( Admin::NONCE_AJAX ) : $nonce, 'act' => 'setup_steps', 'op' => 'preview', 'tank' => 901, 'setup_id' => 1, 'seen' => Temp_Tanks::seen( $s->setup( 1 ) ), 'steps' => $rows ), $start, $settings );
};
$kept = serialize( array( $s->setups, get_option( Missed::OPTION, null ) ) );
$typed               = $rows;
$typed[5]['weekday'] = '5'; // Friday: after a Friday start a week later, day 8.
$r                   = $look( $s, $typed );
check( 'the days of the rows as they are typed, before Save: this tank\'s', ! empty( $r['ok'] ) && true === $r['fine'] && "$one day 8 (Fri 12-18-26) · $two day 14 (Thu 12-24-26)" === $r['line'], json_encode( $r ) );
$r = $look( $s, $new );
check( '…what is wrong, in the words a save says', ! empty( $r['ok'] ) && false === $r['fine'] && false !== strpos( $r['line'], 'not in the list any more' ), json_encode( $r ) );
check( '…no rule, no line; a wrong nonce: 403; nothing is written by any of them', '' === $look( $s, array_slice( $rows, 0, 5 ) )['line'] && 403 === $look( $s, $typed, 'x' )['status'] && $kept === serialize( array( $s->setups, get_option( Missed::OPTION, null ) ) ) );
check( 'the template never changes the tank: a schedule saved after the set-up', ( static function () use ( $s, $plain, $was ) {
	Settings::save_protocols( $plain );
	return $was === $s->setup( 1 )['steps'];
} )() );

echo "6. Under the tank's rows: a place for the answer, and for the days\n";
$x = dom_of( $html );
check( 'an answer by the button, and the days line, each read out', 1 === $x->query( '//form[contains(@class,"fh-cr-temp-steps")]//p[contains(@class,"fh-cr-temp-steps__said")][@role="status"]' )->length && 0 === strpos( trim( $x->query( '//form[contains(@class,"fh-cr-temp-steps")]//p[contains(@class,"fh-cr-days-line")][@aria-live="polite"]' )->item( 0 )->textContent ), 'In this tank: ' . $one ) );
check( '…for a tank without a rule the days line is there, empty', 1 === preg_match( '/<p class="[^"]*fh-cr-days-line"[^>]*><\/p>/', $board( $set_up( Protocol::seed() ), $start ) ) );
// Without a script a choice changed there must not leave its box unseen: the style sheet hides none of them then.
$css   = (string) file_get_contents( dirname( __DIR__ ) . '/css/clean-room-admin.css' );
$parts = preg_grep( '/data-when.*stepday__part/', explode( "\n", $css ) );
check( 'the boxes a choice does not use are hidden only where scripts run', 6 === count( $parts ) && 6 === count( preg_grep( '/^\.js \.fh-cr-steps /', $parts ) ), json_encode( array_values( $parts ) ) );

fh_finish();
