<?php
/**
 * FisHotel Tools → Events: what the old Tools → FisHotel Events screen
 * did (standings with Remove, Copy for the forum, close / reopen scores,
 * Start over, the wheel's entrants) plus the record: a drawing's history,
 * "Pick another winner" (with a reason) in place of "Clear winner",
 * "Start a new drawing" (archives), a closed game's winners, drawings the
 * owner adds, and every stored slug no event claims.
 *
 * Every button posts to admin-post.php (action fishotel_events_action),
 * checked for manage_options and the nonce.
 *
 * @package FisHotel\Misc\Sections\Events
 */

namespace FisHotel\Misc\Sections\Events;

defined( 'ABSPATH' ) || exit;

/**
 * Class Admin
 */
class Admin {

	const ACTION = 'fishotel_events_action';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'handle' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'styles' ) );
		// The Events tab (events as modules): its one admin-post action and its scripts.
		add_action( 'admin_post_' . Core\Event_Admin::ACTION, array( Core\Event_Admin::class, 'handle' ) );
		add_action( 'admin_enqueue_scripts', array( Core\Event_Admin::class, 'enqueue' ) );
	}

	/**
	 * The screen's stylesheet.
	 *
	 * @param string $hook Page hook.
	 */
	public static function styles( $hook ) {
		if ( false !== strpos( (string) $hook, Events::MENU_SLUG ) ) {
			wp_enqueue_style( 'fishotel-events-admin', Events::url() . 'css/events-admin.css', array(), FISHOTEL_MISC_VERSION );
		}
	}

	/**
	 * The screen's address.
	 *
	 * @param array $args Query.
	 * @return string
	 */
	private static function page_url( array $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => Events::MENU_SLUG ), $args ), admin_url( 'admin.php' ) );
	}

	/**
	 * A posted text field.
	 *
	 * @param string $k Key.
	 * @return string
	 */
	private static function posted( $k ) {
		return isset( $_POST[ $k ] ) && is_string( $_POST[ $k ] ) ? (string) wp_unslash( $_POST[ $k ] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput -- checked in handle(); cleaned where used.
	}

	/**
	 * admin-post: every button.
	 */
	public static function handle() {
		if ( ! current_user_can( Events::CAP ) ) {
			wp_die( esc_html__( 'Not allowed.', 'fishotel-misc-plugin' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::ACTION );
		$slug = sanitize_key( self::posted( 'event' ) );
		$do   = sanitize_key( self::posted( 'do' ) );
		$msg  = '';
		$ev   = Catalog::get( $slug );

		if ( 'add_drawing' === $do ) {
			$r   = Catalog::add_drawing( self::posted( 'title' ), self::posted( 'prize' ), self::posted( 'slug' ) );
			$msg = '' === $r['error'] ? 'added' : $r['error'];
		} elseif ( $ev ) {
			$game = 'game' === Catalog::type( $ev );
			if ( 'toggle' === $do && $game ) {
				if ( Store::is_open( $slug ) ) {
					Store::close_game( $slug );
					$msg = 'closed';
				} else {
					Store::reopen_game( $slug );
					$msg = 'opened';
				}
			} elseif ( 'delete_name' === $do && $game ) {
				Store::delete_name( $slug, self::posted( 'name' ) );
				$msg = 'deleted';
			} elseif ( 'reset' === $do && $game ) {
				if ( 'RESET' === trim( self::posted( 'confirm' ) ) ) {
					Store::start_over_game( $slug );
					$msg = 'reset';
				} else {
					$msg = 'reset_confirm';
				}
			} elseif ( 'winners' === $do && $game && (bool) apply_filters( 'fishotel_events_game_owned', '' !== (string) apply_filters( 'fishotel_events_game_note', '', $slug ), $slug ) ) {
				$msg = 'fhe_game_owned'; // A contest records this game's winner on its own screen.
			} elseif ( 'winners' === $do && $game ) {
				$names = isset( $_POST['winners'] ) && is_array( $_POST['winners'] ) ? array_map( 'strval', wp_unslash( $_POST['winners'] ) ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput -- checked above; only names already in the record are kept.
				$msg   = Store::mark_winners( $slug, $names, self::posted( 'how' ) ) ? 'winners' : '';
			} elseif ( 'wheel_save' === $do && ! $game ) {
				Store::save_entries( $slug, self::posted( 'entries' ) );
				$msg = 'wheel_saved';
			} elseif ( 'pick_another' === $do && ! $game ) {
				$r   = Store::pick_another( $slug, self::posted( 'reason' ) );
				$msg = '' === $r['error'] ? 'picked' : $r['error'];
			} elseif ( 'new_drawing' === $do && ! $game ) {
				if ( '1' === self::posted( 'confirm' ) ) {
					$msg = null !== Store::start_new_drawing( $slug ) ? 'archived' : 'nothing';
				} else {
					$msg = 'new_confirm';
				}
			}
		}
		wp_safe_redirect( self::page_url( array( 'tab' => 'games', 'fhe_msg' => $msg ) ) . ( $ev ? '#fhe-' . $slug : '' ) );
		exit;
	}

	/**
	 * What each result says.
	 *
	 * @return array<string, array{0: string, 1: string}> code => [ type, words ].
	 */
	private static function messages() {
		return array(
			'closed'         => array( 'success', __( 'Scores are now closed. The final standings are kept on record — mark the winner below.', 'fishotel-misc-plugin' ) ),
			'opened'         => array( 'success', __( 'Scores are open again.', 'fishotel-misc-plugin' ) ),
			'deleted'        => array( 'success', __( 'Removed that player\'s scores.', 'fishotel-misc-plugin' ) ),
			'reset'          => array( 'success', __( 'All scores for that event were cleared. Its standings were kept on record first (Giveaways → Past).', 'fishotel-misc-plugin' ) ),
			'reset_confirm'  => array( 'warning', __( 'Nothing was cleared: type RESET in the box to confirm.', 'fishotel-misc-plugin' ) ),
			'winners'        => array( 'success', __( 'The winner is on record.', 'fishotel-misc-plugin' ) ),
			'fhe_game_owned' => array( 'error', __( 'Nothing changed: a contest uses this game, so its winner is recorded on the contest\'s own screen (Events tab).', 'fishotel-misc-plugin' ) ),
			'wheel_saved'    => array( 'success', __( 'Entrants saved.', 'fishotel-misc-plugin' ) ),
			'picked'         => array( 'success', __( 'The earlier winner stays on record with your reason. Open the wheel page and spin: only people who have not won are on the wheel.', 'fishotel-misc-plugin' ) ),
			'fhe_reason'     => array( 'error', __( 'Nothing changed: write a short reason first (for example "did not claim by 12-18-26").', 'fishotel-misc-plugin' ) ),
			'fhe_none_left'  => array( 'error', __( 'Nothing changed: everyone on the wheel has already won. Add entrants first.', 'fishotel-misc-plugin' ) ),
			'fhe_no_winner'  => array( 'error', __( 'Nothing changed: there is no winner standing.', 'fishotel-misc-plugin' ) ),
			'archived'       => array( 'success', __( 'The finished drawing is kept on record (Giveaways → Past). The wheel is empty for the next one.', 'fishotel-misc-plugin' ) ),
			'nothing'        => array( 'warning', __( 'The wheel was already empty: nothing to keep.', 'fishotel-misc-plugin' ) ),
			'new_confirm'    => array( 'warning', __( 'Nothing changed: tick the box to confirm.', 'fishotel-misc-plugin' ) ),
			'added'          => array( 'success', __( 'Drawing added. Paste its entrants below.', 'fishotel-misc-plugin' ) ),
			'fhe_title'      => array( 'error', __( 'Not added: give the drawing a title.', 'fishotel-misc-plugin' ) ),
			'fhe_slug'       => array( 'error', __( 'Not added: the short name may use only small letters, numbers and dashes (2 to 40), like spring-drawing.', 'fishotel-misc-plugin' ) ),
			'fhe_slug_taken' => array( 'error', __( 'Not added: that short name is already in use. Pick another.', 'fishotel-misc-plugin' ) ),
		);
	}

	/**
	 * A one-button form.
	 *
	 * @param string $slug  Event.
	 * @param string $do    Action.
	 * @param string $label Button.
	 * @param string $extra Fields (built from escaped values by the caller).
	 * @param string $class Button class.
	 */
	private static function form( $slug, $do, $label, $extra = '', $class = 'button' ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="fhe-form">';
		wp_nonce_field( self::ACTION );
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '"><input type="hidden" name="event" value="' . esc_attr( $slug ) . '"><input type="hidden" name="do" value="' . esc_attr( $do ) . '">';
		echo $extra; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped values.
		echo '<button class="' . esc_attr( $class ) . '">' . esc_html( $label ) . '</button></form>';
	}

	/**
	 * The two tabs: Events (events as modules, the default) and Games and
	 * drawings (the screen as it was).
	 *
	 * @param string $tab The open tab.
	 * @return string HTML.
	 */
	private static function tabs( $tab ) {
		$html = '<nav class="nav-tab-wrapper fhe-tabs" aria-label="' . esc_attr__( 'Events screens', 'fishotel-misc-plugin' ) . '">';
		foreach ( array(
			'events' => __( 'Events', 'fishotel-misc-plugin' ),
			'games'  => __( 'Games and drawings', 'fishotel-misc-plugin' ),
		) as $id => $label ) {
			$html .= '<a class="nav-tab' . ( $id === $tab ? ' nav-tab-active' : '' ) . '" href="' . esc_url( self::page_url( array( 'tab' => $id ) ) ) . '"' . ( $id === $tab ? ' aria-current="page"' : '' ) . '>' . esc_html( $label ) . '</a>';
		}
		return $html . '</nav>';
	}

	/**
	 * The screen: the Events tab (default) or the Games and drawings tab.
	 */
	public static function render_page() {
		if ( ! current_user_can( Events::CAP ) ) {
			return;
		}
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$tab = 'games' === $tab ? 'games' : 'events';
		if ( 'events' === $tab ) {
			echo Events::page_open( 'fhe-events-tab' ) . self::tabs( 'events' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped values.
			Core\Event_Admin::render();
			echo '</div>';
			return;
		}
		$msgs = self::messages();
		$code = isset( $_GET['fhe_msg'] ) ? sanitize_key( wp_unslash( $_GET['fhe_msg'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		echo Events::page_open( 'fhe-games-tab' ) . self::tabs( 'games' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped values.
		if ( isset( $msgs[ $code ] ) ) {
			echo '<div class="notice notice-' . esc_attr( $msgs[ $code ][0] ) . '"><p>' . esc_html( $msgs[ $code ][1] ) . '</p></div>';
		}
		if ( ! get_option( 'permalink_structure' ) ) {
			echo '<div class="notice notice-warning"><p>' . esc_html__( 'Pretty permalinks are off, so the links use the ?fhe_event= and ?fhe_giveaways= form.', 'fishotel-misc-plugin' ) . '</p></div>';
		}
		$gw = Pages::record_url();
		echo '<p class="fhe-intro">' . esc_html__( 'Every game, drawing and winner is listed for everyone on the Giveaways page:', 'fishotel-misc-plugin' ) . ' <a href="' . esc_url( $gw ) . '" target="_blank" rel="noopener"><strong>' . esc_html( $gw ) . '</strong></a>. ' . esc_html__( 'You can also place it on any page with [fishotel_giveaways].', 'fishotel-misc-plugin' ) . '</p>';

		foreach ( Catalog::all() as $slug => $ev ) {
			$slug = (string) $slug;
			echo '<div class="card fhe-card" id="fhe-' . esc_attr( $slug ) . '"><h2>' . esc_html( (string) $ev['title'] ) . '</h2>';
			if ( 'wheel' === Catalog::type( $ev ) ) {
				self::wheel_card( $slug, $ev );
			} else {
				self::game_card( $slug, $ev );
			}
			echo '</div>';
		}

		self::add_card();
		self::unclaimed_card();
		self::archive_card();
		echo '<p class="fhe-foot">' . esc_html__( 'Removing a player clears all of their rounds. The top score winner should still match a screenshot posted in the forum thread. The game pages load two fonts from Google\'s font service, as before.', 'fishotel-misc-plugin' ) . '</p></div>';
	}

	/**
	 * The owner's line on how many rounds were saved lately, and from how
	 * many internet connections (one connection for everyone means the
	 * site cannot tell visitors apart).
	 *
	 * @param array $c Store::recent_rounds().
	 * @return string
	 */
	public static function rounds_words( array $c ) {
		$hour = (int) ( $c['hour'] ?? 0 );
		$day  = (int) ( $c['day'] ?? 0 );
		if ( ! $hour ) {
			$out = __( 'Rounds saved in the last hour: 0.', 'fishotel-misc-plugin' );
		} else {
			$from = (int) ( $c['hour_from'] ?? 0 );
			/* translators: 1: rounds, 2: internet connections */
			$out = sprintf( _n( 'Rounds saved in the last hour: %1$d, from %2$d internet connection.', 'Rounds saved in the last hour: %1$d, from %2$d internet connections.', $from, 'fishotel-misc-plugin' ), $hour, $from );
		}
		if ( $day ) {
			/* translators: 1: rounds, 2: internet connections */
			$out .= ' ' . sprintf( __( 'In the last 24 hours: %1$d, from %2$d.', 'fishotel-misc-plugin' ), $day, (int) ( $c['day_from'] ?? 0 ) );
		}
		return $out;
	}

	/**
	 * A game's card.
	 *
	 * @param string $slug Slug.
	 * @param array  $ev   Event.
	 */
	private static function game_card( $slug, array $ev ) {
		$note = (string) apply_filters( 'fishotel_events_game_note', '', $slug );
		if ( '' !== $note ) {
			echo '<p class="description fhe-game-note">' . esc_html( $note ) . '</p>';
		}
		$open = Store::is_open( $slug );
		$url  = Pages::play_url( $slug );
		$rows = Store::standings( $slug, 0 );
		$old  = array_slice( Catalog::reads( $slug ), 1 );
		echo '<p>' . esc_html__( 'Play link to post on the forum:', 'fishotel-misc-plugin' ) . ' <a href="' . esc_url( $url ) . '" target="_blank" rel="noopener"><strong>' . esc_html( $url ) . '</strong></a></p>';
		if ( $old ) {
			echo '<p class="description">' . esc_html( sprintf( /* translators: %s: older names */ __( 'Also shows the scores stored under its older name: %s.', 'fishotel-misc-plugin' ), implode( ', ', $old ) ) ) . '</p>';
		}
		echo '<p>' . esc_html__( 'Status:', 'fishotel-misc-plugin' ) . ' ' . ( $open ? '<strong class="fhe-on">' . esc_html__( 'Accepting scores', 'fishotel-misc-plugin' ) . '</strong>' : '<strong class="fhe-off">' . esc_html__( 'Closed', 'fishotel-misc-plugin' ) . '</strong> ' . esc_html__( '(people can still play, but scores are not saved)', 'fishotel-misc-plugin' ) ) . ' ';
		self::form( $slug, 'toggle', $open ? __( 'Close scores', 'fishotel-misc-plugin' ) : __( 'Reopen scores', 'fishotel-misc-plugin' ) );
		echo '</p>';
		echo '<p class="description fhe-rounds">' . esc_html( self::rounds_words( Store::recent_rounds( $slug, Core\Clock::now() ) ) ) . '</p>';

		$rec = Store::record( $slug );
		if ( ! $open && $rec ) {
			echo '<div class="fhe-record"><h3>' . esc_html__( 'On record', 'fishotel-misc-plugin' ) . '</h3><p>' . esc_html( sprintf( /* translators: %s: date */ __( 'Scores closed %s. The top 25 (best score each) are kept as the final standings.', 'fishotel-misc-plugin' ), Wheel::shown_time( $rec['closed_at'] ) ) ) . ' <a href="' . esc_url( Pages::record_url( $slug ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'See the public record', 'fishotel-misc-plugin' ) . '</a></p>';
			$boxes = '<fieldset class="fhe-winners"><legend>' . esc_html__( 'Winner(s):', 'fishotel-misc-plugin' ) . '</legend>';
			foreach ( array_slice( (array) $rec['standings'], 0, 10 ) as $i => $s ) {
				$boxes .= '<label><input type="checkbox" name="winners[]" value="' . esc_attr( $s['name'] ) . '"' . ( in_array( $s['name'], (array) $rec['winners'], true ) ? ' checked' : '' ) . '> ' . (int) ( $i + 1 ) . '. ' . esc_html( $s['name'] ) . ' (' . (int) $s['score'] . ')</label>';
			}
			$boxes .= '</fieldset><label class="fhe-how">' . esc_html__( 'How the winner was decided (one line):', 'fishotel-misc-plugin' ) . ' <input type="text" name="how" maxlength="160" class="regular-text" value="' . esc_attr( (string) $rec['how'] ) . '" placeholder="' . esc_attr__( 'Top score, checked against the forum screenshot', 'fishotel-misc-plugin' ) . '"></label>';
			// A contest of an event that uses this game (and has no result yet) records the winner on
			// its own screen: a second place to record one here is not offered meanwhile.
			$owned = (bool) apply_filters( 'fishotel_events_game_owned', '' !== $note, $slug );
			if ( $owned ) {
				echo '<p class="description fhe-game-owned">' . esc_html__( 'The winner is recorded on the contest\'s own screen (Events tab), not here, while a contest uses this game.', 'fishotel-misc-plugin' ) . '</p>';
			} else {
				self::form( $slug, 'winners', __( 'Save the winner', 'fishotel-misc-plugin' ), $boxes, 'button button-primary' );
			}
			echo '</div>';
		}

		/* translators: %d: players */
		echo '<h3>' . esc_html( sprintf( __( 'Standings (%d players, best score each)', 'fishotel-misc-plugin' ), count( $rows ) ) ) . '</h3>';
		if ( ! $rows ) {
			echo '<p>' . esc_html__( 'No scores yet.', 'fishotel-misc-plugin' ) . '</p>';
		} else {
			echo '<table class="widefat striped fhe-table"><thead><tr><th>#</th><th>' . esc_html__( 'Screen name', 'fishotel-misc-plugin' ) . '</th><th>' . esc_html__( 'Best score', 'fishotel-misc-plugin' ) . '</th><th></th></tr></thead><tbody>';
			foreach ( $rows as $i => $r ) {
				echo '<tr><td>' . (int) ( $i + 1 ) . '</td><td>' . esc_html( $r['name'] ) . '</td><td>' . (int) $r['score'] . '</td><td>';
				self::form( $slug, 'delete_name', __( 'Remove', 'fishotel-misc-plugin' ), '<input type="hidden" name="name" value="' . esc_attr( $r['name'] ) . '">', 'button-link button-link-delete' );
				echo '</td></tr>';
			}
			echo '</tbody></table>';
			$txt = '[b]' . $ev['title'] . ' leaderboard[/b]' . "\n";
			foreach ( array_slice( $rows, 0, 25 ) as $i => $r ) {
				$txt .= ( $i + 1 ) . '. ' . $r['name'] . ' - ' . (int) $r['score'] . "\n";
			}
			echo '<h3>' . esc_html__( 'Copy for the forum', 'fishotel-misc-plugin' ) . '</h3><textarea readonly rows="8" class="fhe-copy" onclick="this.select()">' . esc_textarea( $txt ) . '</textarea>';
		}

		echo '<h3>' . esc_html__( 'Start over', 'fishotel-misc-plugin' ) . '</h3><p>' . esc_html__( 'Clears every score for this event. Its standings are kept on record first. Type RESET to confirm.', 'fishotel-misc-plugin' ) . '</p>';
		self::form( $slug, 'reset', __( 'Clear all scores', 'fishotel-misc-plugin' ), '<input name="confirm" placeholder="RESET" class="fhe-reset">', 'button button-link-delete' );
	}

	/**
	 * A drawing's card.
	 *
	 * @param string $slug Slug.
	 * @param array  $ev   Event.
	 */
	private static function wheel_card( $slug, array $ev ) {
		$w     = Store::wheel( $slug );
		$url   = Pages::play_url( $slug );
		$left  = Wheel::eligible( $w );
		$total = Wheel::total( $w['entries'] );
		if ( '' !== (string) ( $ev['prize'] ?? '' ) ) {
			echo '<p>' . esc_html__( 'Prize:', 'fishotel-misc-plugin' ) . ' <strong>' . esc_html( $ev['prize'] ) . '</strong></p>';
		}
		echo '<p>' . esc_html__( 'Wheel page:', 'fishotel-misc-plugin' ) . ' <a href="' . esc_url( $url ) . '" target="_blank" rel="noopener"><strong>' . esc_html( $url ) . '</strong></a><br>' . esc_html__( 'Anyone can watch it. Only you see the Spin button while logged in here.', 'fishotel-misc-plugin' ) . '</p>';
		echo '<p class="description fhe-events-hint">' . esc_html__( 'For a drawing anyone can check, add it as a contest on the Events tab.', 'fishotel-misc-plugin' ) . '</p>';
		self::replaced_warning( $slug );

		if ( $w['result'] ) {
			echo '<div class="notice notice-info inline"><p><strong>' . esc_html__( 'Winner:', 'fishotel-misc-plugin' ) . ' ' . esc_html( $w['result']['winner'] ) . '</strong> (' . esc_html( sprintf( /* translators: 1: date, 2: entries */ _n( 'drawn %1$s from %2$d entry', 'drawn %1$s from %2$d entries', (int) $w['result']['total'], 'fishotel-misc-plugin' ), Wheel::shown_time( $w['result']['time'] ), (int) $w['result']['total'] ) ) . ')</p></div>';
			echo '<div class="fhe-pick"><h3>' . esc_html__( 'Pick another winner', 'fishotel-misc-plugin' ) . '</h3><p>' . esc_html__( 'If this winner does not claim the prize: write why, then spin again on the wheel page. This winner stays on the record with your reason, and only people who have not won are on the wheel.', 'fishotel-misc-plugin' ) . '</p>';
			if ( Wheel::total( $left ) < 1 ) {
				echo '<p><em>' . esc_html__( 'Everyone on the wheel has already won: add entrants below first.', 'fishotel-misc-plugin' ) . '</em></p>';
			} else {
				self::form( $slug, 'pick_another', __( 'Pick another winner', 'fishotel-misc-plugin' ), '<label>' . esc_html__( 'Reason:', 'fishotel-misc-plugin' ) . ' <input type="text" name="reason" required maxlength="120" class="regular-text" placeholder="' . esc_attr__( 'did not claim by 12-18-26', 'fishotel-misc-plugin' ) . '"></label> ' );
			}
			echo '</div>';
		} elseif ( $w['history'] ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'Ready to draw again: open the wheel page and press Spin. Only people who have not won are on the wheel.', 'fishotel-misc-plugin' ) . '</p></div>';
		}

		if ( $w['history'] ) {
			echo '<h3>' . esc_html__( 'Every draw (kept for good)', 'fishotel-misc-plugin' ) . '</h3><ol class="fhe-lines">';
			foreach ( Wheel::lines( $w ) as $i => $line ) {
				$by = (string) $w['history'][ $i ]['by'];
				echo '<li>' . esc_html( $line ) . ( '' !== $by ? ' <span class="description">(' . esc_html( sprintf( /* translators: %s: person */ __( 'spun by %s', 'fishotel-misc-plugin' ), $by ) ) . ')</span>' : '' ) . '</li>';
			}
			echo '</ol>';
		}

		/* translators: 1: people, 2: entries, 3: still able to win */
		echo '<h3>' . esc_html( sprintf( __( 'Entrants (%1$s, %2$s; %3$d can still win)', 'fishotel-misc-plugin' ), sprintf( _n( '%d person', '%d people', count( $w['entries'] ), 'fishotel-misc-plugin' ), count( $w['entries'] ) ), sprintf( _n( '%d entry', '%d entries', $total, 'fishotel-misc-plugin' ), $total ), count( $left ) ) ) . '</h3>';
		echo '<p>' . esc_html__( 'One person per line. Add a comma and a number for extra entries, like ReefDad42, 2. No number means 1 entry. Saving the list never changes a winner already drawn.', 'fishotel-misc-plugin' ) . '</p>';
		self::form( $slug, 'wheel_save', __( 'Save entrants', 'fishotel-misc-plugin' ), '<textarea name="entries" rows="10" class="fhe-entries">' . esc_textarea( Wheel::entries_text( $w['entries'] ) ) . '</textarea>', 'button button-primary' );

		if ( $w['entries'] || $w['history'] ) {
			echo '<h3>' . esc_html__( 'Start a new drawing', 'fishotel-misc-plugin' ) . '</h3><p>' . esc_html__( 'When this drawing is finished: it is kept on record (title, prize, how many entered, every draw) on the Giveaways page, and the wheel is emptied for the next one.', 'fishotel-misc-plugin' ) . '</p>';
			self::form( $slug, 'new_drawing', __( 'Start a new drawing', 'fishotel-misc-plugin' ), '<label><input type="checkbox" name="confirm" value="1"> ' . esc_html__( 'Yes, this drawing is finished', 'fishotel-misc-plugin' ) . '</label> ' );
		}
	}

	/**
	 * A warning on a card that a contest on the Events tab takes the place
	 * of on the Giveaways page (nothing when none does).
	 *
	 * @param string $slug Slug.
	 */
	private static function replaced_warning( $slug ) {
		$defs = Core\Contest_Store::defs();
		foreach ( $defs['contests'] as $c ) {
			if ( ! is_array( $c ) || (string) ( $c['replaces'] ?? '' ) !== (string) $slug ) {
				continue;
			}
			$e = isset( $defs['events'][ $c['event'] ] ) ? $defs['events'][ $c['event'] ] : array();
			/* translators: 1: contest number, 2: contest title, 3: event title */
			echo '<div class="notice notice-warning inline fhe-replaced"><p>' . esc_html( sprintf( __( 'Contest %1$d "%2$s" of the event "%3$s" takes the place of this card on the Giveaways page. A Spin here still records a winner on this wheel, but this card is not listed there — use the contest instead.', 'fishotel-misc-plugin' ), (int) ( $c['n'] ?? 0 ), (string) ( $c['title'] ?? '' ), (string) ( $e['title'] ?? '' ) ) ) . '</p></div>';
		}
	}

	/**
	 * Add a drawing.
	 */
	private static function add_card() {
		echo '<div class="card fhe-card"><h2>' . esc_html__( 'Add a drawing', 'fishotel-misc-plugin' ) . '</h2><p>' . esc_html__( 'A new prize drawing uses the same wheel page and needs no code. Its page will be /play/<short name>/.', 'fishotel-misc-plugin' ) . '</p>';
		$fields  = '<p><label>' . esc_html__( 'Title', 'fishotel-misc-plugin' ) . '<br><input type="text" name="title" required maxlength="80" class="regular-text" placeholder="' . esc_attr__( 'Spring Reef Drawing', 'fishotel-misc-plugin' ) . '"></label></p>';
		$fields .= '<p><label>' . esc_html__( 'Prize', 'fishotel-misc-plugin' ) . '<br><input type="text" name="prize" maxlength="80" class="regular-text" placeholder="' . esc_attr__( '$25 FisHotel gift card', 'fishotel-misc-plugin' ) . '"></label></p>';
		$fields .= '<p><label>' . esc_html__( 'Web address word (small letters, numbers, dashes)', 'fishotel-misc-plugin' ) . '<br><input type="text" name="slug" required maxlength="40" pattern="[a-z0-9][a-z0-9-]{1,39}" placeholder="spring-drawing"></label></p>';
		self::form( '', 'add_drawing', __( 'Add the drawing', 'fishotel-misc-plugin' ), $fields, 'button button-primary' );
		echo '<p class="description">' . esc_html__( 'A new game (like the Feeding Frenzy) still needs its own game file added to the plugin: ask for it to be built.', 'fishotel-misc-plugin' ) . '</p></div>';
	}

	/**
	 * Stored data no event claims.
	 */
	private static function unclaimed_card() {
		$slugs  = Store::unclaimed_slugs();
		$wheels = Store::unclaimed_wheels();
		if ( ! $slugs && ! $wheels ) {
			return;
		}
		echo '<div class="card fhe-card"><h2>' . esc_html__( 'Stored scores and wheels no event uses', 'fishotel-misc-plugin' ) . '</h2><p>' . esc_html__( 'These are in the database under a name no event above reads. They are kept and listed so nothing is hidden.', 'fishotel-misc-plugin' ) . '</p>';
		foreach ( $slugs as $s ) {
			$top = array();
			foreach ( Store::raw_top( (string) $s['event'] ) as $r ) {
				$top[] = $r['name'] . ' ' . (int) $r['score'];
			}
			/* translators: 1: name, 2: rounds, 3: players */
			echo '<p><strong>' . esc_html( (string) $s['event'] ) . '</strong>: ' . esc_html( sprintf( __( '%1$d rounds by %2$d players. Top: %3$s', 'fishotel-misc-plugin' ), (int) $s['rounds'], (int) $s['players'], implode( ', ', $top ) ) ) . '</p>';
		}
		foreach ( $wheels as $slug => $w ) {
			echo '<p><strong>' . esc_html( (string) $slug ) . '</strong> (' . esc_html__( 'wheel', 'fishotel-misc-plugin' ) . '): ' . esc_html( sprintf( /* translators: %d: people */ __( '%d people on it.', 'fishotel-misc-plugin' ), count( $w['entries'] ) ) ) . ' ' . esc_html( implode( ' · ', Wheel::lines( $w ) ) ) . '</p>';
		}
		echo '</div>';
	}

	/**
	 * What is on record already.
	 */
	private static function archive_card() {
		$items = array_reverse( Store::archive_items() );
		if ( ! $items ) {
			return;
		}
		echo '<div class="card fhe-card"><h2>' . esc_html__( 'Kept on record', 'fishotel-misc-plugin' ) . '</h2><ul class="fhe-archive">';
		foreach ( $items as $item ) {
			echo '<li><a href="' . esc_url( Pages::record_url( (string) $item['id'] ) ) . '" target="_blank" rel="noopener">' . esc_html( (string) $item['title'] ) . '</a> — ' . esc_html( Wheel::shown_time( (string) $item['archived_at'] ) ) . '</li>';
		}
		echo '</ul></div>';
	}
}
