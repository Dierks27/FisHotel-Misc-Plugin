<?php
/**
 * To do — everything due today as ONE list, by water system: a block per
 * building with fish (the whole shared system) and a block per temporary
 * tank that is set up. A due dose, test or water change is one line for
 * the system and is ticked once; the feeding is one line that opens to
 * the tanks.
 *
 * @package FisHotel\Misc\Sections\Clean_Room
 *
 * @var array  $list         Front_Desk::todo_screen( Todo::build() ).
 * @var string $today        Site date.
 * @var string $tab          'todo'.
 * @var bool   $tables_ok    Whether the tables exist.
 * @var bool   $can_settings Whether the Settings tab is offered.
 * @var object $store        The store (the pull list's pickers).
 * @var array  $settings     Settings.
 * @var string $flash        What a correction just did ('' = nothing).
 * @var array  $said         The answer of the To do tab's own Log reading / Log this dose kept across the reload
 *                           (text, ok, at = the reading row: Admin_Temp::place_key()), also shown at the top by
 *                           tabs.php; empty for any other notice (0.46.38).
 * @var array  $past_due     Past_Due::todo_list(): what is ACTION NEEDED — one entry per building or temporary tank and
 *                           case, its fish groups folded, or one group alone (0.46.45), each linked to its rows on the
 *                           Fish groups tab — and the count of unrecorded Finished QT days (one line).
 * @var array  $missed       Missed::room() (0.46.39): what was missed in quarantine — the red box, when count > 0.
 * @var array[]|null $shelf  Shelf_Book::status() (0.46.40): what is left on the shelf; null while nothing is counted.
 * @var array|null $shelf_panel Shelf_Book::panel(): the panel "On the shelf" at the foot.
 */

defined( 'ABSPATH' ) || exit;

use FisHotel\Misc\Dates;
use FisHotel\Misc\Sections\Clean_Room\Admin_Temp;
use FisHotel\Misc\Sections\Clean_Room\Clean_Room;
use FisHotel\Misc\Sections\Clean_Room\Dose;
use FisHotel\Misc\Sections\Clean_Room\Layout;
use FisHotel\Misc\Sections\Clean_Room\Log_Edit_View;
use FisHotel\Misc\Sections\Clean_Room\Missed;
use FisHotel\Misc\Sections\Clean_Room\Past_Due;
use FisHotel\Misc\Sections\Clean_Room\Shelf;
use FisHotel\Misc\Sections\Clean_Room\Shelf_Book;

$fh_left  = (int) $list['left'];
$fh_total = (int) $list['total'];
// A day with fish to pull: Pull today is the first block of the tab, above everything else (0.46.28.1).
$fh_pull_first = isset( $list['pull'] ) && is_array( $list['pull'] ) && (int) ( $list['pull']['fish'] ?? 0 ) > 0;
// On the shelf (0.46.40): the one reminder line, and how many copper tests are left beside a reading box.
$fh_shelf_line  = ! empty( $shelf ) ? Shelf::line( $shelf ) : null;
$fh_shelf_tests = ! empty( $shelf ) ? Shelf::beside_reading( $shelf ) : null;
?>
<div class="wrap fishotel-misc-wrap fh-cr-wrap">

	<div class="fishotel-misc-header">
		<h1><?php esc_html_e( 'Systems', 'fishotel-misc-plugin' ); ?></h1>
		<span class="version-badge">v<?php echo esc_html( FISHOTEL_MISC_VERSION ); ?></span>
	</div>

	<?php include Clean_Room::path() . 'views/tabs.php'; ?>

	<?php if ( ! $tables_ok ) : ?>
		<div class="fishotel-misc-notice fishotel-misc-notice--error">
			<?php esc_html_e( 'The Systems tables do not exist. Deactivate and reactivate the plugin to create them.', 'fishotel-misc-plugin' ); ?>
		</div>
	<?php endif; ?>

	<?php
	if ( ! empty( $missed['count'] ) || ! empty( $missed['answered'] ) ) {
		include Clean_Room::path() . 'views/missed.php'; // What was missed in quarantine (0.46.39): first, above everything else; its answers of the last days, grey.
	}
	// Fish not checked for missed steps (0.46.39) — quiet, no answer; one line per fish order and reason, the fish behind
	// a line in a closed details (0.46.39.1). Every word escaped in not_checked_html().
	echo isset( $missed ) && is_array( $missed ) ? Missed::not_checked_html( $missed ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

	if ( $fh_pull_first ) :
		?>
		<?php include Clean_Room::path() . 'views/pull-today.php'; // Which tank each fish of today's boxes comes out of — first, on a day with fish to pull. ?>
	<?php endif; ?>

	<div class="fh-cr-todo-top<?php echo ! empty( $list['all_done'] ) ? ' is-done' : ''; ?>">
		<p class="fh-cr-todo-count">
			<?php if ( 0 === $fh_total ) : ?>
				<?php esc_html_e( 'Nothing is due today.', 'fishotel-misc-plugin' ); ?>
			<?php elseif ( 0 === $fh_left ) : ?>
				<?php esc_html_e( 'All done.', 'fishotel-misc-plugin' ); ?>
			<?php else : ?>
				<strong><?php echo esc_html( $fh_left ); ?></strong>
				<?php echo esc_html( _n( 'thing left to do', 'things left to do', $fh_left, 'fishotel-misc-plugin' ) ); ?>
				<span class="fh-cr-muted"><?php echo esc_html( sprintf( /* translators: %d: every line of the list */ __( 'of %d', 'fishotel-misc-plugin' ), $fh_total ) ); ?></span>
			<?php
			endif;
			if ( ! empty( $missed['count'] ) ) :
				?>
				<a class="fh-cr-todo-missed" href="#fh-missed"><?php echo esc_html( '· ' . sprintf( /* translators: %d: missed steps */ _n( '%d missed', '%d missed', (int) $missed['count'], 'fishotel-misc-plugin' ), (int) $missed['count'] ) ); ?></a>
				<?php
			endif;
			?>
		</p>
		<?php foreach ( (array) $list['flags'] as $fh_flag ) : ?>
			<span class="fh-cr-todo-flag<?php echo ( ! empty( $fh_flag['low'] ) || ! empty( $fh_flag['overdue'] ) ) ? ' is-bad' : ''; ?>"><?php echo esc_html( Admin_Temp::flag_text( $fh_flag ) ); ?></span>
		<?php endforeach; ?>
		<span class="fh-cr-todo-top__meta">
			<?php echo esc_html( Dates::us( $today ) ); ?>
			· <a href="<?php echo esc_url( Clean_Room::front_desk_url( 0 ) . '&list=1' ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'On the phone', 'fishotel-misc-plugin' ); ?> &rarr;</a>
		</span>
	</div>
	<p class="fh-cr-status fh-cr-todo-status" aria-live="polite"></p>
	<?php
	if ( null !== $fh_shelf_line ) {
		// One line in all, whatever is low and however many buildings: what to order (red), what is ordered already (quiet).
		echo '<p class="fh-cr-shelf-line">'
			. ( '' !== $fh_shelf_line['red'] ? '<strong class="fh-cr-shelf-line__red">' . esc_html( $fh_shelf_line['red'] ) . '</strong> ' : '' )
			. ( '' !== $fh_shelf_line['quiet'] ? '<span class="fh-cr-shelf-line__quiet">' . esc_html( $fh_shelf_line['quiet'] ) . '</span> ' : '' )
			. '<a href="#' . esc_attr( Shelf_Book::ANCHOR ) . '">' . esc_html__( 'On the shelf', 'fishotel-misc-plugin' ) . " &darr;</a></p>\n";
	}
	?>

	<?php if ( ! empty( $list['fast']['text'] ) ) : // A fish ships today and no tank group answers for it: no clean system is fed. ?>
		<p class="fh-cr-fast fh-cr-fast--all">
			<strong><?php echo esc_html( $list['fast']['text'] ); ?></strong>
			<?php echo esc_html( $list['fast']['hint'] ); ?>
		</p>
	<?php endif; ?>

	<?php $fh_late = isset( $past_due ) && is_array( $past_due ) ? $past_due : array( 'entries' => array(), 'record' => 0, 'suggested' => 0 ); ?>
	<?php if ( ! empty( $fh_late['entries'] ) || (int) $fh_late['record'] > 0 || (int) ( $fh_late['suggested'] ?? 0 ) > 0 ) : // ACTION NEEDED: a planned day customers see has passed — the most overdue first. ?>
		<section class="fh-cr-pastdue-list" aria-labelledby="fh-cr-pastdue-head">
			<h2 id="fh-cr-pastdue-head"><span class="fh-cr-action"><?php echo esc_html( Past_Due::words()['label'] ); ?></span> <?php esc_html_e( 'Past due', 'fishotel-misc-plugin' ); ?></h2>
			<ul>
				<?php foreach ( (array) ( $fh_late['entries'] ?? array() ) as $fh_entry ) : ?>
					<?php if ( 'water' === $fh_entry['type'] ) : // Several groups of one building or temporary tank, late for the same thing: said once, its groups folded (0.46.45). ?>
					<li>
						<a href="<?php echo esc_url( $fh_entry['url'] ); ?>"><strong><?php echo esc_html( $fh_entry['text'] ); ?></strong> &rarr;</a>
						<span class="fh-cr-pastdue fh-cr-pastdue--block"><?php echo esc_html( $fh_entry['detail'] ); ?></span>
						<details class="fh-cr-pastdue-fold">
							<summary><?php echo esc_html( sprintf( /* translators: %d: fish groups (two or more) */ __( 'show the %d fish groups', 'fishotel-misc-plugin' ), count( $fh_entry['groups'] ) ) ); ?></summary>
							<ul>
								<?php foreach ( $fh_entry['groups'] as $fh_group ) : ?>
									<li><a href="<?php echo esc_url( $fh_group['url'] ); ?>"><?php echo esc_html( $fh_group['name'] ); ?><?php echo $fh_group['tank'] > 0 ? ' · ' . esc_html( sprintf( /* translators: %d: tank number */ __( 'tank %d', 'fishotel-misc-plugin' ), (int) $fh_group['tank'] ) ) : ''; ?><?php echo $fh_entry['mixed'] ? ' · ' . esc_html( Dates::us( $fh_group['due'] ) ) : ''; // Not all on one day: each says its own. ?></a></li>
								<?php endforeach; ?>
							</ul>
						</details>
					</li>
						<?php
						continue;
					endif;
					$fh_group = $fh_entry['groups'][0];
					?>
					<li>
						<a href="<?php echo esc_url( $fh_group['url'] ); ?>"><strong><?php echo esc_html( $fh_group['name'] ); ?></strong><?php echo $fh_group['tank'] > 0 ? ' · ' . esc_html( sprintf( /* translators: %d: tank number */ __( 'tank %d', 'fishotel-misc-plugin' ), (int) $fh_group['tank'] ) ) : ''; ?> &rarr;</a>
						<?php foreach ( $fh_group['reasons'] as $fh_reason ) : ?>
							<span class="fh-cr-pastdue fh-cr-pastdue--block"><?php echo esc_html( $fh_reason['text'] ); ?></span>
						<?php endforeach; ?>
					</li>
				<?php endforeach; ?>
				<?php if ( (int) ( $fh_late['suggested'] ?? 0 ) > 0 ) : // Old fish with no Ready to ship day, on no invoice and no order: one line. ?>
					<li>
						<a href="<?php echo esc_url( $fh_late['suggested_url'] ); ?>"><strong><?php echo esc_html( Past_Due::suggested_text( (int) $fh_late['suggested'] ) ); ?></strong> &rarr;</a>
						<span class="fh-cr-pastdue fh-cr-pastdue--block"><?php echo esc_html( Past_Due::suggested_todo() ); ?></span>
					</li>
				<?php endif; ?>
				<?php if ( (int) $fh_late['record'] > 0 ) : // Old fish whose Finished QT day was never written down: one line, so they never flood the list. ?>
					<li>
						<a href="<?php echo esc_url( $fh_late['record_url'] ); ?>"><strong><?php echo esc_html( Past_Due::record_text( (int) $fh_late['record'] ) ); ?></strong> &rarr;</a>
						<span class="fh-cr-pastdue fh-cr-pastdue--block"><?php echo esc_html( Past_Due::record_todo() ); ?></span>
					</li>
				<?php endif; ?>
			</ul>
		</section>
	<?php endif; ?>

	<?php if ( ! $fh_pull_first ) : ?>
		<?php include Clean_Room::path() . 'views/pull-today.php'; // Nothing to pull: "No fish ship today." and the fish not found, where they always were. ?>
	<?php endif; ?>

	<?php include Clean_Room::path() . 'views/holds.php'; // Held by hand: every hold with Release, and the orders that may be one a hold was made for. ?>

	<?php if ( ! $list['blocks'] ) : ?>
		<p class="fh-cr-muted"><?php esc_html_e( 'No quarantine building and no temporary tank has fish in it, so nothing is due.', 'fishotel-misc-plugin' ); ?></p>
	<?php endif; ?>

	<?php foreach ( (array) $list['blocks'] as $fh_block ) : ?>
		<?php
		$fh_temp = 'temp' === $fh_block['type'];
		$fh_meta = array();
		if ( $fh_temp ) {
			$fh_meta[] = $fh_block['kind_label'];
			if ( '' !== $fh_block['purpose'] ) {
				$fh_meta[] = $fh_block['purpose'];
			}
			$fh_meta[] = __( 'its own water', 'fishotel-misc-plugin' ) . ( $fh_block['gallons'] > 0 ? ' · ' . (int) $fh_block['gallons'] . ' gal' : '' );
		} elseif ( $fh_block['gallons'] > 0 ) {
			$fh_meta[] = Layout::system_label( $fh_block['gallons'] );
		}
		$fh_meta[] = $fh_block['schedule'];
		if ( '' !== $fh_block['day_text'] ) {
			$fh_meta[] = $fh_block['day_text'];
		}
		if ( $fh_temp ) {
			/* translators: %d: fish */
			$fh_meta[] = $fh_block['fish'] > 0 ? sprintf( _n( '%d fish', '%d fish', (int) $fh_block['fish'], 'fishotel-misc-plugin' ), (int) $fh_block['fish'] ) : ( ! empty( $fh_block['early'] ) ? __( 'fish not counted yet', 'fishotel-misc-plugin' ) : __( 'no fish in it', 'fishotel-misc-plugin' ) );
		} elseif ( $fh_block['tanks'] > 0 ) {
			/* translators: %d: tanks */
			$fh_meta[] = sprintf( _n( '%d tank with fish', '%d tanks with fish', (int) $fh_block['tanks'], 'fishotel-misc-plugin' ), (int) $fh_block['tanks'] );
		}
		$fh_cu = Admin_Temp::copper_text( (array) $fh_block['copper'] );
		?>
		<section class="fh-cr-todo-block fh-cr-todo-block--<?php echo esc_attr( $fh_block['type'] ); ?><?php echo ( $fh_block['items'] && 0 === (int) $fh_block['left'] ) ? ' is-done' : ''; ?><?php echo ( ! $fh_block['items'] && empty( $fh_block['fast'] ) ) ? ' is-idle' : ''; ?>">
			<header class="fh-cr-todo-block__head">
				<h2>
					<?php if ( $fh_temp ) : ?>
						<span class="fh-cr-temp-mark"><?php esc_html_e( 'Temporary', 'fishotel-misc-plugin' ); ?></span>
					<?php endif; ?>
					<?php echo esc_html( $fh_block['title'] ); ?>
				</h2>
				<span class="fh-cr-building__meta"><?php echo esc_html( implode( ' · ', array_filter( $fh_meta, 'strlen' ) ) ); ?></span>
				<?php if ( '' !== $fh_cu ) : ?>
					<span class="fh-cr-cu fh-cr-cu--<?php echo esc_attr( $fh_block['copper']['state'] ); ?>"><?php echo esc_html( $fh_cu ); ?></span>
				<?php endif; ?>
				<?php if ( $fh_temp ) : ?>
					<a class="fh-cr-tank__link" href="<?php echo esc_url( Clean_Room::front_desk_url( (int) $fh_block['number'] ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Front Desk', 'fishotel-misc-plugin' ); ?> &rarr;</a>
				<?php endif; ?>
			</header>

			<?php if ( ! empty( $fh_block['reading']['show'] ) ) : // A reading of this water, any day — "if I test on an off day" (0.46.38). ?>
				<?php
				$fh_rid  = 'fh-cr-reading-' . ( 'tank' === $fh_block['reading']['scope'] ? 't' . (int) $fh_block['reading']['tank'] : 'b' . (int) $fh_block['reading']['building'] );
				$fh_here = ! empty( $said ) && Admin_Temp::place_key( $fh_block['reading'] ) === $said['at'];
				// 0.46.39.1: open on a day a reading is owed; on every other day folded behind a quiet line (the owner:
				// an open box reads as "it needs a reading"), open on the one load after a reading logged from it.
				$fh_fold = ! Admin_Temp::reading_owed( $fh_block, isset( $missed ) && is_array( $missed ) ? $missed : array() );
				?>
				<?php if ( $fh_fold ) : ?>
				<details class="fh-cr-reading-fold"<?php echo $fh_here ? ' open' : ''; ?>>
					<summary><?php esc_html_e( 'Log a copper reading', 'fishotel-misc-plugin' ); ?></summary>
				<?php endif; ?>
				<form class="fh-cr-reading" data-scope="<?php echo esc_attr( $fh_block['reading']['scope'] ); ?>" data-building="<?php echo esc_attr( (int) $fh_block['reading']['building'] ); ?>" data-tank="<?php echo esc_attr( (int) $fh_block['reading']['tank'] ); ?>" onsubmit="return false;">
					<label for="<?php echo esc_attr( $fh_rid ); ?>"><?php esc_html_e( 'Copper reading:', 'fishotel-misc-plugin' ); ?></label>
					<input type="text" inputmode="decimal" autocomplete="off" size="6" maxlength="8" id="<?php echo esc_attr( $fh_rid ); ?>" class="fh-cr-input fh-cr-reading__value" aria-describedby="<?php echo esc_attr( $fh_rid . '-last' ); ?>">
					<button type="submit" class="button fh-cr-reading__log"><?php esc_html_e( 'Log reading', 'fishotel-misc-plugin' ); ?></button>
					<span class="fh-cr-reading__last" id="<?php echo esc_attr( $fh_rid . '-last' ); ?>"><?php echo esc_html( $fh_block['reading']['last'] ); ?></span>
					<?php if ( null !== $fh_shelf_tests ) : // The tests on the shelf (0.46.40): small and quiet, red at the reminder level. ?>
						<span class="fh-cr-tests-left<?php echo $fh_shelf_tests['red'] ? ' is-red' : ''; ?>"><?php echo esc_html( $fh_shelf_tests['text'] ); ?></span>
					<?php endif; ?>
				</form>
				<?php echo Log_Edit_View::reading( $fh_block ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- "Tested on another day?" (0.46.44), escaped there.
				if ( $fh_fold ) : ?>
					<p class="fh-cr-reading-fold__none"><?php esc_html_e( 'No copper test is due today.', 'fishotel-misc-plugin' ); ?></p>
				</details>
				<?php endif; ?>
				<?php if ( $fh_here ) : // The answer of Log reading / Log this dose, kept across the reload: here too, beside its water (0.46.38). ?>
					<?php $fh_said_ok = ! empty( $said['ok'] ); ?>
					<div class="fishotel-misc-notice fh-cr-flash fh-cr-said-kept fishotel-misc-notice--<?php echo esc_attr( $fh_said_ok ? 'success' : 'warning' ); ?>" role="<?php echo esc_attr( $fh_said_ok ? 'status' : 'alert' ); ?>"><?php echo esc_html( $said['text'] ); ?></div>
				<?php endif; ?>
				<p class="fh-cr-status fh-cr-said" aria-live="polite"></p>
			<?php endif; ?>

			<?php if ( ! empty( $fh_block['fast'] ) ) : // Its fish ship today: the reason it has no Feed. Not a line to tick, not counted. ?>
				<p class="fh-cr-fast"><?php echo esc_html( $fh_block['fast']['text'] ); ?></p>
			<?php endif; ?>

			<?php if ( ! empty( $fh_block['waiting'] ) ) : // QT starts later than the fish arrived (0.46.36): not a thing to do, never ticked, never counted. ?>
				<?php if ( '' !== $fh_block['waiting']['text'] ) : ?>
					<p class="fh-cr-fast fh-cr-qt-waiting">
						<?php echo esc_html( $fh_block['waiting']['text'] ); ?>
						<button type="button" class="button button-small fh-cr-qt-today" data-stays="<?php echo esc_attr( implode( ',', array_map( 'intval', $fh_block['waiting']['stay_ids'] ) ) ); ?>" data-confirm="<?php echo esc_attr( sprintf( /* translators: 1: groups, 2: fish */ _n( 'Start QT today for %1$d group (%2$d fish)? Their schedule counts from today; Received stays as it is.', 'Start QT today for %1$d groups (%2$d fish)? Their schedule counts from today; Received stays as it is.', count( $fh_block['waiting']['stay_ids'] ), 'fishotel-misc-plugin' ), count( $fh_block['waiting']['stay_ids'] ), (int) $fh_block['waiting']['fish'] ) ); ?>"><?php esc_html_e( 'Start QT today', 'fishotel-misc-plugin' ); ?></button>
					</p>
				<?php endif; ?>
				<?php if ( '' !== $fh_block['waiting']['start_text'] ) : ?>
					<p class="fh-cr-fast fh-cr-qt-starts"><?php echo esc_html( $fh_block['waiting']['start_text'] ); ?></p>
				<?php endif; ?>
			<?php endif; ?>

			<?php
			// (0.46.39) Two lines a block may add — and not a byte more when it has neither, so a block reads as before.
			if ( ! empty( $fh_block['held']['text'] ) ) {
				// No copper on their QT start day: fed, nothing else due; answered in the red box.
				echo '<p class="fh-cr-fast fh-cr-qt-held">' . esc_html( $fh_block['held']['text'] ) . ' <a href="#fh-missed">' . esc_html__( 'Answer above', 'fishotel-misc-plugin' ) . " &uarr;</a></p>\n\t\t\t";
			}
			if ( ! empty( $fh_block['moved']['text'] ) ) {
				// A late medication run moved the bath and the move: said as soon as it moves.
				echo '<p class="fh-cr-fast fh-cr-moved">' . esc_html( $fh_block['moved']['text'] ) . "</p>\n\t\t\t";
			}
			foreach ( (array) ( $fh_block['early'] ?? array() ) as $fh_early ) {
				// Fish not checked in yet whose QT runs (0.46.42): one grey line per fish order, never ticked, never counted.
				echo '<p class="fh-cr-fast fh-cr-early">' . esc_html( $fh_early['text'] )
					. ( $fh_early['start'] ? ' <button type="button" class="button button-small fh-cr-qt-today" data-early="' . esc_attr( (int) $fh_early['order_id'] ) . '" data-confirm="' . esc_attr( $fh_early['confirm'] ) . '">' . esc_html__( 'Start QT today', 'fishotel-misc-plugin' ) . '</button>' : '' )
					. "</p>\n\t\t\t";
			}
			if ( ! $fh_block['items'] && empty( $fh_block['fast'] ) ) :
				?>
				<p class="fh-cr-building__empty">
					<?php
					if ( $fh_temp ) {
						esc_html_e( 'Nothing is due on this tank today.', 'fishotel-misc-plugin' );
					} elseif ( ! empty( $fh_block['early'] ) ) {
						esc_html_e( 'Nothing is due in this system today.', 'fishotel-misc-plugin' );
					} else {
						esc_html_e( 'No fish in this system — nothing is due.', 'fishotel-misc-plugin' );
					}
					?>
				</p>
			<?php elseif ( $fh_block['items'] ) : ?>
				<ul class="fh-cr-todo-lines">
					<?php foreach ( $fh_block['items'] as $fh_item ) : ?>
						<?php
						$fh_feed   = 'feed' === $fh_item['scope'];
						$fh_detail = Admin_Temp::line_detail( $fh_item );
						// The answer of Log dose stands on its line (0.46.40): on a done line at full strength.
						$fh_told = ! empty( $said ) && ! $fh_feed && Admin_Temp::place_key( array( 'scope' => 'tank' === $fh_item['scope'] ? 'tank' : 'system', 'building' => $fh_item['building_id'], 'tank' => $fh_item['tank'] ) ) . '|' . $fh_item['key'] === $said['at'];
						?>
						<li class="fh-cr-todo-line<?php echo ! empty( $fh_item['done'] ) ? ' is-done' : ''; ?><?php echo $fh_told ? ' has-said' : ''; ?>">
							<?php if ( ! empty( $fh_item['done'] ) ) : ?>
								<span class="fh-cr-todo-check" aria-label="<?php esc_attr_e( 'done', 'fishotel-misc-plugin' ); ?>">&#10003;</span>
							<?php else : ?>
								<button type="button" class="button fh-cr-todo-tick" data-scope="<?php echo esc_attr( 'tank' === $fh_item['scope'] ? 'tank' : 'system' ); ?>" data-building="<?php echo esc_attr( $fh_item['building_id'] ); ?>" data-tank="<?php echo esc_attr( $fh_item['tank'] ); ?>" data-key="<?php echo esc_attr( $fh_item['key'] ); ?>" data-kind="<?php echo esc_attr( $fh_item['kind'] ); ?>" data-label="<?php echo esc_attr( $fh_item['label'] ); ?>">
									<?php echo esc_html( $fh_feed ? __( 'All fed', 'fishotel-misc-plugin' ) : __( 'Done', 'fishotel-misc-plugin' ) ); ?>
								</button>
							<?php endif; ?>
							<div class="fh-cr-todo-line__body">
								<span class="fh-cr-todo-line__step"><?php echo esc_html( $fh_feed ? Admin_Temp::feed_text( $fh_item ) : $fh_item['label'] ); ?></span>
								<?php if ( '' !== $fh_detail ) : ?>
									<span class="fh-cr-todo-line__dose"><?php echo esc_html( $fh_detail ); ?></span>
								<?php endif; echo Log_Edit_View::done_edit( $fh_item, $fh_block ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- to its row in History (0.46.44), escaped there. ?>
								<?php if ( empty( $fh_item['done'] ) && 'add' === (string) ( $fh_item['level']['state'] ?? '' ) ) : // The Dose sheet's sum for this water, logged as its Save logs it (0.46.38). ?>
									<button type="button" class="button button-small fh-cr-todo-dose" data-scope="<?php echo esc_attr( 'tank' === $fh_item['scope'] ? 'tank' : 'system' ); ?>" data-building="<?php echo esc_attr( $fh_item['building_id'] ); ?>" data-tank="<?php echo esc_attr( $fh_item['tank'] ); ?>" data-key="<?php echo esc_attr( $fh_item['key'] ); ?>" data-label="<?php echo esc_attr( $fh_item['label'] ); ?>" data-seen="<?php echo esc_attr( (string) $fh_item['level']['seen'] ); ?>"<?php foreach ( Admin_Temp::shown_fields( $fh_item['level'] ) as $fh_field => $fh_shown ) : // What the line shows: posted back to be compared, never logged (0.46.38). ?> data-<?php echo esc_attr( str_replace( '_', '-', $fh_field ) ); ?>="<?php echo esc_attr( $fh_shown ); ?>"<?php endforeach; ?> aria-label="<?php echo esc_attr( sprintf( /* translators: 1: amount with unit, 2: the step, 3: the block */ __( 'Log this dose: %1$s for %2$s, %3$s', 'fishotel-misc-plugin' ), Dose::amount_text( (float) $fh_item['level']['amount'], (string) $fh_item['level']['unit'] ), (string) $fh_item['label'], (string) $fh_block['title'] ) ); ?>"><?php esc_html_e( 'Log this dose', 'fishotel-misc-plugin' ); ?></button>
								<?php endif; ?>
								<?php if ( empty( $fh_item['done'] ) && ! empty( $fh_item['amounts'] ) ) : // The amount that goes in (0.46.40): the suggestion in the box, logged as the Dose sheet logs it. ?>
									<?php $fh_aid = 'fh-cr-amount-' . md5( $fh_item['scope'] . '|' . $fh_item['building_id'] . '|' . $fh_item['tank'] . '|' . $fh_item['key'] ); ?>
									<form class="fh-cr-amount" data-scope="<?php echo esc_attr( 'tank' === $fh_item['scope'] ? 'tank' : 'system' ); ?>" data-building="<?php echo esc_attr( $fh_item['building_id'] ); ?>" data-tank="<?php echo esc_attr( $fh_item['tank'] ); ?>" data-key="<?php echo esc_attr( $fh_item['key'] ); ?>" data-label="<?php echo esc_attr( $fh_item['label'] ); ?>" onsubmit="return false;">
										<?php if ( '' !== (string) ( $fh_item['given'] ?? '' ) ) : ?>
											<span class="fh-cr-amount__given"><?php echo esc_html( $fh_item['given'] ); ?></span>
										<?php endif; ?>
										<?php foreach ( $fh_item['amounts'] as $fh_n => $fh_box ) : ?>
											<span class="fh-cr-amount__box">
												<label for="<?php echo esc_attr( $fh_aid . '-' . $fh_n ); ?>"><?php echo esc_html( '' !== $fh_box['name'] ? $fh_box['name'] . ':' : __( 'Amount:', 'fishotel-misc-plugin' ) ); ?></label>
												<input type="text" inputmode="decimal" autocomplete="off" size="6" maxlength="8" id="<?php echo esc_attr( $fh_aid . '-' . $fh_n ); ?>" class="fh-cr-input fh-cr-amount__value" value="<?php echo esc_attr( $fh_box['amount'] ); ?>" data-med="<?php echo esc_attr( $fh_box['med'] ); ?>" data-suggested="<?php echo esc_attr( $fh_box['amount'] ); ?>" data-unit="<?php echo esc_attr( $fh_box['unit'] ); ?>" data-seen="<?php echo esc_attr( $fh_box['seen'] ); ?>">
												<span><?php echo esc_html( $fh_box['unit'] ); ?></span>
											</span>
										<?php endforeach; ?>
										<button type="submit" class="button button-small fh-cr-amount__log" aria-label="<?php echo esc_attr( sprintf( /* translators: 1: the step, 2: the block */ __( 'Log dose: %1$s, %2$s', 'fishotel-misc-plugin' ), (string) $fh_item['label'], (string) $fh_block['title'] ) ); ?>"><?php esc_html_e( 'Log dose', 'fishotel-misc-plugin' ); ?></button>
										<span class="fh-cr-status fh-cr-amount__said" aria-live="polite"></span>
									</form>
								<?php endif; echo Log_Edit_View::another( $fh_block, $fh_item ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- "Done on another day?" (0.46.44), escaped there. ?>
								<?php if ( $fh_told ) : // The answer of Log dose, kept across the reload, on its line. ?>
									<span class="fishotel-misc-notice fh-cr-flash fh-cr-amount__kept fishotel-misc-notice--<?php echo esc_attr( ! empty( $said['ok'] ) ? 'success' : 'warning' ); ?>" role="<?php echo esc_attr( ! empty( $said['ok'] ) ? 'status' : 'alert' ); ?>"><?php echo esc_html( $said['text'] ); ?></span>
								<?php endif; ?>
								<?php if ( '' !== $fh_item['for'] ) : ?>
									<span class="fh-cr-todo-line__for"><?php echo esc_html( sprintf( /* translators: %s: "day 2 group" */ __( 'for the %s', 'fishotel-misc-plugin' ), $fh_item['for'] ) ); ?></span>
								<?php endif; ?>
								<?php if ( '' !== $fh_item['note'] ) : ?>
									<span class="fh-cr-todo-line__note"><?php echo esc_html( $fh_item['note'] ); ?></span>
								<?php endif; ?>
								<?php if ( $fh_feed && $fh_item['tanks'] ) : ?>
									<details class="fh-cr-todo-tanks"<?php echo ( $fh_item['left'] > 0 && $fh_item['left'] < $fh_item['count'] ) ? ' open' : ''; ?>>
										<summary><?php esc_html_e( 'the tanks', 'fishotel-misc-plugin' ); ?></summary>
										<?php foreach ( $fh_item['tanks'] as $fh_fed ) : ?>
											<?php if ( $fh_fed['done'] ) : ?>
												<span class="fh-cr-todo-tank is-done">&#10003; <?php echo esc_html( $fh_fed['number'] ); ?></span>
											<?php else : ?>
												<button type="button" class="button button-small fh-cr-todo-tick fh-cr-todo-tank" data-scope="tank" data-tank="<?php echo esc_attr( $fh_fed['number'] ); ?>" data-key="<?php echo esc_attr( $fh_item['key'] ); ?>" data-kind="feed" data-label="<?php echo esc_attr( $fh_item['label'] ); ?>"><?php echo esc_html( $fh_fed['number'] ); ?></button>
											<?php endif; ?>
										<?php endforeach; ?>
									</details>
								<?php endif; ?>
							</div>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php endif; echo Log_Edit_View::answer( $fh_block, $said ?? array() ) . Log_Edit_View::foot( $fh_block, (array) ( $list['late_meds'] ?? array() ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- an earlier day, and today's entries (0.46.44), escaped there. ?>
		</section>
	<?php endforeach; ?>

	<?php
	if ( ! empty( $shelf_panel ) ) {
		include Clean_Room::path() . 'views/shelf.php'; // On the shelf (0.46.40): copper tests and medications, counted here.
	}
	?>

	<p class="fh-cr-footnote">
		<?php esc_html_e( 'A building is one water: a dose, a test or a water change is listed once for the whole system and ticked once — here, on any of its tanks\' own screens, by a dose logged on the Front Desk or by a copper reading taken on any tank of that building; every tank then shows it done. The feeding is per tank: one line per building that opens to the tanks. A temporary tank is its own water, runs its own schedule and counts its days from its own treatment start.', 'fishotel-misc-plugin' ); ?>
		<?php esc_html_e( 'A Clean Room system is not fed on the day its fish ship: Feed is left off and the reason stands in its place (Settings → Numbers switches this off).', 'fishotel-misc-plugin' ); ?>
	</p>
</div>
