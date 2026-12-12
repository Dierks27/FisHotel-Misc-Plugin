<?php
/**
 * The fixture kind: a small kind that exists only for the tests. It takes
 * a pasted list (one name per line), can start (a commit with a seed that
 * must never show before the record), records the first name (or a typed
 * one), and picks another by position. A few test-only actions prove how
 * core writes: all_at_once (commit, record and input in one answer),
 * error_only, record_empty, bad_update, record_as (a record naming
 * another contest / kind) and core_only (refused unless core runs it,
 * Ctx::$source 'core'). A test may set $GLOBALS['fhe_fixture_during_act']
 * to a callable run at the start of act() (another writer, a throw).
 *
 * It is found only when a test adds tests/fixtures/ to the module search
 * (filter fishotel_events_module_dirs); the site never sees it.
 *
 * @package FisHotel\Misc\Sections\Events
 */

namespace FisHotel\Misc\Sections\Events\Kinds\Fixture;

use FisHotel\Misc\Sections\Events\Core;
use FisHotel\Misc\Sections\Events\Core\Clock;
use FisHotel\Misc\Sections\Events\Core\Record;

defined( 'ABSPATH' ) || exit;

/**
 * Class Kind
 */
class Kind extends Core\Kind_Base {

	const PUBLIC_PROOF_KEYS = array( 'method', 'how' );

	/** @inheritDoc */
	public function id() {
		return 'fixture';
	}

	/** @inheritDoc */
	public function label() {
		return 'Test kind (fixture)';
	}

	/** @inheritDoc */
	public function shows() {
		return 'names';
	}

	/** @inheritDoc */
	public function boot() {
		$GLOBALS['fhe_fixture_boots'] = ( isset( $GLOBALS['fhe_fixture_boots'] ) ? (int) $GLOBALS['fhe_fixture_boots'] : 0 ) + 1;
	}

	/** @inheritDoc */
	public function fields() {
		return array(
			'how'   => array(
				'label' => 'How it is picked',
				'type'  => 'text',
				'help'  => 'One line.',
			),
			'pick'  => array(
				'label'   => 'Which one',
				'type'    => 'select',
				'options' => array(
					'first' => 'The first name',
					'typed' => 'A typed name',
				),
				'default' => 'first',
			),
			'notes' => array(
				'label'        => 'Notes',
				'type'         => 'textarea',
				'hidden_until' => 'Show the notes',
			),
		);
	}

	/** @inheritDoc */
	public function clean( array $posted, array $old, $locked ) {
		$errors = array();
		$how    = isset( $posted['how'] ) ? trim( (string) $posted['how'] ) : (string) ( $old['how'] ?? '' );
		$pick   = isset( $posted['pick'] ) ? (string) $posted['pick'] : (string) ( $old['pick'] ?? 'first' );
		if ( ! in_array( $pick, array( 'first', 'typed' ), true ) ) {
			$errors[] = 'Choose which one.';
			$pick     = 'first';
		}
		if ( $locked && ( $old['pick'] ?? 'first' ) !== $pick ) {
			$errors[] = 'Which one can no longer change.';
			$pick     = (string) ( $old['pick'] ?? 'first' );
		}
		return array(
			'settings' => array(
				'how'  => substr( $how, 0, 80 ),
				'pick' => $pick,
			),
			'errors'   => $errors,
		);
	}

	/** @inheritDoc */
	public function entries_help() {
		return 'One name per line.';
	}

	/** @inheritDoc */
	public function read_entries( $text, array $settings ) {
		$rows = array();
		foreach ( preg_split( '/\r\n|\r|\n/', (string) $text ) as $i => $line ) {
			if ( '' === trim( $line ) ) {
				continue;
			}
			$rows[] = array(
				'line'   => $i + 1,
				'raw'    => $line,
				'name'   => trim( $line ),
				'value'  => '',
				'note'   => '',
				'counts' => true,
			);
		}
		return array(
			'rows'     => $rows,
			'problems' => array(),
		);
	}

	/** @inheritDoc */
	public function is_locked( array $state ) {
		return empty( $state['input']['data']['lock'] ) ? '' : 'Locked by the fixture.';
	}

	/** @inheritDoc */
	public function actions( array $c, array $state, Core\Ctx $ctx ) {
		$phase = (string) ( $state['phase'] ?? '' );
		$out   = array();
		if ( in_array( $phase, array( 'upcoming', 'open', 'closed' ), true ) && empty( $state['commit'] ) ) {
			$out[] = array(
				'do'     => 'save_entries',
				'label'  => 'Save the list',
				'fields' => array(
					'entries'       => array(
						'label' => 'The list',
						'type'  => 'textarea',
					),
					'browser_check' => array(
						'label' => 'Filled by the page',
						'type'  => 'hidden',
					),
				),
			);
		}
		if ( 'closed' === $phase ) {
			$out[] = array(
				'do'      => 'record',
				'label'   => 'Record the winner',
				'confirm' => 'Record the winner? A recorded result is kept for good.',
				'primary' => true,
			);
		}
		if ( 'decided' === $phase ) {
			$out[] = array(
				'do'     => 'pick_another',
				'label'  => 'Pick another winner',
				'fields' => array(
					'reason' => array(
						'label' => 'Why',
						'type'  => 'text',
					),
				),
			);
		}
		return $out;
	}

	/** @inheritDoc */
	public function act( $do, array $c, array $state, array $input, Core\Ctx $ctx ) {
		$GLOBALS['fhe_fixture_seen_phase'] = $state['phase'];
		if ( isset( $GLOBALS['fhe_fixture_during_act'] ) && is_callable( $GLOBALS['fhe_fixture_during_act'] ) ) {
			call_user_func( $GLOBALS['fhe_fixture_during_act'], $do, $c, $ctx );
		}
		$at                                = Clock::utc( $ctx->now );
		$in                                = (array) $state['input'];
		$names                             = array_values( array_filter( array_map( 'trim', preg_split( '/\r\n|\r|\n/', (string) ( $in['entries_text'] ?? '' ) ) ), 'strlen' ) );
		$proof                             = array(
			'method' => 'fixture',
			'how'    => (string) ( $c['settings']['how'] ?? '' ),
			'who'    => $ctx->who,
			'secret' => 'FIXTURE-SEED-private',
		);
		$record                            = function ( array $ranked ) use ( $c, $proof, $at, $ctx ) {
			return Record::make( $c['id'], 'fixture', $ranked, $proof, array( 'people' => count( $ranked ), 'entries' => count( $ranked ) ), $at, $ctx->who );
		};
		switch ( $do ) {
			case 'save_entries':
				$in['entries_text']     = str_replace( array( "\r\n", "\r" ), "\n", (string) ( $input['entries'] ?? '' ) );
				$in['entries_saved_at'] = $at;
				$in['entries_by']       = $ctx->who;
				return array( 'input' => $in );
			case 'start':
				return array(
					'commit' => array(
						'seed'         => 'FIXTURE-SEED-' . $c['id'],
						'entries_text' => (string) ( $in['entries_text'] ?? '' ),
						'started_at'   => $at,
						'who'          => $ctx->who,
					),
				);
			case 'record':
				$ranked = isset( $input['winner'] ) ? array( (string) $input['winner'] ) : $names;
				return array(
					'record' => $record( $ranked ),
					'notice' => 'Recorded.',
				);
			case 'all_at_once':
				$in['note'] = 'written last';
				return array(
					'commit' => array(
						'seed'       => 'FIXTURE-SEED-' . $c['id'],
						'started_at' => $at,
						'who'        => $ctx->who,
					),
					'record' => $record( $names ),
					'input'  => $in,
					'notice' => 'Recorded.',
				);
			case 'error_only':
				return array(
					'error' => 'The fixture says no.',
					'input' => array( 'never' => 'written' ),
				);
			case 'record_empty':
				return array( 'record' => $record( array() ) );
			case 'record_as':
				$r            = $record( $names ? $names : array( 'GobyGal' ) );
				$r['contest'] = (string) ( $input['cid'] ?? $r['contest'] );
				$r['kind']    = (string) ( $input['kid'] ?? $r['kind'] );
				return array( 'record' => $r );
			case 'core_only':
				if ( 'core' !== $ctx->source ) {
					return array( 'error' => 'Only the site does that by itself.' );
				}
				$in['core_ran'] = $at;
				return array( 'input' => $in );
			case 'bad_update':
				$r                      = (array) $state['record'];
				$r['ranked'][0]['name'] = 'Someone else';
				return array( 'record_update' => $r );
			case 'pick_another':
				if ( empty( $state['record'] ) ) {
					return array( 'error' => 'There is no result yet.' );
				}
				$r = Record::set_aside( $state['record'], (string) ( $input['reason'] ?? '' ), $at, $ctx->who );
				if ( '' !== $r['error'] ) {
					return array( 'error' => $r['error'] );
				}
				return array( 'record_update' => $r['record'] );
		}
		return array( 'error' => 'The fixture does not know that.' );
	}

	/** @inheritDoc */
	public function facts( array $c, array $state, $phase ) {
		$out = array( (string) $c['how_to_enter'] );
		if ( ! empty( $state['input']['data']['leak'] ) && ! empty( $state['commit']['seed'] ) ) {
			// A mistake on purpose: core must still keep the seed out of the view.
			$out[] = 'Seed: ' . $state['commit']['seed'];
		}
		return $out;
	}

	/** @inheritDoc */
	public function label_for( array $record ) {
		return 'Picked by the fixture kind.';
	}
}

return new Kind();
