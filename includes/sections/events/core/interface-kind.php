<?php
/**
 * CONTEST KIND — how the winner of a contest is picked. One folder per
 * kind: kinds/<id>/kind.php, namespace FisHotel\Misc\Sections\Events\Kinds\<Ns>
 * (<Ns> = the dash parts of <id> with a capital first letter, joined by
 * "_"), class Kind extends Core\Kind_Base, and the file ends with
 * `return new Kind();`. The registry finds it by its folder; there is no
 * list to edit (ARCHITECTURE §3).
 *
 * A kind never writes an option itself: act() answers an Act_Result array
 * and core writes it (Contest_Store::run_act()).
 *
 * Act_Result (array; a missing key means null / ''):
 *   error         '' or the sentence the owner sees (nothing is written)
 *   notice        '' or a sentence shown after the write
 *   input         null | the contest's new input row      (core: swap)
 *   commit        null | the drawing's commit             (core: insert_once)
 *   record        null | the record (Record::make())      (core: insert_once)
 *   record_update null | the record after Record::set_aside() (core: swap, only when Record::only_adds())
 *
 * @package FisHotel\Misc\Sections\Events
 */

namespace FisHotel\Misc\Sections\Events\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Interface Kind
 */
interface Kind {

	/**
	 * The folder name.
	 *
	 * @return string
	 */
	public function id();

	/**
	 * The screen's words ("Closest guess").
	 *
	 * @return string
	 */
	public function label();

	/**
	 * What a reveal gets: 'names' | 'guesses' | 'scores'.
	 *
	 * @return string
	 */
	public function shows();

	/**
	 * Called once on init for every kind found (hooks of its own).
	 */
	public function boot();

	/**
	 * The owner's fields: name => [ 'label', 'type' => text|number|select|radio|
	 * textarea|date|datetime-local|checkbox|url|hidden, 'help', 'options' => [ value => label ],
	 * 'default', 'hidden_until' => '<link text>', 'maxlength' => n (text / url) ].
	 * Names: ^[a-z][a-z0-9_]*$, never todo / event / contest / do / payload /
	 * seen / _wpnonce / action (the screen posts those itself). 'hidden' is a field the kind's admin script fills, never shown.
	 *
	 * @return array
	 */
	public function fields();

	/**
	 * Clean posted settings.
	 *
	 * @param array $posted The posted fields (unslashed).
	 * @param array $old    The stored settings.
	 * @param bool  $locked Whether a result has started (Contest_Store::locked()).
	 * @return array{settings: array, errors: string[]}
	 */
	public function clean( array $posted, array $old, $locked );

	/**
	 * Help above the pasted list ('' when the kind takes none).
	 *
	 * @return string
	 */
	public function entries_help();

	/**
	 * How a pasted list reads.
	 *
	 * @param string $text     The list.
	 * @param array  $settings The contest's settings.
	 * @return array{rows: array, problems: string[]} rows: [ line, raw, name, value, note, counts ].
	 */
	public function read_entries( $text, array $settings );

	/**
	 * An extra lock reason, or ''.
	 *
	 * @param array $state Contest_Store::state().
	 * @return string
	 */
	public function is_locked( array $state );

	/**
	 * The buttons the owner may press now.
	 *
	 * @param array $c     The contest.
	 * @param array $state Contest_Store::state().
	 * @param Ctx   $ctx   Now, who, rng, source.
	 * @return array[] [ 'do', 'label', 'fields' => [ name => field, as fields() ], 'confirm' => sentence, 'primary' => bool ].
	 *                 Never a field named payload: every act form posts core's one JSON
	 *                 field `payload` itself (the kind's admin script fills it).
	 */
	public function actions( array $c, array $state, Ctx $ctx );

	/**
	 * Do one action (core calls it inside the contest's lock).
	 *
	 * @param string $do    The action.
	 * @param array  $c     The contest.
	 * @param array  $state Contest_Store::state(), read inside the lock.
	 * @param array  $input The posted fields (unslashed).
	 * @param Ctx    $ctx   Now, who, rng, source ('screen' when the owner pressed; 'core'
	 *                      when the site runs it itself: refuse a site-only action otherwise).
	 * @return array Act_Result.
	 */
	public function act( $do, array $c, array $state, array $input, Ctx $ctx );

	/**
	 * Plain sentences for the public page. Never a seed or a truth before the record.
	 *
	 * @param array  $c     The contest.
	 * @param array  $state Contest_Store::state().
	 * @param string $phase The phase.
	 * @return string[]
	 */
	public function facts( array $c, array $state, $phase );

	/**
	 * Escaped HTML under the reveal.
	 *
	 * @param array $c    The contest.
	 * @param array $view View::build().
	 * @return string
	 */
	public function record_html( array $c, array $view );

	/**
	 * Only PUBLIC_PROOF_KEYS of a record's proof.
	 *
	 * @param array $proof The proof.
	 * @return array
	 */
	public function public_proof( array $proof );

	/**
	 * The honest one-line label of a record.
	 *
	 * @param array $record The record.
	 * @return string
	 */
	public function label_for( array $record );

	/**
	 * Whether Pick another winner types a new name (by hand) rather than
	 * taking the next ranked row.
	 *
	 * @return bool
	 */
	public function ranked_grows();

	/**
	 * Plain text for the forum.
	 *
	 * @param array  $c    The contest.
	 * @param array  $view View::build().
	 * @param array  $urls contest, watch, event, check_page.
	 * @param string $when 'opening' | 'result'.
	 * @return string
	 */
	public function forum_text( array $c, array $view, array $urls, $when );

	/**
	 * Scripts: [ 'admin' => [ 'js/admin.js' ], 'public' => [ 'js/public.js' ], 'deps' => [ handle, … ] ].
	 *
	 * @return array
	 */
	public function assets();
}
