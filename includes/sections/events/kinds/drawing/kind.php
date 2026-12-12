<?php
/**
 * Contest kind "Random drawing (anyone can check it)": a seeded drawing,
 * decided by Lottery Draw's own js/draw.js in the owner's browser, checked
 * and recorded once by the server before any page can show it, and
 * checked again in every visitor's browser (ARCHITECTURE §3.2).
 *
 *   Save the list   → the list as pasted, read as Lottery Draw reads it.
 *   Draw            → the commit (seed, draw name, list), written once.
 *   Finish          → admin.js runs the draw twice and sends the order;
 *                     Seeded::check_finish() checks it; the record.
 *   Pick another    → the next person in the same recorded order.
 *
 * The seed: by default the site makes it when Draw is pressed. Behind
 * "Use my own seed": seed pieces from members ({ from, gave } rows, joined
 * by Seeded::JOIN_RULE) or one typed seed (one piece with no name).
 *
 * @package FisHotel\Misc\Sections\Events
 */

namespace FisHotel\Misc\Sections\Events\Kinds\Drawing;

use FisHotel\Misc\Sections\Events\Core;
use FisHotel\Misc\Sections\Events\Core\Clock;
use FisHotel\Misc\Sections\Events\Core\Contest_Store;
use FisHotel\Misc\Sections\Events\Core\Record;
use FisHotel\Misc\Sections\Events\Core\View;
use FisHotel\Misc\Sections\Events\Wheel;

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-seeded.php';

/**
 * Class Kind
 */
class Kind extends Core\Kind_Base {

	const PUBLIC_PROOF_KEYS = array( 'method', 'seed', 'seed_from', 'pieces', 'seed_how', 'seed_link', 'seed_set_at', 'entries_saved_at', 'started_at', 'draw_name', 'entries_text', 'people', 'tickets', 'check_base' );

	/** The link every seed field sits behind. */
	const OWN_SEED = 'Use my own seed';

	/** The Draw button's confirm sentence. */
	const DRAW_CONFIRM = 'The winner shows on the public page the moment you press Draw. Press it when you want the reveal to happen.';

	/** @inheritDoc */
	public function id() {
		return 'drawing';
	}

	/** @inheritDoc */
	public function label() {
		return __( 'Random drawing (anyone can check it)', 'fishotel-misc-plugin' );
	}

	/** @inheritDoc */
	public function shows() {
		return 'names';
	}

	/**
	 * The shared draw files, registered only when nobody has yet (Lottery
	 * Draw may be off; the files are always in the plugin).
	 */
	public function boot() {
		if ( ! function_exists( 'wp_script_is' ) || ! function_exists( 'wp_register_script' ) ) {
			return;
		}
		$base = str_replace( '/sections/events/', '/sections/lottery-draw/', \FisHotel\Misc\Sections\Events\Events::url() ) . 'js/';
		$ver  = defined( 'FISHOTEL_MISC_VERSION' ) ? FISHOTEL_MISC_VERSION : false;
		if ( ! wp_script_is( 'fishotel-draw-core', 'registered' ) ) {
			wp_register_script( 'fishotel-draw-core', $base . 'draw.js', array(), $ver, true );
		}
		if ( ! wp_script_is( 'fishotel-draw-check', 'registered' ) ) {
			wp_register_script( 'fishotel-draw-check', $base . 'draw-check.js', array( 'fishotel-draw-core' ), $ver, true );
		}
	}

	/** @inheritDoc */
	public function fields() {
		return array(
			'max_tickets' => array(
				'label' => __( 'Most tickets per person (optional)', 'fishotel-misc-plugin' ),
				'type'  => 'number',
				'help'  => __( 'Leave it empty for no limit. A line like "Bob x2" gives Bob two tickets; each person can still win only once.', 'fishotel-misc-plugin' ),
			),
			'seed_from'   => array(
				'label'        => __( 'Where the seed comes from', 'fishotel-misc-plugin' ),
				'type'         => 'radio',
				'help'         => __( 'The seed is the text the drawing is worked out from: with the seed and the list, anyone can run the same drawing again on the Draw Check page and get the same winner.', 'fishotel-misc-plugin' ),
				'options'      => array(
					'site'   => __( 'Let the site make it when I press Draw', 'fishotel-misc-plugin' ),
					'pieces' => __( 'Seed pieces from members', 'fishotel-misc-plugin' ),
					'typed'  => __( 'One seed I type', 'fishotel-misc-plugin' ),
				),
				'default'      => 'site',
				'hidden_until' => self::OWN_SEED,
			),
			'pieces'      => array(
				'label'        => __( 'Seed pieces, one per row: who gave it | what they gave', 'fishotel-misc-plugin' ),
				'type'         => 'textarea',
				'help'         => __( 'For example "GobyGal | K7Q2". The site joins the pieces in the order of the rows: each piece with spaces at its ends removed, with a dash between them. That is the seed.', 'fishotel-misc-plugin' ),
				'hidden_until' => self::OWN_SEED,
			),
			'typed_seed'  => array(
				'label'        => __( 'One seed I type', 'fishotel-misc-plugin' ),
				'type'         => 'text',
				'help'         => __( 'One line of up to 200 characters, for example a lottery result as posted. Not two spaces in a row, a tab or < >, which the Draw Check page reads differently.', 'fishotel-misc-plugin' ),
				'hidden_until' => self::OWN_SEED,
			),
			'seed_how'    => array(
				'label'        => __( 'How the seed was made (optional, one line)', 'fishotel-misc-plugin' ),
				'type'         => 'text',
				'help'         => __( 'Shown on the result, for example "Five members each posted a code after entries closed".', 'fishotel-misc-plugin' ),
				'hidden_until' => self::OWN_SEED,
			),
			'seed_link'   => array(
				'label'        => __( 'Link to the forum post (optional)', 'fishotel-misc-plugin' ),
				'type'         => 'url',
				'hidden_until' => self::OWN_SEED,
			),
		);
	}

	/**
	 * The settings as stored: max_tickets (0 = no limit), seed_from, pieces
	 * (the box's text), seed_pieces ([ { from, gave } ]), typed_seed,
	 * seed_how, seed_link, seed (the finished seed; '' for the site's),
	 * seed_set_at (UTC, when the finished seed last changed).
	 *
	 * @param array $posted Posted fields.
	 * @param array $old    Stored settings.
	 * @param bool  $locked Whether the drawing has started (or a result exists).
	 * @return array{settings: array, errors: string[]}
	 */
	public function clean( array $posted, array $old, $locked ) {
		$errors = array();
		$get    = function ( $k, $def = '' ) use ( $posted, $old ) {
			return array_key_exists( $k, $posted ) ? (string) $posted[ $k ] : (string) ( $old[ $k ] ?? $def );
		};

		$max = trim( $get( 'max_tickets', '' ) );
		if ( '0' === $max ) {
			$max = '';
		}
		if ( '' !== $max && ( ! preg_match( '/^\d+$/', $max ) || (int) $max < 1 || (int) $max > Seeded::MAX_TICKETS ) ) {
			$errors[] = __( 'Most tickets per person must be a whole number from 1 up, or empty for no limit.', 'fishotel-misc-plugin' );
			$max      = '';
		}

		$from = $get( 'seed_from', 'site' );
		if ( '' === $from ) {
			$from = 'site';
		}
		if ( ! in_array( $from, array( 'site', 'pieces', 'typed' ), true ) ) {
			$errors[] = __( 'Choose where the seed comes from.', 'fishotel-misc-plugin' );
			$from     = 'site';
		}

		$pieces_text = trim( str_replace( array( "\r\n", "\r" ), "\n", $get( 'pieces' ) ) );
		$read        = Seeded::read_pieces( $pieces_text );
		$typed       = trim( $get( 'typed_seed' ) );
		$how         = sanitize_text_field( $get( 'seed_how' ) );
		$how         = function_exists( 'mb_substr' ) ? mb_substr( $how, 0, 200, 'UTF-8' ) : substr( $how, 0, 200 );
		$link        = trim( $get( 'seed_link' ) );
		if ( '' !== $link && ! preg_match( '#^https?://[^\s<>"]+$#i', $link ) ) {
			$errors[] = __( 'The link to the forum post must be a web address starting with https://.', 'fishotel-misc-plugin' );
			$link     = '';
		}
		$link = '' === $link ? '' : esc_url_raw( $link );

		$seed   = '';
		$pieces = array();
		if ( 'pieces' === $from ) {
			$errors = array_merge( $errors, $read['problems'] );
			$pieces = $read['pieces'];
			if ( ! $pieces && ! $read['problems'] ) {
				$errors[] = __( 'Add at least one seed piece, or choose "Let the site make it when I press Draw".', 'fishotel-misc-plugin' );
			}
			$seed = Seeded::join_pieces( $pieces );
		} elseif ( 'typed' === $from ) {
			if ( '' === $typed ) {
				$errors[] = __( 'Type the seed, or choose "Let the site make it when I press Draw".', 'fishotel-misc-plugin' );
			}
			$seed = $typed;
		}
		$seed_pieces_checked = 'pieces' === $from ? $pieces : ( '' !== $seed ? array( $seed ) : array() );
		foreach ( $seed_pieces_checked as $i => $p ) {
			$gave = is_array( $p ) ? (string) $p['gave'] : (string) $p;
			if ( sanitize_text_field( $gave ) !== $gave ) {
				$errors[] = 'pieces' === $from
					/* translators: %d: piece number */
					? sprintf( __( 'Seed piece %d has something the Draw Check page reads differently (two spaces in a row, a tab, or < >). Type it again with letters, numbers and dashes.', 'fishotel-misc-plugin' ), $i + 1 )
					: __( 'The seed has something the Draw Check page reads differently (two spaces in a row, a tab, or < >). Type it again with letters, numbers and dashes.', 'fishotel-misc-plugin' );
			}
		}
		$len = function_exists( 'mb_strlen' ) ? mb_strlen( $seed, 'UTF-8' ) : strlen( $seed );
		if ( $len > Seeded::MAX_SEED ) {
			/* translators: 1: length, 2: most */
			$errors[] = sprintf( __( 'The finished seed is %1$d characters long; it may be at most %2$d.', 'fishotel-misc-plugin' ), $len, Seeded::MAX_SEED );
		}

		if ( 'site' === $from ) {
			$why = Seeded::site_conflict(
				array(
					'seed_from'  => $from,
					'pieces'     => $pieces_text,
					'typed_seed' => $typed,
				)
			);
			if ( '' !== $why ) {
				$errors[] = $why;
			}
		}

		$old_seed = (string) ( $old['seed'] ?? '' );
		$old_from = (string) ( $old['seed_from'] ?? 'site' );
		$set_at   = (string) ( $old['seed_set_at'] ?? '' );
		if ( '' === $seed ) {
			$set_at = '';
		} elseif ( $seed !== $old_seed || $from !== $old_from || '' === $set_at ) {
			$set_at = Clock::utc( Clock::now() );
		}

		$settings = array(
			'max_tickets' => '' === $max ? 0 : (int) $max,
			'seed_from'   => $from,
			'pieces'      => 'pieces' === $from ? Seeded::pieces_text( $pieces ) : $pieces_text,
			'seed_pieces' => $pieces,
			'typed_seed'  => $typed,
			'seed_how'    => $how,
			'seed_link'   => $link,
			'seed'        => $seed,
			'seed_set_at' => $set_at,
		);
		if ( 'pieces' === $from && $read['problems'] ) {
			$settings['pieces'] = $pieces_text;
		}

		if ( $locked && $old ) {
			$a = $settings;
			$b = array_merge( $settings, $old );
			unset( $a['seed_set_at'], $b['seed_set_at'] );
			if ( $errors || $a != $b ) { // phpcs:ignore Universal.Operators.StrictComparisonOperators -- 2 and '2' are the same setting.
				return array(
					'settings' => $old,
					'errors'   => array( __( 'The drawing has started, so its settings can no longer change.', 'fishotel-misc-plugin' ) ),
				);
			}
			return array(
				'settings' => $old,
				'errors'   => array(),
			);
		}
		return array(
			'settings' => $settings,
			'errors'   => $errors,
		);
	}

	/** @inheritDoc */
	public function entries_help() {
		return __( 'One name per line, in the order they entered. Two tickets for one person: write "Bob x2". The old wheel\'s "Bob, 2" means the same and is saved as "Bob x2", the way the Draw Check page reads it. The same name on two lines is one person with two tickets. Each person can win only once.', 'fishotel-misc-plugin' );
	}

	/**
	 * How each line of the list reads (the screen's read-back; the browser
	 * shows the same with draw-check.js).
	 *
	 * @param string $text     The list.
	 * @param array  $settings Settings.
	 * @return array{rows: array, problems: string[]}
	 */
	public function read_entries( $text, array $settings ) {
		$rows = array();
		foreach ( preg_split( '/\r\n|\r|\n/', (string) $text ) as $i => $line ) {
			if ( '' === trim( $line ) ) {
				continue;
			}
			$e      = Seeded::entrants( $line );
			$want   = $e ? (int) $e[0]['want'] : 0;
			$rows[] = array(
				'line'   => $i + 1,
				'raw'    => $line,
				'name'   => $e ? (string) $e[0]['name'] : '',
				'value'  => $want,
				/* translators: %d: tickets */
				'note'   => 1 === $want ? __( '1 ticket', 'fishotel-misc-plugin' ) : sprintf( __( '%d tickets', 'fishotel-misc-plugin' ), $want ),
				'counts' => $want > 0,
			);
		}
		$text = (string) $text;
		return array(
			'rows'     => $rows,
			'problems' => '' === trim( $text ) ? array() : Seeded::pre_commit_problems( $text, Seeded::entrants( $text ), (int) ( $settings['max_tickets'] ?? 0 ), '' ),
		);
	}

	/**
	 * The buttons for the phase.
	 *
	 * @param array    $c     Contest.
	 * @param array    $state State.
	 * @param Core\Ctx $ctx   Ctx.
	 * @return array[]
	 */
	public function actions( array $c, array $state, Core\Ctx $ctx ) {
		$phase  = (string) ( $state['phase'] ?? '' );
		$input  = is_array( $state['input'] ?? null ) ? $state['input'] : array();
		$hidden = array(
			'label' => __( 'Your browser\'s reading of the list (filled by the page)', 'fishotel-misc-plugin' ),
			'type'  => 'hidden',
		);
		$out    = array();
		if ( ! empty( $state['record'] ) ) {
			$out[] = array(
				'do'      => 'pick_another',
				'label'   => __( 'Pick another winner', 'fishotel-misc-plugin' ),
				'fields'  => array(
					'reason' => array(
						'label' => __( 'Why another winner is picked (shown on the public page)', 'fishotel-misc-plugin' ),
						'type'  => 'text',
					),
				),
				'confirm' => __( 'Set this winner aside and take the next person in the recorded order? This is never a new drawing, and the reason shows on the public page.', 'fishotel-misc-plugin' ),
			);
			return $out;
		}
		if ( ! empty( $state['commit'] ) ) {
			$out[] = array(
				'do'      => 'finish',
				'label'   => __( 'Finish the drawing', 'fishotel-misc-plugin' ),
				'fields'  => array(),
				'primary' => true,
			);
			return $out;
		}
		if ( in_array( $phase, array( 'upcoming', 'open', 'closed' ), true ) ) {
			$out[] = array(
				'do'     => 'save_entries',
				'label'  => __( 'Save the list', 'fishotel-misc-plugin' ),
				'fields' => array(
					'entries'         => array(
						'label'   => __( 'Entries, one name per line', 'fishotel-misc-plugin' ),
						'type'    => 'textarea',
						'default' => (string) ( $input['entries_text'] ?? '' ),
					),
					'browser_tickets' => $hidden,
				),
			);
		}
		if ( 'closed' === $phase && '' !== trim( (string) ( $input['entries_text'] ?? '' ) ) ) {
			$out[] = array(
				'do'      => 'draw',
				'label'   => __( 'Draw', 'fishotel-misc-plugin' ),
				'fields'  => array( 'browser_tickets' => $hidden ),
				'confirm' => self::DRAW_CONFIRM,
				'primary' => true,
			);
		}
		return $out;
	}

	/**
	 * Do one action; every action is guarded by phase here, whatever the
	 * screen showed.
	 *
	 * @param string   $do    Action.
	 * @param array    $c     Contest.
	 * @param array    $state State (read inside the lock).
	 * @param array    $input Posted fields.
	 * @param Core\Ctx $ctx   Ctx.
	 * @return array Act_Result.
	 */
	public function act( $do, array $c, array $state, array $input, Core\Ctx $ctx ) {
		$phase    = (string) ( $state['phase'] ?? '' );
		$in       = is_array( $state['input'] ?? null ) ? $state['input'] : array();
		$settings = is_array( $c['settings'] ?? null ) ? $c['settings'] : array();
		$at       = Clock::utc( $ctx->now );
		$refuse   = function ( $why ) {
			return array( 'error' => (string) $why );
		};
		$started  = function () use ( $state, $refuse ) {
			return ! empty( $state['record'] )
				? $refuse( __( 'This contest already has a result.', 'fishotel-misc-plugin' ) )
				: $refuse( __( 'The drawing had already started.', 'fishotel-misc-plugin' ) );
		};

		switch ( (string) $do ) {
			case 'save_entries':
				if ( ! empty( $state['commit'] ) || ! empty( $state['record'] ) ) {
					return $started();
				}
				if ( ! in_array( $phase, array( 'upcoming', 'open', 'closed' ), true ) ) {
					return $refuse( __( 'The list cannot be saved now.', 'fishotel-misc-plugin' ) );
				}
				$text = str_replace( array( "\r\n", "\r" ), "\n", (string) ( $input['entries'] ?? '' ) );
				// The old wheel's "Bob, 2" is saved as "Bob x2", the way the Draw Check page reads it.
				// A page that read the list without doing so (one opened before this rule) sent its
				// reading of the list as typed: it gets the sentence to write "Bob x2" instead.
				$wheel   = Seeded::old_wheel_lines( $text );
				$browser = json_decode( (string) ( $input['browser_tickets'] ?? '' ), true );
				if ( ! $wheel['changed'] || ! is_array( $browser ) || $browser !== Seeded::tickets( Seeded::entrants( $text ) ) ) {
					$text = $wheel['text'];
				} else {
					$wheel['changed'] = array();
				}
				if ( '' !== trim( $text ) ) {
					$problems = Seeded::pre_commit_problems( $text, Seeded::entrants( $text ), (int) ( $settings['max_tickets'] ?? 0 ), (string) ( $input['browser_tickets'] ?? '' ) );
					if ( $problems ) {
						return $refuse( implode( "\n", $problems ) );
					}
				}
				$in['entries_text']     = $text;
				$in['tickets_json']     = wp_json_encode( Seeded::tickets( Seeded::entrants( $text ) ) );
				$in['entries_saved_at'] = $at;
				$in['entries_by']       = $ctx->who;
				$notice = __( 'The list is saved.', 'fishotel-misc-plugin' );
				if ( $wheel['changed'] ) {
					$was = array();
					foreach ( array_slice( $wheel['changed'], 0, 5 ) as $ch ) {
						/* translators: 1: line number, 2: the line as typed, 3: as saved */
						$was[] = sprintf( __( 'line %1$d "%2$s" as "%3$s"', 'fishotel-misc-plugin' ), $ch['line'], $ch['was'], $ch['now'] );
					}
					$more = count( $wheel['changed'] ) - count( $was );
					/* translators: %s: the lines */
					$notice .= ' ' . sprintf( __( 'Tickets written the old wheel\'s way are saved the way the Draw Check page reads them: %s.', 'fishotel-misc-plugin' ), implode( '; ', $was ) )
						/* translators: %d: how many more lines */
						. ( $more > 0 ? ' ' . sprintf( _n( 'And %d more line.', 'And %d more lines.', $more, 'fishotel-misc-plugin' ), $more ) : '' );
				}
				return array(
					'input'  => $in,
					'notice' => $notice,
				);

			case 'draw':
				if ( ! empty( $state['commit'] ) || ! empty( $state['record'] ) ) {
					return $started();
				}
				if ( 'closed' !== $phase ) {
					return $refuse( __( 'The contest has not closed yet; Draw is there once it closes.', 'fishotel-misc-plugin' ) );
				}
				$text = (string) ( $in['entries_text'] ?? '' );
				if ( '' === trim( $text ) ) {
					return $refuse( __( 'Save the list of entries first.', 'fishotel-misc-plugin' ) );
				}
				$browser = (string) ( $input['browser_tickets'] ?? '' );
				if ( '' === $browser ) {
					return $refuse( __( 'This page\'s script did not run, so the list could not be checked in your browser and the drawing could not be finished here. Nothing was started. Reload the page and press Draw again.', 'fishotel-misc-plugin' ) );
				}
				$problems = Seeded::pre_commit_problems( $text, Seeded::entrants( $text ), (int) ( $settings['max_tickets'] ?? 0 ), $browser );
				$seed_why = Seeded::seed_problem( $settings );
				if ( '' !== $seed_why ) {
					$problems[] = $seed_why;
				}
				if ( $problems ) {
					return $refuse( implode( "\n", $problems ) . "\n" . __( 'Nothing was started.', 'fishotel-misc-plugin' ) );
				}
				return array(
					'commit' => Seeded::make_commit( $c, $settings, $in, $ctx->now, $ctx->who, $ctx->rng ),
					'notice' => __( 'The drawing has started: the list and the seed are locked. This page now finishes it by itself.', 'fishotel-misc-plugin' ),
				);

			case 'finish':
				if ( ! empty( $state['record'] ) ) {
					return $refuse( __( 'This contest already has a result.', 'fishotel-misc-plugin' ) );
				}
				if ( empty( $state['commit'] ) || ! is_array( $state['commit'] ) ) {
					return $refuse( __( 'The drawing has not started yet.', 'fishotel-misc-plugin' ) );
				}
				$payload = json_decode( (string) ( $input['payload'] ?? '' ), true );
				$why     = Seeded::check_finish( $state['commit'], $payload );
				if ( '' !== $why ) {
					return $refuse( $why );
				}
				$record                        = Seeded::record_from( $state['commit'], $payload['ranked'], $at, $ctx->who );
				$record['contest']             = (string) $c['id'];
				$record['proof']['check_base'] = Contest_Store::settings()['check_page'];
				return array(
					'record' => $record,
					/* translators: %s: winner */
					'notice' => sprintf( __( 'The winner is %s. It shows on the public page now.', 'fishotel-misc-plugin' ), $payload['ranked'][0] ),
				);

			case 'pick_another':
				if ( empty( $state['record'] ) || ! is_array( $state['record'] ) ) {
					return $refuse( __( 'There is no winner yet to set aside.', 'fishotel-misc-plugin' ) );
				}
				$r = Record::set_aside( $state['record'], Wheel::clean_text( $input['reason'] ?? '', 200 ), $at, $ctx->who );
				if ( '' !== $r['error'] ) {
					return $refuse( $r['error'] );
				}
				$now = Record::current_winners( $r['record'] );
				return array(
					'record_update' => $r['record'],
					/* translators: %s: the next winner */
					'notice'        => sprintf( __( 'The next person in the recorded order, %s, is now the winner.', 'fishotel-misc-plugin' ), (string) ( $now[0] ?? '' ) ),
				);
		}
		return $refuse( __( 'A drawing cannot do that.', 'fishotel-misc-plugin' ) );
	}

	/**
	 * Plain sentences for the page. Never the seed, a piece or the list.
	 *
	 * @param array  $c     Contest.
	 * @param array  $state State.
	 * @param string $phase Phase.
	 * @return string[]
	 */
	public function facts( array $c, array $state, $phase ) {
		$s   = is_array( $c['settings'] ?? null ) ? $c['settings'] : array();
		$out = array( __( 'A random drawing anyone can check: the winner is worked out from a seed and the list of entries, both shown here once it is drawn.', 'fishotel-misc-plugin' ) );
		$out[] = __( 'Each person can win only once.', 'fishotel-misc-plugin' );
		if ( (int) ( $s['max_tickets'] ?? 0 ) > 0 ) {
			/* translators: %d: tickets */
			$out[] = sprintf( __( 'At most %d tickets per person.', 'fishotel-misc-plugin' ), (int) $s['max_tickets'] );
		}
		$src = $this->source_line( $s, in_array( (string) $phase, array( 'started', 'decided' ), true ) || ! empty( $state['commit'] ) || ! empty( $state['record'] ) );
		if ( '' !== $src ) {
			$out[] = $src;
		}
		if ( in_array( (string) $phase, array( 'closed', 'started' ), true ) ) {
			$out[] = __( 'The list of entries and the seed are locked when the drawing starts.', 'fishotel-misc-plugin' );
		}
		return $out;
	}

	/**
	 * Where the seed comes from, for the page and the opening post ('' for
	 * the site's own); in the past tense once the drawing has started.
	 *
	 * @param array $s    Settings.
	 * @param bool  $done Whether the drawing has started.
	 * @return string
	 */
	private function source_line( array $s, $done = false ) {
		$from = (string) ( $s['seed_from'] ?? 'site' );
		if ( 'pieces' === $from ) {
			return $done
				? __( 'The seed was put together from pieces given by members, in the order they are listed.', 'fishotel-misc-plugin' )
				: __( 'The seed will be put together from pieces given by members, in the order they are listed.', 'fishotel-misc-plugin' );
		}
		if ( 'typed' === $from ) {
			return $done
				? __( 'The seed was entered by the shop before the drawing.', 'fishotel-misc-plugin' )
				: __( 'The seed is entered by the shop before the drawing.', 'fishotel-misc-plugin' );
		}
		return '';
	}

	/**
	 * Only the public keys; the pieces as { from, gave }; check_base the
	 * Draw Check page address set now (else the one the record kept).
	 *
	 * @param array $proof Proof.
	 * @return array
	 */
	public function public_proof( array $proof ) {
		$out = self::keep( $proof, static::PUBLIC_PROOF_KEYS );
		if ( array_key_exists( 'pieces', $out ) ) {
			$pieces = array();
			foreach ( is_array( $out['pieces'] ) ? $out['pieces'] : array() as $p ) {
				if ( is_array( $p ) ) {
					$pieces[] = array(
						'from' => (string) ( $p['from'] ?? '' ),
						'gave' => (string) ( $p['gave'] ?? '' ),
					);
				}
			}
			$out['pieces'] = $pieces;
		}
		if ( 'seeded' === ( $proof['method'] ?? '' ) ) {
			$now               = Contest_Store::settings()['check_page'];
			$out['check_base'] = '' !== $now ? $now : (string) ( $proof['check_base'] ?? '' );
			$out               = self::keep( $out, static::PUBLIC_PROOF_KEYS );
		}
		return $out;
	}

	/**
	 * A stored UTC time as people read it ('' when it is not one).
	 *
	 * @param mixed $utc UTC.
	 * @return string
	 */
	private static function shown( $utc ) {
		$t = is_string( $utc ) ? Clock::from_utc( $utc ) : null;
		return $t ? Clock::shown( $t ) : '';
	}

	/**
	 * "A, B and C".
	 *
	 * @param string[] $names Names.
	 * @return string
	 */
	private static function and_list( array $names ) {
		if ( count( $names ) < 2 ) {
			return implode( '', $names );
		}
		$last = array_pop( $names );
		/* translators: 1: names, 2: last name */
		return sprintf( __( '%1$s and %2$s', 'fishotel-misc-plugin' ), implode( ', ', $names ), $last );
	}

	/**
	 * The honest label: which kind of seed, what is proved and nothing more.
	 *
	 * @param array $record Record.
	 * @return string
	 */
	public function label_for( array $record ) {
		$p      = is_array( $record['proof'] ?? null ) ? $record['proof'] : array();
		$checks = __( 'Any browser can check that the winner follows from this seed and this list.', 'fishotel-misc-plugin' );
		switch ( (string) ( $p['seed_from'] ?? '' ) ) {
			case 'site':
				return __( 'Seeded draw. The site made this seed when the drawing started, after the list was locked. Any browser can check that the winner follows from this seed and this list; that cannot show the seed was not chosen.', 'fishotel-misc-plugin' );
			case 'pieces':
				$named   = array();
				$unnamed = 0;
				foreach ( is_array( $p['pieces'] ?? null ) ? $p['pieces'] : array() as $piece ) {
					$from = is_array( $piece ) ? trim( (string) ( $piece['from'] ?? '' ) ) : '';
					if ( '' === $from ) {
						$unnamed++;
					} else {
						$named[] = $from;
					}
				}
				if ( 1 === $unnamed ) {
					$named[] = __( 'one not named', 'fishotel-misc-plugin' );
				} elseif ( $unnamed > 1 ) {
					/* translators: %d: pieces */
					$named[] = sprintf( __( '%d not named', 'fishotel-misc-plugin' ), $unnamed );
				}
				/* translators: %s: who gave the pieces */
				return sprintf( __( 'Seeded draw. The seed was put together from pieces given by members: %s.', 'fishotel-misc-plugin' ), self::and_list( $named ) ) . ' ' . $checks;
			case 'typed':
				$when = self::shown( $p['seed_set_at'] ?? '' );
				return ( '' !== $when
					/* translators: %s: when */
					? sprintf( __( 'Seeded draw. The seed was entered by the shop on %s.', 'fishotel-misc-plugin' ), $when )
					: __( 'Seeded draw. The seed was entered by the shop.', 'fishotel-misc-plugin' ) ) . ' ' . $checks;
		}
		return __( 'Seeded draw.', 'fishotel-misc-plugin' ) . ' ' . $checks;
	}

	/**
	 * The record under the reveal: the winner and lines, the seed and where
	 * it came from (with the pieces and their givers), when the list was
	 * saved / the seed set / the drawing started (in the order they
	 * happened), the full order and the list as drawn, an empty line
	 * public.js paints, and the box it fills with "Check this draw
	 * yourself". Every value escaped once.
	 *
	 * @param array $c    Contest.
	 * @param array $view View::build().
	 * @return string
	 */
	public function record_html( array $c, array $view ) {
		$r = isset( $view['result'] ) && is_array( $view['result'] ) ? $view['result'] : null;
		if ( ! $r ) {
			return '';
		}
		$p    = is_array( $r['proof'] ?? null ) ? $r['proof'] : array();
		$str  = function ( $k ) use ( $p ) {
			return isset( $p[ $k ] ) && is_scalar( $p[ $k ] ) ? (string) $p[ $k ] : '';
		};
		$html = '<div class="fhe-record fhe-record--drawing" style="overflow-wrap:break-word;max-width:100%">'; // Long seeds, links and names wrap at phone width.
		$html .= '<p class="fhe-record__winner">' . esc_html__( 'Winner:', 'fishotel-misc-plugin' ) . ' <strong>' . Core\Event_Pages::h( implode( ', ', (array) $r['winners'] ) ) . '</strong></p>';
		if ( '' !== (string) ( $r['label'] ?? '' ) ) {
			$html .= '<p class="fhe-record__how">' . esc_html( $r['label'] ) . '</p>';
		}
		$html .= '<p class="fhe-proof-check" aria-live="polite"></p>';
		$html .= '<ol class="fhe-record__lines">';
		foreach ( (array) $r['lines'] as $line ) {
			// The time is when this line became the winner (the draw, or Pick another), said in words, apart from the reason.
			$html .= '<li><span class="fhe-record__name">' . Core\Event_Pages::h( (string) ( $line['name'] ?? '' ) ) . '</span>';
			if ( '' !== (string) ( $line['at'] ?? '' ) ) {
				/* translators: %s: date and time */
				$html .= ' <span class="fhe-record__at">(' . esc_html( sprintf( __( 'winner from %s', 'fishotel-misc-plugin' ), (string) $line['at'] ) ) . ')</span>';
			}
			if ( '' !== trim( (string) ( $line['reason'] ?? '' ) ) ) {
				$html .= ' — <span class="fhe-record__reason">' . esc_html__( 'set aside:', 'fishotel-misc-plugin' ) . ' ' . Core\Event_Pages::h( $line['reason'] ) . '</span>';
			}
			$html .= '</li>';
		}
		$html .= '</ol>';

		$html .= '<h3 class="fhe-record__head">' . esc_html__( 'How this drawing was made', 'fishotel-misc-plugin' ) . '</h3><dl class="fhe-record__proof">';
		$html .= '<dt>' . esc_html__( 'Seed', 'fishotel-misc-plugin' ) . '</dt><dd><code class="fhe-record__seed">' . esc_html( $str( 'seed' ) ) . '</code><br><small>' . esc_html__( 'The text the drawing is worked out from. With the seed, the draw name and the list below, anyone gets the same winner and the same order.', 'fishotel-misc-plugin' ) . '</small></dd>';
		$kinds = array(
			'site'   => __( 'Made by the site at the draw', 'fishotel-misc-plugin' ),
			'pieces' => __( 'Put together from pieces given by members', 'fishotel-misc-plugin' ),
			'typed'  => __( 'Entered by the shop', 'fishotel-misc-plugin' ),
		);
		if ( isset( $kinds[ $str( 'seed_from' ) ] ) ) {
			$html .= '<dt>' . esc_html__( 'Where the seed came from', 'fishotel-misc-plugin' ) . '</dt><dd>' . esc_html( $kinds[ $str( 'seed_from' ) ] ) . '</dd>';
		}
		$pieces = is_array( $p['pieces'] ?? null ) ? $p['pieces'] : array();
		if ( 'pieces' === $str( 'seed_from' ) && $pieces ) {
			$html .= '<dt>' . esc_html__( 'The pieces', 'fishotel-misc-plugin' ) . '</dt><dd><table class="fhe-record__pieces" style="table-layout:fixed;width:100%"><thead><tr><th scope="col">' . esc_html__( 'Who gave it', 'fishotel-misc-plugin' ) . '</th><th scope="col">' . esc_html__( 'What they gave', 'fishotel-misc-plugin' ) . '</th></tr></thead><tbody>';
			foreach ( $pieces as $piece ) {
				$from  = is_array( $piece ) ? (string) ( $piece['from'] ?? '' ) : '';
				$gave  = is_array( $piece ) ? (string) ( $piece['gave'] ?? '' ) : '';
				$html .= '<tr><td>' . ( '' === $from ? esc_html__( '(not named)', 'fishotel-misc-plugin' ) : Core\Event_Pages::h( $from ) ) . '</td><td><code>' . Core\Event_Pages::h( $gave ) . '</code></td></tr>';
			}
			$html .= '</tbody></table><small>' . esc_html__( 'How they make the seed:', 'fishotel-misc-plugin' ) . ' ' . esc_html( strtolower( substr( Seeded::JOIN_RULE, 0, 1 ) ) . substr( Seeded::JOIN_RULE, 1 ) ) . '</small></dd>';
		}
		if ( '' !== $str( 'seed_how' ) ) {
			$html .= '<dt>' . esc_html__( 'How the seed was made', 'fishotel-misc-plugin' ) . '</dt><dd>' . esc_html( $str( 'seed_how' ) ) . '</dd>';
		}
		if ( preg_match( '#^https?://#i', $str( 'seed_link' ) ) ) {
			$html .= '<dt>' . esc_html__( 'Forum post', 'fishotel-misc-plugin' ) . '</dt><dd><a href="' . esc_url( $str( 'seed_link' ) ) . '" rel="nofollow ugc noopener">' . esc_html( $str( 'seed_link' ) ) . '</a></dd>';
		}
		if ( '' !== $str( 'draw_name' ) ) {
			$html .= '<dt>' . esc_html__( 'Draw name', 'fishotel-misc-plugin' ) . '</dt><dd>' . esc_html( $str( 'draw_name' ) ) . ' <small>' . esc_html__( '(part of the drawing too, as the Draw Check page asks for it)', 'fishotel-misc-plugin' ) . '</small></dd>';
		}
		$people  = (int) ( $r['counts']['people'] ?? 0 );
		$tickets = (int) ( $r['counts']['entries'] ?? 0 );
		/* translators: 1: people, 2: tickets */
		$html .= '<dt>' . esc_html__( 'In the drawing', 'fishotel-misc-plugin' ) . '</dt><dd>' . esc_html( sprintf( __( '%1$s people, %2$s tickets', 'fishotel-misc-plugin' ), number_format( $people ), number_format( $tickets ) ) ) . '</dd>';

		$times = array();
		foreach ( array(
			'entries_saved_at' => __( 'List last saved', 'fishotel-misc-plugin' ),
			'seed_set_at'      => __( 'Seed set', 'fishotel-misc-plugin' ),
			'started_at'       => __( 'Drawing started', 'fishotel-misc-plugin' ),
		) as $key => $words ) {
			if ( 'seed_set_at' === $key && 'site' === $str( 'seed_from' ) ) {
				continue; // The site's seed is set when the drawing starts: one line says both.
			}
			$t = Clock::from_utc( $str( $key ) );
			if ( $t ) {
				$times[] = array( $t->getTimestamp(), count( $times ), $words . ' ' . Clock::shown( $t ) );
			}
		}
		usort(
			$times,
			function ( $a, $b ) {
				return $a[0] === $b[0] ? $a[1] - $b[1] : ( $a[0] < $b[0] ? -1 : 1 );
			}
		);
		if ( $times ) {
			$html .= '<dt>' . esc_html__( 'When', 'fishotel-misc-plugin' ) . '</dt><dd><ul class="fhe-record__times">';
			foreach ( $times as $t ) {
				$html .= '<li>' . esc_html( $t[2] ) . '</li>';
			}
			$html .= '</ul></dd>';
		}
		$html .= '</dl>';

		$ranked = (array) ( $r['ranked'] ?? array() );
		/* translators: %s: how many */
		$html .= '<details class="fhe-record__order"><summary>' . esc_html( sprintf( __( 'The full order: winner first, then everyone else in turn (%s names)', 'fishotel-misc-plugin' ), number_format( count( $ranked ) ) ) ) . '</summary><ol>';
		foreach ( $ranked as $row ) {
			$html .= '<li>' . Core\Event_Pages::h( is_array( $row ) ? (string) ( $row['name'] ?? '' ) : (string) $row ) . '</li>';
		}
		$html .= '</ol></details>';
		$html .= '<details class="fhe-record__list"><summary>' . esc_html__( 'The list of entries, as drawn', 'fishotel-misc-plugin' ) . '</summary><pre class="fhe-record__entries">' . Core\Event_Pages::h( $str( 'entries_text' ) ) . '</pre></details>';
		$html .= '<div class="fhe-proof-yourself"></div>';
		$html .= '</div>';
		return $html;
	}

	/**
	 * The opening post (with the seed source line when the owner set his
	 * own) and the result post (seed, draw name, people / tickets and the
	 * page to check it and watch it again; no long link, no entry list).
	 *
	 * @param array  $c    Contest.
	 * @param array  $view View::build().
	 * @param array  $urls contest, watch, event, check_page.
	 * @param string $when 'opening' | 'result'.
	 * @return string
	 */
	public function forum_text( array $c, array $view, array $urls, $when ) {
		$r = isset( $view['result'] ) && is_array( $view['result'] ) ? $view['result'] : null;
		if ( 'result' !== $when || ! $r ) {
			$text = parent::forum_text( $c, $view, $urls, 'opening' );
			$add  = array( __( 'A random drawing anyone can check. Each person can win only once.', 'fishotel-misc-plugin' ) );
			$src  = $this->source_line( is_array( $c['settings'] ?? null ) ? $c['settings'] : array() );
			if ( '' !== $src ) {
				$add[] = $src;
			}
			$vc = isset( $view['contest'] ) && is_array( $view['contest'] ) ? $view['contest'] : array();
			if ( '' !== (string) ( $vc['announce'] ?? '' ) && false === stripos( $text, 'announced' ) ) {
				/* translators: %s: the day, in words */
				$add[] = sprintf( __( 'The winner is announced %s.', 'fishotel-misc-plugin' ), (string) $vc['announce'] );
			}
			$lines = explode( "\n", $text );
			$link  = array();
			if ( '' !== (string) ( $urls['contest'] ?? '' ) && end( $lines ) === (string) $urls['contest'] ) {
				$link = array( array_pop( $lines ) );
			}
			return implode( "\n", array_merge( $lines, $add, $link ) );
		}
		$vc    = isset( $view['contest'] ) && is_array( $view['contest'] ) ? $view['contest'] : array();
		$title = (string) ( $vc['title'] ?? ( $c['title'] ?? '' ) );
		$prize = (string) ( $vc['prize'] ?? ( $c['prize'] ?? '' ) );
		$p     = is_array( $r['proof'] ?? null ) ? $r['proof'] : array();
		$lines = array( '' !== $prize ? $title . ' — ' . $prize : $title );
		$lines[] = __( 'Winner:', 'fishotel-misc-plugin' ) . ' ' . implode( ', ', array_map( array( __CLASS__, 'forum_name' ), (array) $r['winners'] ) );
		foreach ( (array) $r['lines'] as $l ) {
			if ( '' !== trim( (string) ( $l['reason'] ?? '' ) ) ) {
				/* translators: 1: name, 2: reason */
				$lines[] = sprintf( __( 'Set aside: %1$s (%2$s)', 'fishotel-misc-plugin' ), self::forum_name( $l['name'] ?? '' ), (string) $l['reason'] );
			}
		}
		if ( isset( $p['seed'] ) && is_scalar( $p['seed'] ) ) {
			$lines[] = __( 'Seed:', 'fishotel-misc-plugin' ) . ' ' . (string) $p['seed'];
		}
		if ( isset( $p['draw_name'] ) && is_scalar( $p['draw_name'] ) ) {
			$lines[] = __( 'Draw name:', 'fishotel-misc-plugin' ) . ' ' . (string) $p['draw_name'];
		}
		/* translators: 1: people, 2: tickets */
		$lines[] = sprintf( __( '%1$s people, %2$s tickets', 'fishotel-misc-plugin' ), number_format( (int) ( $r['counts']['people'] ?? 0 ) ), number_format( (int) ( $r['counts']['entries'] ?? 0 ) ) );
		$watch   = (string) ( $urls['watch'] ?? '' );
		if ( '' === $watch && '' !== (string) ( $urls['contest'] ?? '' ) ) {
			$watch = $urls['contest'] . '#watch';
		}
		$lines[] = __( 'Check it yourself and watch it again:', 'fishotel-misc-plugin' ) . ' ' . $watch;
		return implode( "\n", $lines );
	}

	/**
	 * A name for the forum text: square brackets become their full-width
	 * look-alikes, so a name on the list never carries forum code.
	 *
	 * @param mixed $name Name.
	 * @return string
	 */
	public static function forum_name( $name ) {
		return str_replace( array( '[', ']' ), array( "\u{FF3B}", "\u{FF3D}" ), is_scalar( $name ) ? (string) $name : '' );
	}

	/** @inheritDoc */
	public function assets() {
		return array(
			'admin'  => array( 'js/admin.js' ),
			'public' => array( 'js/public.js' ),
			'deps'   => array( 'fishotel-draw-check' ),
		);
	}
}

return new Kind();
