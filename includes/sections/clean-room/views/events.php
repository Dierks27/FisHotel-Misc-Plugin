<?php
/**
 * Events tab — the latest stay events and tank log entries.
 *
 * @package FisHotel\Misc\Sections\Clean_Room
 *
 * @var array[] $events       Latest events.
 * @var array   $log          Log_Edit::history(): one page of the tank log, what was changed on it, one entry open (0.46.44).
 * @var int[]   $undone       Ids of the listed events that a listed undo already reversed.
 * @var int[]   $later        Ids of the listed QT start entries a later one replaced (no Undo).
 * @var bool    $tables_ok    Whether the tables exist.
 * @var bool    $can_settings Whether the Settings tab is offered.
 */

defined( 'ABSPATH' ) || exit;

use FisHotel\Misc\Sections\Clean_Room\Admin;
use FisHotel\Misc\Sections\Clean_Room\Admin_Reserve;
use FisHotel\Misc\Sections\Clean_Room\Clean_Room;
use FisHotel\Misc\Sections\Clean_Room\Log_Edit;
use FisHotel\Misc\Sections\Clean_Room\Replay;
use FisHotel\Misc\Sections\Clean_Room\Tie;
use FisHotel\Misc\Sections\Clean_Room\Reserve;

$tab = 'events';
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

	<div class="fh-cr-columns fh-cr-columns--events">
		<div>
			<h2 class="fh-cr-h2"><?php echo esc_html( sprintf( /* translators: %d: count */ __( 'Fish group history (latest %d)', 'fishotel-misc-plugin' ), Admin::EVENTS_LIMIT ) ); ?></h2>
			<?php if ( ! $events ) : ?>
				<div class="fishotel-misc-empty"><span class="dashicons dashicons-location-alt"></span><p><?php esc_html_e( 'Nothing recorded yet.', 'fishotel-misc-plugin' ); ?></p></div>
			<?php else : ?>
				<table class="widefat striped fh-cr-table">
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'When (site time)', 'fishotel-misc-plugin' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Species', 'fishotel-misc-plugin' ); ?></th>
							<th scope="col"><?php esc_html_e( 'What', 'fishotel-misc-plugin' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Who', 'fishotel-misc-plugin' ); ?></th>
							<th scope="col"></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $events as $fh_event ) : ?>
							<?php $fh_can_undo = ( ! Replay::is_reversal( $fh_event ) && ! in_array( (int) $fh_event['id'], $undone, true ) && ! in_array( (int) $fh_event['id'], isset( $later ) ? (array) $later : array(), true ) && null !== Replay::compensating( $fh_event ) ) || Tie::history_can_undo( $fh_event, $undone ); // A tie to a fish order has its own Undo (Tie::undo()). ?>
							<tr data-stay="<?php echo esc_attr( $fh_event['stay_id'] ); ?>" data-event="<?php echo esc_attr( $fh_event['id'] ); ?>">
								<td class="fh-cr-when"><?php echo esc_html( Admin::site_time( $fh_event['event_at'] ) ); ?></td>
								<td><?php echo esc_html( $fh_event['species'] ); ?> <span class="fh-cr-sub">#<?php echo esc_html( $fh_event['stay_id'] ); ?></span></td>
								<td><?php $fh_chip = Reserve::type_label( $fh_event ); // "Shipped" / "Back in the tank" for a fish its order took out. ?><span class="fh-cr-type fh-cr-type--<?php echo esc_attr( $fh_event['type'] ); ?>"><?php echo esc_html( Admin::event_tag( $fh_event ) ); // A word (Received, Moved, Finished QT …), never the stored type. ?></span> <?php echo esc_html( '' !== $fh_chip ? Reserve::event_detail( $fh_event ) : Admin::event_text( $fh_event ) ); ?><?php $fh_shipped = Reserve::parse_note( $fh_event['note'] ); ?><?php if ( 'sold' === $fh_event['type'] && $fh_shipped && class_exists( Admin_Reserve::class ) ) : ?> <a href="<?php echo esc_url( Admin_Reserve::order_url( $fh_shipped['order_id'] ) ); ?>"><?php esc_html_e( 'order', 'fishotel-misc-plugin' ); ?> &rarr;</a><?php endif; ?></td>
								<td><?php echo esc_html( '' !== $fh_event['actor_name'] ? $fh_event['actor_name'] : '—' ); ?> <span class="fh-cr-sub"><?php echo esc_html( Admin::event_source_label( (string) $fh_event['source'] ) ); // "by hand", "from a fish order", "on the phone" … ?></span></td>
								<td class="fh-cr-row__actions">
									<?php if ( $fh_can_undo ) : ?>
										<button type="button" class="button button-small fh-cr-undo"<?php echo Tie::is_note( $fh_event['note'] ?? '' ) ? ' data-confirm="tie"' : ''; // A tie asks its own question (tieUndoHistory). ?>><?php esc_html_e( 'Undo', 'fishotel-misc-plugin' ); ?></button>
									<?php elseif ( in_array( (int) $fh_event['id'], $undone, true ) ) : ?>
										<span class="fh-cr-sub"><?php esc_html_e( 'undone', 'fishotel-misc-plugin' ); ?></span>
									<?php endif; ?>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		</div>

		<div id="fh-cr-log">
			<h2 class="fh-cr-h2"><?php echo esc_html( $log['heading'] ); ?></h2>
			<?php if ( ! empty( $log['said'] ) ) : // The answer of a change, here too: the page opens at the log, below its top. ?>
				<div class="fishotel-misc-notice fh-cr-flash fishotel-misc-notice--<?php echo esc_attr( $log['said']['ok'] ? 'success' : 'warning' ); ?>" role="status"><?php echo esc_html( $log['said']['text'] ); ?></div>
			<?php endif; ?>
			<p class="fh-cr-status fh-cr-log-status" aria-live="polite"></p>
			<?php include Clean_Room::path() . 'views/log-entry.php'; // One entry open to be changed or removed (0.46.44). ?>
			<form class="fh-cr-log-pick" method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>#fh-cr-log">
				<input type="hidden" name="page" value="<?php echo esc_attr( Clean_Room::MENU_SLUG ); ?>">
				<input type="hidden" name="tab" value="events">
				<label><?php esc_html_e( 'Water', 'fishotel-misc-plugin' ); ?>
					<select name="water" class="fh-cr-input">
						<option value=""><?php esc_html_e( 'All', 'fishotel-misc-plugin' ); ?></option>
						<?php foreach ( $log['waters'] as $fh_water => $fh_name ) : ?>
							<option value="<?php echo esc_attr( $fh_water ); ?>"<?php echo $fh_water === $log['asked']['water'] ? ' selected' : ''; ?>><?php echo esc_html( $fh_name ); ?></option>
						<?php endforeach; ?>
					</select></label>
				<label><?php esc_html_e( 'Show', 'fishotel-misc-plugin' ); ?>
					<select name="show" class="fh-cr-input">
						<option value=""><?php esc_html_e( 'Everything', 'fishotel-misc-plugin' ); ?></option>
						<option value="treat"<?php echo 'treat' === $log['asked']['show'] ? ' selected' : ''; ?>><?php esc_html_e( 'Doses, readings, tests and water changes', 'fishotel-misc-plugin' ); ?></option>
					</select></label>
				<button type="submit" class="button"><?php esc_html_e( 'Show', 'fishotel-misc-plugin' ); ?></button>
			</form>
			<?php if ( ! $log['rows'] ) : ?>
				<div class="fishotel-misc-empty"><span class="dashicons dashicons-clipboard"></span><p><?php echo esc_html( '' !== $log['asked']['water'] || '' !== $log['asked']['show'] || $log['asked']['lp'] > 1 ? __( 'Nothing here.', 'fishotel-misc-plugin' ) : __( 'No copper readings or tick-offs yet.', 'fishotel-misc-plugin' ) ); ?></p></div>
			<?php else : ?>
				<table class="widefat striped fh-cr-table fh-cr-log">
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'When (site time)', 'fishotel-misc-plugin' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Tank', 'fishotel-misc-plugin' ); ?></th>
							<th scope="col"><?php esc_html_e( 'What', 'fishotel-misc-plugin' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Who', 'fishotel-misc-plugin' ); ?></th>
							<th scope="col"></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $log['rows'] as $fh_log ) : ?>
							<?php $fh_kind = Log_Edit::kind_of( $fh_log ); ?>
							<tr>
								<td class="fh-cr-when"><?php echo esc_html( Admin::site_time( $fh_log['logged_at'] ) ); ?></td>
								<td><?php echo esc_html( $fh_log['tank_number'] ? $fh_log['tank_number'] : ( ! empty( $fh_log['building_number'] ) ? sprintf( /* translators: %d: building number */ __( 'Building %d', 'fishotel-misc-plugin' ), (int) $fh_log['building_number'] ) : '—' ) ); ?></td>
								<td><?php echo 'removed' === $fh_kind ? '<s>' . esc_html( Log_Edit::removed_text( $fh_log ) ) . '</s>' : esc_html( Admin::log_text( $fh_log ) ); ?>
									<?php foreach ( (array) ( $log['lines'][ (int) $fh_log['id'] ] ?? array() ) as $fh_line ) : ?>
										<span class="fh-cr-sub fh-cr-log__was"><?php echo esc_html( $fh_line ); ?></span>
									<?php endforeach; ?>
								</td>
								<td><?php echo esc_html( '' !== $fh_log['actor_name'] ? $fh_log['actor_name'] : '—' ); ?> <span class="fh-cr-sub"><?php echo esc_html( Admin::event_source_label( (string) $fh_log['source'] ) ); ?></span></td>
								<td class="fh-cr-row__actions">
									<?php if ( 'removed' === $fh_kind ) : ?>
										<button type="button" class="button-link fh-cr-log-back" data-id="<?php echo esc_attr( $fh_log['id'] ); ?>" data-sig="<?php echo esc_attr( Log_Edit::sig( $fh_log ) ); ?>"<?php foreach ( $log['args'] as $fh_arg => $fh_val ) : ?> data-<?php echo esc_attr( $fh_arg ); ?>="<?php echo esc_attr( $fh_val ); ?>"<?php endforeach; ?>><?php esc_html_e( 'Put back', 'fishotel-misc-plugin' ); ?></button>
									<?php elseif ( 'answer' === $fh_kind || 'early' === $fh_kind ) : ?>
										<span class="fh-cr-sub"><?php echo esc_html( Log_Edit::why_short( $fh_log, $today ) ); ?></span>
									<?php else : ?>
										<a class="fh-cr-log-edit" href="<?php echo esc_url( Log_Edit::history_url( $log['args'] + array( 'edit' => (string) $fh_log['id'] ) ) ); ?>"><?php esc_html_e( 'Edit', 'fishotel-misc-plugin' ); ?></a> ·
										<a class="fh-cr-log-edit" href="<?php echo esc_url( Log_Edit::history_url( $log['args'] + array( 'remove' => (string) $fh_log['id'] ) ) ); ?>"><?php esc_html_e( 'Remove', 'fishotel-misc-plugin' ); ?></a>
									<?php endif; ?>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
			<?php if ( '' !== $log['newer'] || '' !== $log['older'] ) : ?>
				<p class="fh-cr-log-pages">
					<?php if ( '' !== $log['newer'] ) : ?>
						<a href="<?php echo esc_url( $log['newer'] ); ?>">&larr; <?php esc_html_e( 'Newer', 'fishotel-misc-plugin' ); ?></a>
					<?php endif; ?>
					<?php if ( '' !== $log['older'] ) : ?>
						<a href="<?php echo esc_url( $log['older'] ); ?>"><?php esc_html_e( 'Older', 'fishotel-misc-plugin' ); ?> &rarr;</a>
					<?php endif; ?>
				</p>
			<?php endif; ?>
		</div>
	</div>

	<p class="fh-cr-footnote">
		<?php esc_html_e( 'Nothing is lost: an entry of the tank log can be changed, removed and put back, and what it was, who changed it and when stays beside it. An entry of the fish groups is never edited: Undo adds a new entry that reverses the first one (marked "undo"), and the same entry cannot be undone twice. Removing a dose here does not take it out of the water: remove only what never happened. An entry on a building ("whole system") counts for every tank of that building. Times are stored in UTC and shown in site time.', 'fishotel-misc-plugin' ); ?>
	</p>
</div>
