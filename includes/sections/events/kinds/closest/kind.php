<?php
/**
 * Kind "Closest guess": people post a guess of a weight on the forum; the
 * shop pastes the guesses (in the order they were posted), sees how each
 * line was read, and once the contest has closed types the true weight.
 * That one confirmed step locks the guesses and records the closest guess,
 * with every counted guess in order behind it (so Pick another takes the
 * next closest).
 *
 * The reading rules live in class-reader.php (pure). The true weight is
 * kept at the top of the input row as input['truth'] (mg, an int; 0
 * counts), which is what core's lock reads; it is never shown before the
 * record exists.
 *
 * @package FisHotel\Misc\Sections\Events
 */

namespace FisHotel\Misc\Sections\Events\Kinds\Closest;

use FisHotel\Misc\Sections\Events\Core;
use FisHotel\Misc\Sections\Events\Core\Clock;
use FisHotel\Misc\Sections\Events\Core\Record;
use FisHotel\Misc\Sections\Events\Wheel;

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-reader.php';

/**
 * Class Kind
 */
class Kind extends Core\Kind_Base {

	/**
	 * What a visitor may see of the proof.
	 *
	 * @var string[]
	 */
	const PUBLIC_PROOF_KEYS = array( 'method', 'truth', 'unit', 'tie_rule', 'guesses_saved_at', 'truth_at', 'not_counted' );

	/**
	 * The fixed note on the form.
	 */
	const ORDER_NOTE = 'Paste the guesses in the order they were posted: a tie goes to the earlier post.';

	/**
	 * The tie rule as the record states it.
	 */
	const TIE_RULE = 'A tie goes to the earlier post.';

	/**
	 * The most text a pasted list may be (bytes).
	 */
	const TEXT_MAX = 1048576;

	/**
	 * How many guesses the record shows before the rest fold away.
	 */
	const SHOWN = 50;

	/**
	 * How many lines the screen's read-back table shows (the rest are counted).
	 */
	const READ_BACK_ROWS = 500;

	/**
	 * How many unread lines a sentence lists.
	 */
	const PROBLEMS_LISTED = 10;

	/** @inheritDoc */
	public function id() {
		return 'closest';
	}

	/** @inheritDoc */
	public function label() {
		return __( 'Closest guess', 'fishotel-misc-plugin' );
	}

	/** @inheritDoc */
	public function shows() {
		return 'guesses';
	}

	/** @inheritDoc */
	public function fields() {
		return array(
			'what' => array(
				'label' => __( 'What is guessed', 'fishotel-misc-plugin' ),
				'type'  => 'text',
				'help'  => __( 'For example: the weight of the pile. Shown on the contest page after the word "Guess", so write it to follow that word.', 'fishotel-misc-plugin' ),
			),
			'unit' => array(
				'label'   => __( 'Unit', 'fishotel-misc-plugin' ),
				'type'    => 'select',
				'options' => array( 'mg' => __( 'Milligrams (mg)', 'fishotel-misc-plugin' ) ),
				'default' => 'mg',
				'help'    => __( 'Only milligrams for now; a guess written in grams (like 1.234 g) is turned into milligrams.', 'fishotel-misc-plugin' ) . ' ' . __( 'Paste the guesses in the order they were posted: a tie goes to the earlier post.', 'fishotel-misc-plugin' ),
			),
		);
	}

	/** @inheritDoc */
	public function clean( array $posted, array $old, $locked ) {
		$errors = array();
		$what   = array_key_exists( 'what', $posted ) ? Wheel::clean_text( $posted['what'], 120 ) : (string) ( $old['what'] ?? '' );
		$unit   = 'mg';
		if ( array_key_exists( 'unit', $posted ) && 'mg' !== ( is_scalar( $posted['unit'] ) ? (string) $posted['unit'] : '' ) ) {
			$errors[] = __( 'Only milligrams (mg) can be used for now; the unit stays milligrams.', 'fishotel-misc-plugin' );
		}
		return array(
			'settings' => array(
				'what' => $what,
				'unit' => $unit,
			),
			'errors'   => $errors,
		);
	}

	/** @inheritDoc */
	public function entries_help() {
		return __( 'One guess per line, written as Name, 1234 (milligrams) or Name 1.234 g. The last number on a line is the guess, and only each person\'s first guess counts. The name is the text before the number; the words about, around, approx., approximately, roughly and circa and the signs ~ and ≈ right before the number are left out of it.', 'fishotel-misc-plugin' ) . ' ' . __( 'Paste the guesses in the order they were posted: a tie goes to the earlier post.', 'fishotel-misc-plugin' );
	}

	/**
	 * How a pasted list reads: rows [ line, raw, name, value (mg or null), note, counts, mg ].
	 *
	 * @param string $text     The guesses.
	 * @param array  $settings The contest's settings.
	 * @return array{rows: array, problems: string[]}
	 */
	public function read_entries( $text, array $settings ) {
		$r    = Reader::read( (string) $text, 'mg' );
		$rows = array();
		foreach ( $r['rows'] as $row ) {
			$rows[] = array(
				'line'   => $row['line'],
				'raw'    => $row['raw'],
				'name'   => $row['name'],
				'value'  => $row['mg'],
				'note'   => $row['note'],
				'counts' => $row['counts'],
				'mg'     => $row['mg'],
			);
		}
		return array(
			'rows'     => $rows,
			'problems' => $r['problems'],
		);
	}

	/** @inheritDoc */
	public function is_locked( array $state ) {
		return self::has_truth( $state ) ? __( 'The true weight is entered: the guesses are kept as they were.', 'fishotel-misc-plugin' ) : '';
	}

	/**
	 * Whether the true weight is in the input (0 counts).
	 *
	 * @param array $state State.
	 * @return bool
	 */
	private static function has_truth( array $state ) {
		$in = isset( $state['input'] ) && is_array( $state['input'] ) ? $state['input'] : array();
		return isset( $in['truth'] ) && '' !== (string) $in['truth'];
	}

	/**
	 * The saved guesses text ('' when none).
	 *
	 * @param array $state State.
	 * @return string
	 */
	private static function guesses_text( array $state ) {
		$in = isset( $state['input'] ) && is_array( $state['input'] ) ? $state['input'] : array();
		if ( is_string( $in['entries_text'] ?? null ) ) {
			return $in['entries_text']; // What the screen's box shows (core prefills it from here).
		}
		$d = isset( $in['data'] ) && is_array( $in['data'] ) ? $in['data'] : array();
		return is_string( $d['guesses_text'] ?? null ) ? $d['guesses_text'] : '';
	}

	/**
	 * A stored UTC time as people read it ('' when it is not one).
	 *
	 * @param mixed $utc UTC.
	 * @return string
	 */
	private static function shown_utc( $utc ) {
		$t = is_string( $utc ) ? Clock::from_utc( $utc ) : null;
		return $t ? Clock::shown( $t ) : '';
	}

	/**
	 * How a list was read, in a few sentences for the owner.
	 *
	 * @param array $read Reader::read().
	 * @return string
	 */
	private static function reading_words( array $read, $list = true ) {
		$count  = 0;
		$second = 0;
		foreach ( $read['rows'] as $row ) {
			if ( $row['counts'] ) {
				$count++;
			} elseif ( is_int( $row['mg'] ) ) {
				$second++;
			}
		}
		if ( ! $read['rows'] ) {
			return __( 'No guesses are saved yet.', 'fishotel-misc-plugin' );
		}
		/* translators: %d: how many guesses count */
		$parts = array( sprintf( _n( '%d guess counts', '%d guesses count', $count, 'fishotel-misc-plugin' ), $count ) );
		if ( $second ) {
			/* translators: %d: how many second guesses */
			$parts[] = sprintf( _n( '%d second guess is not counted', '%d second guesses are not counted', $second, 'fishotel-misc-plugin' ), $second );
		}
		$n = count( $read['problems'] );
		if ( $n ) {
			/* translators: %d: how many lines were not read */
			$parts[] = sprintf( _n( '%d line was not read', '%d lines were not read', $n, 'fishotel-misc-plugin' ), $n );
		}
		$out = implode( '; ', $parts ) . '.';
		if ( $n && $list ) {
			$out .= ' ' . __( 'Fix them before you enter the true weight:', 'fishotel-misc-plugin' ) . ' ' . self::problem_list( $read['problems'] );
		} elseif ( $n ) {
			/* translators: %s: line numbers */
			$out .= ' ' . sprintf( _n( 'Fix line %s in the box below and save again before you enter the true weight.', 'Fix lines %s in the box below and save again before you enter the true weight.', $n, 'fishotel-misc-plugin' ), self::problem_lines( $read['problems'] ) );
		}
		return $out;
	}

	/**
	 * The first problems, then "and N more".
	 *
	 * @param string[] $problems Sentences.
	 * @return string
	 */
	private static function problem_list( array $problems ) {
		$out  = implode( ' ', array_slice( $problems, 0, self::PROBLEMS_LISTED ) );
		$more = count( $problems ) - self::PROBLEMS_LISTED;
		if ( $more > 0 ) {
			/* translators: %d: how many more lines */
			$out .= ' ' . sprintf( _n( 'And %d more line was not read.', 'And %d more lines were not read.', $more, 'fishotel-misc-plugin' ), $more );
		}
		return $out;
	}

	/**
	 * The line numbers of the problems ("5, 7").
	 *
	 * @param string[] $problems Sentences.
	 * @return string
	 */
	private static function problem_lines( array $problems ) {
		$n = array();
		foreach ( $problems as $p ) {
			if ( preg_match( '/^Line (\d+) /', $p, $m ) ) {
				$n[] = $m[1];
			}
		}
		$last = array_pop( $n );
		return $n ? implode( ', ', $n ) . ' ' . __( 'and', 'fishotel-misc-plugin' ) . ' ' . $last : (string) $last;
	}

	/**
	 * How each line was read, for the screen's table (js/admin.js):
	 * { total, rows } with the first READ_BACK_ROWS rows as
	 * [ line, name, mg (or null), counts, why, left out of the name ].
	 *
	 * @param array $read Reader::read().
	 * @return string JSON.
	 */
	private static function read_back_json( array $read ) {
		$rows = array();
		foreach ( array_slice( $read['rows'], 0, self::READ_BACK_ROWS ) as $row ) {
			$why = '';
			if ( null === $row['mg'] ) {
				$why = (string) preg_replace( '/^not read: /', '', (string) $row['note'] );
			} elseif ( ! $row['counts'] ) {
				$why = (string) preg_replace( '/^[^·]*· /', '', (string) $row['note'] );
			}
			$rows[] = array( (int) $row['line'], (string) $row['name'], $row['mg'], (bool) $row['counts'], $why, (string) ( $row['left'] ?? '' ) );
		}
		return (string) wp_json_encode(
			array(
				'total' => count( $read['rows'] ),
				'rows'  => $rows,
			)
		);
	}

	/**
	 * One sentence on the owner's screen while the guesses are still open:
	 * where and when the box for the true weight appears ('' otherwise).
	 *
	 * @param array $c     The contest.
	 * @param array $state Contest_Store::state().
	 * @return string
	 */
	public function owner_note( array $c, array $state ) {
		if ( ! in_array( (string) ( $state['phase'] ?? '' ), array( 'upcoming', 'open' ), true ) || ! empty( $state['record'] ) ) {
			return '';
		}
		$closes = Clock::at( (string) ( $c['closes_at'] ?? '' ) );
		return $closes
			/* translators: %s: the closing time */
			? sprintf( __( 'The box for the true weight appears under "What you can do now" once the contest closes, %s. Until then you can paste and save the guesses here as often as you like.', 'fishotel-misc-plugin' ), Clock::shown( $closes ) )
			: __( 'The box for the true weight appears under "What you can do now" once the contest closes.', 'fishotel-misc-plugin' );
	}

	/** @inheritDoc */
	public function actions( array $c, array $state, Core\Ctx $ctx ) {
		$phase = (string) ( $state['phase'] ?? '' );
		if ( ! empty( $state['commit'] ) ) {
			return array();
		}
		if ( ! empty( $state['record'] ) ) {
			return array(
				array(
					'do'      => 'pick_another',
					'label'   => __( 'Pick another winner (the next closest guess)', 'fishotel-misc-plugin' ),
					'fields'  => array(
						'reason' => array(
							'label' => __( 'Why the winner is set aside (shown on the page)', 'fishotel-misc-plugin' ),
							'type'  => 'text',
						),
					),
					'confirm' => __( 'Set the winner aside and make the next closest guess the winner? Both stay on the record for good.', 'fishotel-misc-plugin' ),
				),
			);
		}
		$out   = array();
		$text  = self::guesses_text( $state );
		$read  = Reader::read( $text, 'mg' );
		$saved = self::shown_utc( $state['input']['data']['guesses_saved_at'] ?? '' );
		if ( ! self::has_truth( $state ) && in_array( $phase, array( 'upcoming', 'open', 'closed' ), true ) ) {
			// The rules are printed once, above the box (entries_help()); here only how the saved list was read.
			$help = '';
			if ( '' !== $saved ) {
				/* translators: %s: when the guesses were saved */
				$help = sprintf( __( 'Saved %s:', 'fishotel-misc-plugin' ), $saved ) . ' ' . self::reading_words( $read, false );
			}
			$out[] = array(
				'do'     => 'save_entries',
				'label'  => __( 'Save the guesses', 'fishotel-misc-plugin' ),
				'fields' => array(
					'entries'   => array(
						'label'   => __( 'The guesses, one per line', 'fishotel-misc-plugin' ),
						'type'    => 'textarea',
						'default' => $text,
						'help'    => $help,
					),
					// How each saved line was read; js/admin.js shows it as a table under the box.
					'read_back' => array(
						'label'   => __( 'How each saved line was read', 'fishotel-misc-plugin' ),
						'type'    => 'hidden',
						'default' => '' !== trim( $text ) ? self::read_back_json( $read ) : '',
					),
				),
			);
		}
		if ( 'closed' === $phase ) {
			$help = __( 'Type it as 1234, 1,234 mg or 1.234 g. It is shown only once the result is recorded.', 'fishotel-misc-plugin' );
			if ( $read['problems'] ) {
				/* translators: %s: line numbers */
				$help .= ' ' . sprintf( _n( 'First fix line %s in the guesses and save them: it was not read.', 'First fix lines %s in the guesses and save them: those lines were not read.', count( $read['problems'] ), 'fishotel-misc-plugin' ), self::problem_lines( $read['problems'] ) );
			}
			$out[] = array(
				'do'      => 'decide',
				'label'   => __( 'Enter the true weight and record the closest guess', 'fishotel-misc-plugin' ),
				'fields'  => array(
					'truth' => array(
						'label' => __( 'The true weight', 'fishotel-misc-plugin' ),
						'type'  => 'text',
						'help'  => $help,
					),
				),
				'confirm' => __( 'Record the true weight "{truth}" and the closest guess? This is kept for good and shown at once.', 'fishotel-misc-plugin' ),
				'primary' => true,
			);
		}
		return $out;
	}

	/** @inheritDoc */
	public function act( $do, array $c, array $state, array $input, Core\Ctx $ctx ) {
		if ( 'screen' !== $ctx->source ) {
			return array( 'error' => __( 'Only a person can do this from the Events screen; the site does not do it by itself.', 'fishotel-misc-plugin' ) );
		}
		$phase = (string) ( $state['phase'] ?? '' );
		$at    = Clock::utc( $ctx->now );
		switch ( (string) $do ) {
			case 'save_entries':
				return $this->save( $state, $input, $phase, $at, $ctx );
			case 'decide':
				return $this->decide( $c, $state, $input, $phase, $at, $ctx );
			case 'pick_another':
				if ( empty( $state['record'] ) || ! is_array( $state['record'] ) ) {
					return array( 'error' => __( 'There is no result yet. Enter the true weight first.', 'fishotel-misc-plugin' ) );
				}
				$reason = Wheel::clean_text( $input['reason'] ?? '', 200 );
				if ( '' === $reason ) {
					return array( 'error' => __( 'Say why another winner is picked.', 'fishotel-misc-plugin' ) );
				}
				$was = Record::current_winners( $state['record'] );
				$r   = Record::set_aside( $state['record'], $reason, $at, $ctx->who );
				if ( '' !== $r['error'] ) {
					return array( 'error' => $r['error'] );
				}
				return array(
					'record_update' => $r['record'],
					/* translators: 1: the new winner, 2: the winner set aside */
					'notice'        => sprintf( __( '%1$s is now the winner (the next closest guess); %2$s was set aside.', 'fishotel-misc-plugin' ), implode( ', ', Record::current_winners( $r['record'] ) ), implode( ', ', $was ) ),
				);
		}
		return array( 'error' => __( 'This contest cannot do that.', 'fishotel-misc-plugin' ) );
	}

	/**
	 * Save the pasted guesses (before the true weight only).
	 *
	 * @param array    $state State.
	 * @param array    $input Posted fields.
	 * @param string   $phase Phase.
	 * @param string   $at    Now, UTC.
	 * @param Core\Ctx $ctx   Ctx.
	 * @return array Act_Result.
	 */
	private function save( array $state, array $input, $phase, $at, Core\Ctx $ctx ) {
		if ( ! empty( $state['record'] ) ) {
			return array( 'error' => __( 'This contest already has a result: the guesses are kept as they were.', 'fishotel-misc-plugin' ) );
		}
		if ( self::has_truth( $state ) ) {
			return array( 'error' => $this->is_locked( $state ) );
		}
		if ( ! empty( $state['commit'] ) || ! in_array( $phase, array( 'upcoming', 'open', 'closed' ), true ) ) {
			return array( 'error' => __( 'The guesses cannot be changed now.', 'fishotel-misc-plugin' ) );
		}
		$raw = $input['entries'] ?? ( $input['guesses'] ?? '' );
		if ( ! is_scalar( $raw ) ) {
			return array( 'error' => __( 'The guesses were not sent as text; nothing was saved.', 'fishotel-misc-plugin' ) );
		}
		$text = str_replace( array( "\r\n", "\r" ), "\n", (string) $raw );
		if ( strlen( $text ) > self::TEXT_MAX ) {
			return array( 'error' => __( 'The guesses are too long to save (more than 1 MB of text). Nothing was saved.', 'fishotel-misc-plugin' ) );
		}
		$was = Reader::read( self::guesses_text( $state ), 'mg' );
		if ( '' === trim( $text ) && $was['rows'] ) {
			/* translators: %d: how many lines are saved */
			return array( 'error' => sprintf( _n( 'The box was empty, so nothing was saved: the %d line saved before is kept. To change the guesses, change them in the box and save again.', 'The box was empty, so nothing was saved: the %d lines saved before are kept. To change the guesses, change them in the box and save again.', count( $was['rows'] ), 'fishotel-misc-plugin' ), count( $was['rows'] ) ) );
		}
		$in                       = isset( $state['input'] ) && is_array( $state['input'] ) ? $state['input'] : array();
		$in['entries_text']       = $text; // The screen's box shows this, and its counts read it.
		$in['entries_saved_at']   = $at;
		$data                     = isset( $in['data'] ) && is_array( $in['data'] ) ? $in['data'] : array();
		$data['guesses_text']     = $text;
		$data['guesses_saved_at'] = $at;
		$data['guesses_by']       = $ctx->who;
		$in['data']               = $data;
		return array(
			'input'  => $in,
			'notice' => __( 'The guesses are saved:', 'fishotel-misc-plugin' ) . ' ' . self::reading_words( Reader::read( $text, 'mg' ) ),
		);
	}

	/**
	 * Enter the true weight: lock the guesses and record the closest, in one step.
	 *
	 * @param array    $c     Contest.
	 * @param array    $state State.
	 * @param array    $input Posted fields.
	 * @param string   $phase Phase.
	 * @param string   $at    Now, UTC.
	 * @param Core\Ctx $ctx   Ctx.
	 * @return array Act_Result.
	 */
	private function decide( array $c, array $state, array $input, $phase, $at, Core\Ctx $ctx ) {
		if ( ! empty( $state['record'] ) ) {
			return array( 'error' => __( 'This contest already has a result. To change the winner, use Pick another winner.', 'fishotel-misc-plugin' ) );
		}
		if ( in_array( $phase, array( 'upcoming', 'open' ), true ) ) {
			$closes = Clock::at( (string) ( $c['closes_at'] ?? '' ) );
			/* translators: %s: the closing time */
			return array( 'error' => sprintf( __( 'This contest closes %s. Enter the true weight after it closes.', 'fishotel-misc-plugin' ), $closes ? Clock::shown( $closes ) : '' ) );
		}
		if ( 'closed' !== $phase || ! empty( $state['commit'] ) ) {
			return array( 'error' => __( 'The true weight cannot be entered now.', 'fishotel-misc-plugin' ) );
		}
		$value = Reader::read_value( is_scalar( $input['truth'] ?? null ) ? (string) $input['truth'] : '' );
		if ( null === $value['mg'] ) {
			return array( 'error' => $value['why'] );
		}
		$text = self::guesses_text( $state );
		$read = Reader::read( $text, 'mg' );
		if ( $read['problems'] ) {
			return array( 'error' => __( 'Some lines of the guesses were not read, so the closest guess cannot be worked out yet. Fix them, save the guesses, then enter the true weight.', 'fishotel-misc-plugin' ) . ' ' . self::problem_list( $read['problems'] ) );
		}
		$ranked = Reader::rank( $read['rows'], $value['mg'] );
		if ( ! $ranked ) {
			return array( 'error' => __( 'No guesses are saved yet. Paste the guesses, save them, then enter the true weight.', 'fishotel-misc-plugin' ) );
		}
		$not = array();
		foreach ( $read['rows'] as $row ) {
			if ( ! $row['counts'] && is_int( $row['mg'] ) ) {
				$not[] = array(
					'line' => $row['line'],
					'name' => $row['name'],
					'mg'   => $row['mg'],
					'why'  => 'second guess',
				);
			}
		}
		$rows = array();
		foreach ( $ranked as $g ) {
			$rows[] = array(
				'name' => $g['name'],
				'note' => $g['note'],
			);
		}
		$proof  = array(
			'method'           => 'closest',
			'truth'            => $value['mg'],
			'unit'             => 'mg',
			'tie_rule'         => self::TIE_RULE,
			'guesses_saved_at' => (string) ( $state['input']['data']['guesses_saved_at'] ?? '' ),
			'truth_at'         => $at,
			'not_counted'      => $not,
			'guesses_text'     => $text,
		);
		$n      = count( $rows );
		$record = Record::make(
			(string) $c['id'],
			$this->id(),
			$rows,
			$proof,
			array(
				'people'  => $n,
				'entries' => $n,
			),
			$at,
			$ctx->who
		);
		$in             = isset( $state['input'] ) && is_array( $state['input'] ) ? $state['input'] : array();
		$in['truth']    = $value['mg'];
		$in['truth_at'] = $at;
		$in['truth_by'] = $ctx->who;
		return array(
			'record' => $record,
			'input'  => $in,
			/* translators: 1: the true weight, 2: the winner, 3: the winner's guess and distance */
			'notice' => sprintf( __( 'Recorded. The true weight is %1$s; the closest guess is %2$s\'s (%3$s).', 'fishotel-misc-plugin' ), Reader::mg_text( $value['mg'] ), $ranked[0]['name'], $ranked[0]['note'] ),
		);
	}

	/**
	 * The owner's "What is guessed" inside a sentence: a first word "The",
	 * "A" or "An" is written small ("The weight of the pile" → "the weight
	 * of the pile"); anything else stays as typed (a name keeps its capital).
	 *
	 * @param string $what The words as typed.
	 * @return string
	 */
	private static function mid_sentence( $what ) {
		$what = (string) $what;
		return 1 === preg_match( '/^(The|An?)\b/', $what ) ? strtolower( $what[0] ) . substr( $what, 1 ) : $what;
	}

	/** @inheritDoc */
	public function facts( array $c, array $state, $phase ) {
		$out    = array();
		$how    = trim( (string) ( $c['how_to_enter'] ?? '' ) );
		$what   = trim( (string) ( $c['settings']['what'] ?? '' ) );
		$closes = Clock::at( (string) ( $c['closes_at'] ?? '' ) );
		if ( in_array( $phase, array( 'upcoming', 'open' ), true ) ) {
			if ( '' !== $how ) {
				$out[] = $how;
			}
			if ( 'upcoming' === $phase && '' !== (string) ( $c['from'] ?? '' ) ) {
				/* translators: %s: the first day, MM-DD-YY */
				$out[] = sprintf( __( 'Opens %s.', 'fishotel-misc-plugin' ), \FisHotel\Misc\Dates::us( (string) $c['from'] ) );
			}
			/* translators: %s: what is guessed */
			$out[] = sprintf( __( 'Guess %s in milligrams (mg); grams (g) are fine too, with up to 3 decimals.', 'fishotel-misc-plugin' ), '' !== $what ? self::mid_sentence( $what ) : __( 'the weight', 'fishotel-misc-plugin' ) );
			$out[] = __( 'Only your first guess counts.', 'fishotel-misc-plugin' );
			$out[] = __( 'The closest guess wins; a tie goes to the earlier post.', 'fishotel-misc-plugin' );
			if ( $closes ) {
				/* translators: %s: the closing time */
				$out[] = sprintf( __( 'Closes %s.', 'fishotel-misc-plugin' ), Clock::shown( $closes ) );
			}
			return $out;
		}
		if ( $closes ) {
			/* translators: %s: the closing time */
			$out[] = sprintf( __( 'Closed %s.', 'fishotel-misc-plugin' ), Clock::shown( $closes ) );
		}
		if ( 'decided' === $phase || ! empty( $state['record'] ) ) {
			$out[] = __( 'The closest guess won; a tie went to the earlier post.', 'fishotel-misc-plugin' );
			return $out;
		}
		$ann = Clock::at( (string) ( $c['announce_on'] ?? '' ) );
		if ( $ann ) {
			/* translators: %s: the day, in words */
			$out[] = sprintf( __( 'Winner announced %s.', 'fishotel-misc-plugin' ), $ann->format( 'l, F j' ) );
		}
		$n = 0;
		foreach ( Reader::read( self::guesses_text( $state ), 'mg' )['rows'] as $row ) {
			$n += $row['counts'] ? 1 : 0;
		}
		if ( $n ) {
			/* translators: %s: how many guesses */
			$out[] = sprintf( _n( '%s guess is in.', '%s guesses are in.', $n, 'fishotel-misc-plugin' ), number_format( $n ) );
		}
		return $out;
	}

	/**
	 * The true value of a public proof in mg, or null when it is not one.
	 *
	 * @param array $proof Public proof.
	 * @return int|null
	 */
	private static function truth_of( array $proof ) {
		$t = $proof['truth'] ?? null;
		if ( is_int( $t ) && $t >= 0 ) {
			return $t;
		}
		return is_string( $t ) && 1 === preg_match( '/^\d{1,10}$/', $t ) ? (int) $t : null;
	}

	/**
	 * The ranked rows' places of the standing winner(s) and the set-aside
	 * lines: [ standing => [ index => true ], aside => [ index => reason ] ].
	 * Lines of this kind take ranked rows in order, so line n is row n − 1;
	 * a name that does not match there is looked up by name.
	 *
	 * @param array $r The view's result.
	 * @return array
	 */
	private static function places( array $r ) {
		$ranked = (array) ( $r['ranked'] ?? array() );
		$out    = array(
			'standing' => array(),
			'aside'    => array(),
		);
		foreach ( (array) ( $r['lines'] ?? array() ) as $l ) {
			$i = (int) ( $l['n'] ?? 0 ) - 1;
			if ( ! isset( $ranked[ $i ] ) || ( $ranked[ $i ]['name'] ?? null ) !== ( $l['name'] ?? '' ) ) {
				$i = -1;
				foreach ( $ranked as $j => $row ) {
					if ( ( $row['name'] ?? null ) === ( $l['name'] ?? '' ) ) {
						$i = $j;
						break;
					}
				}
			}
			if ( $i < 0 ) {
				continue;
			}
			if ( '' === trim( (string) ( $l['reason'] ?? '' ) ) ) {
				$out['standing'][ $i ] = true;
			} else {
				$out['aside'][ $i ] = (string) $l['reason'];
			}
		}
		return $out;
	}

	/**
	 * The names right after row $i that are just as far off (the part of
	 * the note after " · " is the same): they lost on the earlier post.
	 *
	 * @param array $ranked Ranked rows { name, note }.
	 * @param int   $i      The winner's row.
	 * @return string[]
	 */
	private static function tied_after( array $ranked, $i ) {
		$off = function ( $row ) {
			$note = is_array( $row ) ? (string) ( $row['note'] ?? '' ) : '';
			$at   = strpos( $note, ' · ' );
			return false === $at ? '' : substr( $note, $at );
		};
		$mine = $off( $ranked[ $i ] ?? null );
		$out  = array();
		for ( $j = $i + 1; '' !== $mine && isset( $ranked[ $j ] ) && $off( $ranked[ $j ] ) === $mine && count( $out ) < 5; $j++ ) {
			$out[] = (string) $ranked[ $j ]['name'];
		}
		return $out;
	}

	/**
	 * One guess as a list item.
	 *
	 * @param array $row    { name, note }.
	 * @param bool  $win    Whether it is the standing winner.
	 * @param mixed $reason The set-aside reason, or null.
	 * @return string
	 */
	private static function guess_li( array $row, $win, $reason ) {
		$cls  = 'fhe-record__guess' . ( $win ? ' is-winner' : '' ) . ( null !== $reason ? ' is-set-aside' : '' );
		$html = '<li class="' . $cls . '"><span class="fhe-record__name">' . Core\Event_Pages::h( (string) ( $row['name'] ?? '' ) ) . '</span>';
		if ( '' !== (string) ( $row['note'] ?? '' ) ) {
			$html .= ' — <span class="fhe-record__note">' . esc_html( (string) $row['note'] ) . '</span>';
		}
		if ( $win ) {
			$html .= ' <span class="fhe-record__mark">(' . esc_html__( 'winner', 'fishotel-misc-plugin' ) . ')</span>';
		}
		if ( null !== $reason ) {
			$html .= ' <span class="fhe-record__reason">' . esc_html__( 'set aside:', 'fishotel-misc-plugin' ) . ' ' . Core\Event_Pages::h( $reason ) . '</span>';
		}
		return $html . '</li>';
	}

	/**
	 * The true weight, the winner with the guess and the distance, every
	 * counted guess closest first (the winner lit; past 50 the rest in a
	 * <details>), then the lines not counted, the tie rule and the times.
	 * Every text escaped once.
	 *
	 * @param array $c    The contest.
	 * @param array $view View::build().
	 * @return string
	 */
	public function record_html( array $c, array $view ) {
		$r = isset( $view['result'] ) && is_array( $view['result'] ) ? $view['result'] : null;
		if ( ! $r ) {
			return '';
		}
		$proof  = is_array( $r['proof'] ?? null ) ? $r['proof'] : array();
		$ranked = array_values( (array) ( $r['ranked'] ?? array() ) );
		$places = self::places( $r );
		$truth  = self::truth_of( $proof );
		$html   = '<div class="fhe-record fhe-record--closest">';
		if ( null !== $truth ) {
			$html .= '<p class="fhe-record__truth">' . esc_html__( 'The true weight:', 'fishotel-misc-plugin' ) . ' <strong>' . esc_html( Reader::mg_text( $truth ) ) . '</strong></p>';
		}
		foreach ( array_keys( $places['standing'] ) as $i ) {
			$html .= '<p class="fhe-record__winner">' . esc_html__( 'Winner:', 'fishotel-misc-plugin' ) . ' <strong>' . Core\Event_Pages::h( (string) $ranked[ $i ]['name'] ) . '</strong>';
			if ( '' !== (string) ( $ranked[ $i ]['note'] ?? '' ) ) {
				$html .= ' — ' . esc_html__( 'guessed', 'fishotel-misc-plugin' ) . ' ' . esc_html( (string) $ranked[ $i ]['note'] );
			}
			$html .= '</p>';
			$tied  = self::tied_after( $ranked, $i );
			if ( $tied ) {
				/* translators: %s: names */
				$html .= '<p class="fhe-record__tie">' . Core\Event_Pages::h( sprintf( _n( '%s was just as close; a tie goes to the earlier post.', '%s were just as close; a tie goes to the earlier post.', count( $tied ), 'fishotel-misc-plugin' ), implode( ', ', $tied ) ) ) . '</p>';
			}
		}
		if ( ! $places['standing'] && ! empty( $r['winners'] ) ) {
			$html .= '<p class="fhe-record__winner">' . esc_html__( 'Winner:', 'fishotel-misc-plugin' ) . ' <strong>' . Core\Event_Pages::h( implode( ', ', (array) $r['winners'] ) ) . '</strong></p>';
		}
		// The label ("Closest guess") is not printed here: the page's heading says it already.
		$total = count( $ranked );
		if ( $total ) {
			/* translators: %s: how many guesses */
			$html .= '<p class="fhe-record__list-title">' . esc_html( sprintf( _n( 'The %s guess', 'All %s guesses, closest first', $total, 'fishotel-misc-plugin' ), number_format( $total ) ) ) . '</p>';
			$html .= '<ol class="fhe-record__guesses">';
			foreach ( $ranked as $i => $row ) {
				if ( self::SHOWN === $i ) {
					$more  = $total - self::SHOWN;
					$html .= '</ol><details class="fhe-record__more"><summary>' . esc_html( sprintf( /* translators: %s: how many */ _n( 'Show the other %s guess', 'Show the other %s guesses', $more, 'fishotel-misc-plugin' ), number_format( $more ) ) ) . '</summary>';
					$html .= '<ol class="fhe-record__guesses" start="' . ( self::SHOWN + 1 ) . '">';
				}
				$html .= self::guess_li( is_array( $row ) ? $row : array(), isset( $places['standing'][ $i ] ), $places['aside'][ $i ] ?? null );
			}
			$html .= '</ol>' . ( $total > self::SHOWN ? '</details>' : '' );
		}
		$not = is_array( $proof['not_counted'] ?? null ) ? $proof['not_counted'] : array();
		if ( $not ) {
			$html .= '<p class="fhe-record__list-title">' . esc_html__( 'Not counted (only each person\'s first guess counts):', 'fishotel-misc-plugin' ) . '</p><ul class="fhe-record__not-counted">';
			foreach ( $not as $l ) {
				if ( ! is_array( $l ) ) {
					continue;
				}
				$bits = array();
				if ( is_int( $l['mg'] ?? null ) ) {
					$bits[] = Reader::mg_text( $l['mg'] );
				}
				if ( '' !== (string) ( $l['why'] ?? '' ) ) {
					$bits[] = (string) $l['why'];
				}
				/* translators: %d: line number */
				$html .= '<li>' . esc_html( sprintf( __( 'Line %d:', 'fishotel-misc-plugin' ), (int) ( $l['line'] ?? 0 ) ) ) . ' <span class="fhe-record__name">' . Core\Event_Pages::h( (string) ( $l['name'] ?? '' ) ) . '</span>' . ( $bits ? ' — ' . esc_html( implode( ', ', $bits ) ) : '' ) . '</li>';
			}
			$html .= '</ul>';
		}
		$small = array();
		if ( is_string( $proof['tie_rule'] ?? null ) && '' !== $proof['tie_rule'] ) {
			$small[] = $proof['tie_rule'];
		}
		$saved = self::shown_utc( $proof['guesses_saved_at'] ?? '' );
		if ( '' !== $saved ) {
			/* translators: %s: a date and time */
			$small[] = sprintf( __( 'The guesses were last saved %s.', 'fishotel-misc-plugin' ), $saved );
		}
		$entered = self::shown_utc( $proof['truth_at'] ?? '' );
		if ( '' !== $entered ) {
			/* translators: %s: a date and time */
			$small[] = sprintf( __( 'The true weight was entered %s.', 'fishotel-misc-plugin' ), $entered );
		}
		if ( $small ) {
			$html .= '<p class="fhe-record__proof">' . esc_html( implode( ' ', $small ) ) . '</p>';
		}
		return $html . '</div>';
	}

	/** @inheritDoc */
	public function label_for( array $record ) {
		return __( 'Closest guess', 'fishotel-misc-plugin' );
	}

	/**
	 * A name for the forum text: square brackets become their full-width
	 * look-alikes, so a pasted name never carries forum code.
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
			'admin' => array( 'js/admin.js' ),
		);
	}

	/**
	 * Opening: title and prize, how to enter, the guess rules, the closing
	 * time, the page link. Result: title and prize, the true weight, the
	 * winner with the guess and the distance, the closest five, the link.
	 *
	 * @param array  $c    The contest.
	 * @param array  $view View::build().
	 * @param array  $urls contest, watch, event, check_page.
	 * @param string $when 'opening' | 'result'.
	 * @return string
	 */
	public function forum_text( array $c, array $view, array $urls, $when ) {
		$vc    = isset( $view['contest'] ) && is_array( $view['contest'] ) ? $view['contest'] : array();
		$title = (string) ( $vc['title'] ?? ( $c['title'] ?? '' ) );
		$prize = (string) ( $vc['prize'] ?? ( $c['prize'] ?? '' ) );
		$lines = array( '' !== $prize ? $title . ' — ' . $prize : $title );
		$r     = isset( $view['result'] ) && is_array( $view['result'] ) ? $view['result'] : null;
		if ( 'result' === $when && $r ) {
			$proof  = is_array( $r['proof'] ?? null ) ? $r['proof'] : array();
			$ranked = array_values( (array) ( $r['ranked'] ?? array() ) );
			$places = self::places( $r );
			$truth  = self::truth_of( $proof );
			$what = trim( (string) ( $c['settings']['what'] ?? '' ) );
			if ( '' !== $what ) {
				$lines[] = __( 'What was guessed:', 'fishotel-misc-plugin' ) . ' ' . self::mid_sentence( $what );
			}
			if ( null !== $truth ) {
				$lines[] = __( 'The true weight:', 'fishotel-misc-plugin' ) . ' ' . Reader::mg_text( $truth );
			}
			foreach ( array_keys( $places['standing'] ) as $i ) {
				$note    = (string) ( $ranked[ $i ]['note'] ?? '' );
				$lines[] = __( 'Winner:', 'fishotel-misc-plugin' ) . ' ' . self::forum_name( $ranked[ $i ]['name'] ) . ( '' !== $note ? ' — ' . __( 'guessed', 'fishotel-misc-plugin' ) . ' ' . $note : '' );
			}
			if ( ! $places['standing'] && ! empty( $r['winners'] ) ) {
				$lines[] = __( 'Winner:', 'fishotel-misc-plugin' ) . ' ' . implode( ', ', array_map( array( __CLASS__, 'forum_name' ), (array) $r['winners'] ) );
			}
			if ( $ranked ) {
				$lines[] = __( 'The closest guesses:', 'fishotel-misc-plugin' );
				foreach ( array_slice( $ranked, 0, 5 ) as $i => $row ) {
					$note    = (string) ( $row['note'] ?? '' );
					$lines[] = ( $i + 1 ) . '. ' . self::forum_name( $row['name'] ?? '' ) . ( '' !== $note ? ' — ' . $note : '' ) . ( isset( $places['aside'][ $i ] ) ? ' (' . __( 'set aside', 'fishotel-misc-plugin' ) . ')' : '' );
				}
			}
		} else {
			$how = (string) ( $vc['how_to_enter'] ?? ( $c['how_to_enter'] ?? '' ) );
			if ( '' !== $how ) {
				$lines[] = $how;
			}
			$lines[] = __( 'Guess in milligrams (mg); grams (g) are fine too, with up to 3 decimals. Only your first guess counts, and a tie goes to the earlier post.', 'fishotel-misc-plugin' );
			if ( '' !== (string) ( $vc['closes'] ?? '' ) ) {
				/* translators: %s: the closing time */
				$lines[] = sprintf( __( 'Closes %s.', 'fishotel-misc-plugin' ), $vc['closes'] );
			}
			if ( '' !== (string) ( $vc['announce'] ?? '' ) ) {
				/* translators: %s: the day, in words */
				$lines[] = sprintf( __( 'The winner is announced %s.', 'fishotel-misc-plugin' ), (string) $vc['announce'] );
			}
		}
		$lines[] = (string) ( $urls['contest'] ?? '' );
		return implode( "\n", array_filter( $lines, 'strlen' ) );
	}
}

return new Kind();
