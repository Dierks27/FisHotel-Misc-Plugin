<?php
/**
 * Missed steps (0.46.39), step 9: Settings.
 *
 *   - Medications → a medication's "Treatment run": days between doses,
 *     still holds up to, doses in a full run (empty = no run), a late dose
 *     is red, offer one extra — stored in the missed option
 *     (fishotel_cleanroom_missed, 'rules'), NEVER in the medication row:
 *     the medication list is stored exactly as 0.46.38 stores it (its
 *     class-medications.php is unchanged), so a save on 0.46.38 after a
 *     swap back loses nothing; the seeded numbers are stored as nothing;
 *   - the alerts follow the numbers at once (a run that holds 3 days, 2
 *     days, no run at all);
 *   - Protocol: "The bath and the move to the Clean Room wait for late
 *     medication runs" (the finish follows, on by default), "Count
 *     missed steps from today", the read-only sentences beside a
 *     template (the planned extra; a schedule whose spacing is not a run),
 *     and the words a schedule change adds to its message;
 *   - who may change them: the Settings right and the nonce.
 *
 * Spa 500 (b5) runs 14 Day CM; a group checked in on 12-01-26 = day 1; the
 * first day judged is 11-01-26. Every fish is invented.
 *
 * Run from the plugin root:  php includes/sections/clean-room/tests/missed-settings-test.php
 */

require_once __DIR__ . '/wp-stubs.php';
require_once FISHOTEL_MISC_PATH . 'includes/sections/clean-room/class-medications-admin.php';

use FisHotel\Misc\Sections\Clean_Room\Clean_Room;
use FisHotel\Misc\Sections\Clean_Room\Courses;
use FisHotel\Misc\Sections\Clean_Room\Medications;
use FisHotel\Misc\Sections\Clean_Room\Medications_Admin;
use FisHotel\Misc\Sections\Clean_Room\Missed;
use FisHotel\Misc\Sections\Clean_Room\Protocol;
use FisHotel\Misc\Sections\Clean_Room\Replay;
use FisHotel\Misc\Sections\Clean_Room\Settings;
use FisHotel\Misc\Sections\Clean_Room\Store;
use FisHotel\Misc\Sections\Clean_Room\Tests\Fake_Store;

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
if ( ! function_exists( 'wp_nonce_field' ) ) {
	function wp_nonce_field( $action = -1, $name = '_wpnonce', $referer = true, $echo = true ) {
		echo '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( wp_create_nonce( $action ) ) . '">';
	}
}

// The shop's day the Settings writers read (Clean_Room::today()): held by the test.
class Fh_Test_Day {
	public function today() {
		return $GLOBALS['fh_test_today'];
	}
}
function fishotel_delivery_rules() {
	return new Fh_Test_Day();
}

update_option( Store::DB_VERSION_OPTION, Store::DB_VERSION );
update_option( Missed::OPTION, array( 'since' => '2026-11-01' ) );
$GLOBALS['fh_user_caps']    = array( Clean_Room::SETTINGS_CAPABILITY => array( 1 ), Clean_Room::CAPABILITY => array( 1, 2 ) );
$GLOBALS['fh_current_user'] = 1;
$nonce     = wp_create_nonce( Settings::NONCE_ACTION );
$settings  = Settings::get();
$protocols = Settings::protocols();
$base      = array( 'actor_id' => 1, 'source' => 'manual' );

function d( $day ) {
	return sprintf( '2026-12-%02d', $day );
}

function fresh() {
	$store        = new Fake_Store();
	$store->clock = '2026-11-20 18:00:00';
	return $store;
}

function group( Fake_Store $store, $tank, $species, $qty, $date ) {
	global $settings;
	$tid = (int) $store->tank_by_number( $tank )['id'];
	$id  = $store->create_stay( array( 'species' => $species, 'checkin_date' => $date, 'tank_id' => $tid ) );
	$store->record_event( $id, array( 'type' => 'arrival', 'qty' => $qty, 'to_tank_id' => $tid, 'event_at' => Store::site_noon_utc( $date ) ), $date, $settings );
	return $id;
}

function log_on( Fake_Store $store, $date, $kind, $note, $value = null, $bid = 5 ) {
	return $store->log_building( $bid, array( 'kind' => $kind, 'value' => $value, 'note' => $note, 'logged_at' => Store::site_noon_utc( $date ) ) );
}

function perfect( Fake_Store $store, $start, $through, array $skip = array() ) {
	for ( $date = $start; strcmp( $date, $through ) <= 0; $date = Replay::add_days( $date, 1 ) ) {
		$day = Replay::day_number( $start, $date );
		$do  = static function ( $what ) use ( $skip, $date ) {
			return ! in_array( $what . '@' . $date, $skip, true );
		};
		if ( ( 1 === $day || 2 === $day ) && $do( 'cudose' ) ) {
			log_on( $store, $date, 'dose', Protocol::dose_text( 'copper', 34, 'ml' ), 34 );
		}
		if ( $day >= 2 && $day <= 15 && $do( 'cu' ) ) {
			log_on( $store, $date, 'copper', '', 2.4 );
		}
		if ( $day >= 2 && $day <= 12 && 0 === $day % 2 && $do( 'metro' ) ) {
			log_on( $store, $date, 'dose', Protocol::dose_text( 'metro', 5.1, 'g' ), 5.1 );
		}
		if ( ( 8 === $day || 14 === $day ) && $do( 'fluke' ) ) {
			log_on( $store, $date, 'dose', Protocol::dose_text( Courses::fluke_key(), 2, 'g' ), 2 );
		}
	}
}

/** The metro form as the Edit screen posts it, with the run block. */
function metro_form( array $run = null ) {
	global $nonce;
	$med  = Medications::current()['metro'];
	$form = array(
		'_wpnonce' => $nonce,
		'op'       => 'save',
		'key'      => 'metro',
		'seen'     => Medications::fingerprint( $med ),
		'label'    => $med['label'],
		'short'    => $med['short'],
		'aliases'  => implode( ', ', (array) $med['aliases'] ),
		'unit'     => $med['unit'],
		'mode'     => $med['mode'],
		'rate'     => (string) $med['rate'],
		'per'      => (string) $med['per'],
	);
	if ( null !== $run ) {
		$form['run_present'] = '1';
		$form['run']         = $run;
	}
	return $form;
}

/** The open items' texts on a day. */
function texts( Fake_Store $store, $today ) {
	global $settings, $protocols;
	return array_column( Missed::for_request( $store, $today, $settings, $protocols )['items'], 'text' );
}

$GLOBALS['fh_test_today'] = d( 7 );

/* ------------------------------------------------------------------ */
echo "1. What a run block may hold\n";

check_same( 'the seeded metro numbers read back as the seed', Courses::seed_rule( 'metro' ), Missed::rule_from_form( array( 'gap' => '2', 'slack' => '3', 'run' => '5', 'late_red' => '1', 'extra' => '1' ) )['rule'] );
check_same( '"Doses in a full run" empty: no run', array( 'rule' => null, 'error' => '' ), Missed::rule_from_form( array( 'gap' => '2', 'slack' => '3', 'run' => '' ) ) );
check_same( '…0 too', null, Missed::rule_from_form( array( 'gap' => '2', 'slack' => '3', 'run' => '0' ) )['rule'] );
check_same( 'a tick box not sent is off', false, Missed::rule_from_form( array( 'gap' => '2', 'slack' => '3', 'run' => '5' ) )['rule']['late_red'] );
check_same( 'days between doses 0: refused, in words', 'Days between doses: a whole number from 1 to 30.', Missed::rule_from_form( array( 'gap' => '0', 'slack' => '3', 'run' => '5' ) )['error'] );
check_same( 'still holds up to fewer days than between doses: refused', '"Still holds up to" cannot be fewer days than "Days between doses".', Missed::rule_from_form( array( 'gap' => '3', 'slack' => '2', 'run' => '5' ) )['error'] );
check_same( 'still holds up to more than 30 days past: refused', 'Still holds up to: a whole number of days, at most 30 more than the days between doses.', Missed::rule_from_form( array( 'gap' => '2', 'slack' => '40', 'run' => '5' ) )['error'] );
check_same( 'doses in a full run 31: refused', 'Doses in a full run: a whole number from 1 to 30, or empty for no run.', Missed::rule_from_form( array( 'gap' => '2', 'slack' => '3', 'run' => '31' ) )['error'] );
check_same( 'a letter in a number: refused', 'Days between doses: a whole number from 1 to 30.', Missed::rule_from_form( array( 'gap' => 'two', 'slack' => '3', 'run' => '5' ) )['error'] );
$opt = Missed::with_rule( Missed::normalize_option( array( 'since' => d( 1 ) ) ), 'metro', Courses::seed_rule( 'metro' ) );
check( 'the seed is stored as nothing (absent = the seed)', ! isset( $opt['rules']['metro'] ) );
$opt = Missed::with_rule( $opt, 'metro', null );
check_same( 'no run for a seeded medication: "off"', 'off', $opt['rules']['metro'] ?? null );
$opt = Missed::with_rule( $opt, 'formalin', null );
check( 'no run for a medication that has none anyway: nothing stored', ! isset( $opt['rules']['formalin'] ) );
$opt = Missed::with_rule( $opt, 'formalin', array( 'gap' => 3, 'slack' => 4, 'run' => 3, 'late_red' => true, 'extra' => false ) );
check_same( 'a run for another medication: stored', array( 'gap' => 3, 'slack' => 4, 'run' => 3, 'late_red' => true, 'extra' => false ), $opt['rules']['formalin'] ?? null );

echo "2. Saved from Medications, kept out of the medication row\n";
$before = Settings::medications();
$r      = Medications_Admin::request( metro_form( array( 'gap' => '2', 'slack' => '3', 'run' => '4', 'late_red' => '1', 'extra' => '1' ) ) );
check( 'saved: 200', 200 === $r['status'] && $r['ok'], json_encode( $r ) );
// (Round 5, P1: the days before the save keep the numbers they had, a finished run stays finished.)
check( '…the message says the days before today keep the numbers they had', false !== strpos( $r['message'], 'Missed steps: the days before today keep the numbers they had and a finished run stays finished; from today these numbers count.' ), $r['message'] );
check_same( '…the rule is in the missed option', array( 'gap' => 2, 'slack' => 3, 'run' => 4, 'late_red' => true, 'extra' => true ), Missed::option()['rules']['metro'] ?? null );
check( '…the first day judged is kept', '2026-11-01' === Missed::option()['since'] );
check( '…and the medication list is stored as it was: no run in the row', $before === Settings::medications() );
foreach ( Settings::medications() as $fh_row ) {
	check( '  ' . $fh_row['key'] . ': its keys are 0.46.38\'s', array_keys( Medications::normalize_row( $fh_row ) ) === array_keys( $fh_row ) && ! isset( $fh_row['run'] ) && ! isset( $fh_row['gap'] ) );
}
check_same( 'class-medications.php is 0.46.38\'s, byte for byte (its normalize_row() is what a swap back saves with)', 'f8db33783a35f1fe2b1bc830163926a8245da2d0', sha1_file( dirname( __DIR__ ) . '/class-medications.php' ) );
$r = Medications_Admin::request( metro_form() );
check( 'a save from a form without the run block (as 0.46.38 posts it): the rule stays', 200 === $r['status'] && 4 === ( Missed::option()['rules']['metro']['run'] ?? 0 ) && false === strpos( $r['message'], 'Missed steps:' ) );
$r = Medications_Admin::request( metro_form( array( 'gap' => '2', 'slack' => '1', 'run' => '5' ) ) );
check( 'a refused run: 400, nothing stored — not the medication either', 400 === $r['status'] && 4 === ( Missed::option()['rules']['metro']['run'] ?? 0 ) && $before === Settings::medications() && false !== strpos( $r['message'], 'Nothing was changed.' ), json_encode( $r ) );
$GLOBALS['fh_current_user'] = 2;
$r = Medications_Admin::request( metro_form( array( 'gap' => '2', 'slack' => '3', 'run' => '' ) ) );
check( 'someone without the Settings right: 403, nothing stored', 403 === $r['status'] && 4 === ( Missed::option()['rules']['metro']['run'] ?? 0 ) );
$GLOBALS['fh_current_user'] = 1;
$r = Medications_Admin::request( metro_form( array( 'gap' => '2', 'slack' => '3', 'run' => '5', 'late_red' => '1', 'extra' => '1' ) ) );
check( 'back to the seeded numbers: nothing stored for metro', 200 === $r['status'] && ! isset( Missed::option()['rules']['metro'] ) );

echo "3. The alerts follow the numbers\n";
$s  = fresh();
$sg = group( $s, 511, 'Test Goby', 4, d( 1 ) );
perfect( $s, d( 1 ), d( 7 ), array( 'metro@' . d( 6 ) ) );
$t = texts( $s, d( 7 ) );
check( 'seeded (holds up to 3 days): dose 3 of 5 was due 12-06, today is the last day', isset( $t[0] ) && false !== strpos( $t[0], 'Metronidazole dose 3 of 5 was due 12-06-26 and is not logged. Today is the last day this run holds' ), json_encode( $t ) );
Medications_Admin::request( metro_form( array( 'gap' => '2', 'slack' => '2', 'run' => '5', 'late_red' => '1', 'extra' => '1' ) ) );
$t = texts( $s, d( 7 ) );
check( 'holds up to 2 days: the run is broken', isset( $t[0] ) && false !== strpos( $t[0], 'Metronidazole: no dose since 12-04-26 — the run is broken.' ), json_encode( $t ) );
Medications_Admin::request( metro_form( array( 'gap' => '2', 'slack' => '3', 'run' => '4', 'late_red' => '1', 'extra' => '1' ) ) );
$t = texts( $s, d( 7 ) );
check( 'a full run of 4: "dose 3 of 4"', isset( $t[0] ) && false !== strpos( $t[0], 'Metronidazole dose 3 of 4 was due 12-06-26' ), json_encode( $t ) );
Medications_Admin::request( metro_form( array( 'gap' => '2', 'slack' => '3', 'run' => '' ) ) );
$t = texts( $s, d( 7 ) );
// Round 4: a run rule is part of what a schedule is judged by (the plan log). Switched off on 12-07, the days before
// keep the run they had: dose 3 of 5 (due 12-06) stays the run's line, saying no run is asked here now.
check( 'no run from today: the days before keep the run — dose 3 of 5 of 12-06 still its line, no run asked now', isset( $t[0] ) && 0 === strpos( $t[0], 'Building 500 · Metronidazole dose 3 of 5 was due 12-06-26 and is not logged. The schedule of Building 500 has no Metronidazole run now' ), json_encode( $t ) );
Medications_Admin::request( metro_form( array( 'gap' => '2', 'slack' => '3', 'run' => '5', 'late_red' => '1', 'extra' => '1' ) ) );

echo "4. Protocol: the finish follows, and \"Count missed steps from today\"\n";
$late = fresh();
$g    = group( $late, 511, 'Test Goby', 4, d( 1 ) );
perfect( $late, d( 1 ), d( 9 ), array( 'metro@' . d( 6 ), 'metro@' . d( 8 ) ) );
log_on( $late, d( 7 ), 'dose', Protocol::dose_text( 'metro', 5.1, 'g' ), 5.1 );
log_on( $late, d( 9 ), 'dose', Protocol::dose_text( 'metro', 5.1, 'g' ), 5.1 );
check_same( 'on (the default): a late dose moves the finish one day', 1, (int) ( Missed::for_request( $late, d( 9 ), $settings, $protocols )['shift'][ $g ] ?? -1 ) );
$r = Settings::missed_request( array( '_wpnonce' => $nonce, 'op' => 'finish', 'on' => '0' ) );
check( 'the tick off: saved, in words', 200 === $r['status'] && 'Saved. The bath and the move to the Clean Room keep the schedule\'s days.' === $r['message'], json_encode( $r ) );
check_same( '…the option says so', false, Missed::option()['finish_follows'] );
check_same( '…and nothing moves', 0, (int) ( Missed::for_request( $late, d( 9 ), $settings, $protocols )['shift'][ $g ] ?? -1 ) );
$r = Settings::missed_request( array( '_wpnonce' => $nonce, 'op' => 'finish', 'on' => '1' ) );
check( 'on again', 200 === $r['status'] && true === Missed::option()['finish_follows'] && 'Saved. The bath and the move to the Clean Room wait for late medication runs.' === $r['message'] );
check( 'there is more missed on 12-09 before the count is reset (copper readings of 12-08 too)', count( texts( $s, d( 9 ) ) ) > 2, json_encode( texts( $s, d( 9 ) ) ) );
$GLOBALS['fh_test_today'] = d( 9 );
$before_reset = Missed::for_request( $s, d( 9 ), $settings, $protocols );
$r = Settings::missed_request( array( '_wpnonce' => $nonce, 'op' => 'reset' ) );
check_same( '"Count missed steps from today": its answer (round 2: what it does now)', array( 200, 'From today on: the red lines of the days before today are out of the list. A late or broken medication run stays as it is, with its doses as logged; the bath and move days and QT starts are as they were.', 'Missed steps are counted from 12-09-26.' ), array( $r['status'], $r['message'], $r['from_text'] ?? '' ) );
check_same( '…the option holds today', d( 9 ), Missed::option()['reset'] );
$left = texts( $s, d( 9 ) );
// Round 2: the button only decides what is listed. The Metronidazole run broke on 12-08 (no dose since 12-04): its
// line goes, the run stays broken (the shift, the block's "New run" line); the fluke treatment's first dose (due
// 12-08) still holds today, so it stays.
check( '…nothing before today is open any more, but a run dose that still holds today (its last day)', 1 === count( $left ) && 1 === count( array_filter( $left, static function ( $text ) { return false !== strpos( $text, 'was due 12-08-26 and is not logged. Today is the last day this run holds' ); } ) ), json_encode( $left ) );
$after_reset = Missed::for_request( $s, d( 9 ), $settings, $protocols );
check( '…the broken run stays broken: the same shift and the same walk', $before_reset['shift'] === $after_reset['shift'] && 7 === (int) $after_reset['shift'][ $sg ] && 'broken' === $after_reset['waters']['b5']['courses']['metro']['per_group'][ $sg ]['state'], json_encode( array( $before_reset['shift'], $after_reset['shift'] ) ) );
check_same( '…the first day 0.46.39 ran is kept', '2026-11-01', Missed::option()['since'] );
$r = Settings::missed_request( array( '_wpnonce' => 'nope', 'op' => 'reset' ) );
check( 'a wrong nonce: 403', 403 === $r['status'] );
$GLOBALS['fh_current_user'] = 2;
check( 'someone without the Settings right: 403', 403 === Settings::missed_request( array( '_wpnonce' => $nonce, 'op' => 'finish', 'on' => '0' ) )['status'] && true === Missed::option()['finish_follows'] );
$GLOBALS['fh_current_user'] = 1;
check( 'an unknown op: 400', 400 === Settings::missed_request( array( '_wpnonce' => $nonce, 'op' => 'drop' ) )['status'] );
update_option( Missed::OPTION, array( 'since' => '2026-11-01' ) );

echo "5. The read-only sentences beside a template\n";
$cm = Missed::template_sentences( $protocols['templates']['14 Day CM'], Missed::option() );
check_same( '14 Day CM: metro, six listed, a run of five', 'Metronidazole: 6 on this schedule; a full run is 5 — the 6th is a planned extra.', $cm[0] ?? '' );
$fluke = Protocol::medication_label( Courses::fluke_key() );
check_same( '…and the fluke treatment: two, a run', $fluke . ': 2 on this schedule — a full run.', $cm[1] ?? '' );
$cf = Missed::template_sentences( $protocols['templates']['14 Day CF'], Missed::option() );
check_same( '14 Day CF: its fluke days are not a run there', array( $fluke . ' here is 5 and 2 days apart; its run needs 6 to 7 — this schedule\'s days are followed as they are.' ), $cf );
check_same( 'a schedule with no run medication: none', array(), Missed::template_sentences( array( array( 'kind' => 'feed', 'label' => 'Feed', 'day' => 1, 'every' => 1, 'until' => null, 'where' => 'any', 'note' => '' ) ), Missed::option() ) );
$off = Missed::with_rule( Missed::option(), 'metro', null );
check_same( 'metro with no run: no metro sentence', array( $fluke . ': 2 on this schedule — a full run.' ), Missed::template_sentences( $protocols['templates']['14 Day CM'], $off ) );
$two = Missed::template_sentences( $protocols['templates']['14 Day CM'], Missed::with_rule( Missed::option(), 'metro', array( 'gap' => 2, 'slack' => 3, 'run' => 4, 'late_red' => true, 'extra' => true ) ) );
check_same( 'a run of four: the 5th and 6th are planned extras', 'Metronidazole: 6 on this schedule; a full run is 4 — the 5th and 6th are planned extras.', $two[0] ?? '' );
check_same( 'a schedule change: its words (round 4: the days before keep the schedule they had)', array( 'Missed steps: the days before today keep the schedule they had; from today this one counts.', '', 'Missed steps: the days before today keep the schedule they had; from today this one counts.' ), array( Settings::plan_words( 'save' ), Settings::plan_words( 'add' ), Settings::plan_words( 'make_default' ) ) );

echo "6. The page\n";
$protocol      = $protocols['templates']['14 Day CM'];
$template_name = '14 Day CM';
ob_start();
include dirname( __DIR__ ) . '/views/settings-missed.php';
$html = (string) ob_get_clean();
check( 'a card of its own, named', false !== strpos( $html, 'id="fishotel-cleanroom-missed"' ) && false !== strpos( $html, '>Missed steps in quarantine</h2>' ) );
check( 'the tick, on, with its words as its label', 1 === preg_match( '/<input type="checkbox" id="fh-cr-finish-follows" class="fh-cr-finish-follows" name="finish_follows" value="1" checked="checked">\s*<label for="fh-cr-finish-follows">The bath and the move to the Clean Room wait for late medication runs \(same days after the last dose as the schedule plans\)<\/label>/', $html ), $html );
check( 'the button, with what it does', false !== strpos( $html, '<button type="button" class="button fh-cr-missed-reset">Count missed steps from today</button>' ) );
check( 'the day counted from, in words', false !== strpos( $html, 'Missed steps are counted from 11-01-26.' ) );
check( 'a status line a screen reader hears', false !== strpos( $html, '<p class="fh-cr-status fh-cr-missed-status" aria-live="polite"></p>' ) );
update_option( Missed::OPTION, array( 'since' => '2026-11-01', 'reset' => d( 9 ), 'finish_follows' => false ) );
ob_start();
include dirname( __DIR__ ) . '/views/settings-missed.php';
$html = (string) ob_get_clean();
check( 'off and counted from a later day: as stored', 1 === preg_match( '/id="fh-cr-finish-follows" class="fh-cr-finish-follows" name="finish_follows" value="1">/', $html ) && false !== strpos( $html, 'Missed steps are counted from 12-09-26.' ) );
update_option( Missed::OPTION, array( 'since' => '2026-11-01' ) );

$fh_med = Medications::current()['metro'];
$fh_op  = 'save';
$fh_uid = 'metro';
ob_start();
include dirname( __DIR__ ) . '/views/medication-form.php';
$form = (string) ob_get_clean();
check( 'the metro form has its "Treatment run" with the seeded numbers', false !== strpos( $form, '<fieldset class="fh-cr-med-block fh-cr-med-run">' ) && 1 === preg_match( '/<input type="hidden" name="run_present" value="1">/', $form ) && 1 === preg_match( '/id="fh-cr-med-gap-metro"[^>]*name="run\[gap\]"[^>]*value="2"/', $form ) && 1 === preg_match( '/id="fh-cr-med-slack-metro"[^>]*name="run\[slack\]"[^>]*value="3"/', $form ) && 1 === preg_match( '/id="fh-cr-med-run-metro"[^>]*name="run\[run\]"[^>]*value="5"/', $form ), $form );
check( '…each box labelled', false !== strpos( $form, '<label for="fh-cr-med-gap-metro">Days between doses</label>' ) && false !== strpos( $form, '<label for="fh-cr-med-slack-metro">Still holds up to</label>' ) && false !== strpos( $form, '<label for="fh-cr-med-run-metro">Doses in a full run</label>' ) );
check( '…the two tick boxes on', 1 === preg_match( '/name="run\[late_red\]" value="1" checked="checked">\s*A dose later than planned is a red alert/', $form ) && 1 === preg_match( '/name="run\[extra\]" value="1" checked="checked">\s*After such a dose, offer one extra at the end when it fits before the bath/', $form ) );
check( '…and the help', false !== strpos( $form, 'Past that, the late dose starts a new run: it counts as dose 1 and the rest follow. Leave &quot;Doses in a full run&quot; empty for no run: a missed dose is then an alert and nothing moves.' ) || false !== strpos( $form, 'Past that, the late dose starts a new run: it counts as dose 1 and the rest follow. Leave "Doses in a full run" empty for no run: a missed dose is then an alert and nothing moves.' ) );
$fh_med = Medications::current()['formalin'];
$fh_uid = 'formalin';
ob_start();
include dirname( __DIR__ ) . '/views/medication-form.php';
$form = (string) ob_get_clean();
check( 'formalin (no run): the block with "Doses in a full run" empty', 1 === preg_match( '/id="fh-cr-med-run-formalin"[^>]*name="run\[run\]"[^>]*value=""/', $form ) );
$fh_op  = 'add';
$fh_uid = 'new';
ob_start();
include dirname( __DIR__ ) . '/views/medication-form.php';
$form = (string) ob_get_clean();
check( '"Add a medication": no run block (a run is given once it exists)', false === strpos( $form, 'fh-cr-med-run' ) );
$settings_view = (string) file_get_contents( dirname( __DIR__ ) . '/views/settings.php' );
check( 'Settings draws the card after the schedules, and the sentences beside the template', false !== strpos( $settings_view, "include Clean_Room::path() . 'views/settings-missed.php';" ) && false !== strpos( $settings_view, 'Missed::template_sentences( $protocol, Missed::option() )' ) );
$admin_js = (string) file_get_contents( dirname( __DIR__ ) . '/js/clean-room-admin.js' );
check( 'the page posts the tick and the button to their action', false !== strpos( $admin_js, "action: 'fishotel_cleanroom_missed'" ) );

fh_finish();
