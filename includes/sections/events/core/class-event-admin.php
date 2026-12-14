<?php
/**
 * The owner's Events tab (FisHotel Tools → Events, the first tab): a list
 * of events with "New event"; inside an event its words, look, days and
 * contests in order; inside a contest its days, closing time, how the
 * winner is picked, the reveal, entries, the buttons the contest offers
 * now, the record and Copy for the forum. Every screen says the one next
 * step, and every refusal is a whole sentence.
 *
 * Writes: one admin-post action (fishotel_events_contest, nonce of the same
 * name, manage_options). Events and contests only through
 * Contest_Store::change_defs(); a contest's buttons only through
 * Contest_Store::run_act() with Ctx::live(); the Draw Check page address
 * through update_option( …, false ). Only the buttons a contest offers now
 * (Kind::actions()) are pressed; each posts the fields it lists plus core's
 * one `payload` field, unslashed. The answer is kept for one minute in a
 * transient per user (with the form as typed, so a refusal never loses
 * it) and the page opens again where it was.
 *
 * The kind's admin script (assets()['admin']) is enqueued on a contest's
 * screen as fhe-kind-<id>-admin. It finds its contest by
 * [data-fhe-contest="<cid>"][data-fhe-kind="<id>"]; data-fhe-state holds
 * { phase, commit (the owner's screen only), input: a short summary }.
 *
 * @package FisHotel\Misc\Sections\Events
 */

namespace FisHotel\Misc\Sections\Events\Core;

use FisHotel\Misc\Dates;
use FisHotel\Misc\Sections\Events\Catalog;
use FisHotel\Misc\Sections\Events\Events;
use FisHotel\Misc\Sections\Events\Store;

defined( 'ABSPATH' ) || exit;

/**
 * Class Event_Admin
 */
final class Event_Admin {

	/**
	 * The one admin-post action (and its nonce).
	 *
	 * @var string
	 */
	const ACTION = 'fishotel_events_contest';

	/**
	 * What a form may ask for.
	 *
	 * @var string[]
	 */
	const TODOS = array( 'event_new', 'event_save', 'event_end', 'event_remove', 'contest_new', 'contest_save', 'contest_remove', 'settings_save', 'act' );

	/**
	 * An event's web address word (shared with drawings: 2 to 40).
	 *
	 * @var string
	 */
	const EVENT_SHORT = '/^[a-z0-9][a-z0-9-]{1,39}$/';

	/**
	 * A contest's web address word (unique inside its event: 1 to 40).
	 *
	 * @var string
	 */
	const CONTEST_SHORT = '/^[a-z0-9][a-z0-9-]{0,39}$/';

	/**
	 * Most contests a split makes, and most days each.
	 *
	 * @var int
	 */
	const SPLIT_MAX_N = 30;
	const SPLIT_MAX_D = 60;

	/**
	 * The longest "One line under the title" kept (room for a linked
	 * forum address).
	 *
	 * @var int
	 */
	const TAGLINE_MAX = 300;

	/**
	 * Messages kept for the redirect (seconds).
	 *
	 * @var int
	 */
	const MSG_TTL = 60;

	/* ---- addresses and posted values ------------------------------------ */

	/**
	 * The Events tab's address.
	 *
	 * @param array $args More query.
	 * @return string
	 */
	public static function url( array $args = array() ) {
		return add_query_arg(
			array_merge(
				array(
					'page' => Events::MENU_SLUG,
					'tab'  => 'events',
				),
				$args
			),
			admin_url( 'admin.php' )
		);
	}

	/**
	 * A posted text field, unslashed ('' when absent or not text).
	 *
	 * @param string $k Key.
	 * @return string
	 */
	private static function posted( $k ) {
		return isset( $_POST[ $k ] ) && is_scalar( $_POST[ $k ] ) ? (string) wp_unslash( $_POST[ $k ] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput -- checked in handle(); cleaned where used.
	}

	/**
	 * Whether a field was posted at all (a disabled field is not).
	 *
	 * @param string $k Key.
	 * @return bool
	 */
	private static function has( $k ) {
		return isset( $_POST[ $k ] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in handle().
	}

	/**
	 * Unslash a posted value of any depth.
	 *
	 * @param mixed $v Value.
	 * @return mixed
	 */
	private static function unslash_deep( $v ) {
		if ( is_array( $v ) ) {
			$out = array();
			foreach ( $v as $k => $x ) {
				$out[ $k ] = self::unslash_deep( $x );
			}
			return $out;
		}
		return is_scalar( $v ) ? wp_unslash( (string) $v ) : '';
	}

	/**
	 * One line of text: spaces collapsed, cut to $max characters. Kept as
	 * typed otherwise (escaped wherever it is shown).
	 *
	 * @param string $t   Text.
	 * @param int    $max Characters.
	 * @return string
	 */
	private static function line( $t, $max ) {
		$t = trim( (string) preg_replace( '/[\x00-\x1F\x7F\s]+/u', ' ', (string) $t ) );
		return function_exists( 'mb_substr' ) ? mb_substr( $t, 0, $max ) : substr( $t, 0, $max );
	}

	/* ---- dates ----------------------------------------------------------- */

	/**
	 * Whether a text is a real calendar day, Y-m-d.
	 *
	 * @param string $d Text.
	 * @return bool
	 */
	private static function is_day( $d ) {
		return (bool) preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', (string) $d, $m ) && checkdate( (int) $m[2], (int) $m[3], (int) $m[1] );
	}

	/**
	 * A calendar day plus some days (calendar arithmetic, no time zone).
	 *
	 * @param string $d    Y-m-d.
	 * @param int    $days Days.
	 * @return string
	 */
	private static function add_days( $d, $days ) {
		$t = new \DateTimeImmutable( $d . ' 12:00:00', new \DateTimeZone( 'UTC' ) );
		return $t->modify( ( $days < 0 ? '-' : '+' ) . abs( (int) $days ) . ' days' )->format( 'Y-m-d' );
	}

	/**
	 * Days from $a to $b, both counted (1 for the same day).
	 *
	 * @param string $a Y-m-d.
	 * @param string $b Y-m-d.
	 * @return int
	 */
	private static function day_count( $a, $b ) {
		$utc = new \DateTimeZone( 'UTC' );
		$x   = new \DateTimeImmutable( $a . ' 12:00:00', $utc );
		$y   = new \DateTimeImmutable( $b . ' 12:00:00', $utc );
		return (int) $x->diff( $y )->format( '%r%a' ) + 1;
	}

	/**
	 * '21:00' from a typed time ('' when it is not a time of day).
	 *
	 * @param string $t Text.
	 * @return string
	 */
	private static function clock_time( $t ) {
		if ( ! preg_match( '/^([01]?\d|2[0-3]):([0-5]\d)(?::[0-5]\d)?$/', trim( (string) $t ), $m ) ) {
			return '';
		}
		return sprintf( '%02d:%s', (int) $m[1], $m[2] );
	}

	/**
	 * A closing time as stored: the day and the time as Clock::at() reads
	 * them ('' when it does not read).
	 *
	 * @param string $typed datetime-local or 'Y-m-d H:i'.
	 * @return string
	 */
	private static function stored_time( $typed ) {
		$t = Clock::at( (string) $typed );
		return $t ? $t->format( 'Y-m-d' ) . ' ' . $t->format( 'H:i' ) : '';
	}

	/**
	 * 'Closes 9:00 PM CST on 01-03-31' for a stored closing time.
	 *
	 * @param string $closes_at Stored closing time.
	 * @return string
	 */
	private static function closes_words( $closes_at ) {
		$t = Clock::at( (string) $closes_at );
		if ( ! $t ) {
			return '';
		}
		$shown = Clock::shown( $t );
		$sp    = strpos( $shown, ' ' );
		/* translators: 1: time and zone, 2: date */
		return sprintf( __( 'Closes %1$s on %2$s.', 'fishotel-misc-plugin' ), substr( $shown, $sp + 1 ), substr( $shown, 0, $sp ) );
	}

	/**
	 * "Split into N contests of D days": the days of each (pure).
	 *
	 * @param string $first_day The event's first day, Y-m-d.
	 * @param int    $n         Contests.
	 * @param int    $d         Days each.
	 * @param string $closes    Closing time '21:00'.
	 * @return array[] [ from, to, closes_at, announce_on ] per contest.
	 */
	public static function split_plan( $first_day, $n, $d, $closes ) {
		$out = array();
		$day = (string) $first_day;
		for ( $i = 0; $i < (int) $n; $i++ ) {
			$to    = self::add_days( $day, (int) $d - 1 );
			$out[] = array(
				'from'        => $day,
				'to'          => $to,
				'closes_at'   => self::stored_time( $to . ' ' . $closes ),
				'announce_on' => self::add_days( $to, 1 ),
			);
			$day   = self::add_days( $to, 1 );
		}
		return $out;
	}

	/* ---- words ----------------------------------------------------------- */

	/**
	 * A contest's state in words.
	 *
	 * @param array    $c       Contest.
	 * @param string   $phase   Phase.
	 * @param string[] $winners Winners standing.
	 * @return string
	 */
	public static function state_words( array $c, $phase, array $winners = array() ) {
		switch ( (string) $phase ) {
			case 'upcoming':
				/* translators: %s: date */
				return sprintf( __( 'Starts %s', 'fishotel-misc-plugin' ), Dates::us( (string) ( $c['from'] ?? '' ) ) );
			case 'open':
				$t = Clock::at( (string) ( $c['closes_at'] ?? '' ) );
				/* translators: %s: date and time */
				return sprintf( __( 'Open — closes %s', 'fishotel-misc-plugin' ), $t ? Clock::shown( $t ) : '' );
			case 'closed':
				return __( 'Closed — winner to be announced', 'fishotel-misc-plugin' );
			case 'started':
				return __( 'Drawing started', 'fishotel-misc-plugin' );
			case 'decided':
				/* translators: %s: names */
				return sprintf( __( 'Winner: %s', 'fishotel-misc-plugin' ), implode( ', ', $winners ) );
		}
		return '';
	}

	/**
	 * "Contest 2" or "Contest 2: Weigh-in".
	 *
	 * @param array $c Contest.
	 * @return string
	 */
	private static function contest_name( array $c ) {
		/* translators: %d: number */
		$n     = sprintf( __( 'Contest %d', 'fishotel-misc-plugin' ), (int) ( $c['n'] ?? 0 ) );
		$title = (string) ( $c['title'] ?? '' );
		return '' === $title || $title === $n ? $n : $n . ': ' . $title;
	}

	/**
	 * The next step on a contest, in one sentence.
	 *
	 * @param string $phase     Phase.
	 * @param bool   $installed Whether its kind is installed.
	 * @return string
	 */
	private static function next_step_contest( $phase, $installed, array $offered = array(), $unchosen = false, $note = '' ) {
		if ( $unchosen ) {
			return __( 'Next step: choose how the winner is picked (under "Contest details" below), then press Save. Its own settings and buttons appear after that.', 'fishotel-misc-plugin' );
		}
		if ( ! $installed ) {
			return __( 'Next step: none here — how the winner is picked for this contest is not installed on this site.', 'fishotel-misc-plugin' );
		}
		switch ( $phase ) {
			case 'upcoming':
			case 'open':
				return __( 'Next step: check the details below. Everything can still change until a winner is picked.', 'fishotel-misc-plugin' );
			case 'closed':
				if ( array_diff( $offered, array( 'save_entries', 'pick_another' ) ) ) {
					return __( 'Next step: pick the winner with the button under "What you can do now".', 'fishotel-misc-plugin' );
				}
				if ( in_array( 'save_entries', $offered, true ) ) {
					return __( 'Next step: save the list of entries (under "Entries"). The button to pick the winner appears after that.', 'fishotel-misc-plugin' );
				}
				if ( '' !== (string) $note ) {
					// The kind says what is missing (for example: no game chosen yet); that is the way on.
					return __( 'Next step: do what the note below says. The button to pick the winner appears after that.', 'fishotel-misc-plugin' );
				}
				return self::dead_end_words();
			case 'started':
				return __( 'Next step: keep this page open — the drawing finishes here. If it does not, press "Finish the drawing".', 'fishotel-misc-plugin' );
			case 'decided':
				return __( 'Next step: copy the result for the forum (below).', 'fishotel-misc-plugin' );
		}
		return '';
	}

	/**
	 * A closed contest with nothing to pick its winner from (a game nobody
	 * played inside the contest's days): what is missing, and the way out.
	 *
	 * @return string
	 */
	private static function dead_end_words() {
		return __( 'No winner can be picked here: there is nothing to pick from (nobody took part inside the contest\'s days, or no entries were saved before the result was fixed). The public page says the winner is to be announced. Say so on the forum if you like; when the event is over, press "End the event" on the event\'s screen to put it away.', 'fishotel-misc-plugin' );
	}

	/* ---- the defs -------------------------------------------------------- */

	/**
	 * An event's contests, in number order.
	 *
	 * @param array $defs Defs.
	 * @param string $eid Event id.
	 * @return array[]
	 */
	private static function contests_of( array $defs, $eid ) {
		$out = array();
		foreach ( $defs['contests'] as $c ) {
			if ( is_array( $c ) && (string) ( $c['event'] ?? '' ) === (string) $eid ) {
				$out[] = $c;
			}
		}
		usort(
			$out,
			function ( $a, $b ) {
				$x = (int) ( $a['n'] ?? 0 ) - (int) ( $b['n'] ?? 0 );
				return 0 !== $x ? $x : strnatcmp( (string) $a['id'], (string) $b['id'] );
			}
		);
		return $out;
	}

	/**
	 * Why an event's web address word cannot be used ('' when it can).
	 *
	 * @param string $short Word.
	 * @param array  $defs  Defs.
	 * @param string $eid   The event it is for ('' for a new one).
	 * @return string
	 */
	private static function short_taken( $short, array $defs, $eid ) {
		if ( ! preg_match( self::EVENT_SHORT, $short ) ) {
			return __( 'The web address word may use only small letters, numbers and dashes (2 to 40), like winter-fun.', 'fishotel-misc-plugin' );
		}
		$taken = in_array( $short, Catalog::RESERVED, true ) || in_array( $short, Catalog::claimed(), true ) || 0 === strpos( $short, 'record-' );
		if ( ! $taken ) {
			$taken = in_array( $short, array_map( 'strval', array_column( Store::table_slugs(), 'event' ) ), true ) || false !== get_option( 'fhe_wheel_' . $short, false );
		}
		foreach ( $defs['events'] as $id => $e ) {
			if ( (string) $id !== (string) $eid && is_array( $e ) && (string) ( $e['short'] ?? '' ) === $short ) {
				$taken = true;
			}
		}
		/* translators: %s: the word */
		return $taken ? sprintf( __( 'The web address word "%s" is already used by a game, a drawing, another event or the site itself. Pick another.', 'fishotel-misc-plugin' ), $short ) : '';
	}

	/**
	 * What of a contest is held for good ('' when it holds nothing and may go).
	 *
	 * @param array $c Contest.
	 * @return string
	 */
	private static function held( array $c ) {
		$cid  = (string) $c['id'];
		$name = self::contest_name( $c );
		if ( Contest_Store::exists( Contest_Store::RECORD . $cid ) ) {
			/* translators: %s: contest */
			return sprintf( __( 'A recorded result is kept for good. %s has a winner on record, so it cannot be removed. You can end the event instead: it moves to Past.', 'fishotel-misc-plugin' ), $name );
		}
		if ( Contest_Store::exists( Contest_Store::COMMIT . $cid ) ) {
			/* translators: %s: contest */
			return sprintf( __( 'A recorded result is kept for good. %s has a drawing under way, so it cannot be removed.', 'fishotel-misc-plugin' ), $name );
		}
		if ( Contest_Store::exists( Contest_Store::IN . $cid ) ) {
			/* translators: %s: contest */
			return sprintf( __( '%s has saved entries or answers, and what a result is made from is kept for good, so it cannot be removed. You can end the event instead: it moves to Past.', 'fishotel-misc-plugin' ), $name );
		}
		return '';
	}

	/**
	 * Run $fn holding every listed contest's lock (so no button can write
	 * to one of them meanwhile).
	 *
	 * @param string[] $cids Contest ids.
	 * @param callable $fn   Work.
	 * @return array{error: string, value: mixed}
	 */
	private static function with_locks( array $cids, callable $fn ) {
		if ( ! $cids ) {
			return array(
				'error' => '',
				'value' => $fn(),
			);
		}
		$cid = array_shift( $cids );
		$r   = Contest_Store::with_lock(
			(string) $cid,
			function () use ( $cids, $fn ) {
				return self::with_locks( $cids, $fn );
			}
		);
		if ( '' !== $r['error'] ) {
			return $r;
		}
		return $r['value'];
	}

	/**
	 * Whether a contest still has no way of picking its winner chosen (a
	 * contest made by "Split into contests" starts so): it offers no
	 * button, and its screen asks for that choice first.
	 *
	 * @param array $c Contest.
	 * @return bool
	 */
	public static function kind_unchosen( array $c ) {
		return '' === (string) ( $c['kind'] ?? '' );
	}

	/**
	 * The refusal for a button of a contest with no way of picking chosen.
	 *
	 * @return string
	 */
	private static function choose_kind_words() {
		return __( 'Choose how the winner is picked first (under "Contest details") and press Save. Nothing was done.', 'fishotel-misc-plugin' );
	}

	/* ---- handle ---------------------------------------------------------- */

	/**
	 * admin-post: every form of the Events tab.
	 */
	public static function handle() {
		if ( ! current_user_can( Events::CAP ) ) {
			wp_die( esc_html__( 'Not allowed.', 'fishotel-misc-plugin' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::ACTION );
		$todo = sanitize_key( self::posted( 'todo' ) );
		$eid  = sanitize_key( self::posted( 'event' ) );
		$cid  = sanitize_key( self::posted( 'contest' ) );
		$r    = array(
			'error'   => __( 'That form is not one this screen knows. Nothing was saved.', 'fishotel-misc-plugin' ),
			'notice'  => '',
			'event'   => $eid,
			'contest' => $cid,
		);
		if ( in_array( $todo, self::TODOS, true ) ) {
			$r = array_merge( $r, call_user_func( array( self::class, 'do_' . $todo ), $eid, $cid ) );
		}
		$form = array();
		if ( '' !== $r['error'] && self::stale_words() !== $r['error'] && in_array( $todo, array( 'event_new', 'event_save', 'contest_new', 'contest_save' ), true ) ) {
			$form = array(
				'todo'    => $todo,
				'event'   => $eid,
				'contest' => $cid,
				'fields'  => self::unslash_deep( $_POST ), // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput -- checked above; only shown again, escaped, in the same form.
			);
		} elseif ( self::stale_words() === $r['error'] && 'contest_save' === $todo ) {
			// Refused as changed in another tab: every box shows what is stored, but How to enter keeps
			// what was typed in it (a whole set of instructions is too much to type again).
			$typed = array_intersect_key( self::unslash_deep( $_POST ), array_flip( array( 'how_to_enter', 'how_to_enter_rich' ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput -- checked above; only shown again, cleaned, in the same form.
			if ( $typed ) {
				$form       = array(
					'todo'    => $todo,
					'event'   => $eid,
					'contest' => $cid,
					'fields'  => $typed,
				);
				$r['error'] .= ' ' . __( 'How to enter is the exception: it still shows what you typed, so it is not lost. Press Save to keep it, or open the contest again to see the stored words.', 'fishotel-misc-plugin' );
			}
		}
		foreach ( array( 'how_to_enter', 'how_to_enter_rich' ) as $k ) {
			// A text too long to read is not kept for the next screen either.
			if ( isset( $form['fields'][ $k ] ) && ( ! is_string( $form['fields'][ $k ] ) || strlen( $form['fields'][ $k ] ) > Rich::POSTED_MAX ) ) {
				unset( $form['fields'][ $k ] );
			}
		}
		if ( '' !== $r['error'] && 'act' === $todo && ! empty( $r['typed'] ) && is_array( $r['typed'] ) ) {
			// A refused button: what was typed or pasted in its boxes comes back in them (this owner only, for one minute, escaped).
			$form = array(
				'todo'    => 'act',
				'event'   => $eid,
				'contest' => $cid,
				'do'      => sanitize_key( self::posted( 'do' ) ),
				'fields'  => $r['typed'],
			);
		}
		set_transient(
			'fhe_msg_' . get_current_user_id(),
			array(
				'type' => '' !== $r['error'] ? 'error' : 'success',
				'text' => '' !== $r['error'] ? (string) $r['error'] : ( '' !== (string) $r['notice'] ? (string) $r['notice'] : __( 'Saved.', 'fishotel-misc-plugin' ) ),
				'form' => $form,
			),
			self::MSG_TTL
		);
		$args = array();
		if ( '' !== (string) $r['event'] ) {
			$args['event'] = (string) $r['event'];
		}
		if ( '' !== (string) $r['contest'] ) {
			$args['contest'] = (string) $r['contest'];
		}
		if ( 'event_new' === $todo && '' !== $r['error'] ) {
			$args['view'] = 'new';
		}
		$args['fhe_msg'] = 'ev';
		wp_safe_redirect( self::url( $args ) . self::answer_fragment( $r ) );
		exit;
	}

	/**
	 * Where the answer opens the page (pure): a refusal at the top, where
	 * its words are (WordPress puts the message under the header), so a
	 * refused save never looks like a good one; anything else at the
	 * contest or event it was about.
	 *
	 * @param array $r handle()'s answer: error, event, contest.
	 * @return string '' or '#fhe-…'.
	 */
	public static function answer_fragment( array $r ) {
		if ( '' !== (string) ( $r['error'] ?? '' ) ) {
			return '';
		}
		$contest = (string) ( $r['contest'] ?? '' );
		$event   = (string) ( $r['event'] ?? '' );
		return '#fhe-' . ( '' !== $contest ? $contest : ( '' !== $event ? $event : 'top' ) );
	}

	/**
	 * An answer for handle().
	 *
	 * @param string $error  Error.
	 * @param string $notice Notice.
	 * @param array  $more   event / contest to open.
	 * @return array
	 */
	private static function answer( $error, $notice = '', array $more = array() ) {
		return array_merge(
			array(
				'error'  => (string) $error,
				'notice' => (string) $notice,
			),
			$more
		);
	}

	/**
	 * What a Save form showed of a stored event or contest, posted back as
	 * "seen" (an event without its list of contests, which other screens change).
	 *
	 * @param array $def Event or contest.
	 * @return string
	 */
	private static function def_seen( array $def ) {
		unset( $def['contests'] );
		return substr( md5( (string) wp_json_encode( $def ) ), 0, 12 );
	}

	/**
	 * Whether a contest of the event has a drawing started or a result: then
	 * its pages stay public, so a result is never hidden and drawn again.
	 *
	 * @param array  $defs Defs.
	 * @param string $eid  Event id.
	 * @return bool
	 */
	private static function shows_a_result( array $defs, $eid ) {
		foreach ( self::contests_of( $defs, $eid ) as $c ) {
			if ( Contest_Store::exists( Contest_Store::RECORD . $c['id'] ) || Contest_Store::exists( Contest_Store::COMMIT . $c['id'] ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Why the event cannot leave the Giveaways page.
	 *
	 * @return string
	 */
	private static function stays_public_words() {
		return __( 'This event stays on the Giveaways page: a contest of it has a drawing under way or a result, and a result stays where everyone can see it. When the event is over, press "End the event" below: it moves to Past, with its results.', 'fishotel-misc-plugin' );
	}

	/**
	 * The refusal for a Save from a page opened before the last change.
	 *
	 * @return string
	 */
	private static function stale_words() {
		return __( 'This was changed since this page was opened (in another tab, or by someone else), so nothing was saved: saving would have put back the older words. The page now shows what is stored; make your change again.', 'fishotel-misc-plugin' );
	}

	/**
	 * The hidden "seen" field of a Save form.
	 *
	 * @param array $def Event or contest as stored.
	 * @return string
	 */
	private static function seen_field( array $def ) {
		return '<input type="hidden" name="seen" value="' . esc_attr( self::def_seen( $def ) ) . '">';
	}

	/**
	 * The event fields as posted, cleaned; errors in sentences.
	 *
	 * @return array{fields: array, errors: string[]}
	 */
	private static function event_fields() {
		$f      = array(
			'title'     => self::line( self::posted( 'title' ), 80 ),
			'short'     => strtolower( trim( self::posted( 'short' ) ) ),
			'theme'     => sanitize_key( self::posted( 'theme' ) ),
			'tagline'   => self::line( self::posted( 'tagline' ), self::TAGLINE_MAX ),
			'first_day' => trim( self::posted( 'first_day' ) ),
			'last_day'  => trim( self::posted( 'last_day' ) ),
			'closes'    => self::clock_time( self::posted( 'closes' ) ),
		);
		$errors = array();
		if ( '' === $f['title'] ) {
			$errors[] = __( 'Give the event a title.', 'fishotel-misc-plugin' );
		}
		if ( self::has( 'forum_link' ) ) { // A page from before the box posts none: the saved link stays.
			$why = self::forum_link_into( $f, array( 'forum_link' => self::posted( 'forum_link' ) ) );
			if ( '' !== $why ) {
				$errors[] = $why;
			}
		}
		$themes = Registry::themes();
		if ( '' === $f['theme'] ) {
			$f['theme'] = isset( $themes['fishotel'] ) || ! $themes ? 'fishotel' : (string) array_keys( $themes )[0];
		} elseif ( ! isset( $themes[ $f['theme'] ] ) && 'fishotel' !== $f['theme'] ) {
			$errors[] = __( 'That look is not installed on this site. Pick one from the list.', 'fishotel-misc-plugin' );
		}
		foreach ( array(
			'first_day' => __( 'first day', 'fishotel-misc-plugin' ),
			'last_day'  => __( 'last day', 'fishotel-misc-plugin' ),
		) as $k => $words ) {
			if ( ! self::is_day( $f[ $k ] ) ) {
				/* translators: %s: which day */
				$errors[] = sprintf( __( 'Pick the %s on the calendar: what was given is not a day.', 'fishotel-misc-plugin' ), $words );
			}
		}
		if ( self::is_day( $f['first_day'] ) && self::is_day( $f['last_day'] ) && $f['last_day'] < $f['first_day'] ) {
			/* translators: 1: last day, 2: first day */
			$errors[] = sprintf( __( 'The last day (%1$s) is before the first day (%2$s).', 'fishotel-misc-plugin' ), Dates::us( $f['last_day'] ), Dates::us( $f['first_day'] ) );
		}
		if ( '' === $f['closes'] ) {
			$errors[] = __( 'The closing time is not a time of day. Use the clock box, like 9:00 PM.', 'fishotel-misc-plugin' );
		}
		return array(
			'fields' => $f,
			'errors' => $errors,
		);
	}

	/**
	 * New event (with "Split into N contests of D days").
	 *
	 * @return array
	 */
	private static function do_event_new() {
		$read   = self::event_fields();
		$f      = $read['fields'];
		$errors = $read['errors'];
		if ( Clock::is_utc_zero() && '1' !== self::posted( 'utc_ok' ) ) {
			$errors[] = __( 'The shop\'s time zone is set to UTC. If the shop is somewhere else, set its city under Settings → General → Timezone first; if it really is on UTC, tick "The shop really is on UTC".', 'fishotel-misc-plugin' );
		}
		$sn   = trim( self::posted( 'split_n' ) );
		$sd   = trim( self::posted( 'split_d' ) );
		$plan = array();
		if ( '' !== $sn || '' !== $sd ) {
			$n = ctype_digit( $sn ) ? (int) $sn : 0;
			$d = ctype_digit( $sd ) ? (int) $sd : 0;
			if ( $n < 1 || $n > self::SPLIT_MAX_N || $d < 1 || $d > self::SPLIT_MAX_D ) {
				/* translators: 1: most contests, 2: most days */
				$errors[] = sprintf( __( 'To split the event, give how many contests (1 to %1$d) and how many days each (1 to %2$d), or leave both boxes empty.', 'fishotel-misc-plugin' ), self::SPLIT_MAX_N, self::SPLIT_MAX_D );
			} elseif ( ! $errors ) {
				$have = self::day_count( $f['first_day'], $f['last_day'] );
				if ( $n * $d > $have ) {
					/* translators: 1: contests, 2: days each, 3: days needed, 4: days the event has, 5: first day, 6: last day */
					$errors[] = sprintf( __( '%1$d contests of %2$d days need %3$d days, but the event has %4$d days (%5$s to %6$s). Change the numbers or the days.', 'fishotel-misc-plugin' ), $n, $d, $n * $d, $have, Dates::us( $f['first_day'] ), Dates::us( $f['last_day'] ) );
				} else {
					$plan = self::split_plan( $f['first_day'], $n, $d, $f['closes'] );
				}
			}
		}
		if ( $errors ) {
			return self::answer( implode( ' ', $errors ) );
		}
		$eid  = '';
		$kind = ''; // Not chosen yet: each contest's screen asks for it first, and offers no button before that.
		$r    = Contest_Store::change_defs(
			function ( array $defs ) use ( $f, $plan, $kind, &$eid ) {
				$why = self::short_taken( $f['short'], $defs, '' );
				if ( '' !== $why ) {
					return $why;
				}
				$eid                    = Contest_Store::take_id( $defs, 'e' );
				$defs['events'][ $eid ] = array(
					'id'        => $eid,
					'title'     => $f['title'],
					'short'     => $f['short'],
					'theme'     => $f['theme'],
					'tagline'   => $f['tagline'],
					'forum_link' => (string) ( $f['forum_link'] ?? '' ),
					'first_day' => $f['first_day'],
					'last_day'  => $f['last_day'],
					'closes'    => $f['closes'],
					'public'    => false,
					'contests'  => array(),
					'made_at'   => Clock::utc( Clock::now() ),
					'ended'     => false,
				);
				foreach ( $plan as $i => $p ) {
					$cid                      = Contest_Store::take_id( $defs, 'c' );
					$defs['contests'][ $cid ] = array(
						'id'           => $cid,
						'event'        => $eid,
						'n'            => $i + 1,
						/* translators: %d: number */
						'title'        => sprintf( __( 'Contest %d', 'fishotel-misc-plugin' ), $i + 1 ),
						'short'        => 'contest-' . ( $i + 1 ),
						'kind'         => $kind,
						'style'        => 'plain',
						'prize'        => '',
						'how_to_enter' => '',
						'from'         => $p['from'],
						'to'           => $p['to'],
						'closes_at'    => $p['closes_at'],
						'announce_on'  => $p['announce_on'],
						'replaces'     => '',
						'settings'     => array(),
					);
					$defs['events'][ $eid ]['contests'][] = $cid;
				}
				return $defs;
			}
		);
		if ( '' !== $r['error'] ) {
			return self::answer( $r['error'] );
		}
		$notice = $plan
			/* translators: %d: contests */
			? sprintf( _n( 'The event is made with %d contest. Next: open each contest and choose how its winner is picked.', 'The event is made with %d contests. Next: open each contest and choose how its winner is picked.', count( $plan ), 'fishotel-misc-plugin' ), count( $plan ) )
			: __( 'The event is made. Next: add its first contest below.', 'fishotel-misc-plugin' );
		return self::answer( '', $notice, array( 'event' => $eid ) );
	}

	/**
	 * Save an event's words, look and days — or only its public tick.
	 *
	 * @param string $eid Event id.
	 * @return array
	 */
	private static function do_event_save( $eid ) {
		if ( ! Contest_Store::event( $eid ) ) {
			return self::answer( __( 'That event is not there any more.', 'fishotel-misc-plugin' ), '', array( 'event' => '' ) );
		}
		if ( '1' === self::posted( 'public_only' ) ) {
			$on = '1' === self::posted( 'public' );
			$r  = Contest_Store::change_defs(
				function ( array $defs ) use ( $eid, $on ) {
					if ( ! isset( $defs['events'][ $eid ] ) ) {
						return __( 'That event is not there any more.', 'fishotel-misc-plugin' );
					}
					if ( ! $on && ! empty( $defs['events'][ $eid ]['public'] ) && self::shows_a_result( $defs, $eid ) ) {
						return self::stays_public_words();
					}
					$defs['events'][ $eid ]['public'] = $on;
					return $defs;
				}
			);
			return self::answer( $r['error'], $on ? __( 'The event is on the Giveaways page now, for everyone.', 'fishotel-misc-plugin' ) : __( 'The event is off the Giveaways page. Only you can see its pages.', 'fishotel-misc-plugin' ) );
		}
		$read = self::event_fields();
		if ( $read['errors'] ) {
			return self::answer( implode( ' ', $read['errors'] ) );
		}
		$f    = $read['fields'];
		$seen = self::has( 'seen' ) ? self::posted( 'seen' ) : null;
		$defs = Contest_Store::defs();
		$cids = array_map(
			function ( $c ) {
				return (string) $c['id'];
			},
			self::contests_of( $defs, $eid )
		);
		$lock = self::with_locks(
			$cids,
			function () use ( $eid, $f, $seen ) {
				return Contest_Store::change_defs(
					function ( array $defs ) use ( $eid, $f, $seen ) {
						if ( ! isset( $defs['events'][ $eid ] ) ) {
							return __( 'That event is not there any more.', 'fishotel-misc-plugin' );
						}
						$e = $defs['events'][ $eid ];
						if ( null !== $seen && self::def_seen( $e ) !== $seen ) {
							return self::stale_words();
						}
						if ( $f['short'] !== (string) $e['short'] ) {
							$why = self::short_taken( $f['short'], $defs, $eid );
							if ( '' !== $why ) {
								return $why;
							}
							foreach ( self::contests_of( $defs, $eid ) as $c ) {
								if ( Contest_Store::exists( Contest_Store::RECORD . $c['id'] ) || Contest_Store::exists( Contest_Store::COMMIT . $c['id'] ) ) {
									return __( 'The web address word can no longer change: a contest of this event has a result or a drawing under way, and its links may already be posted. Nothing was saved.', 'fishotel-misc-plugin' );
								}
							}
						}
						foreach ( self::contests_of( $defs, $eid ) as $c ) {
							if ( (string) $c['from'] < $f['first_day'] || (string) $c['to'] > $f['last_day'] ) {
								/* translators: 1: contest, 2: first day, 3: last day */
								return sprintf( __( '%1$s runs %2$s to %3$s, outside the new days. Change its days first. Nothing was saved.', 'fishotel-misc-plugin' ), self::contest_name( $c ), Dates::us( (string) $c['from'] ), Dates::us( (string) $c['to'] ) );
							}
						}
						$defs['events'][ $eid ] = array_merge( $e, $f );
						return $defs;
					}
				);
			}
		);
		if ( '' !== $lock['error'] ) {
			return self::answer( $lock['error'] );
		}
		return self::answer( $lock['value']['error'], __( 'The event is saved.', 'fishotel-misc-plugin' ) );
	}

	/**
	 * End the event (it moves to Past), or bring it back.
	 *
	 * @param string $eid Event id.
	 * @return array
	 */
	private static function do_event_end( $eid ) {
		$ended = '1' === self::posted( 'ended' );
		$r     = Contest_Store::change_defs(
			function ( array $defs ) use ( $eid, $ended ) {
				if ( ! isset( $defs['events'][ $eid ] ) ) {
					return __( 'That event is not there any more.', 'fishotel-misc-plugin' );
				}
				$defs['events'][ $eid ]['ended'] = $ended;
				return $defs;
			}
		);
		return self::answer( $r['error'], $ended ? __( 'The event is ended: it is listed under Past, here and on the Giveaways page. Its results stay as they are.', 'fishotel-misc-plugin' ) : __( 'The event is current again.', 'fishotel-misc-plugin' ) );
	}

	/**
	 * Remove an event whose contests hold nothing.
	 *
	 * @param string $eid Event id.
	 * @return array
	 */
	private static function do_event_remove( $eid ) {
		if ( ! Contest_Store::event( $eid ) ) {
			return self::answer( __( 'That event is not there any more.', 'fishotel-misc-plugin' ), '', array( 'event' => '' ) );
		}
		$cids = array_map(
			function ( $c ) {
				return (string) $c['id'];
			},
			self::contests_of( Contest_Store::defs(), $eid )
		);
		$lock = self::with_locks(
			$cids,
			function () use ( $eid ) {
				return Contest_Store::change_defs(
					function ( array $defs ) use ( $eid ) {
						if ( ! isset( $defs['events'][ $eid ] ) ) {
							return __( 'That event is not there any more.', 'fishotel-misc-plugin' );
						}
						foreach ( self::contests_of( $defs, $eid ) as $c ) {
							$why = self::held( $c );
							if ( '' !== $why ) {
								return $why;
							}
						}
						foreach ( self::contests_of( $defs, $eid ) as $c ) {
							unset( $defs['contests'][ $c['id'] ] );
						}
						unset( $defs['events'][ $eid ] );
						return $defs;
					}
				);
			}
		);
		$error = '' !== $lock['error'] ? $lock['error'] : $lock['value']['error'];
		if ( '' !== $error ) {
			return self::answer( $error );
		}
		return self::answer( '', __( 'The event is removed.', 'fishotel-misc-plugin' ), array( 'event' => '' ) );
	}

	/**
	 * Why a contest's days and closing time do not fit ('' when they do).
	 *
	 * @param array $c Contest (from, to, closes_at as stored or '').
	 * @param array $e Its event.
	 * @return string
	 */
	private static function days_problem( array $c, array $e ) {
		foreach ( array(
			'from' => __( 'first day', 'fishotel-misc-plugin' ),
			'to'   => __( 'last day', 'fishotel-misc-plugin' ),
		) as $k => $words ) {
			if ( ! self::is_day( (string) $c[ $k ] ) ) {
				/* translators: %s: which day */
				return sprintf( __( 'Pick the contest\'s %s on the calendar: what was given is not a day.', 'fishotel-misc-plugin' ), $words );
			}
		}
		if ( $c['to'] < $c['from'] ) {
			/* translators: 1: last day, 2: first day */
			return sprintf( __( 'The contest\'s last day (%1$s) is before its first day (%2$s).', 'fishotel-misc-plugin' ), Dates::us( $c['to'] ), Dates::us( $c['from'] ) );
		}
		if ( $c['from'] < (string) $e['first_day'] || $c['to'] > (string) $e['last_day'] ) {
			/* translators: 1: first day, 2: last day */
			return sprintf( __( 'A contest\'s days must be inside the event\'s days, %1$s to %2$s.', 'fishotel-misc-plugin' ), Dates::us( (string) $e['first_day'] ), Dates::us( (string) $e['last_day'] ) );
		}
		if ( '' === (string) $c['closes_at'] ) {
			return __( 'The closing time is not a day and time. Pick it again with the calendar box.', 'fishotel-misc-plugin' );
		}
		$from = Clock::at( (string) $c['from'] );
		$to   = Clock::at( (string) $c['closes_at'] );
		if ( $from && $to && $to <= $from ) {
			return __( 'The closing time is before the contest\'s first day. Pick it again.', 'fishotel-misc-plugin' );
		}
		return '';
	}

	/**
	 * Add a contest (title, how the winner is picked, days; the rest filled in).
	 *
	 * @param string $eid Event id.
	 * @return array
	 */
	private static function do_contest_new( $eid ) {
		$title = self::line( self::posted( 'title' ), 80 );
		$kind  = sanitize_key( self::posted( 'kind' ) );
		$from  = trim( self::posted( 'from' ) );
		$to    = trim( self::posted( 'to' ) );
		if ( ! Contest_Store::event( $eid ) ) {
			return self::answer( __( 'That event is not there any more.', 'fishotel-misc-plugin' ), '', array( 'event' => '' ) );
		}
		if ( '' === $title ) {
			return self::answer( __( 'Give the contest a title.', 'fishotel-misc-plugin' ) );
		}
		if ( ! isset( Registry::kinds()[ $kind ] ) ) {
			return self::answer( __( 'Choose how the winner is picked from the list.', 'fishotel-misc-plugin' ) );
		}
		$how = self::how_read(
			array_filter(
				array(
					'how_to_enter'      => self::has( 'how_to_enter' ) ? self::posted( 'how_to_enter' ) : null,
					'how_to_enter_rich' => self::has( 'how_to_enter_rich' ) ? self::posted( 'how_to_enter_rich' ) : null,
				),
				'is_string'
			)
		);
		if ( is_string( $how ) ) {
			return self::answer( $how . ' ' . __( 'Nothing was saved.', 'fishotel-misc-plugin' ) );
		}
		$how = is_array( $how ) ? $how : array(
			'how_to_enter'      => '',
			'how_to_enter_rich' => '',
		);
		$cid = '';
		$r   = Contest_Store::change_defs(
			function ( array $defs ) use ( $eid, $title, $kind, $from, $to, $how, &$cid ) {
				if ( ! isset( $defs['events'][ $eid ] ) ) {
					return __( 'That event is not there any more.', 'fishotel-misc-plugin' );
				}
				$e    = $defs['events'][ $eid ];
				$list = self::contests_of( $defs, $eid );
				$n    = 1;
				$used = array();
				foreach ( $list as $c ) {
					$n      = max( $n, (int) $c['n'] + 1 );
					$used[] = (string) $c['short'];
				}
				$base  = trim( (string) preg_replace( '/[^a-z0-9]+/', '-', strtolower( $title ) ), '-' );
				$base  = '' !== $base ? substr( $base, 0, 36 ) : 'contest-' . $n;
				$short = $base;
				for ( $i = 2; in_array( $short, $used, true ); $i++ ) {
					$short = $base . '-' . $i;
				}
				$c   = array(
					'from'      => $from,
					'to'        => $to,
					'closes_at' => self::is_day( $to ) ? self::stored_time( $to . ' ' . (string) ( $e['closes'] ?? '21:00' ) ) : '',
				);
				$why = self::days_problem( $c, $e );
				if ( '' !== $why ) {
					return $why;
				}
				$cid                      = Contest_Store::take_id( $defs, 'c' );
				$defs['contests'][ $cid ] = array(
					'id'                => $cid,
					'event'             => $eid,
					'n'                 => $n,
					'title'             => $title,
					'short'             => $short,
					'kind'              => $kind,
					'style'             => 'plain',
					'prize'             => '',
					'how_to_enter'      => $how['how_to_enter'],
					'how_to_enter_rich' => $how['how_to_enter_rich'],
					'from'              => $from,
					'to'                => $to,
					'closes_at'         => $c['closes_at'],
					'announce_on'       => self::add_days( $to, 1 ),
					'replaces'          => '',
					'settings'          => array(),
				);
				$defs['events'][ $eid ]['contests'][] = $cid;
				return $defs;
			}
		);
		if ( '' !== $r['error'] ) {
			return self::answer( $r['error'] );
		}
		return self::answer( '', trim( __( 'The contest is added. Next: fill in its prize below and look over the rest, then press Save.', 'fishotel-misc-plugin' ) . ' ' . self::how_taken_words() ), array( 'contest' => $cid ) );
	}

	/**
	 * Save a contest's words, days, closing time, how it is picked, its
	 * reveal and the kind's settings. Once a result has started, the days,
	 * the closing time, the number, the web address word, how it is picked
	 * and the kind's settings are refused when posted changed.
	 *
	 * @param string $eid Event id.
	 * @param string $cid Contest id.
	 * @return array
	 */
	private static function do_contest_save( $eid, $cid ) {
		if ( ! Contest_Store::contest( $cid ) ) {
			return self::answer( __( 'That contest is not there any more.', 'fishotel-misc-plugin' ), '', array( 'contest' => '' ) );
		}
		$posted_k = isset( $_POST['k'] ) && is_array( $_POST['k'] ) ? self::unslash_deep( $_POST['k'] ) : null; // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput -- checked in handle(); the kind's clean() cleans it.
		$p        = array();
		foreach ( array( 'n', 'title', 'short', 'kind', 'style', 'prize', 'how_to_enter', 'how_to_enter_rich', 'forum_link', 'from', 'to', 'closes_at', 'announce_on', 'replaces' ) as $k ) {
			if ( self::has( $k ) ) {
				$p[ $k ] = self::posted( $k );
			}
		}
		$seen = self::has( 'seen' ) ? self::posted( 'seen' ) : null;
		$lock = Contest_Store::with_lock(
			$cid,
			function () use ( $eid, $cid, $p, $posted_k, $seen ) {
				return Contest_Store::change_defs(
					function ( array $defs ) use ( $eid, $cid, $p, $posted_k, $seen ) {
						if ( null !== $seen && isset( $defs['contests'][ $cid ] ) && self::def_seen( $defs['contests'][ $cid ] ) !== $seen ) {
							return self::stale_words();
						}
						return self::contest_change( $defs, $eid, $cid, $p, $posted_k );
					}
				);
			}
		);
		$error = '' !== $lock['error'] ? $lock['error'] : $lock['value']['error'];
		return self::answer( $error, trim( __( 'The contest is saved.', 'fishotel-misc-plugin' ) . ' ' . self::how_taken_words() ) );
	}

	/**
	 * The contest change inside change_defs(): new defs or the sentence.
	 *
	 * @param array      $defs     Defs.
	 * @param string     $eid      Event id.
	 * @param string     $cid      Contest id.
	 * @param array      $p        Posted contest fields (only those posted).
	 * @param array|null $posted_k Posted kind settings (null: none posted).
	 * @return array|string
	 */
	private static function contest_change( array $defs, $eid, $cid, array $p, $posted_k ) {
		if ( ! isset( $defs['contests'][ $cid ] ) ) {
			return __( 'That contest is not there any more.', 'fishotel-misc-plugin' );
		}
		$old = $defs['contests'][ $cid ];
		$e   = isset( $defs['events'][ $old['event'] ] ) ? $defs['events'][ $old['event'] ] : null;
		if ( ! $e || ( '' !== $eid && (string) $old['event'] !== $eid ) ) {
			return __( 'That contest is not part of this event any more.', 'fishotel-misc-plugin' );
		}
		$kinds  = Registry::kinds();
		$state  = Contest_Store::state( $cid, Clock::now() );
		$k_old  = isset( $kinds[ (string) $old['kind'] ] ) ? $kinds[ (string) $old['kind'] ] : null;
		$locked = $k_old ? Contest_Store::locked( $state, $k_old ) : ( ! empty( $state['record'] ) || ! empty( $state['commit'] ) ? __( 'A result has started, so this can no longer change.', 'fishotel-misc-plugin' ) : '' );
		$errors = array();
		$new    = $old;

		$new['title'] = array_key_exists( 'title', $p ) ? self::line( $p['title'], 80 ) : (string) $old['title'];
		if ( '' === $new['title'] ) {
			$errors[] = __( 'Give the contest a title.', 'fishotel-misc-plugin' );
		}
		if ( array_key_exists( 'prize', $p ) ) {
			$new['prize'] = self::line( $p['prize'], 120 );
		}
		// How to enter: the editor's rich text (or the plain box without JavaScript), cleaned; the plain
		// version every other reader uses is worked out from it. Not part of a result: it may still change.
		$how = self::how_read( $p, $old );
		if ( is_string( $how ) ) {
			$errors[] = $how;
		} elseif ( is_array( $how ) ) {
			$new = array_merge( $new, $how );
		}
		// The forum thread link is not part of a result: it may be added or corrected at any time.
		$why = self::forum_link_into( $new, $p );
		if ( '' !== $why ) {
			$errors[] = $why;
		}
		if ( array_key_exists( 'n', $p ) ) {
			$n = trim( $p['n'] );
			if ( ! ctype_digit( $n ) || (int) $n < 1 || (int) $n > 99 ) {
				$errors[] = __( 'The contest number must be a whole number from 1 to 99.', 'fishotel-misc-plugin' );
			} else {
				$new['n'] = (int) $n;
				foreach ( self::contests_of( $defs, (string) $old['event'] ) as $c ) {
					if ( (string) $c['id'] !== $cid && (int) $c['n'] === $new['n'] ) {
						/* translators: %d: number */
						$errors[] = sprintf( __( 'Contest number %d is already used in this event. Pick another number.', 'fishotel-misc-plugin' ), $new['n'] );
					}
				}
			}
		}
		if ( array_key_exists( 'short', $p ) ) {
			$new['short'] = strtolower( trim( $p['short'] ) );
			if ( ! preg_match( self::CONTEST_SHORT, $new['short'] ) ) {
				$errors[] = __( 'The web address word may use only small letters, numbers and dashes (up to 40), like photo.', 'fishotel-misc-plugin' );
			} else {
				foreach ( self::contests_of( $defs, (string) $old['event'] ) as $c ) {
					if ( (string) $c['id'] !== $cid && (string) $c['short'] === $new['short'] ) {
						/* translators: %s: the word */
						$errors[] = sprintf( __( 'The web address word "%s" is already used by another contest of this event. Pick another.', 'fishotel-misc-plugin' ), $new['short'] );
					}
				}
			}
		}
		if ( array_key_exists( 'kind', $p ) ) {
			$new['kind'] = sanitize_key( $p['kind'] );
			if ( '' === $new['kind'] && '' !== (string) $old['kind'] ) {
				$errors[] = __( 'Choose how the winner is picked from the list.', 'fishotel-misc-plugin' );
			} elseif ( ! isset( $kinds[ $new['kind'] ] ) && $new['kind'] !== (string) $old['kind'] ) {
				$errors[] = __( 'That way of picking the winner is not installed on this site. Choose how the winner is picked from the list.', 'fishotel-misc-plugin' );
			}
		}
		$k_new = isset( $kinds[ (string) $new['kind'] ] ) ? $kinds[ (string) $new['kind'] ] : null;
		if ( array_key_exists( 'style', $p ) ) {
			$new['style'] = sanitize_key( $p['style'] );
		}
		if ( '' === (string) $new['style'] ) {
			$new['style'] = 'plain';
		}
		if ( 'plain' !== $new['style'] ) {
			$styles = Registry::styles();
			if ( ! isset( $styles[ $new['style'] ] ) ) {
				$errors[] = __( 'That reveal is not installed on this site. Pick one from the list (Plain always works).', 'fishotel-misc-plugin' );
			} elseif ( $k_new && ! in_array( $k_new->shows(), $styles[ $new['style'] ]['fits'], true ) ) {
				/* translators: %s: the reveal's name */
				$errors[] = sprintf( __( 'The reveal "%s" does not fit how this winner is picked. Pick Plain or another reveal from the list.', 'fishotel-misc-plugin' ), $styles[ $new['style'] ]['label'] );
			}
		}
		foreach ( array( 'from', 'to' ) as $k ) {
			if ( array_key_exists( $k, $p ) ) {
				$new[ $k ] = trim( $p[ $k ] );
			}
		}
		if ( array_key_exists( 'closes_at', $p ) ) {
			$new['closes_at'] = self::stored_time( $p['closes_at'] );
		}
		$why = self::days_problem( $new, $e );
		if ( '' !== $why ) {
			$errors[] = $why;
		}
		if ( array_key_exists( 'announce_on', $p ) ) {
			$new['announce_on'] = trim( $p['announce_on'] );
			if ( '' !== $new['announce_on'] && ! self::is_day( $new['announce_on'] ) ) {
				$errors[] = __( 'Pick the day the winner is announced on the calendar, or leave it empty.', 'fishotel-misc-plugin' );
			}
		}
		if ( array_key_exists( 'replaces', $p ) ) {
			$new['replaces'] = sanitize_key( $p['replaces'] );
			if ( '' !== $new['replaces'] && ! Catalog::get( $new['replaces'] ) ) {
				$errors[] = __( 'That card is not one of the built-in games or drawings. Pick one from the list, or "None".', 'fishotel-misc-plugin' );
			}
		}
		if ( $k_new && ( null !== $posted_k || (string) $new['kind'] !== (string) $old['kind'] ) ) {
			$same    = (string) $new['kind'] === (string) $old['kind'];
			$old_set = $same && is_array( $old['settings'] ?? null ) ? $old['settings'] : array();
			try {
				$cl = $k_new->clean( null === $posted_k ? array() : $posted_k, $old_set, '' !== $locked );
			} catch ( \Throwable $ex ) {
				$cl = array(
					'settings' => $old_set,
					'errors'   => array( __( 'The settings of how the winner is picked could not be read. Nothing was saved.', 'fishotel-misc-plugin' ) ),
				);
			}
			foreach ( (array) ( $cl['errors'] ?? array() ) as $msg ) {
				$errors[] = (string) $msg;
			}
			$new['settings'] = isset( $cl['settings'] ) && is_array( $cl['settings'] ) ? $cl['settings'] : array();
		}
		if ( '' !== $locked ) {
			$what = array(
				'n'         => __( 'the number', 'fishotel-misc-plugin' ),
				'short'     => __( 'the web address word', 'fishotel-misc-plugin' ),
				'kind'      => __( 'how the winner is picked', 'fishotel-misc-plugin' ),
				'from'      => __( 'the first day', 'fishotel-misc-plugin' ),
				'to'        => __( 'the last day', 'fishotel-misc-plugin' ),
				'closes_at' => __( 'the closing time', 'fishotel-misc-plugin' ),
				'settings'  => __( 'its settings', 'fishotel-misc-plugin' ),
			);
			$changed = array();
			foreach ( $what as $k => $words ) {
				if ( ( $old[ $k ] ?? null ) != ( $new[ $k ] ?? null ) ) { // phpcs:ignore Universal.Operators.StrictComparisons -- '1' and 1 are the same number.
					$changed[] = $words;
				}
			}
			if ( $changed ) {
				/* translators: 1: why, 2: what */
				return sprintf( __( '%1$s Refused: %2$s. Nothing was saved.', 'fishotel-misc-plugin' ), $locked, implode( ', ', $changed ) );
			}
		}
		if ( $errors ) {
			return ( '' !== $locked && null !== $posted_k ? $locked . ' ' : '' ) . implode( ' ', array_unique( $errors ) ) . ' ' . __( 'Nothing was saved.', 'fishotel-misc-plugin' );
		}
		$defs['contests'][ $cid ] = $new;
		return $defs;
	}

	/**
	 * Remove a contest that holds nothing.
	 *
	 * @param string $eid Event id.
	 * @param string $cid Contest id.
	 * @return array
	 */
	private static function do_contest_remove( $eid, $cid ) {
		$lock  = Contest_Store::with_lock(
			$cid,
			function () use ( $cid ) {
				return Contest_Store::change_defs(
					function ( array $defs ) use ( $cid ) {
						if ( ! isset( $defs['contests'][ $cid ] ) ) {
							return __( 'That contest is not there any more.', 'fishotel-misc-plugin' );
						}
						$c   = $defs['contests'][ $cid ];
						$why = self::held( $c );
						if ( '' !== $why ) {
							return $why;
						}
						unset( $defs['contests'][ $cid ] );
						$eid = (string) $c['event'];
						if ( isset( $defs['events'][ $eid ]['contests'] ) ) {
							$defs['events'][ $eid ]['contests'] = array_values( array_diff( (array) $defs['events'][ $eid ]['contests'], array( $cid ) ) );
						}
						return $defs;
					}
				);
			}
		);
		$error = '' !== $lock['error'] ? $lock['error'] : $lock['value']['error'];
		if ( '' !== $error ) {
			return self::answer( $error );
		}
		return self::answer( '', __( 'The contest is removed.', 'fishotel-misc-plugin' ), array( 'contest' => '' ) );
	}

	/**
	 * The Draw Check page address.
	 *
	 * @return array
	 */
	private static function do_settings_save() {
		$url = trim( self::posted( 'check_page' ) );
		if ( '' !== $url && ( ! preg_match( '#^https?://[^\s/]+\.[^\s]+$#i', $url ) || false === filter_var( $url, FILTER_VALIDATE_URL ) ) ) {
			return self::answer( __( 'The Draw Check page address must be a whole web address starting with https://, like https://example.com/draw-check/. Nothing was saved.', 'fishotel-misc-plugin' ), '', array( 'event' => '' ) );
		}
		update_option( Contest_Store::SETTINGS, array( 'check_page' => '' === $url ? '' : esc_url_raw( $url ) ), false );
		return self::answer( '', '' === $url ? __( 'The Draw Check page address is cleared. Results show the seed and list to copy instead of a link.', 'fishotel-misc-plugin' ) : __( 'The Draw Check page address is saved.', 'fishotel-misc-plugin' ), array( 'event' => '' ) );
	}

	/**
	 * Press one of the buttons a contest offers now.
	 *
	 * @param string $eid Event id.
	 * @param string $cid Contest id.
	 * @return array
	 */
	private static function do_act( $eid, $cid ) {
		$c = Contest_Store::contest( $cid );
		if ( ! $c ) {
			return self::answer( __( 'That contest is not there any more.', 'fishotel-misc-plugin' ), '', array( 'contest' => '' ) );
		}
		$kinds = Registry::kinds();
		if ( self::kind_unchosen( $c ) ) {
			return self::answer( self::choose_kind_words() );
		}
		if ( ! isset( $kinds[ (string) $c['kind'] ] ) ) {
			return self::answer( __( 'How the winner is picked for this contest is not installed on this site, so nothing can be done to it.', 'fishotel-misc-plugin' ) );
		}
		$k   = $kinds[ (string) $c['kind'] ];
		$do  = self::posted( 'do' );
		$ctx = Ctx::live();
		$act = null;
		try {
			$offered = (array) $k->actions( $c, Contest_Store::state( $cid, $ctx->now ), $ctx );
		} catch ( \Throwable $ex ) {
			$offered = array();
		}
		foreach ( $offered as $a ) {
			if ( is_array( $a ) && isset( $a['do'] ) && (string) $a['do'] === $do ) {
				$act = $a;
			}
		}
		if ( ! $act || ! preg_match( '/^[a-z][a-z0-9_]*$/', $do ) ) {
			return self::answer( __( 'That button is not offered for this contest right now (it may have changed since the page was opened). Nothing was saved; look again.', 'fishotel-misc-plugin' ) );
		}
		$input = array();
		foreach ( array_keys( (array) ( $act['fields'] ?? array() ) ) as $name ) {
			if ( isset( $_POST[ $name ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in handle().
				$input[ $name ] = self::unslash_deep( $_POST[ $name ] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput -- the kind's act() checks it.
			}
		}
		if ( self::has( 'payload' ) ) {
			$input['payload'] = self::posted( 'payload' );
		}
		// What the owner typed in the button's boxes, kept for the screen if the press is refused
		// (core's payload is the page's own, filled again when the button is pressed).
		$typed = array_diff_key( $input, array( 'payload' => true ) );
		$more  = array( 'typed' => $typed );
		if ( 'pick_another' === $do && isset( $act['fields']['reason'] ) && '' === trim( (string) ( $input['reason'] ?? '' ) ) ) {
			return self::answer( __( 'Nothing changed: write a short reason first (for example "did not claim by 01-10-31"). It stays on the record beside the earlier winner.', 'fishotel-misc-plugin' ), '', $more );
		}
		if ( ! self::has( 'seen' ) ) {
			// Every button on the contest screen says what its page showed; a press without it cannot be checked.
			return self::answer( __( 'This page does not say what it showed when it was opened, so nothing was done. Reload the page and press the button again.', 'fishotel-misc-plugin' ), '', $more );
		}
		$r = Contest_Store::run_act( $cid, $do, $input, $ctx, self::posted( 'seen' ) );
		if ( '' !== (string) $r['error'] && Contest_Store::seen( $cid ) !== self::posted( 'seen' ) ) {
			// Refused because the contest changed since the page was opened: the page shows what is
			// stored now, never the older typing over it (as a stale Save).
			$more = array();
		}
		return self::answer( (string) $r['error'], '' !== (string) $r['notice'] ? (string) $r['notice'] : __( 'Done.', 'fishotel-misc-plugin' ), $more );
	}

	/* ---- scripts --------------------------------------------------------- */

	/**
	 * A kind's admin scripts: [ handle, address, deps ] each (none when its
	 * folder has no web address).
	 *
	 * @param string $id  Kind id.
	 * @param Kind   $k   Kind.
	 * @param string $url Its folder's address ('' outside the plugin).
	 * @return array[]
	 */
	public static function kind_scripts( $id, Kind $k, $url ) {
		if ( '' === (string) $url ) {
			return array();
		}
		try {
			$a = (array) $k->assets();
		} catch ( \Throwable $ex ) {
			return array();
		}
		$files = isset( $a['admin'] ) ? array_values( (array) $a['admin'] ) : array();
		$deps  = isset( $a['deps'] ) ? array_values( array_map( 'strval', (array) $a['deps'] ) ) : array();
		$out   = array();
		foreach ( $files as $i => $file ) {
			$file = (string) $file;
			if ( ! preg_match( '#^[\w-]+(/[\w-]+)*\.js$#', $file ) ) {
				continue;
			}
			$out[] = array( 'fhe-kind-' . $id . '-admin' . ( $i ? '-' . ( $i + 1 ) : '' ), $url . $file, $deps );
		}
		return $out;
	}

	/**
	 * admin_enqueue_scripts: the Events tab's script and style; on a
	 * contest's screen, its kind's admin script.
	 *
	 * @param string $hook Page hook.
	 */
	public static function enqueue( $hook ) {
		if ( false === strpos( (string) $hook, Events::MENU_SLUG ) ) {
			return;
		}
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'events'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( 'events' !== $tab && '' !== $tab ) {
			return;
		}
		wp_enqueue_style( 'fhe-event-admin', Events::url() . 'core/css/event-admin.css', array(), FISHOTEL_MISC_VERSION );
		wp_enqueue_script( 'fhe-event-admin', Events::url() . 'core/js/event-admin.js', array(), FISHOTEL_MISC_VERSION, true );
		$cid = isset( $_GET['contest'] ) ? sanitize_key( wp_unslash( $_GET['contest'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$c   = '' !== $cid ? Contest_Store::contest( $cid ) : null;
		if ( ! $c ) {
			return;
		}
		$id    = (string) $c['kind'];
		$kinds = Registry::kinds();
		if ( ! isset( $kinds[ $id ] ) ) {
			return;
		}
		foreach ( self::kind_scripts( $id, $kinds[ $id ], Registry::kind_url( $id ) ) as $s ) {
			wp_enqueue_script( $s[0], $s[1], $s[2], FISHOTEL_MISC_VERSION, true );
		}
	}

	/* ---- the text for the forum ----------------------------------------- */

	/**
	 * The event post: title, tagline, one line per contest with its days,
	 * closing time (shop zone) and link (and its own forum thread when it is
	 * not the event's), the event's link. Plain text; [words](address) is
	 * written "words (address)".
	 *
	 * @param string $eid Event id.
	 * @return string
	 */
	public static function event_post( $eid ) {
		$defs = Contest_Store::defs();
		$e    = isset( $defs['events'][ $eid ] ) ? $defs['events'][ $eid ] : null;
		if ( ! $e ) {
			return '';
		}
		$out = array( (string) $e['title'] );
		if ( '' !== (string) ( $e['tagline'] ?? '' ) ) {
			$out[] = Links::plain( (string) $e['tagline'] );
		}
		$out[] = '';
		foreach ( self::contests_of( $defs, $eid ) as $c ) {
			$line = self::contest_name( $c ) . ' — ' . sprintf( /* translators: 1: first day, 2: last day */ __( '%1$s to %2$s', 'fishotel-misc-plugin' ), Dates::us( (string) $c['from'] ), Dates::us( (string) $c['to'] ) ) . '. ' . self::closes_words( (string) $c['closes_at'] );
			if ( '' !== (string) ( $c['prize'] ?? '' ) ) {
				$line .= ' ' . __( 'Prize:', 'fishotel-misc-plugin' ) . ' ' . $c['prize'] . '.';
			}
			$out[] = trim( $line );
			$url   = View::contest_url( $e, $c );
			if ( '' !== $url ) {
				$out[] = $url;
			}
			// This post goes in the event's thread: a contest run in a thread of its own is pointed to.
			$own = (string) ( $c['forum_link'] ?? '' );
			if ( '' !== $own && rtrim( $own, '/' ) !== rtrim( (string) ( $e['forum_link'] ?? '' ), '/' ) ) {
				$out[] = __( 'Enter on the forum:', 'fishotel-misc-plugin' ) . ' ' . $own;
			}
			$out[] = '';
		}
		$url = View::event_url( $e );
		if ( '' !== $url ) {
			$out[] = __( 'Every contest and winner:', 'fishotel-misc-plugin' ) . ' ' . $url;
		}
		return trim( implode( "\n", $out ) );
	}

	/* ---- the screen ------------------------------------------------------ */

	/**
	 * A text from the query.
	 *
	 * @param string $k Key.
	 * @return string
	 */
	private static function get( $k ) {
		return isset( $_GET[ $k ] ) && is_scalar( $_GET[ $k ] ) ? sanitize_key( wp_unslash( (string) $_GET[ $k ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	}

	/**
	 * The message kept for this redirect (shown once), and the form typed
	 * before a refusal.
	 *
	 * @return array{type: string, text: string, form: array}|null
	 */
	private static function take_message() {
		if ( '' === self::get( 'fhe_msg' ) ) {
			return null;
		}
		$key = 'fhe_msg_' . get_current_user_id();
		$m   = get_transient( $key );
		delete_transient( $key );
		if ( ! is_array( $m ) || ! isset( $m['text'] ) ) {
			return null;
		}
		return array(
			'type' => 'error' === ( $m['type'] ?? '' ) ? 'error' : 'success',
			'text' => (string) $m['text'],
			'form' => isset( $m['form'] ) && is_array( $m['form'] ) ? $m['form'] : array(),
		);
	}

	/**
	 * The form typed before a refusal, when it is this one.
	 *
	 * @var array
	 */
	private static $typed = array();

	/**
	 * Contest_Store::seen() of the contest whose screen is being drawn (null
	 * elsewhere): its buttons post it back.
	 *
	 * @var string|null
	 */
	private static $seen = null;

	/**
	 * A value for a form field: what was typed before a refusal, else $v.
	 *
	 * @param string $todo The form.
	 * @param string $key  Field.
	 * @param mixed  $v    Stored value.
	 * @param string $id   event / contest id the form is for.
	 * @return mixed
	 */
	private static function val( $todo, $key, $v, $id = '' ) {
		$t = self::$typed;
		if ( ! $t || $todo !== ( $t['todo'] ?? '' ) || ( '' !== $id && $id !== ( 'contest_save' === $todo ? ( $t['contest'] ?? '' ) : ( $t['event'] ?? '' ) ) ) ) {
			return $v;
		}
		$f = (array) ( $t['fields'] ?? array() );
		if ( 'k' === substr( $key, 0, 1 ) && 0 === strpos( $key, 'k[' ) ) {
			$name = substr( $key, 2, -1 );
			return isset( $f['k'][ $name ] ) ? $f['k'][ $name ] : $v;
		}
		return array_key_exists( $key, $f ) ? $f[ $key ] : $v;
	}

	/**
	 * The hidden fields every form of the tab carries.
	 *
	 * @param string $todo What it asks.
	 * @param string $eid  Event.
	 * @param string $cid  Contest.
	 * @return string HTML.
	 */
	private static function form_head( $todo, $eid = '', $cid = '' ) {
		ob_start();
		wp_nonce_field( self::ACTION );
		$nonce = (string) ob_get_clean();
		return $nonce . '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '"><input type="hidden" name="todo" value="' . esc_attr( $todo ) . '"><input type="hidden" name="event" value="' . esc_attr( $eid ) . '"><input type="hidden" name="contest" value="' . esc_attr( $cid ) . '">';
	}

	/**
	 * A form opening tag.
	 *
	 * @param string $class   Class.
	 * @param string $confirm Confirm sentence ('' for none).
	 * @param string $more    More attributes (escaped by the caller).
	 * @return string
	 */
	private static function form_open( $class, $confirm = '', $more = '' ) {
		return '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="' . esc_attr( $class ) . '"' . ( '' !== $confirm ? ' data-fhe-confirm="' . esc_attr( $confirm ) . '"' : '' ) . $more . '>';
	}

	/**
	 * A labelled input.
	 *
	 * @param string $label Label.
	 * @param string $input Input HTML (built from escaped values).
	 * @param string $help  Help ('' for none).
	 * @return string
	 */
	private static function row( $label, $input, $help = '' ) {
		return '<p class="fhe-field"><label><span class="fhe-field__label">' . esc_html( $label ) . '</span>' . $input . '</label>' . ( '' !== $help ? '<span class="description fhe-field__help">' . esc_html( $help ) . '</span>' : '' ) . '</p>';
	}

	/**
	 * The hint under the one line under the event's title (a box of one
	 * line, where words become a link only when typed so).
	 *
	 * @return string Plain text.
	 */
	private static function link_hint() {
		return __( 'To make words a link here, put the words in square brackets and the address right after them in round brackets, like [the Winter Fun thread](https://forum.example/threads/winter-fun.123/). The page shows only the words, as a link.', 'fishotel-misc-plugin' );
	}

	/**
	 * Links taken out of How to enter by the last how_read() (told to the
	 * owner after the save).
	 *
	 * @var int
	 */
	private static $how_taken = 0;

	/**
	 * How to enter as posted ($p without either field: null, nothing
	 * changes). The plain box (posted only without JavaScript: the editor's
	 * script turns it off) is read as plain text; else the editor's rich
	 * text. Both are cleaned the same way (Rich), and the plain version is
	 * worked out from the clean rich text. A text over the limit is refused
	 * with its count; nothing is ever cut. Also null when the box was saved
	 * as it was opened ($old: the stored contest): the plain box holding the
	 * stored plain text (so bold and headings written in the editor stay),
	 * or, on a contest saved before 0.46.34, the editor holding exactly what
	 * it opened with — both stored fields then stay as they are.
	 *
	 * @param array $p   Posted fields.
	 * @param array $old The contest as stored (empty for a new one).
	 * @return array|string|null [ how_to_enter, how_to_enter_rich ], the refusal, or null.
	 */
	private static function how_read( array $p, array $old = array() ) {
		self::$how_taken = 0;
		if ( array_key_exists( 'how_to_enter', $p ) ) {
			$raw   = (string) $p['how_to_enter'];
			$plain = true;
		} elseif ( array_key_exists( 'how_to_enter_rich', $p ) ) {
			$raw   = (string) $p['how_to_enter_rich'];
			$plain = false;
		} else {
			return null;
		}
		if ( strlen( $raw ) > Rich::POSTED_MAX ) {
			return __( 'How to enter is too long to read in one piece. Nothing in it was changed; shorten it or take out some links and press Save again.', 'fishotel-misc-plugin' );
		}
		$stored = (string) ( $old['how_to_enter'] ?? '' );
		$lines  = function ( $t ) {
			return trim( str_replace( array( "\r\n", "\r" ), "\n", (string) $t ) );
		};
		if ( $plain ) {
			if ( $old && $lines( $raw ) === $lines( $stored ) ) {
				return null;
			}
			$rich = Rich::from_plain( $raw );
		} else {
			list( $rich, $taken ) = Rich::clean_counted( $raw );
			if ( $old && '' === Rich::of( $old ) && $rich === Rich::from_plain( $stored ) ) {
				return null;
			}
			self::$how_taken = (int) $taken;
		}
		$letters = Rich::letters( $rich );
		if ( $letters > Rich::LETTERS_MAX ) {
			self::$how_taken = 0;
			/* translators: 1: letters typed, 2: the most letters, 3: letters too many */
			return sprintf( __( 'How to enter has %1$s letters; it can hold %2$s. Make it %3$s letters shorter and press Save again.', 'fishotel-misc-plugin' ), number_format( $letters ), number_format( Rich::LETTERS_MAX ), number_format( $letters - Rich::LETTERS_MAX ) );
		}
		if ( strlen( $rich ) > Rich::STORED_MAX ) {
			self::$how_taken = 0;
			return __( 'How to enter has too many links and lists to keep. Take some out and press Save again.', 'fishotel-misc-plugin' );
		}
		return array(
			'how_to_enter'      => Rich::to_plain( $rich ),
			'how_to_enter_rich' => $rich,
		);
	}

	/**
	 * The sentence after a save that took links out of How to enter ('' none).
	 *
	 * @return string
	 */
	private static function how_taken_words() {
		$n = self::$how_taken;
		self::$how_taken = 0;
		if ( $n < 1 ) {
			return '';
		}
		/* translators: %s: how many links */
		return sprintf( _n( 'One link in How to enter was taken out, and its words kept: its address was not a web address starting with http:// or https://, or its words named another address.', '%s links in How to enter were taken out, and their words kept: their address was not a web address starting with http:// or https://, or their words named another address.', $n, 'fishotel-misc-plugin' ), number_format( $n ) );
	}

	/**
	 * The How to enter box: WordPress's own editor with a short toolbar, and
	 * a plain box of the same field for a browser without JavaScript (the
	 * editor's part is hidden by CSS there; with JavaScript the plain box is
	 * turned off, so only the editor's text is posted). A user who switched
	 * the visual editor off gets the plain box only.
	 *
	 * @param string $editor_id The editor's id (small letters, digits and _).
	 * @param string $rich      Rich text to show (cleaned here again).
	 * @param string $plain     Plain text to show.
	 * @return string HTML.
	 */
	private static function how_row( $editor_id, $rich, $plain ) {
		$pid  = 'fhe-how-plain-' . $editor_id;
		$max  = number_format( Rich::LETTERS_MAX );
		$out  = '<div class="fhe-field fhe-how" data-fhe-how>';
		$out .= '<label class="fhe-field__label" for="' . esc_attr( $pid ) . '" data-fhe-how-label>' . esc_html__( 'How to enter', 'fishotel-misc-plugin' ) . '</label>';
		$out .= '<textarea id="' . esc_attr( $pid ) . '" name="how_to_enter" rows="8" class="large-text fhe-how__plain" data-fhe-how-plain>' . esc_textarea( $plain ) . '</textarea>';
		if ( 1 === preg_match( '#<(strong|em|u|h3)>#', Rich::clean( $rich ) ) ) {
			// Only seen where the plain box is (no JavaScript, or the visual editor switched off).
			$out .= '<p class="description fhe-how__plainnote">' . esc_html__( 'This text has bold, italic, underlined words or small headings, which this plain box cannot show. Saving with the box unchanged keeps them. If you change the words here, they are saved without them (lists and links stay).', 'fishotel-misc-plugin' ) . '</p>';
		}
		if ( function_exists( 'wp_editor' ) && ( ! function_exists( 'user_can_richedit' ) || user_can_richedit() ) ) {
			ob_start();
			wp_editor( Rich::clean( $rich ), $editor_id, self::editor_settings() );
			$out .= '<div class="fhe-how__rich" data-fhe-how-rich>' . (string) ob_get_clean();
			/* translators: 1: letters in the box, 2: the most letters (the counter under the box; the page fills them in) */
			$fits = __( '%1$s of %2$s letters.', 'fishotel-misc-plugin' );
			/* translators: 1: letters in the box, 2: the most letters, 3: letters too many (the counter under the box; the page fills them in) */
			$over = __( '%1$s of %2$s letters: %3$s too many. Shorten it before you press Save, or the save is refused (nothing is lost: the text stays in the box).', 'fishotel-misc-plugin' );
			/* translators: %s: the most letters */
			$out .= '<p class="description fhe-how__count" data-fhe-how-count data-fhe-max="' . (int) Rich::LETTERS_MAX . '" data-fhe-fits="' . esc_attr( $fits ) . '" data-fhe-over="' . esc_attr( $over ) . '" aria-live="polite">' . esc_html( sprintf( __( 'At most %s letters.', 'fishotel-misc-plugin' ), $max ) ) . '</p></div>';
			/* translators: %s: the most letters */
			$out .= '<span class="description fhe-field__help fhe-how__help-rich">' . esc_html( sprintf( __( 'The full instructions for entering, shown on the contest\'s page. Write as much as you need, up to %s letters: the buttons above the box make words bold, make lists and add links. The forum post gets the same words as plain lines.', 'fishotel-misc-plugin' ), $max ) ) . '</span>';
		}
		/* translators: %s: the most letters */
		$out .= '<span class="description fhe-field__help fhe-how__help-plain">' . esc_html( sprintf( __( 'The full instructions for entering, shown on the contest\'s page, up to %s letters. A blank line starts a new paragraph. Start a line with "- " for a list, or with "1. " for a numbered one. To make words a link, write them in square brackets with the address right after in round brackets, like [the Winter Fun thread](https://forum.example/threads/winter-fun.123/).', 'fishotel-misc-plugin' ), $max ) ) . '</span>';
		return $out . '</div>';
	}

	/**
	 * What the How to enter box shows: after a refused save of this form,
	 * what was typed (the rich text cleaned, formatting kept); else the
	 * stored text — a contest saved before 0.46.34 opens with its plain text
	 * made rich (links made, line breaks kept). Nothing is written here.
	 *
	 * @param string $todo The form.
	 * @param string $id   Contest (contest_save) or event (contest_new) id.
	 * @param array  $c    Stored contest (empty for a new one).
	 * @return string[] [ rich, plain ].
	 */
	private static function how_shown( $todo, $id, array $c ) {
		$t = self::$typed;
		if ( $t && $todo === ( $t['todo'] ?? '' ) && $id === (string) ( 'contest_save' === $todo ? ( $t['contest'] ?? '' ) : ( $t['event'] ?? '' ) ) ) {
			$f = (array) ( $t['fields'] ?? array() );
			if ( isset( $f['how_to_enter'] ) && is_string( $f['how_to_enter'] ) ) {
				return array( Rich::from_plain( $f['how_to_enter'] ), $f['how_to_enter'] );
			}
			if ( isset( $f['how_to_enter_rich'] ) && is_string( $f['how_to_enter_rich'] ) ) {
				$rich = Rich::clean( $f['how_to_enter_rich'] );
				return array( $rich, Rich::to_plain( $rich ) );
			}
		}
		$plain = (string) ( $c['how_to_enter'] ?? '' );
		$rich  = Rich::of( $c );
		return array( '' !== $rich ? $rich : Rich::from_plain( $plain ), $plain );
	}

	/**
	 * The editor's settings: the short toolbar the theme's FAQ editor has,
	 * plus "Small heading"; nothing it would let in that the server drops.
	 *
	 * @return array
	 */
	public static function editor_settings() {
		return array(
			'textarea_name' => 'how_to_enter_rich',
			'textarea_rows' => 10,
			'media_buttons' => false,
			'quicktags'     => false,
			'teeny'         => false,
			'wpautop'       => false,
			'editor_class'  => 'fhe-how__editor',
			'tinymce'       => array(
				'toolbar1'            => 'formatselect,bold,italic,underline,bullist,numlist,link,unlink,undo,redo',
				'toolbar2'            => '',
				'toolbar3'            => '',
				'toolbar4'            => '',
				'block_formats'       => __( 'Paragraph', 'fishotel-misc-plugin' ) . '=p;' . __( 'Small heading', 'fishotel-misc-plugin' ) . '=h3',
				// What the server keeps (event-admin.js turns a pasted page's other blocks into
				// paragraphs and small headings first, so their words never run together).
				'valid_elements'      => 'p,br,strong/b,em/i,u,ul,ol,li,a[href],h3',
				'formats'             => '{underline:{inline:"u",exact:true}}',
				'paste_data_images'   => false,
				'paste_webkit_styles' => 'none',
				'elementpath'         => false,
				'wpautop'             => false,
			),
		);
	}

	/**
	 * The Forum thread link box (a contest's or the event's).
	 *
	 * @param string $value Shown value.
	 * @param string $help  What it does.
	 * @return string HTML.
	 */
	private static function forum_link_row( $value, $help ) {
		return self::row( __( 'Forum thread link (optional)', 'fishotel-misc-plugin' ), '<input type="text" inputmode="url" name="forum_link" maxlength="' . Links::LINK_MAX . '" class="regular-text" value="' . esc_attr( (string) $value ) . '" placeholder="https://forum.example/threads/…">', $help );
	}

	/**
	 * Put a posted forum thread link into a contest or event ($p without
	 * the key: nothing changes). '' or the sentence that refuses it.
	 *
	 * @param array $into Contest or event fields.
	 * @param array $p    Posted fields.
	 * @return string
	 */
	private static function forum_link_into( array &$into, array $p ) {
		if ( ! array_key_exists( 'forum_link', $p ) ) {
			return '';
		}
		$link = Links::clean_link( $p['forum_link'] );
		if ( null === $link ) {
			return __( 'The forum thread link must be a whole web address starting with https://, like https://forum.example/threads/winter-fun.123/, or empty.', 'fishotel-misc-plugin' );
		}
		$into['forum_link'] = $link;
		return '';
	}

	/**
	 * A kind's field drawn by its type.
	 *
	 * @param string $name     The input's name.
	 * @param array  $f        The field (label, type, help, options, default).
	 * @param mixed  $value    Its value.
	 * @param bool   $disabled Read-only.
	 * @return string HTML.
	 */
	private static function kind_field( $name, array $f, $value, $disabled = false ) {
		$type  = (string) ( $f['type'] ?? 'text' );
		$label = (string) ( $f['label'] ?? $name );
		$help  = (string) ( $f['help'] ?? '' );
		$dis   = $disabled ? ' disabled' : '';
		$value = is_scalar( $value ) ? (string) $value : '';
		$opts  = isset( $f['options'] ) && is_array( $f['options'] ) ? $f['options'] : array();
		switch ( $type ) {
			case 'hidden':
				return '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '"' . $dis . '>';
			case 'textarea':
				return self::row( $label, '<textarea name="' . esc_attr( $name ) . '" rows="6" class="large-text"' . $dis . '>' . esc_textarea( $value ) . '</textarea>', $help );
			case 'select':
				$o = '';
				foreach ( $opts as $v => $l ) {
					$o .= '<option value="' . esc_attr( (string) $v ) . '"' . ( (string) $v === $value ? ' selected' : '' ) . '>' . esc_html( (string) $l ) . '</option>';
				}
				return self::row( $label, '<select name="' . esc_attr( $name ) . '"' . $dis . '>' . $o . '</select>', $help );
			case 'radio':
				$o = '';
				foreach ( $opts as $v => $l ) {
					$o .= '<label class="fhe-radio"><input type="radio" name="' . esc_attr( $name ) . '" value="' . esc_attr( (string) $v ) . '"' . ( (string) $v === $value ? ' checked' : '' ) . $dis . '> ' . esc_html( (string) $l ) . '</label>';
				}
				return '<fieldset class="fhe-field"><legend class="fhe-field__label">' . esc_html( $label ) . '</legend>' . $o . ( '' !== $help ? '<span class="description fhe-field__help">' . esc_html( $help ) . '</span>' : '' ) . '</fieldset>';
			case 'checkbox':
				return '<p class="fhe-field"><label class="fhe-check"><input type="checkbox" name="' . esc_attr( $name ) . '" value="1"' . ( '' !== $value && '0' !== $value ? ' checked' : '' ) . $dis . '> ' . esc_html( $label ) . '</label>' . ( '' !== $help ? '<span class="description fhe-field__help">' . esc_html( $help ) . '</span>' : '' ) . '</p>';
			case 'number':
				if ( '0' === $value && ! isset( $f['default'] ) ) {
					$value = ''; // A number with no default: 0 is "not set" (e.g. "no limit"), shown as an empty box.
				}
				return self::row( $label, '<input type="number" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '" class="regular-text"' . $dis . '>', $help );
			case 'date':
				return self::row( $label, '<input type="date" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '" class="regular-text"' . $dis . '>', $help );
			case 'datetime-local':
				return self::row( $label, '<input type="datetime-local" name="' . esc_attr( $name ) . '" value="' . esc_attr( str_replace( ' ', 'T', $value ) ) . '"' . $dis . '>', $help );
		}
		// A text or web address box: the kind may give it a maxlength.
		$max  = isset( $f['maxlength'] ) && (int) $f['maxlength'] > 0 ? ' maxlength="' . (int) $f['maxlength'] . '"' : '';
		$type = 'url' === $type ? 'url' : 'text';
		return self::row( $label, '<input type="' . $type . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '" class="regular-text"' . $max . $dis . '>', $help );
	}

	/**
	 * A kind's fields, the "hidden until" ones behind their link.
	 *
	 * @param array    $fields   name => field.
	 * @param callable $name_of  name → the input's name.
	 * @param callable $value_of name, field → value.
	 * @param string   $prefix   Id prefix for the hidden boxes.
	 * @param bool     $disabled Read-only.
	 * @return string HTML.
	 */
	private static function kind_fields( array $fields, callable $name_of, callable $value_of, $prefix, $disabled = false ) {
		$html   = '';
		$groups = array();
		foreach ( $fields as $name => $f ) {
			if ( ! is_array( $f ) ) {
				continue;
			}
			$name  = (string) $name;
			$value = $value_of( $name, $f );
			$one   = self::kind_field( $name_of( $name ), $f, $value, $disabled );
			$until = isset( $f['hidden_until'] ) ? (string) $f['hidden_until'] : '';
			if ( '' === $until || 'hidden' === ( $f['type'] ?? '' ) ) {
				$html .= $one;
				continue;
			}
			if ( ! isset( $groups[ $until ] ) ) {
				$groups[ $until ] = array(
					'html' => '',
					'open' => false,
				);
				$html            .= '{{fhe-group-' . md5( $until ) . '}}';
			}
			$groups[ $until ]['html'] .= $one;
			$default                   = isset( $f['default'] ) && is_scalar( $f['default'] ) ? (string) $f['default'] : '';
			if ( is_scalar( $value ) && '' !== (string) $value && (string) $value !== $default ) {
				$groups[ $until ]['open'] = true;
			}
		}
		$i = 0;
		foreach ( $groups as $until => $g ) {
			$id   = $prefix . '-more-' . ( ++$i );
			$box  = '<p class="fhe-reveal-wrap"><button type="button" class="button-link fhe-reveal" aria-expanded="' . ( $g['open'] ? 'true' : 'false' ) . '" aria-controls="' . esc_attr( $id ) . '" hidden>' . esc_html( $until ) . '</button></p>';
			$box .= '<div class="fhe-hidden-until" id="' . esc_attr( $id ) . '" data-fhe-open="' . ( $g['open'] ? '1' : '0' ) . '">' . $g['html'] . '</div>';
			$html = str_replace( '{{fhe-group-' . md5( $until ) . '}}', $box, $html );
		}
		return $html;
	}

	/**
	 * The Events tab.
	 */
	public static function render() {
		if ( ! current_user_can( Events::CAP ) ) {
			return;
		}
		$msg         = self::take_message();
		self::$typed = $msg ? $msg['form'] : array();
		echo '<div class="fhe-ev" id="fhe-top">';
		if ( $msg ) {
			echo '<div class="notice notice-' . esc_attr( $msg['type'] ) . ' fhe-ev-msg" role="' . ( 'error' === $msg['type'] ? 'alert' : 'status' ) . '"><p>' . nl2br( esc_html( $msg['text'] ) ) . '</p></div>';
		}
		ob_start();
		$eid = self::get( 'event' );
		$cid = self::get( 'contest' );
		$e   = '' !== $eid ? Contest_Store::event( $eid ) : null;
		$c   = '' !== $cid ? Contest_Store::contest( $cid ) : null;
		if ( $c && $e && (string) $c['event'] === $eid ) {
			self::render_contest( $e, $c );
		} elseif ( $e ) {
			self::render_event( $e );
		} elseif ( 'new' === self::get( 'view' ) ) {
			self::render_new_event();
		} else {
			if ( '' !== $eid || '' !== $cid ) {
				echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'That event or contest is not there any more. Here is the list of events.', 'fishotel-misc-plugin' ) . '</p></div>';
			}
			self::render_list();
		}
		$body = (string) ob_get_clean();
		// A kind whose method stopped with an error while this screen was built is named here,
		// above the screen (core showed a stand-in for that part).
		$faults = Registry::faults();
		if ( $faults ) {
			echo '<div class="notice notice-error inline fhe-faults"><p>' . esc_html__( 'Part of a way of picking the winner stopped with an error, so core left that part out (here and on its public pages). Whoever made its folder can fix it:', 'fishotel-misc-plugin' ) . '</p><ul>';
			foreach ( $faults as $f ) {
				/* translators: 1: folder, 2: method name */
				echo '<li>' . esc_html( sprintf( __( '%1$s — in %2$s', 'fishotel-misc-plugin' ), 'kinds/' . $f[0], $f[1] . '()' ) ) . '</li>';
			}
			echo '</ul></div>';
		}
		echo $body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the screen above, escaped as it was built.
		echo '</div>';
	}

	/**
	 * Where the owner is: Events › event › contest.
	 *
	 * @param array      $e Event (or null).
	 * @param array|null $c Contest.
	 * @param string     $last Words for the last part when there is no event.
	 */
	private static function crumbs( $e, $c = null, $last = '' ) {
		echo '<nav class="fhe-crumbs" aria-label="' . esc_attr__( 'Where you are', 'fishotel-misc-plugin' ) . '"><a href="' . esc_url( self::url() ) . '">' . esc_html__( 'All events', 'fishotel-misc-plugin' ) . '</a>';
		if ( $e ) {
			echo ' <span aria-hidden="true">›</span> ';
			echo $c ? '<a href="' . esc_url( self::url( array( 'event' => $e['id'] ) ) ) . '">' . esc_html( (string) $e['title'] ) . '</a>' : '<span aria-current="page">' . esc_html( (string) $e['title'] ) . '</span>';
		}
		if ( $c ) {
			echo ' <span aria-hidden="true">›</span> <span aria-current="page">' . esc_html( self::contest_name( $c ) ) . '</span>';
		}
		if ( '' !== $last ) {
			echo ' <span aria-hidden="true">›</span> <span aria-current="page">' . esc_html( $last ) . '</span>';
		}
		echo '</nav>';
	}

	/**
	 * The next step, in one line.
	 *
	 * @param string $words Sentence.
	 */
	private static function next_step( $words ) {
		if ( '' !== $words ) {
			echo '<p class="fhe-next">' . esc_html( $words ) . '</p>';
		}
	}

	/**
	 * The list of events.
	 */
	private static function render_list() {
		$defs = Contest_Store::defs();
		$now  = array();
		$past = array();
		foreach ( $defs['events'] as $e ) {
			if ( ! is_array( $e ) ) {
				continue;
			}
			if ( ! empty( $e['ended'] ) ) {
				$past[] = $e;
			} else {
				$now[] = $e;
			}
		}
		$by_day = function ( $a, $b ) {
			return strcmp( (string) $b['first_day'], (string) $a['first_day'] );
		};
		usort( $now, $by_day );
		usort( $past, $by_day );

		$skipped = Registry::skipped();
		if ( $skipped ) {
			echo '<div class="notice notice-warning inline fhe-skipped"><p>' . esc_html__( 'Some add-on folders were not loaded, so what they add is not offered below:', 'fishotel-misc-plugin' ) . '</p><ul>';
			foreach ( $skipped as $folder => $why ) {
				echo '<li><code>' . esc_html( (string) $folder ) . '</code> — ' . esc_html( (string) $why ) . '</li>';
			}
			echo '</ul></div>';
		}

		echo '<div class="fhe-ev-head"><h2>' . esc_html__( 'Your events', 'fishotel-misc-plugin' ) . '</h2><a class="button button-primary" href="' . esc_url( self::url( array( 'view' => 'new' ) ) ) . '">' . esc_html__( 'New event', 'fishotel-misc-plugin' ) . '</a></div>';
		echo '<p class="description">' . esc_html__( 'An event is a run of days with its own look and a list of contests. Each contest has its own days, its own closing time and its own way of picking the winner.', 'fishotel-misc-plugin' ) . '</p>';

		$step = __( 'Next step: press New event to make your first event.', 'fishotel-misc-plugin' );
		if ( $now ) {
			$step = __( 'Next step: open an event to see its contests.', 'fishotel-misc-plugin' );
			foreach ( $now as $e ) {
				foreach ( self::contests_of( $defs, (string) $e['id'] ) as $c ) {
					$ph = Contest_Store::summary( (string) $c['id'] )['phase'];
					if ( 'closed' === $ph || 'started' === $ph ) {
						/* translators: 1: contest, 2: event */
						$step = sprintf( __( 'Next step: %1$s of %2$s has closed — open it and pick the winner.', 'fishotel-misc-plugin' ), self::contest_name( $c ), (string) $e['title'] );
						break 2;
					}
				}
			}
		}
		self::next_step( $step );

		if ( ! $now && ! $past ) {
			echo '<p class="fhe-empty">' . esc_html__( 'No events yet.', 'fishotel-misc-plugin' ) . '</p>';
		}
		if ( $now ) {
			echo '<ul class="fhe-ev-list">';
			foreach ( $now as $e ) {
				self::event_card( $e, $defs );
			}
			echo '</ul>';
		}
		if ( $past ) {
			echo '<h2>' . esc_html__( 'Past events', 'fishotel-misc-plugin' ) . '</h2><ul class="fhe-ev-list fhe-ev-list--past">';
			foreach ( $past as $e ) {
				self::event_card( $e, $defs );
			}
			echo '</ul>';
		}
		self::render_settings();
	}

	/**
	 * One event in the list.
	 *
	 * @param array $e    Event.
	 * @param array $defs Defs.
	 */
	private static function event_card( array $e, array $defs ) {
		$list    = self::contests_of( $defs, (string) $e['id'] );
		$winners = 0;
		$open    = '';
		foreach ( $list as $c ) {
			$s = Contest_Store::summary( (string) $c['id'] );
			if ( 'decided' === $s['phase'] ) {
				$winners++;
			} elseif ( '' === $open && in_array( $s['phase'], array( 'open', 'closed', 'started' ), true ) ) {
				$open = self::contest_name( $c ) . ': ' . self::state_words( $c, $s['phase'], $s['winners'] );
			}
		}
		$url = self::url( array( 'event' => $e['id'] ) );
		echo '<li class="card fhe-ev-card-admin" id="fhe-' . esc_attr( (string) $e['id'] ) . '"><h3><a href="' . esc_url( $url ) . '">' . esc_html( (string) $e['title'] ) . '</a></h3>';
		$bits = array(
			/* translators: 1: first day, 2: last day */
			sprintf( __( '%1$s to %2$s', 'fishotel-misc-plugin' ), Dates::us( (string) $e['first_day'] ), Dates::us( (string) $e['last_day'] ) ),
			/* translators: %d: contests */
			sprintf( _n( '%d contest', '%d contests', count( $list ), 'fishotel-misc-plugin' ), count( $list ) ),
			/* translators: %d: winners */
			sprintf( _n( '%d winner on record', '%d winners on record', $winners, 'fishotel-misc-plugin' ), $winners ),
			! empty( $e['public'] ) ? __( 'On the Giveaways page', 'fishotel-misc-plugin' ) : __( 'Not on the Giveaways page yet', 'fishotel-misc-plugin' ),
		);
		echo '<p>' . esc_html( implode( ' · ', $bits ) ) . '</p>';
		if ( '' !== $open ) {
			echo '<p class="fhe-ev-now">' . esc_html( $open ) . '</p>';
		}
		echo '<p><a class="button" href="' . esc_url( $url ) . '">' . esc_html__( 'Open this event', 'fishotel-misc-plugin' ) . '</a></p></li>';
	}

	/**
	 * The Draw Check page setting.
	 */
	private static function render_settings() {
		$s = Contest_Store::settings();
		echo '<div class="card fhe-ev-settings" id="fhe-settings"><h2>' . esc_html__( 'Settings for every event', 'fishotel-misc-plugin' ) . '</h2>';
		echo self::form_open( 'fhe-form-settings' ) . self::form_head( 'settings_save' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped values.
		echo self::row( __( 'Draw Check page address', 'fishotel-misc-plugin' ), '<input type="url" name="check_page" class="regular-text" value="' . esc_attr( $s['check_page'] ) . '" placeholder="https://">', __( 'The page with the Draw Check on it. When it is set, a drawing\'s result links there so anyone can check the winner in one press. Leave it empty to show the seed and list to copy instead.', 'fishotel-misc-plugin' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped values.
		echo '<p><button class="button">' . esc_html__( 'Save the setting', 'fishotel-misc-plugin' ) . '</button></p></form></div>';
	}

	/**
	 * The event fields (new and edit share them).
	 *
	 * @param string $todo event_new / event_save.
	 * @param array  $e    Stored event (empty for new).
	 * @return string HTML.
	 */
	private static function event_inputs( $todo, array $e ) {
		$id     = (string) ( $e['id'] ?? '' );
		$v      = function ( $k, $d ) use ( $todo, $e, $id ) {
			return (string) self::val( $todo, $k, $e[ $k ] ?? $d, $id );
		};
		$themes = Registry::themes();
		$theme  = $v( 'theme', isset( $themes['fishotel'] ) ? 'fishotel' : '' );
		$opts   = '';
		if ( ! isset( $themes['fishotel'] ) ) {
			$opts .= '<option value="fishotel"' . ( 'fishotel' === $theme || '' === $theme ? ' selected' : '' ) . '>' . esc_html__( 'FisHotel (the shop\'s look)', 'fishotel-misc-plugin' ) . '</option>';
		}
		foreach ( $themes as $tid => $t ) {
			$opts .= '<option value="' . esc_attr( (string) $tid ) . '"' . ( (string) $tid === $theme ? ' selected' : '' ) . '>' . esc_html( (string) $t['label'] ) . '</option>';
		}
		$html  = self::row( __( 'Title', 'fishotel-misc-plugin' ), '<input type="text" name="title" required maxlength="80" class="regular-text" value="' . esc_attr( $v( 'title', '' ) ) . '" placeholder="' . esc_attr__( 'Winter Fun', 'fishotel-misc-plugin' ) . '">' );
		$html .= self::row( __( 'Web address word', 'fishotel-misc-plugin' ), '<input type="text" name="short" required maxlength="40" pattern="[a-z0-9][a-z0-9\-]{1,39}" class="regular-text" value="' . esc_attr( $v( 'short', '' ) ) . '" placeholder="winter-fun"' . ( 'event_new' === $todo ? ' data-fhe-from-title' : '' ) . '>', __( 'Small letters, numbers and dashes. The event\'s page will be /giveaways/<this word>/.', 'fishotel-misc-plugin' ) );
		$html .= self::row( __( 'One line under the title (optional)', 'fishotel-misc-plugin' ), '<input type="text" name="tagline" maxlength="' . self::TAGLINE_MAX . '" class="regular-text" value="' . esc_attr( $v( 'tagline', '' ) ) . '">', self::link_hint() );
		$html .= self::forum_link_row( $v( 'forum_link', '' ), __( 'Every contest of the event without a link of its own then shows a button "Enter on the forum" on its page.', 'fishotel-misc-plugin' ) );
		$html .= self::row( __( 'Look', 'fishotel-misc-plugin' ), '<select name="theme">' . $opts . '</select>', __( 'How the event\'s pages and its card on the Giveaways page are dressed.', 'fishotel-misc-plugin' ) );
		$html .= '<div class="fhe-two">' . self::row( __( 'First day', 'fishotel-misc-plugin' ), '<input type="date" name="first_day" required value="' . esc_attr( $v( 'first_day', '' ) ) . '">' ) . self::row( __( 'Last day', 'fishotel-misc-plugin' ), '<input type="date" name="last_day" required value="' . esc_attr( $v( 'last_day', '' ) ) . '">' ) . '</div>';
		$html .= self::row( __( 'Contests close at', 'fishotel-misc-plugin' ), '<input type="time" name="closes" required value="' . esc_attr( $v( 'closes', '21:00' ) ) . '">', __( 'Shop time, on each contest\'s last day. Each contest can be changed on its own later.', 'fishotel-misc-plugin' ) );
		return $html;
	}

	/**
	 * The shop's zone and time, in words.
	 *
	 * @return string
	 */
	private static function shop_time_line() {
		/* translators: %s: date, time and zone */
		return sprintf( __( 'Shop time now: %s. Every closing time is in shop time (Settings → General → Timezone).', 'fishotel-misc-plugin' ), Clock::shown( Clock::now() ) );
	}

	/**
	 * New event.
	 */
	private static function render_new_event() {
		self::crumbs( null, null, __( 'New event', 'fishotel-misc-plugin' ) );
		echo '<h2>' . esc_html__( 'New event', 'fishotel-misc-plugin' ) . '</h2>';
		self::next_step( __( 'Next step: fill in the boxes and press "Make the event". It is not shown on the Giveaways page until you say so.', 'fishotel-misc-plugin' ) );
		echo '<div class="card fhe-ev-form">' . self::form_open( 'fhe-form-event' ) . self::form_head( 'event_new' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped values.
		echo self::event_inputs( 'event_new', array() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped values.
		echo '<fieldset class="fhe-split"><legend>' . esc_html__( 'Make the contests now (optional)', 'fishotel-misc-plugin' ) . '</legend><p class="fhe-split__row">' . esc_html__( 'Split into', 'fishotel-misc-plugin' ) . ' <input type="number" name="split_n" min="1" max="' . (int) self::SPLIT_MAX_N . '" class="small-text" value="' . esc_attr( (string) self::val( 'event_new', 'split_n', '' ) ) . '" aria-label="' . esc_attr__( 'How many contests', 'fishotel-misc-plugin' ) . '"> ' . esc_html__( 'contests of', 'fishotel-misc-plugin' ) . ' <input type="number" name="split_d" min="1" max="' . (int) self::SPLIT_MAX_D . '" class="small-text" value="' . esc_attr( (string) self::val( 'event_new', 'split_d', '' ) ) . '" aria-label="' . esc_attr__( 'Days each', 'fishotel-misc-plugin' ) . '"> ' . esc_html__( 'days each', 'fishotel-misc-plugin' ) . '</p>';
		echo '<p class="description">' . esc_html__( 'They follow one another from the first day, are called Contest 1, Contest 2 …, close at the time above on their last day, and announce the winner the next day. You choose how each winner is picked afterwards. Leave both boxes empty to add contests one by one.', 'fishotel-misc-plugin' ) . '</p></fieldset>';
		echo '<p class="fhe-zone">' . esc_html( self::shop_time_line() ) . '</p>';
		if ( Clock::is_utc_zero() ) {
			echo '<p class="fhe-utc notice notice-warning inline"><label><input type="checkbox" name="utc_ok" value="1"> ' . esc_html__( 'The shop really is on UTC', 'fishotel-misc-plugin' ) . '</label><br><span class="description">' . esc_html__( 'The site\'s time zone is UTC, which is what WordPress starts with. If the shop is somewhere else, set its city under Settings → General → Timezone first, or every closing time will be off by hours.', 'fishotel-misc-plugin' ) . '</span></p>';
		}
		echo '<p class="fhe-buttons"><button class="button button-primary">' . esc_html__( 'Make the event', 'fishotel-misc-plugin' ) . '</button> <a class="button-link" href="' . esc_url( self::url() ) . '">' . esc_html__( 'Back to all events', 'fishotel-misc-plugin' ) . '</a></p></form></div>';
	}

	/**
	 * A one-button form.
	 *
	 * @param string $todo    What it asks.
	 * @param string $eid     Event.
	 * @param string $cid     Contest.
	 * @param string $label   Button.
	 * @param string $confirm Confirm sentence.
	 * @param string $extra   Fields (escaped by the caller).
	 * @param string $class   Button class.
	 * @return string HTML.
	 */
	private static function button_form( $todo, $eid, $cid, $label, $confirm = '', $extra = '', $class = 'button' ) {
		return self::form_open( 'fhe-form-' . str_replace( '_', '-', $todo ), $confirm ) . self::form_head( $todo, $eid, $cid ) . $extra . '<button class="' . esc_attr( $class ) . '">' . esc_html( $label ) . '</button></form>';
	}

	/**
	 * An event's screen.
	 *
	 * @param array $e Event.
	 */
	private static function render_event( array $e ) {
		$eid  = (string) $e['id'];
		$defs = Contest_Store::defs();
		$list = self::contests_of( $defs, $eid );
		$kinds = Registry::kinds();
		self::crumbs( $e );
		echo '<div class="fhe-ev-event" id="fhe-' . esc_attr( $eid ) . '"><h2>' . esc_html( (string) $e['title'] ) . '</h2>';
		if ( '' !== (string) ( $e['tagline'] ?? '' ) ) {
			echo '<p class="fhe-tagline">' . esc_html( (string) $e['tagline'] ) . '</p>';
		}
		/* translators: 1: first day, 2: last day */
		echo '<p>' . esc_html( sprintf( __( '%1$s to %2$s', 'fishotel-misc-plugin' ), Dates::us( (string) $e['first_day'] ), Dates::us( (string) $e['last_day'] ) ) ) . ( ! empty( $e['ended'] ) ? ' · ' . esc_html__( 'Ended (listed under Past)', 'fishotel-misc-plugin' ) : '' ) . '</p>';

		$public = ! empty( $e['public'] );
		$url    = View::event_url( $e );
		echo '<div class="fhe-public' . ( $public ? ' is-on' : '' ) . '"><p>' . ( $public ? esc_html__( 'On the Giveaways page for everyone.', 'fishotel-misc-plugin' ) : esc_html__( 'Not on the Giveaways page yet: only you can see its pages.', 'fishotel-misc-plugin' ) ) . ( '' !== $url ? ' <a href="' . esc_url( $url ) . '" target="_blank" rel="noopener">' . esc_html__( 'View public page', 'fishotel-misc-plugin' ) . '</a>' : '' ) . '</p>';
		if ( $public && self::shows_a_result( $defs, $eid ) ) {
			echo '<p class="description fhe-stays-public">' . esc_html( self::stays_public_words() ) . '</p></div>';
		} else {
			echo self::button_form( 'event_save', $eid, '', $public ? __( 'Take it off the Giveaways page', 'fishotel-misc-plugin' ) : __( 'Show it on the Giveaways page', 'fishotel-misc-plugin' ), '', '<input type="hidden" name="public_only" value="1"><input type="hidden" name="public" value="' . ( $public ? '0' : '1' ) . '">', $public ? 'button' : 'button button-primary' ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped values.
		}

		$step = $list ? '' : __( 'Next step: add the first contest below.', 'fishotel-misc-plugin' );
		$sums = array();
		foreach ( $list as $c ) {
			$sums[ $c['id'] ] = Contest_Store::summary( (string) $c['id'] );
		}
		foreach ( $list as $c ) {
			if ( in_array( $sums[ $c['id'] ]['phase'], array( 'closed', 'started' ), true ) ) {
				/* translators: %s: contest */
				$step = self::kind_unchosen( $c ) ? sprintf( __( 'Next step: %s has closed — open it, choose how its winner is picked and press Save.', 'fishotel-misc-plugin' ), self::contest_name( $c ) ) : sprintf( __( 'Next step: %s has closed — open it and pick the winner.', 'fishotel-misc-plugin' ), self::contest_name( $c ) );
				break;
			}
		}
		if ( '' === $step ) {
			// The first contest still missing how its winner is picked, or its prize.
			foreach ( $list as $c ) {
				if ( self::kind_unchosen( $c ) ) {
					/* translators: %s: contest */
					$step = sprintf( __( 'Next step: open %s to choose how its winner is picked.', 'fishotel-misc-plugin' ), self::contest_name( $c ) );
					break;
				}
				if ( '' === trim( (string) ( $c['prize'] ?? '' ) ) && 'decided' !== $sums[ $c['id'] ]['phase'] ) {
					/* translators: %s: contest */
					$step = sprintf( __( 'Next step: open %s to fill in its prize.', 'fishotel-misc-plugin' ), self::contest_name( $c ) );
					break;
				}
			}
		}
		if ( '' === $step ) {
			$step = $public
				? __( 'Next step: nothing needed now. Each contest\'s screen asks for the winner once it closes; the event post to copy for the forum is below.', 'fishotel-misc-plugin' )
				: __( 'Next step: open each contest to check it, then press "Show it on the Giveaways page".', 'fishotel-misc-plugin' );
		}
		self::next_step( $step );

		echo '<h3>' . esc_html__( 'Contests', 'fishotel-misc-plugin' ) . '</h3>';
		if ( $list ) {
			echo '<ol class="fhe-ev-contests">';
			foreach ( $list as $c ) {
				$s     = $sums[ $c['id'] ];
				$kl    = isset( $kinds[ (string) $c['kind'] ] ) ? (string) $kinds[ (string) $c['kind'] ]->label() : ( self::kind_unchosen( $c ) ? __( 'How the winner is picked: not chosen yet', 'fishotel-misc-plugin' ) : __( '(not installed on this site)', 'fishotel-misc-plugin' ) );
				$curl  = self::url(
					array(
						'event'   => $eid,
						'contest' => $c['id'],
					)
				);
				echo '<li class="fhe-ev-contest is-' . esc_attr( (string) $s['phase'] ) . '" id="fhe-' . esc_attr( (string) $c['id'] ) . '"><a class="fhe-ev-contest__name" href="' . esc_url( $curl ) . '">' . esc_html( self::contest_name( $c ) ) . '</a>';
				/* translators: 1: first day, 2: last day */
				echo '<span class="fhe-ev-contest__days">' . esc_html( sprintf( __( '%1$s to %2$s', 'fishotel-misc-plugin' ), Dates::us( (string) $c['from'] ), Dates::us( (string) $c['to'] ) ) ) . '</span>';
				echo '<span class="fhe-ev-contest__state">' . esc_html( self::state_words( $c, $s['phase'], $s['winners'] ) ) . '</span>';
				echo '<span class="fhe-ev-contest__how">' . esc_html( $kl ) . '</span>';
				echo '<a class="button button-small" href="' . esc_url( $curl ) . '">' . esc_html__( 'Open', 'fishotel-misc-plugin' ) . '</a></li>';
			}
			echo '</ol>';
		} else {
			echo '<p class="fhe-empty">' . esc_html__( 'No contests yet.', 'fishotel-misc-plugin' ) . '</p>';
		}

		// Add a contest: the next free days as a suggestion.
		$from = (string) $e['first_day'];
		foreach ( $list as $c ) {
			if ( (string) $c['to'] >= $from ) {
				$from = self::add_days( (string) $c['to'], 1 );
			}
		}
		if ( $from > (string) $e['last_day'] ) {
			$from = (string) $e['last_day'];
		}
		$kind = (string) self::val( 'contest_new', 'kind', '', $eid );
		$opts = '<option value=""' . ( '' === $kind ? ' selected' : '' ) . '>' . esc_html__( 'Choose…', 'fishotel-misc-plugin' ) . '</option>';
		foreach ( $kinds as $kid => $k ) {
			$opts .= '<option value="' . esc_attr( (string) $kid ) . '"' . ( (string) $kid === $kind ? ' selected' : '' ) . '>' . esc_html( (string) $k->label() ) . '</option>';
		}
		echo '<details class="card fhe-ev-add"' . ( $list ? '' : ' open' ) . '><summary>' . esc_html__( 'Add a contest', 'fishotel-misc-plugin' ) . '</summary>';
		echo self::form_open( 'fhe-form-contest-new' ) . self::form_head( 'contest_new', $eid ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped values.
		echo self::row( __( 'Title', 'fishotel-misc-plugin' ), '<input type="text" name="title" required maxlength="80" class="regular-text" value="' . esc_attr( (string) self::val( 'contest_new', 'title', '', $eid ) ) . '" placeholder="' . esc_attr__( 'Weigh-in', 'fishotel-misc-plugin' ) . '">' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped values.
		echo self::row( __( 'How the winner is picked', 'fishotel-misc-plugin' ), '<select name="kind" required>' . $opts . '</select>' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped values.
		echo '<div class="fhe-two">' . self::row( __( 'First day', 'fishotel-misc-plugin' ), '<input type="date" name="from" required min="' . esc_attr( (string) $e['first_day'] ) . '" max="' . esc_attr( (string) $e['last_day'] ) . '" value="' . esc_attr( (string) self::val( 'contest_new', 'from', $from, $eid ) ) . '">' ) . self::row( __( 'Last day', 'fishotel-misc-plugin' ), '<input type="date" name="to" required min="' . esc_attr( (string) $e['first_day'] ) . '" max="' . esc_attr( (string) $e['last_day'] ) . '" value="' . esc_attr( (string) self::val( 'contest_new', 'to', $from, $eid ) ) . '">' ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped values.
		$closes_at = \DateTimeImmutable::createFromFormat( '!H:i', (string) $e['closes'] );
		/* translators: %s: time */
		echo '<p class="description">' . esc_html( sprintf( __( 'It closes at %s shop time on its last day; you can change that and everything else on the next screen.', 'fishotel-misc-plugin' ), $closes_at ? $closes_at->format( 'g:i A' ) : (string) $e['closes'] ) ) . '</p>';
		$how = self::how_shown( 'contest_new', $eid, array() );
		echo self::how_row( 'fhe_how_new_' . $eid, $how[0], $how[1] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped values.
		echo '<p><button class="button button-primary">' . esc_html__( 'Add the contest', 'fishotel-misc-plugin' ) . '</button></p></form></details>';

		echo '<div class="card fhe-ev-copy"><h3>' . esc_html__( 'Copy the event post', 'fishotel-misc-plugin' ) . '</h3><p class="description">' . esc_html__( 'For the forum: the event, each contest with its days and closing time, and the links.', 'fishotel-misc-plugin' ) . '</p>';
		self::copy_box( 'fhe-copy-event-' . $eid, self::event_post( $eid ) );
		echo '</div>';

		echo '<details class="card fhe-ev-edit"><summary>' . esc_html__( 'Change the event\'s words, look or days', 'fishotel-misc-plugin' ) . '</summary>';
		echo self::form_open( 'fhe-form-event' ) . self::form_head( 'event_save', $eid ) . self::seen_field( $e ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped values.
		echo self::event_inputs( 'event_save', $e ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped values.
		echo '<p class="fhe-zone">' . esc_html( self::shop_time_line() ) . '</p>';
		echo '<p><button class="button button-primary">' . esc_html__( 'Save the event', 'fishotel-misc-plugin' ) . '</button></p></form></details>';

		$held = '';
		foreach ( $list as $c ) {
			$held = '' !== $held ? $held : self::held( $c );
		}
		echo '<div class="card fhe-ev-end"><h3>' . esc_html__( 'End or remove', 'fishotel-misc-plugin' ) . '</h3>';
		if ( empty( $e['ended'] ) ) {
			echo '<p>' . esc_html__( 'End the event when it is over: it moves to Past, here and on the Giveaways page. Its results stay as they are.', 'fishotel-misc-plugin' ) . '</p>';
			echo self::button_form( 'event_end', $eid, '', __( 'End the event', 'fishotel-misc-plugin' ), __( 'End this event? It moves to Past. Its results stay as they are.', 'fishotel-misc-plugin' ), '<input type="hidden" name="ended" value="1">' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped values.
		} else {
			echo self::button_form( 'event_end', $eid, '', __( 'Make it current again', 'fishotel-misc-plugin' ), '', '<input type="hidden" name="ended" value="0">' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped values.
		}
		if ( '' === $held ) {
			echo '<p>' . esc_html__( 'Nothing in this event is on record yet, so it can be removed completely.', 'fishotel-misc-plugin' ) . '</p>';
			echo self::button_form( 'event_remove', $eid, '', __( 'Remove the event', 'fishotel-misc-plugin' ), __( 'Remove this event and its contests? This cannot be undone.', 'fishotel-misc-plugin' ), '', 'button button-link-delete' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped values.
		} else {
			echo '<p class="description">' . esc_html__( 'This event cannot be removed: a recorded result is kept for good. Ending it is the way to put it away.', 'fishotel-misc-plugin' ) . '</p>';
		}
		echo '</div></div>';
	}

	/**
	 * A read-only text box with a Copy button.
	 *
	 * @param string $id   Element id.
	 * @param string $text Text.
	 */
	private static function copy_box( $id, $text ) {
		$rows = min( 14, max( 3, substr_count( $text, "\n" ) + 2 ) );
		echo '<textarea readonly class="fhe-copy large-text" rows="' . (int) $rows . '" id="' . esc_attr( $id ) . '">' . esc_textarea( $text ) . '</textarea>';
		echo '<p><button type="button" class="button fhe-copy-btn" data-fhe-copy="' . esc_attr( $id ) . '" hidden>' . esc_html__( 'Copy', 'fishotel-misc-plugin' ) . '</button></p>';
	}

	/**
	 * One action of the contest as a form: the kind's fields, core's
	 * payload field, the confirm sentence.
	 *
	 * @param array  $c     Contest.
	 * @param array  $a     Action.
	 * @param array  $state State.
	 * @return string HTML.
	 */
	private static function act_form( array $c, array $a, array $state, $shown_help = '' ) {
		$do     = (string) $a['do'];
		$fields = isset( $a['fields'] ) && is_array( $a['fields'] ) ? $a['fields'] : array();
		// The entries box already printed the kind's entries help: the list field does not repeat it.
		if ( 'save_entries' === $do && '' !== (string) $shown_help && isset( $fields['entries']['help'] ) && 0 === strpos( (string) $fields['entries']['help'], (string) $shown_help ) ) {
			$rest = trim( substr( (string) $fields['entries']['help'], strlen( (string) $shown_help ) ) );
			if ( '' === $rest ) {
				unset( $fields['entries']['help'] );
			} else {
				$fields['entries']['help'] = $rest;
			}
		}
		$cid    = (string) $c['id'];
		$html   = self::form_open( 'fhe-act' . ( ! empty( $a['primary'] ) ? ' is-primary' : '' ), (string) ( $a['confirm'] ?? '' ), ' data-fhe-do="' . esc_attr( $do ) . '"' );
		$html  .= self::form_head( 'act', (string) $c['event'], $cid ) . '<input type="hidden" name="do" value="' . esc_attr( $do ) . '"><input type="hidden" name="payload" value="">';
		if ( null !== self::$seen ) {
			$html .= '<input type="hidden" name="seen" value="' . esc_attr( self::$seen ) . '">';
		}
		$html  .= self::kind_fields(
			$fields,
			function ( $name ) {
				return $name;
			},
			function ( $name, $f ) use ( $do, $state, $cid ) {
				$t = self::$typed;
				if ( $t && 'act' === ( $t['todo'] ?? '' ) && $cid === ( $t['contest'] ?? '' ) && $do === ( $t['do'] ?? '' ) && 'hidden' !== ( $f['type'] ?? '' ) ) {
					// This button was just refused: its boxes hold what was typed (an unticked box was not posted).
					$typed = (array) ( $t['fields'] ?? array() );
					// An empty list box refused (nothing saved): show the saved list again, not an empty box.
					$blank = 'save_entries' === $do && 'entries' === $name && array_key_exists( $name, $typed ) && is_scalar( $typed[ $name ] ) && '' === trim( (string) $typed[ $name ] );
					if ( array_key_exists( $name, $typed ) && ! $blank ) {
						return is_scalar( $typed[ $name ] ) ? (string) $typed[ $name ] : '';
					}
					if ( 'checkbox' === ( $f['type'] ?? '' ) ) {
						return '';
					}
				}
				if ( 'save_entries' === $do && 'entries' === $name && is_array( $state['input'] ) && array_key_exists( 'entries_text', $state['input'] ) ) {
					return (string) $state['input']['entries_text'];
				}
				// Otherwise the kind's own default: a kind that keeps its saved list elsewhere gives it here.
				return isset( $f['default'] ) && is_scalar( $f['default'] ) ? (string) $f['default'] : '';
			},
			'fhe-' . $cid . '-' . $do
		);
		if ( 'pick_another' === $do ) {
			$html = str_replace( '<input type="text" name="reason"', '<input type="text" name="reason" required maxlength="160"', $html );
		}
		$html .= '<p><button class="button' . ( ! empty( $a['primary'] ) ? ' button-primary' : '' ) . '">' . esc_html( (string) ( $a['label'] ?? $do ) ) . '</button></p></form>';
		return $html;
	}

	/**
	 * What a contest's row tells the kind's script.
	 *
	 * @param array $state State.
	 * @return array
	 */
	private static function state_for_script( array $state ) {
		$in = is_array( $state['input'] ) ? $state['input'] : array();
		$tx = (string) ( $in['entries_text'] ?? '' );
		return array(
			'phase'  => (string) $state['phase'],
			'commit' => is_array( $state['commit'] ) ? $state['commit'] : null,
			'input'  => array(
				'entries_text'     => $tx,
				'entries_saved_at' => (string) ( $in['entries_saved_at'] ?? '' ),
				'entries_lines'    => '' === trim( $tx ) ? 0 : count( array_filter( array_map( 'trim', explode( "\n", $tx ) ), 'strlen' ) ),
				'has_truth'        => isset( $in['truth'] ) && '' !== (string) $in['truth'],
				'auto_closed_at'   => (string) ( $in['auto_closed_at'] ?? '' ),
			),
		);
	}

	/**
	 * A contest's screen.
	 *
	 * @param array $e Event.
	 * @param array $c Contest.
	 */
	private static function render_contest( array $e, array $c ) {
		$cid    = (string) $c['id'];
		$eid    = (string) $e['id'];
		$kinds  = Registry::kinds();
		$k      = isset( $kinds[ (string) $c['kind'] ] ) ? $kinds[ (string) $c['kind'] ] : null;
		$ctx    = Ctx::live();
		self::$seen = Contest_Store::seen( $cid ); // Read first: a change after it makes the page's buttons refuse, never act.
		$state  = Contest_Store::state( $cid, $ctx->now );
		$phase  = (string) $state['phase'];
		$locked = $k ? Contest_Store::locked( $state, $k ) : ( ! empty( $state['record'] ) || ! empty( $state['commit'] ) ? __( 'A result has started, so this can no longer change.', 'fishotel-misc-plugin' ) : '' );
		$view   = View::build( $c, $e, $state, $ctx->now );
		$winners = $state['record'] ? Record::current_winners( $state['record'] ) : array();
		$curl   = View::contest_url( $e, $c );

		self::crumbs( $e, $c );
		echo '<div class="fhe-contest is-' . esc_attr( $phase ) . '" id="fhe-' . esc_attr( $cid ) . '" data-fhe-contest="' . esc_attr( $cid ) . '" data-fhe-kind="' . esc_attr( (string) $c['kind'] ) . '" data-fhe-state="' . esc_attr( (string) wp_json_encode( self::state_for_script( $state ) ) ) . '">';
		echo '<h2>' . esc_html( self::contest_name( $c ) ) . '</h2>';
		echo '<p class="fhe-state fhe-state--' . esc_attr( $phase ) . '"><strong>' . esc_html( self::state_words( $c, $phase, $winners ) ) . '</strong>' . ( '' !== $curl ? ' · <a href="' . esc_url( $curl ) . '" target="_blank" rel="noopener">' . esc_html__( 'View public page', 'fishotel-misc-plugin' ) . '</a>' : '' ) . '</p>';
		if ( empty( $e['public'] ) ) {
			echo '<p class="description">' . esc_html__( 'The event is not on the Giveaways page yet, so only you can open its pages.', 'fishotel-misc-plugin' ) . '</p>';
		}
		$unchosen = self::kind_unchosen( $c );
		$actions  = array();
		$no_btns  = false;
		if ( $k ) {
			try {
				$actions = (array) $k->actions( $c, $state, $ctx );
			} catch ( \Throwable $ex ) {
				$actions = array();
				$no_btns = true;
			}
		}
		$offered = array();
		foreach ( $actions as $a ) {
			if ( is_array( $a ) && isset( $a['do'] ) ) {
				$offered[] = (string) $a['do'];
			}
		}
		// What the kind wants the owner to know about this contest (optional, not in the interface).
		$note = '';
		if ( $k && method_exists( $k, 'owner_note' ) ) {
			try {
				$note = (string) $k->owner_note( $c, $state );
			} catch ( \Throwable $ex ) {
				$note = '';
				Registry::fault( (string) $c['kind'], 'owner_note' );
			}
		}
		self::next_step( self::next_step_contest( $phase, null !== $k, $offered, $unchosen, $note ) );
		if ( $no_btns ) {
			echo '<div class="notice notice-error inline"><p>' . esc_html__( 'The buttons of this contest could not be worked out. Nothing was changed.', 'fishotel-misc-plugin' ) . '</p></div>';
		}
		if ( $unchosen ) {
			echo '<div class="notice notice-warning inline fhe-unchosen"><p>' . esc_html__( 'How the winner is picked is not chosen yet, so this contest has no buttons and no winner can be recorded. Choose it under "Contest details" and press Save.', 'fishotel-misc-plugin' ) . '</p></div>';
		} elseif ( ! $k ) {
			/* translators: %s: folder name */
			echo '<div class="notice notice-warning inline"><p>' . esc_html( sprintf( __( 'How the winner is picked for this contest ("%s") is not installed on this site, so there are no buttons. Its details can still be read below.', 'fishotel-misc-plugin' ), (string) $c['kind'] ) ) . '</p></div>';
		}

		$by_do = array();
		foreach ( $actions as $a ) {
			if ( is_array( $a ) && isset( $a['do'] ) && preg_match( '/^[a-z][a-z0-9_]*$/', (string) $a['do'] ) ) {
				$by_do[ (string) $a['do'] ] = $a;
			}
		}

		// Entries.
		$help = '';
		if ( $k ) {
			try {
				$help = (string) $k->entries_help();
			} catch ( \Throwable $ex ) {
				Registry::fault( (string) $c['kind'], 'entries_help' );
				$help = __( 'The list of entries.', 'fishotel-misc-plugin' );
			}
		}
		if ( '' !== $help ) {
			echo '<section class="card fhe-entries-box"><h3>' . esc_html__( 'Entries', 'fishotel-misc-plugin' ) . '</h3><p class="description">' . esc_html( $help ) . '</p>';
			$text = (string) ( $state['input']['entries_text'] ?? '' );
			if ( '' !== (string) ( $state['input']['entries_saved_at'] ?? '' ) ) {
				$t = Clock::from_utc( (string) $state['input']['entries_saved_at'] );
				/* translators: %s: date and time */
				echo '<p>' . esc_html( sprintf( __( 'Last saved %s.', 'fishotel-misc-plugin' ), $t ? Clock::shown( $t ) : '' ) ) . '</p>';
			}
			if ( '' !== trim( $text ) ) {
				try {
					$read = (array) $k->read_entries( $text, (array) ( $c['settings'] ?? array() ) );
				} catch ( \Throwable $ex ) {
					Registry::fault( (string) $c['kind'], 'read_entries' );
					$read = array(
						'rows'     => array(),
						'problems' => array( __( 'The list could not be read back here, so nothing is counted below.', 'fishotel-misc-plugin' ) ),
					);
				}
				$rows = (array) ( $read['rows'] ?? array() );
				$cnt  = count(
					array_filter(
						$rows,
						function ( $r ) {
							return ! empty( $r['counts'] );
						}
					)
				);
				/* translators: %s: lines */
				echo '<p>' . esc_html( sprintf( _n( '%s line counts.', '%s lines count.', $cnt, 'fishotel-misc-plugin' ), number_format( $cnt ) ) ) . '</p>';
				$problems = array_slice( (array) ( $read['problems'] ?? array() ), 0, 50 );
				if ( $problems ) {
					echo '<ul class="fhe-problems">';
					foreach ( $problems as $pr ) {
						echo '<li>' . esc_html( (string) $pr ) . '</li>';
					}
					echo '</ul>';
				}
			}
			if ( isset( $by_do['save_entries'] ) ) {
				echo self::act_form( $c, $by_do['save_entries'], $state, $help ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped values.
			} elseif ( '' !== trim( $text ) ) {
				echo '<p class="description">' . esc_html( '' !== $locked ? $locked : __( 'The list can no longer change.', 'fishotel-misc-plugin' ) ) . '</p><textarea readonly class="large-text fhe-entries-ro" rows="8">' . esc_textarea( $text ) . '</textarea>';
			}
			echo '</section>';
			unset( $by_do['save_entries'] );
		}

		if ( '' !== $note ) {
			echo '<p class="notice notice-info inline fhe-kind-note">' . esc_html( $note ) . '</p>';
		}

		// The buttons.
		$pick = isset( $by_do['pick_another'] ) ? $by_do['pick_another'] : null;
		unset( $by_do['pick_another'] );
		if ( $k ) {
			echo '<section class="card fhe-actions-box"><h3>' . esc_html__( 'What you can do now', 'fishotel-misc-plugin' ) . '</h3>';
			if ( $by_do ) {
				foreach ( $by_do as $a ) {
					echo self::act_form( $c, $a, $state ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped values.
				}
			} else {
				$none = 'decided' === $phase ? __( 'Nothing more to press: the winner is on record.', 'fishotel-misc-plugin' ) : __( 'Nothing to press right now. The buttons appear here when the contest needs them.', 'fishotel-misc-plugin' );
				if ( 'decided' === $phase && $pick ) {
					$none = __( 'The winner is on record. If the winner does not claim the prize, use "Pick another winner" below.', 'fishotel-misc-plugin' );
				}
				if ( 'closed' === $phase && ! $offered ) {
					$none = __( 'Nothing to press: see "Next step" above.', 'fishotel-misc-plugin' );
				}
				echo '<p>' . esc_html( $none ) . '</p>';
			}
			echo '</section>';
		}

		// The record.
		if ( $state['record'] ) {
			echo '<section class="card fhe-result-box"><h3>' . esc_html__( 'The result (kept for good)', 'fishotel-misc-plugin' ) . '</h3>';
			$rh = '';
			try {
				$rh = $k ? (string) $k->record_html( $c, $view ) : '';
			} catch ( \Throwable $ex ) {
				$rh = '';
			}
			echo '' !== $rh ? $rh : '<p>' . esc_html( self::state_words( $c, $phase, $winners ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the kind's record_html() is escaped HTML (contract-tested).
			if ( $pick ) {
				echo '<h4>' . esc_html__( 'Pick another winner', 'fishotel-misc-plugin' ) . '</h4><p class="description">' . esc_html__( 'If the winner does not claim the prize: write why. The earlier winner stays on the record with your reason.', 'fishotel-misc-plugin' ) . '</p>';
				echo self::act_form( $c, $pick, $state ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped values.
			}
			echo '</section>';
		}

		// Copy for the forum.
		if ( $k ) {
			$urls = array(
				'contest'    => $curl,
				'watch'      => '' !== $curl ? $curl . '#watch' : '',
				'event'      => View::event_url( $e ),
				'check_page' => Contest_Store::settings()['check_page'],
			);
			echo '<section class="card fhe-copy-box"><h3>' . esc_html__( 'Copy for the forum', 'fishotel-misc-plugin' ) . '</h3>';
			foreach ( array(
				'opening' => __( 'Opening post', 'fishotel-misc-plugin' ),
				'result'  => __( 'Result post', 'fishotel-misc-plugin' ),
			) as $when => $label ) {
				if ( 'result' === $when && ! $state['record'] ) {
					echo '<p class="description">' . esc_html__( 'The result post appears here once the winner is on record.', 'fishotel-misc-plugin' ) . '</p>';
					continue;
				}
				try {
					list( $fc, $fv ) = Links::for_forum( $c, $view ); // How to enter as plain lines: the words, then the address.
					$txt             = (string) $k->forum_text( $fc, $fv, $urls, $when );
				} catch ( \Throwable $ex ) {
					$txt = '';
				}
				echo '<h4>' . esc_html( $label ) . '</h4>';
				self::copy_box( 'fhe-copy-' . $cid . '-' . $when, $txt );
			}
			echo '</section>';
		}

		self::contest_form( $e, $c, $k, $locked );

		$held = self::held( $c );
		echo '<div class="card fhe-remove-box"><h3>' . esc_html__( 'Remove this contest', 'fishotel-misc-plugin' ) . '</h3>';
		if ( '' === $held ) {
			echo self::button_form( 'contest_remove', $eid, $cid, __( 'Remove this contest', 'fishotel-misc-plugin' ), __( 'Remove this contest? This cannot be undone.', 'fishotel-misc-plugin' ), '', 'button button-link-delete' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped values.
		} else {
			echo '<p class="description">' . esc_html( $held ) . '</p>';
		}
		echo '</div></div>';
	}

	/**
	 * A contest's details form.
	 *
	 * @param array     $e      Event.
	 * @param array     $c      Contest.
	 * @param Kind|null $k      Its kind.
	 * @param string    $locked Why some fields are locked ('' when not).
	 */
	private static function contest_form( array $e, array $c, $k, $locked ) {
		$cid  = (string) $c['id'];
		$v    = function ( $key, $d ) use ( $cid ) {
			$x = self::val( 'contest_save', $key, $d, $cid );
			return is_scalar( $x ) ? (string) $x : '';
		};
		$lock = '' !== $locked ? ' disabled' : '';
		$kinds = Registry::kinds();

		echo '<section class="card fhe-details"><h3>' . esc_html__( 'Contest details', 'fishotel-misc-plugin' ) . '</h3>';
		if ( '' !== $locked ) {
			echo '<p class="notice notice-info inline fhe-locked">' . esc_html( $locked ) . ' ' . esc_html__( 'The greyed boxes are kept as they are; the words, prize, reveal and announce day can still change, and so can the forum thread link.', 'fishotel-misc-plugin' ) . '</p>';
		}
		echo self::form_open( 'fhe-form-contest' ) . self::form_head( 'contest_save', (string) $e['id'], $cid ) . self::seen_field( $c ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped values.
		echo '<div class="fhe-two">' . self::row( __( 'Number', 'fishotel-misc-plugin' ), '<input type="number" name="n" min="1" max="99" class="small-text" value="' . esc_attr( $v( 'n', (string) $c['n'] ) ) . '"' . $lock . '>' ) . self::row( __( 'Title', 'fishotel-misc-plugin' ), '<input type="text" name="title" required maxlength="80" class="regular-text" value="' . esc_attr( $v( 'title', (string) $c['title'] ) ) . '">' ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped values.
		// A word still "contest-N" (as Split into contests names them) follows a newly typed title, as a new
		// event's word does — only while the event is not public yet, so no link already given changes.
		$follow = '' === $locked && empty( $e['public'] ) && 1 === preg_match( '/^contest-\d+$/', (string) $c['short'] ) ? ' data-fhe-from-title data-fhe-word-default' : '';
		echo self::row( __( 'Web address word', 'fishotel-misc-plugin' ), '<input type="text" name="short" required maxlength="40" pattern="[a-z0-9][a-z0-9\-]{0,39}" class="regular-text" value="' . esc_attr( $v( 'short', (string) $c['short'] ) ) . '"' . $lock . $follow . '>', __( 'Small letters, numbers and dashes. The contest\'s page will be /giveaways/<event word>/<this word>/.', 'fishotel-misc-plugin' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped values.

		$kind = $v( 'kind', (string) $c['kind'] );
		$o    = '';
		if ( self::kind_unchosen( $c ) ) {
			$o .= '<option value=""' . ( '' === $kind ? ' selected' : '' ) . '>' . esc_html__( 'Choose…', 'fishotel-misc-plugin' ) . '</option>';
		} elseif ( ! isset( $kinds[ (string) $c['kind'] ] ) ) {
			$o .= '<option value="' . esc_attr( (string) $c['kind'] ) . '" selected>' . esc_html__( '(not installed on this site)', 'fishotel-misc-plugin' ) . '</option>';
		}
		foreach ( $kinds as $kid => $kk ) {
			$o .= '<option value="' . esc_attr( (string) $kid ) . '"' . ( (string) $kid === $kind ? ' selected' : '' ) . '>' . esc_html( (string) $kk->label() ) . '</option>';
		}
		echo self::row( __( 'How the winner is picked', 'fishotel-misc-plugin' ), '<select name="kind"' . $lock . '>' . $o . '</select>', __( 'After changing it, press Save: the settings that go with it appear below.', 'fishotel-misc-plugin' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped values.

		$shows = $k ? (string) $k->shows() : 'names';
		$style = $v( 'style', (string) $c['style'] );
		$o     = '<option value="plain"' . ( 'plain' === $style || '' === $style ? ' selected' : '' ) . '>' . esc_html__( 'Plain', 'fishotel-misc-plugin' ) . '</option>';
		foreach ( Registry::styles() as $sid => $s ) {
			if ( in_array( $shows, (array) $s['fits'], true ) ) {
				$o .= '<option value="' . esc_attr( (string) $sid ) . '"' . ( (string) $sid === $style ? ' selected' : '' ) . '>' . esc_html( (string) $s['label'] ) . '</option>';
			}
		}
		echo self::row( __( 'How the reveal looks', 'fishotel-misc-plugin' ), '<select name="style">' . $o . '</select>', __( 'Only the looks that fit how this winner is picked are listed.', 'fishotel-misc-plugin' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped values.
		echo self::row( __( 'Prize', 'fishotel-misc-plugin' ), '<input type="text" name="prize" maxlength="120" class="regular-text" value="' . esc_attr( $v( 'prize', (string) $c['prize'] ) ) . '" placeholder="' . esc_attr__( 'What the winner gets', 'fishotel-misc-plugin' ) . '">' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped values.
		$how = self::how_shown( 'contest_save', $cid, $c );
		echo self::how_row( 'fhe_how_' . $cid, $how[0], $how[1] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped values.
		echo self::forum_link_row( $v( 'forum_link', (string) ( $c['forum_link'] ?? '' ) ), __( 'The contest\'s page then shows a button "Enter on the forum". Empty: the event\'s forum thread link is used.', 'fishotel-misc-plugin' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped values.
		/* translators: 1: first day, 2: last day */
		$inside = sprintf( __( 'Inside the event\'s days, %1$s to %2$s.', 'fishotel-misc-plugin' ), Dates::us( (string) $e['first_day'] ), Dates::us( (string) $e['last_day'] ) );
		echo '<div class="fhe-two">' . self::row( __( 'First day', 'fishotel-misc-plugin' ), '<input type="date" name="from" min="' . esc_attr( (string) $e['first_day'] ) . '" max="' . esc_attr( (string) $e['last_day'] ) . '" value="' . esc_attr( $v( 'from', (string) $c['from'] ) ) . '"' . $lock . '>' ) . self::row( __( 'Last day', 'fishotel-misc-plugin' ), '<input type="date" name="to" min="' . esc_attr( (string) $e['first_day'] ) . '" max="' . esc_attr( (string) $e['last_day'] ) . '" value="' . esc_attr( $v( 'to', (string) $c['to'] ) ) . '"' . $lock . '>' ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped values.
		echo '<p class="description">' . esc_html( $inside ) . '</p>';
		echo self::row( __( 'Closes at (shop time)', 'fishotel-misc-plugin' ), '<input type="datetime-local" name="closes_at" value="' . esc_attr( str_replace( ' ', 'T', $v( 'closes_at', (string) $c['closes_at'] ) ) ) . '"' . $lock . '>', self::shop_time_line() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped values.
		echo self::row( __( 'Winner announced on', 'fishotel-misc-plugin' ), '<input type="date" name="announce_on" value="' . esc_attr( $v( 'announce_on', (string) $c['announce_on'] ) ) . '">', __( 'Shown on the page while people wait: "Winner announced …".', 'fishotel-misc-plugin' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped values.

		$rep = $v( 'replaces', (string) $c['replaces'] );
		$o   = '<option value=""' . ( '' === $rep ? ' selected' : '' ) . '>' . esc_html__( 'None', 'fishotel-misc-plugin' ) . '</option>';
		foreach ( Catalog::all() as $slug => $ev ) {
			$o .= '<option value="' . esc_attr( (string) $slug ) . '"' . ( (string) $slug === $rep ? ' selected' : '' ) . '>' . esc_html( (string) ( $ev['title'] ?? $slug ) ) . '</option>';
		}
		echo self::row( __( 'Takes the place of this card on the Giveaways page', 'fishotel-misc-plugin' ), '<select name="replaces">' . $o . '</select>', __( 'That card is then left off the Giveaways list; its own page still works.', 'fishotel-misc-plugin' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped values.

		if ( $k ) {
			$fields = array();
			try {
				$fields = (array) $k->fields();
			} catch ( \Throwable $ex ) {
				$fields = array();
			}
			if ( $fields ) {
				$set = is_array( $c['settings'] ?? null ) ? $c['settings'] : array();
				echo '<fieldset class="fhe-kind-fields"><legend>' . esc_html( (string) $k->label() ) . '</legend>';
				echo self::kind_fields( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped values.
					$fields,
					function ( $name ) {
						return 'k[' . $name . ']';
					},
					function ( $name, $f ) use ( $set, $cid ) {
						$d = array_key_exists( $name, $set ) ? $set[ $name ] : ( $f['default'] ?? '' );
						$t = self::$typed;
						if ( 'checkbox' === ( $f['type'] ?? '' ) && $t && 'contest_save' === ( $t['todo'] ?? '' ) && $cid === ( $t['contest'] ?? '' ) && isset( $t['fields']['k'] ) && is_array( $t['fields']['k'] ) && ! isset( $t['fields']['k'][ $name ] ) ) {
							return ''; // Refused with the box unticked: it comes back unticked.
						}
						$x = self::val( 'contest_save', 'k[' . $name . ']', $d, $cid );
						return is_scalar( $x ) ? (string) $x : '';
					},
					'fhe-' . $cid . '-set',
					'' !== $locked
				);
				echo '</fieldset>';
			}
		}
		echo '<p><button class="button button-primary">' . esc_html__( 'Save', 'fishotel-misc-plugin' ) . '</button></p></form></section>';
	}
}
