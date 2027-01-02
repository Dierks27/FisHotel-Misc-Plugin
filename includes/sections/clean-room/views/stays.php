<?php
/**
 * Stays tab — every open stay, closed ones with a toggle, CSV export,
 * and the per-row edits (counts stay editable at any time). A stay whose
 * fish still has to be identified is marked and has its own filter;
 * "Identify…" / "Correct fish…" opens the panel of views/identify-panel.php
 * under the row. A Board card links here filtered to its tank (and to
 * its groups without a sale date), and to one group's row by its id.
 *
 * @package FisHotel\Misc\Sections\Clean_Room
 *
 * @var array[] $stays        Open stays (each with reserved / reserved_orders / reserved_holds: fish held for open orders and by hand).
 * @var bool    $show_closed  Whether closed stays are listed.
 * @var array[] $closed_stays Closed stays (when shown).
 * @var array   $product_states Stay id => unknown|linked|none (Admin_No_Product::stay_states()).
 * @var array   $line_groups  Order line id => its groups (Store::line_groups(): Identify::stay_others() for a split group's Sci name box, 0.46.38.1).
 * @var array   $filters      area, species, ready, needs_id, no_sale, tank (what a Board card links with), building_id
 *                             (?building=: a building's past-due line), past_due ('all' / 'record' / 'suggested' / one case / '').
 * @var string  $building_name What the building of building_id is called ('' = none, or not known).
 *
 * A group past due (Past_Due: a planned day its customers see has passed) has its row marked in dark red, the
 * ACTION NEEDED tag beside its badge and one red line per day with what to do. A Ready to ship day earlier than
 * the customers' 28 days is the owner's choice: a grey note under that day (Past_Due::notes()), nothing red.
 *
 * Bulk edit: each open group's row has a tick box; the bar above the table ("Tick all shown", a native date
 * input, Set) sets that Ready to ship day on every ticked group at once (Admin::stays_ready(): for each group
 * exactly what Ready to ship… does, with its own History entry and Undo), and says in one message how many were
 * set and why any was not.
 *
 * An open group is one <tbody> of its own: its columns, then a line with all its buttons (so none of them is ever
 * behind a sideways scroll, 0.46.46), then the row Edit opens. The buttons find their group by data-stay / data-live
 * on THEIR row. A closed group is one row, without buttons.
 * @var array[] $sizes        The standard sizes (slug, label).
 * @var array[] $fish_tanks   The tanks "Add fish already here" offers (Admin::existing_tanks()).
 * @var array   $picks        suppliers, origins the fish orders already name.
 * @var string  $csv_url      Nonced CSV URL.
 * @var array   $settings     Settings.
 * @var string  $today        Site date.
 * @var bool    $tables_ok    Whether the tables exist.
 * @var bool    $can_settings Whether the Settings tab is offered.
 * @var array[] $stock_notes  Reserve::stock_warnings() of the open stays' products.
 */

defined( 'ABSPATH' ) || exit;

use FisHotel\Misc\Dates;
use FisHotel\Misc\Sections\Clean_Room\Admin;
use FisHotel\Misc\Sections\Clean_Room\Admin_No_Product;
use FisHotel\Misc\Sections\Clean_Room\No_Product;
use FisHotel\Misc\Sections\Clean_Room\Admin_Workbook;
use FisHotel\Misc\Sections\Clean_Room\Clean_Room;
use FisHotel\Misc\Sections\Clean_Room\Costing;
use FisHotel\Misc\Sections\Clean_Room\Identify;
use FisHotel\Misc\Sections\Clean_Room\Layout;
use FisHotel\Misc\Sections\Clean_Room\Past_Due;
use FisHotel\Misc\Sections\Clean_Room\Qt_Start;
use FisHotel\Misc\Sections\Clean_Room\Replay;
use FisHotel\Misc\Sections\Clean_Room\Reserve;
use FisHotel\Misc\Sections\Clean_Room\Sizes;

$tab = 'stays';

/**
 * One table of stays.
 *
 * @param array[] $rows  Stays.
 * @param bool    $open  Whether these are open stays (edits offered).
 */
// Which stays have no product yet (Admin_No_Product::stay_states(): one read for the page).
$fh_states = isset( $product_states ) && is_array( $product_states ) ? $product_states : array();
$fh_line_groups = isset( $line_groups ) && is_array( $line_groups ) ? $line_groups : array(); // Identify::stay_others() (0.46.38.1).
$fh_table  = static function ( array $rows, $open ) use ( $today, $sizes, $fh_states, $fh_line_groups ) {
	$fh_unknown = '<span class="fh-cr-muted">' . esc_html__( 'unknown', 'fishotel-misc-plugin' ) . '</span>';
	// A date in a sentence stays in one piece (never "12-" and "30-26" under it); dates inside a tag's attributes are left alone.
	$fh_days = static function ( $html ) {
		return preg_replace( '/\b\d{2}-\d{2}-\d{2}\b(?![^<>]*>)/', '<span class="fh-cr-nowrap">$0</span>', (string) $html );
	};
	if ( ! $rows ) {
		echo '<div class="fishotel-misc-empty"><span class="dashicons dashicons-location-alt"></span><p>' . esc_html__( 'Nothing here.', 'fishotel-misc-plugin' ) . '</p></div>';
		return;
	}
	?>
	<div class="fh-cr-grid-wrap fh-cr-stays-wrap"><?php // A wide table scrolls inside its own box: the page never scrolls sideways. ?>
	<table class="widefat fh-cr-table fh-cr-stays-table <?php echo $open ? 'fh-cr-stays-table--open' : 'striped'; ?>">
		<thead>
			<tr>
				<th scope="col"><?php esc_html_e( 'Species', 'fishotel-misc-plugin' ); ?></th>
				<th scope="col" class="fh-cr-num"><?php esc_html_e( 'Alive / arrived', 'fishotel-misc-plugin' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Received', 'fishotel-misc-plugin' ); ?></th>
				<th scope="col" class="fh-cr-num" title="<?php esc_attr_e( 'The group\'s day here: its Received day is day 1.', 'fishotel-misc-plugin' ); ?>"><?php esc_html_e( 'Day', 'fishotel-misc-plugin' ); ?></th>
				<th scope="col"><?php esc_html_e( 'State', 'fishotel-misc-plugin' ); ?></th>
				<th scope="col" title="<?php esc_attr_e( 'The day the group finished QT: it moved out of the Spa into a Clean Room tank.', 'fishotel-misc-plugin' ); ?>"><?php esc_html_e( 'Finished QT', 'fishotel-misc-plugin' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Ready to ship', 'fishotel-misc-plugin' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Tank', 'fishotel-misc-plugin' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Supplier / fish order', 'fishotel-misc-plugin' ); ?></th>
			</tr>
		</thead>
		<?php if ( ! $open ) : ?>
		<tbody>
		<?php endif; ?>
			<?php foreach ( $rows as $fh_stay ) : ?>
				<?php if ( $open ) : // One group, one <tbody>: its rows are coloured and lined as one. ?>
				<tbody>
				<?php endif; ?>
				<?php $fh_sale = Admin::sale_words( $fh_stay ); ?>
				<?php $fh_late = Past_Due::of( $fh_stay ); ?>
				<tr<?php echo $fh_late ? ' class="is-pastdue"' : ''; ?> id="fh-cr-stay-<?php echo esc_attr( $fh_stay['id'] ); ?>" data-stay="<?php echo esc_attr( $fh_stay['id'] ); ?>" data-live="<?php echo esc_attr( $fh_stay['qty_live'] ); ?>">
					<td>
						<?php if ( $open ) : // Bulk edit: tick the groups, then the bar above the table. ?>
							<label class="fh-cr-tick"><input type="checkbox" class="fh-cr-tick__box" value="<?php echo esc_attr( (string) (int) $fh_stay['id'] ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: fish and size */ __( 'Tick %s', 'fishotel-misc-plugin' ), Past_Due::name( $fh_stay ) ) ); ?>"></label>
						<?php endif; ?>
						<strong><?php echo esc_html( $fh_stay['species'] ); ?></strong>
						<?php echo Admin::size_html( $fh_stay, $sizes ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by size_html(). ?>
						<?php echo Admin::unknown_html( $fh_stay ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by unknown_html(). ?>
						<?php $fh_sci = Identify::stay_sci( $fh_stay ); // Its order line's Sci name (0.46.38.1). ?>
						<?php if ( '' !== $fh_sci['sent'] ) : ?>
							<span class="fh-cr-sub fh-cr-sent"><?php echo esc_html( sprintf( /* translators: %s: a scientific name */ __( 'Sci name empty — sent as: %s (Correct fish… → Use it)', 'fishotel-misc-plugin' ), $fh_sci['sent'] ) ); ?></span>
						<?php endif; ?>
						<?php
						// One rule for "no product yet" (No_Product): a product in the trash is none; a "??" fish needs a name first.
						$fh_np = isset( $fh_states[ (int) $fh_stay['id'] ] ) ? (string) $fh_states[ (int) $fh_stay['id'] ] : ( $fh_stay['product_id'] ? 'linked' : ( No_Product::is_unknown( $fh_stay ) ? 'unknown' : 'none' ) );
						?>
						<?php if ( 'linked' === $fh_np ) : ?>
							<span class="fh-cr-sub"><a href="<?php echo esc_url( get_edit_post_link( (int) $fh_stay['product_id'] ) ?: '#' ); ?>"><?php echo esc_html( sprintf( /* translators: %d: product id */ __( 'product #%d', 'fishotel-misc-plugin' ), (int) $fh_stay['product_id'] ) ); ?></a></span>
						<?php elseif ( 'none' === $fh_np && ! $open ) : ?>
							<span class="fh-cr-sub"><?php esc_html_e( 'no product', 'fishotel-misc-plugin' ); ?></span><?php // A closed stay is history: said, not marked. ?>
						<?php elseif ( 'none' === $fh_np ) : ?>
							<a class="fh-cr-sub fh-cr-noproduct" href="<?php echo esc_url( Admin_No_Product::url() ); ?>" title="<?php esc_attr_e( 'This fish is not linked to a product of the shop yet. Opens "Fish with no product yet", where it can be linked to a product or get a draft product.', 'fishotel-misc-plugin' ); ?>"><?php echo esc_html( No_Product::tag_text() ); ?> &rarr;</a>
						<?php endif; ?>
						<?php if ( '' !== $fh_stay['notes'] ) : ?>
							<span class="fh-cr-sub"><?php echo esc_html( $fh_stay['notes'] ); ?></span>
						<?php endif; ?>
					</td>
					<td class="fh-cr-num"><?php echo esc_html( $fh_stay['qty_live'] ); ?> / <?php echo esc_html( $fh_stay['qty_arrived'] ); ?></td>
					<td class="fh-cr-date"><?php echo ! empty( $fh_stay['checkin_unknown'] ) ? $fh_unknown : esc_html( Dates::us( $fh_stay['checkin_date'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above. ?><?php
					if ( ! empty( $fh_stay['qt_start_late'] ) ) {
						// QT started later than the fish arrived (0.46.36): only then a second line.
						echo '<span class="fh-cr-sub">' . $fh_days( esc_html( Qt_Start::phrase( (string) $fh_stay['qt_start_date'], (string) $today ) ) ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped here.
					} elseif ( '' !== (string) ( $fh_stay['qt_start_ignored'] ?? '' ) && $open ) {
						echo '<span class="fh-cr-sub fh-cr-muted">' . $fh_days( esc_html( Qt_Start::ignored_text( $fh_stay ) ) ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped here.
					}
					?></td>
					<td class="fh-cr-num"><?php echo ! empty( $fh_stay['qt_waiting'] ) ? esc_html__( 'waiting', 'fishotel-misc-plugin' ) : ( null !== $fh_stay['day'] ? esc_html( $fh_stay['day'] ) : ( ! empty( $fh_stay['checkin_unknown'] ) ? '?' : '—' ) ); ?></td>
					<td>
						<?php echo Admin::badge_html( $fh_stay ) . ( $fh_late ? ' ' . Admin::action_html( $fh_late ) : '' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by badge_html() and action_html(). ?>
						<?php echo $fh_days( Admin::past_due_html( $fh_late, true, true ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by past_due_html(). What is past due, short; the whole sentence and what to do on hover or a tap. ?>
						<?php $fh_stage = Reserve::stage_text( $fh_stay ); ?>
						<?php if ( '' !== $fh_stage ) : // Held for open orders and by hand: still in the tank until they ship — under the badge, as on the Board. ?>
							<span class="fh-cr-sub <?php echo esc_attr( ! empty( $fh_stay['reserved'] ) ? 'fh-cr-reserved' : 'fh-cr-muted' ); ?>"><?php echo esc_html( $fh_stage ); // "1 of 2 reserved (#1234)", "all 1 reserved (#1234)", "1 ready" beside an unpaid invoice. ?></span>
						<?php endif; ?>
						<?php echo Admin::invoice_html( $fh_stay, true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by invoice_html(). On an invoice not paid yet: who, when, the link. ?>
						<?php echo Admin::over_html( array( $fh_stay ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by over_html(). More fish on invoices than are here: what to do. ?>
						<?php if ( '' !== Admin::treatment_unknown( $fh_stay ) ) : ?>
							<span class="fh-cr-warn"><?php echo esc_html( Admin::treatment_unknown( $fh_stay ) ); ?></span>
						<?php endif; ?>
					</td>
					<td class="fh-cr-date"><?php echo $fh_stay['cleared_date'] ? esc_html( Dates::us( $fh_stay['cleared_date'] ) ) : ( ! empty( $fh_stay['cleared_unknown'] ) ? $fh_unknown : '—' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above. ?></td>
					<td>
						<?php if ( '' !== $fh_sale['date'] ) : ?>
							<span class="fh-cr-date"><?php echo esc_html( Dates::us( $fh_sale['date'] ) ); ?></span>
							<span class="fh-cr-sub fh-cr-nowrap" title="<?php echo esc_attr( $fh_sale['source'] ); ?>"><?php echo esc_html( $fh_sale['source_short'] ); // "own date" / "from its order": the column is narrow, the long form is the title. ?></span>
							<?php echo Admin::ready_note_html( Past_Due::notes_of( $fh_stay ), true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by ready_note_html(). Earlier than the customers' 28 days: the owner's choice, a short grey label, the sentence on hover or a tap. ?>
						<?php else : ?>
							<span class="fh-cr-muted"><?php echo esc_html( $fh_sale['text'] ); ?></span>
							<?php if ( '' !== $fh_sale['hint'] ) : ?>
								<span class="fh-cr-sub"><?php echo $fh_days( esc_html( $fh_sale['hint'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped here. ?></span>
							<?php endif; ?>
						<?php endif; ?>
					</td>
					<td>
						<?php if ( $fh_stay['tank_number'] ) : ?>
							<a href="<?php echo esc_url( Clean_Room::front_desk_url( (int) $fh_stay['tank_number'] ) ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $fh_stay['tank_number'] ); ?></a>
							<span class="fh-cr-sub"><?php echo esc_html( Layout::area_label( $fh_stay['area'] ) ); ?></span>
						<?php else : ?>
							—
						<?php endif; ?>
					</td>
					<td>
						<?php if ( ! empty( $fh_stay['batch_order_id'] ) ) : ?>
							<?php echo esc_html( (string) $fh_stay['supplier'] ); ?> <a href="<?php echo esc_url( Admin_Workbook::order_url( (int) $fh_stay['batch_order_id'] ) ); ?>"><?php echo esc_html( (string) ( $fh_stay['batch_order_ref'] ?? $fh_stay['order_ref'] ) ); ?></a>
						<?php else : ?>
							<?php echo esc_html( trim( (string) $fh_stay['supplier'] . ' ' . (string) $fh_stay['order_ref'] ) ); ?>
						<?php endif; ?>
						<?php if ( null !== $fh_stay['landed_cost'] ) : ?>
							<span class="fh-cr-sub"><?php echo esc_html( Costing::money( $fh_stay['landed_cost'] ) ); // "$20.54" (0.46.37). ?></span>
						<?php endif; ?>
						<span class="fh-cr-sub"><?php echo esc_html( Admin::source_label( (string) $fh_stay['source'] ) ); ?></span>
					</td>
				</tr>
				<?php if ( $open ) : ?>
					<tr class="fh-cr-stay-acts" data-stay="<?php echo esc_attr( $fh_stay['id'] ); ?>" data-live="<?php echo esc_attr( $fh_stay['qty_live'] ); ?>">
						<td colspan="9">
							<div class="fh-cr-stay-acts__row" role="group" aria-label="<?php echo esc_attr( Past_Due::name( $fh_stay ) ); ?>">
								<button type="button" class="button button-small fh-cr-act" data-op="loss"><?php esc_html_e( 'Lost', 'fishotel-misc-plugin' ); ?></button>
								<button type="button" class="button button-small fh-cr-act" data-op="sold"><?php esc_html_e( 'Shipped', 'fishotel-misc-plugin' ); ?></button>
								<button type="button" class="button button-small fh-cr-act" data-op="count"><?php esc_html_e( 'Count', 'fishotel-misc-plugin' ); ?></button>
								<?php // Cleared… and Sale date… open a pop-up calendar (js: stayDateAsk); their data-* dates are the stored YYYY-MM-DD. ?>
								<button type="button" class="button button-small fh-cr-act" data-op="clear" aria-haspopup="dialog" data-cleared="<?php echo esc_attr( Replay::is_date( $fh_stay['cleared_date'] ) ? (string) $fh_stay['cleared_date'] : '' ); ?>" title="<?php esc_attr_e( 'Set or remove the day this group finished QT', 'fishotel-misc-plugin' ); ?>"><?php esc_html_e( 'Finished QT…', 'fishotel-misc-plugin' ); ?></button>
								<button type="button" class="button button-small fh-cr-act" data-op="ready" aria-haspopup="dialog" data-default="<?php echo esc_attr( Admin::sale_prompt_default( $fh_stay ) ); ?>" data-batch="<?php echo esc_attr( (string) $fh_stay['batch_sale_date'] ); ?>"><?php esc_html_e( 'Ready to ship…', 'fishotel-misc-plugin' ); ?></button>
								<button type="button" class="button button-small fh-cr-act" data-op="move" aria-haspopup="dialog" data-tank="<?php echo esc_attr( (string) $fh_stay['tank_number'] ); ?>" data-name="<?php echo esc_attr( Past_Due::name( $fh_stay ) ); ?>"><?php esc_html_e( 'Move…', 'fishotel-misc-plugin' ); ?></button>
								<?php if ( $fh_stay['product_id'] && Replay::is_date( $fh_stay['sale_ready_date'] ) ) : ?>
									<button type="button" class="button button-small fh-cr-release" title="<?php esc_attr_e( 'Set the product\'s Coming Soon countdown to end on this Ready to ship day', 'fishotel-misc-plugin' ); ?>"><?php esc_html_e( 'Coming Soon', 'fishotel-misc-plugin' ); ?></button>
								<?php endif; ?>
								<button type="button" class="button button-small fh-cr-identify-open<?php echo ! empty( $fh_stay['needs_id'] ) ? ' button-primary' : ''; ?>" data-stay="<?php echo esc_attr( $fh_stay['id'] ); ?>" data-size="<?php echo esc_attr( (string) $fh_stay['size_slug'] ); ?>" data-size-label="<?php echo esc_attr( (string) $fh_stay['size_label'] ); ?>" data-name="<?php echo esc_attr( (string) $fh_stay['species'] ); ?>" data-sci="<?php echo esc_attr( $fh_sci['sci'] ); ?>" data-sent-as="<?php echo esc_attr( $fh_sci['sent'] ); ?>" data-sci-box="<?php echo $fh_sci['box'] ? '1' : '0'; ?>" data-sci-others="<?php echo esc_attr( (string) wp_json_encode( Identify::stay_others( $fh_stay, $fh_line_groups[ (int) $fh_stay['order_line_id'] ] ?? array() ) ) ); ?>" title="<?php esc_attr_e( 'Name the real fish and its size: this group and its fish order line are corrected together.', 'fishotel-misc-plugin' ); ?>"><?php echo esc_html( ! empty( $fh_stay['needs_id'] ) ? __( 'Identify…', 'fishotel-misc-plugin' ) : __( 'Correct fish…', 'fishotel-misc-plugin' ) ); ?></button>
								<button type="button" class="button button-small fh-cr-fields-toggle"><?php esc_html_e( 'Edit', 'fishotel-misc-plugin' ); ?></button>
							</div>
						</td>
					</tr>
					<tr class="fh-cr-fields" hidden data-stay="<?php echo esc_attr( $fh_stay['id'] ); ?>">
						<td colspan="9">
							<div class="fh-cr-fields__row">
								<input type="hidden" name="seen" value="<?php echo esc_attr( Identify::seen( $fh_stay ) ); ?>">
								<label><?php esc_html_e( 'Species', 'fishotel-misc-plugin' ); ?> <input type="text" class="fh-cr-input" name="species" value="<?php echo esc_attr( $fh_stay['species'] ); ?>"></label>
								<label><?php esc_html_e( 'Size', 'fishotel-misc-plugin' ); ?>
									<select class="fh-cr-input" name="size_slug">
										<option value=""><?php esc_html_e( 'none', 'fishotel-misc-plugin' ); ?></option>
										<?php foreach ( Sizes::options( $sizes, $fh_stay ) as $fh_o ) : ?>
											<option value="<?php echo esc_attr( $fh_o['value'] ); ?>" <?php selected( $fh_o['selected'] ); ?>><?php echo esc_html( $fh_o['label'] ); ?></option>
										<?php endforeach; ?>
									</select>
								</label>
								<label><?php esc_html_e( 'Product ID', 'fishotel-misc-plugin' ); ?> <input type="number" class="fh-cr-input fh-cr-input--num" name="product_id" value="<?php echo esc_attr( (string) $fh_stay['product_id'] ); ?>" min="0"></label>
								<label><?php esc_html_e( 'Received', 'fishotel-misc-plugin' ); ?> <input type="date" class="fh-cr-input" name="checkin_date" value="<?php echo esc_attr( $fh_stay['checkin_date'] ); ?>" max="<?php echo esc_attr( $today ); ?>"></label>
								<?php if ( 'in_qt' === (string) $fh_stay['status'] || ! empty( $fh_stay['qt_start_override'] ) ) : // Empty = the Received day (0.46.36). ?>
									<?php
									// The server's limits (Replay::qt_start_check()): not before Received, at most 14 days after it,
									// at most 14 days ahead of today (0.46.37). The hint says what an empty box means.
									$fh_rcv  = Replay::is_date( $fh_stay['checkin_date'] ?? null ) ? (string) $fh_stay['checkin_date'] : '';
									$fh_qmax = '' !== $fh_rcv ? min( Replay::add_days( $fh_rcv, Replay::QT_START_MAX_LATE ), Replay::add_days( (string) $today, Replay::QT_START_MAX_AHEAD ) ) : Replay::add_days( (string) $today, Replay::QT_START_MAX_AHEAD );
									?>
									<label class="fh-cr-qtedit" title="<?php esc_attr_e( 'The day treatment began, when later than Received. Empty = the Received day.', 'fishotel-misc-plugin' ); ?>"><?php esc_html_e( 'QT start', 'fishotel-misc-plugin' ); ?> <input type="date" class="fh-cr-input" name="qt_start_date" value="<?php echo esc_attr( (string) ( $fh_stay['qt_start_override'] ?? '' ) ); ?>" min="<?php echo esc_attr( $fh_rcv ); ?>" max="<?php echo esc_attr( $fh_qmax ); ?>" data-late="<?php echo esc_attr( (string) Replay::QT_START_MAX_LATE ); ?>" data-ahead-max="<?php echo esc_attr( Replay::add_days( (string) $today, Replay::QT_START_MAX_AHEAD ) ); ?>">
										<span class="fh-cr-sub fh-cr-qtedit__hint"><?php echo esc_html( '' !== $fh_rcv ? sprintf( /* translators: %s: date */ __( 'Empty = the Received day (%s).', 'fishotel-misc-plugin' ), Dates::us( $fh_rcv ) ) : __( 'Empty = the Received day.', 'fishotel-misc-plugin' ) ); ?></span></label>
								<?php endif; ?>
								<label><?php esc_html_e( 'Supplier', 'fishotel-misc-plugin' ); ?> <input type="text" class="fh-cr-input" name="supplier" value="<?php echo esc_attr( (string) $fh_stay['supplier'] ); ?>"></label>
								<label><?php esc_html_e( 'Fish order ref', 'fishotel-misc-plugin' ); ?> <input type="text" class="fh-cr-input" name="order_ref" value="<?php echo esc_attr( (string) $fh_stay['order_ref'] ); ?>"></label>
								<label><?php esc_html_e( 'Landed cost', 'fishotel-misc-plugin' ); ?> <input type="number" step="0.01" min="0" class="fh-cr-input fh-cr-input--num" name="landed_cost" value="<?php echo esc_attr( null !== $fh_stay['landed_cost'] ? number_format( (float) $fh_stay['landed_cost'], 2, '.', '' ) : '' ); ?>"></label>
								<label class="fh-cr-fields__note"><?php esc_html_e( 'Note', 'fishotel-misc-plugin' ); ?> <input type="text" class="fh-cr-input" name="note" value="" placeholder="<?php esc_attr_e( 'adds a note to its history', 'fishotel-misc-plugin' ); ?>"></label>
								<button type="button" class="button button-primary fh-cr-fields-save"><?php esc_html_e( 'Save', 'fishotel-misc-plugin' ); ?></button>
							</div>
						</td>
					</tr>
				<?php endif; ?>
				<?php if ( $open ) : ?>
				</tbody>
				<?php endif; ?>
			<?php endforeach; ?>
		<?php if ( ! $open ) : ?>
		</tbody>
		<?php endif; ?>
	</table>
	</div>
	<?php
};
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

	<div class="fh-cr-toolbar">
		<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="fh-cr-filters">
			<input type="hidden" name="page" value="<?php echo esc_attr( Clean_Room::MENU_SLUG ); ?>">
			<input type="hidden" name="tab" value="stays">
			<label class="fh-cr-filter">
				<span><?php esc_html_e( 'Area', 'fishotel-misc-plugin' ); ?></span>
				<select name="area" class="fh-cr-input">
					<option value=""><?php esc_html_e( 'Both', 'fishotel-misc-plugin' ); ?></option>
					<?php foreach ( Layout::AREAS as $fh_key => $fh_label ) : ?>
						<option value="<?php echo esc_attr( $fh_key ); ?>" <?php selected( $filters['area'], $fh_key ); ?>><?php echo esc_html( $fh_label ); ?></option>
					<?php endforeach; ?>
				</select>
			</label>
			<label class="fh-cr-filter fh-cr-filter--grow">
				<span><?php esc_html_e( 'Species', 'fishotel-misc-plugin' ); ?></span>
				<input type="search" name="s" class="fh-cr-input" value="<?php echo esc_attr( $filters['species'] ); ?>">
			</label>
			<label class="fh-cr-filter fh-cr-filter--check">
				<input type="checkbox" name="ready" value="1" <?php checked( ! empty( $filters['ready'] ) ); ?>>
				<span><?php esc_html_e( 'Ready now', 'fishotel-misc-plugin' ); ?></span>
			</label>
			<label class="fh-cr-filter fh-cr-filter--check">
				<input type="checkbox" name="needs_id" value="1" <?php checked( ! empty( $filters['needs_id'] ) ); ?>>
				<span><?php esc_html_e( 'Needs identifying', 'fishotel-misc-plugin' ); ?></span>
			</label>
			<label class="fh-cr-filter fh-cr-filter--check">
				<input type="checkbox" name="no_sale" value="1" <?php checked( ! empty( $filters['no_sale'] ) ); ?>>
				<span><?php esc_html_e( 'No Ready to ship day', 'fishotel-misc-plugin' ); ?></span>
			</label>
			<label class="fh-cr-filter fh-cr-filter--check">
				<?php $fh_past = (string) ( $filters['past_due'] ?? '' ); // From a line of Today or To do: only that kind, and the tick says which; unticked, every group again. ?>
				<input type="checkbox" name="past_due" value="<?php echo esc_attr( in_array( $fh_past, array( '', Past_Due::FILTER_ALL ), true ) ? '1' : $fh_past ); ?>" <?php checked( '' !== $fh_past ); ?>>
				<span><?php echo esc_html( Past_Due::filter_label( $fh_past ) ); ?></span>
			</label>
			<?php if ( ! empty( $filters['tank'] ) ) : ?>
				<label class="fh-cr-filter fh-cr-filter--check">
					<input type="checkbox" name="tank" value="<?php echo esc_attr( (int) $filters['tank'] ); ?>" checked>
					<span><?php echo esc_html( sprintf( /* translators: %d: tank number */ __( 'Tank %d only', 'fishotel-misc-plugin' ), (int) $filters['tank'] ) ); ?></span>
				</label>
			<?php endif; ?>
			<?php
			/* translators: %s: "Building 600" */
			$fh_building_only = sprintf( __( '%s only', 'fishotel-misc-plugin' ), ! empty( $building_name ) ? $building_name : __( 'One building', 'fishotel-misc-plugin' ) );
			if ( ! empty( $filters['building_id'] ) ) : // From a building's line on Today or To do (0.46.45).
				?>
				<label class="fh-cr-filter fh-cr-filter--check">
					<input type="checkbox" name="building" value="<?php echo esc_attr( (int) $filters['building_id'] ); ?>" checked>
					<span><?php echo esc_html( $fh_building_only ); ?></span>
				</label>
			<?php endif; ?>
			<label class="fh-cr-filter fh-cr-filter--check">
				<input type="checkbox" name="closed" value="1" <?php checked( $show_closed ); ?>>
				<span><?php esc_html_e( 'Show closed groups', 'fishotel-misc-plugin' ); ?></span>
			</label>
			<button type="submit" class="button"><?php esc_html_e( 'Filter', 'fishotel-misc-plugin' ); ?></button>
		</form>
		<div class="fh-cr-actions">
			<a class="button" href="<?php echo esc_url( $csv_url ); ?>"><?php esc_html_e( 'Export CSV', 'fishotel-misc-plugin' ); ?></a>
			<?php if ( ! empty( $xlsx_url ) ) : ?>
				<a class="button" href="<?php echo esc_url( $xlsx_url ); ?>"><?php esc_html_e( 'Export XLSX', 'fishotel-misc-plugin' ); ?></a>
			<?php endif; ?>
			<span class="fh-cr-status" aria-live="polite"></span>
		</div>
	</div>

	<?php if ( $tables_ok && ! empty( $fish_tanks ) ) : ?>
		<details class="fh-cr-existing">
			<summary><?php esc_html_e( 'Add fish already here', 'fishotel-misc-plugin' ); ?></summary>
			<p class="fh-cr-sub"><?php esc_html_e( 'Fish that are already in a tank — in the Clean Room for a long time, say — go straight in, without the quarantine step in the Spa. Anything you do not know stays Unknown (never a guessed date); fill it in later with Edit or Finished QT…. They are marked "already here" and belong to no fish order.', 'fishotel-misc-plugin' ); ?></p>
			<div class="fh-cr-fields__row fh-cr-existing__row">
				<label><?php esc_html_e( 'Tank', 'fishotel-misc-plugin' ); ?>
					<select class="fh-cr-input fh-cr-existing-tank">
						<?php foreach ( $fish_tanks as $fh_t ) : ?>
							<option value="<?php echo esc_attr( (string) $fh_t['number'] ); ?>" data-area="<?php echo esc_attr( $fh_t['area'] ); ?>"><?php echo esc_html( $fh_t['label'] ); ?></option>
						<?php endforeach; ?>
					</select>
				</label>
				<label class="fh-cr-identify__fish"><?php esc_html_e( 'Fish', 'fishotel-misc-plugin' ); ?>
					<span class="fh-cr-suggest-wrap"><input type="text" class="fh-cr-input fh-cr-existing-search" maxlength="120" autocomplete="off" placeholder="<?php esc_attr_e( 'type for products and the species list, or a name of your own', 'fishotel-misc-plugin' ); ?>"></span>
				</label>
				<label class="fh-cr-identify__unknown"><input type="checkbox" class="fh-cr-existing-unknown"> <?php esc_html_e( 'Unknown fish (??)', 'fishotel-misc-plugin' ); ?></label>
				<label><?php esc_html_e( 'How many', 'fishotel-misc-plugin' ); ?> <input type="number" class="fh-cr-input fh-cr-input--num fh-cr-existing-qty" min="1" max="999" value="1"></label>
				<label><?php esc_html_e( 'Size', 'fishotel-misc-plugin' ); ?>
					<select class="fh-cr-input fh-cr-existing-size">
						<option value=""><?php esc_html_e( 'none', 'fishotel-misc-plugin' ); ?></option>
						<?php foreach ( $sizes as $fh_size ) : ?>
							<option value="<?php echo esc_attr( $fh_size['slug'] ); ?>"><?php echo esc_html( $fh_size['label'] ); ?></option>
						<?php endforeach; ?>
					</select>
				</label>
			</div>
			<div class="fh-cr-fields__row fh-cr-existing__row">
				<label><?php esc_html_e( 'Received on', 'fishotel-misc-plugin' ); ?> <input type="date" class="fh-cr-input fh-cr-existing-arrived" min="<?php echo esc_attr( Replay::SALE_DATE_MIN ); ?>" max="<?php echo esc_attr( $today ); ?>"> <span class="fh-cr-sub fh-cr-sub--inline"><?php esc_html_e( 'empty = Unknown', 'fishotel-misc-plugin' ); ?></span></label>
				<label><?php esc_html_e( 'Finished QT on', 'fishotel-misc-plugin' ); ?> <input type="date" class="fh-cr-input fh-cr-existing-cleared" min="<?php echo esc_attr( Replay::SALE_DATE_MIN ); ?>" max="<?php echo esc_attr( $today ); ?>">
					<span class="fh-cr-sub fh-cr-sub--inline fh-cr-existing-cleared-clean"><?php esc_html_e( 'empty = Unknown (a fish in a Clean Room tank counts as finished QT)', 'fishotel-misc-plugin' ); ?></span>
					<span class="fh-cr-sub fh-cr-sub--inline fh-cr-existing-cleared-spa" hidden><?php esc_html_e( 'empty = still in QT', 'fishotel-misc-plugin' ); ?></span>
				</label>
				<label><?php esc_html_e( 'Supplier', 'fishotel-misc-plugin' ); ?> <input type="text" class="fh-cr-input fh-cr-existing-supplier" maxlength="80" list="fh-cr-existing-suppliers" placeholder="<?php esc_attr_e( 'Unknown', 'fishotel-misc-plugin' ); ?>"></label>
				<label><?php esc_html_e( 'Origin', 'fishotel-misc-plugin' ); ?> <input type="text" class="fh-cr-input fh-cr-existing-origin" maxlength="80" list="fh-cr-existing-origins" placeholder="<?php esc_attr_e( 'Unknown', 'fishotel-misc-plugin' ); ?>"></label>
				<button type="button" class="button button-primary fh-cr-existing-save"><?php esc_html_e( 'Add', 'fishotel-misc-plugin' ); ?></button>
			</div>
			<datalist id="fh-cr-existing-suppliers">
				<?php foreach ( (array) ( $picks['suppliers'] ?? array() ) as $fh_name ) : ?>
					<option value="<?php echo esc_attr( $fh_name ); ?>"></option>
				<?php endforeach; ?>
			</datalist>
			<datalist id="fh-cr-existing-origins">
				<?php foreach ( (array) ( $picks['origins'] ?? array() ) as $fh_name ) : ?>
					<option value="<?php echo esc_attr( $fh_name ); ?>"></option>
				<?php endforeach; ?>
			</datalist>
		</details>
	<?php endif; ?>

	<p class="fh-cr-count">
		<?php echo esc_html( Admin::groups_count_text( (array) $filters, count( $stays ) ) ); // "1 group", "2 groups". ?>
		<?php if ( ! empty( $filters['tank'] ) ) : ?>
			· <?php echo esc_html( sprintf( /* translators: %d: tank number */ __( 'tank %d only', 'fishotel-misc-plugin' ), (int) $filters['tank'] ) ); ?>
			· <a href="<?php echo esc_url( Admin::page_url( 'stays' ) ); ?>"><?php esc_html_e( 'show every tank', 'fishotel-misc-plugin' ); ?></a>
		<?php elseif ( ! empty( $filters['building_id'] ) ) : // From a building's line on Today or To do (0.46.45). ?>
			· <?php echo esc_html( $fh_building_only ); ?>
			· <a href="<?php echo esc_url( Admin::page_url( 'stays' ) ); ?>"><?php esc_html_e( 'show every building', 'fishotel-misc-plugin' ); ?></a>
		<?php endif; ?>
	</p>
	<?php if ( $stays && Past_Due::FINISH === ( $filters['past_due'] ?? '' ) ) : // The bar below sets a day; it moves no fish. ?>
		<p class="fh-cr-count fh-cr-count--how"><?php esc_html_e( 'To move them: press a tank number in the list, then Move, then the fish or “All fish in this tank”. The tick boxes only set the Ready to ship day.', 'fishotel-misc-plugin' ); ?></p>
	<?php endif; ?>
	<?php if ( $tables_ok && $stays ) : // Bulk edit: the Ready to ship day of every ticked group (Admin::stays_ready()). ?>
		<div class="fh-cr-bulk" role="group" aria-label="<?php esc_attr_e( 'Bulk edit of the ticked groups', 'fishotel-misc-plugin' ); ?>">
			<label class="fh-cr-bulk__pick"><input type="checkbox" class="fh-cr-bulk__all"> <?php esc_html_e( 'Tick all shown', 'fishotel-misc-plugin' ); ?></label>
			<span class="fh-cr-bulk__count fh-cr-muted" aria-live="polite"></span>
			<label class="fh-cr-bulk__day"><span><?php esc_html_e( 'For the ticked groups: Ready to ship day', 'fishotel-misc-plugin' ); ?></span>
				<input type="date" class="fh-cr-input fh-cr-bulk__date" min="<?php echo esc_attr( Replay::SALE_DATE_MIN ); ?>" max="<?php echo esc_attr( Replay::sale_date_max( $today ) ); ?>">
			</label>
			<button type="button" class="button button-primary fh-cr-bulk__set" disabled><?php esc_html_e( 'Set', 'fishotel-misc-plugin' ); ?></button>
			<span class="fh-cr-bulk__status" aria-live="polite"></span>
		</div>
	<?php endif; ?>
	<?php echo Admin::stock_box_html( isset( $stock_notes ) ? (array) $stock_notes : array() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by stock_box_html(). Where the shop's stock and the tanks' free fish differ — a warning only; "could be sold twice" first and never cut off, in a box that scrolls. ?>
	<?php $fh_table( $stays, true ); ?>
	<?php
	$fh_identify_colspan = 9;
	include Clean_Room::path() . 'views/identify-panel.php';
	include Clean_Room::path() . 'views/move-box.php'; // Move…: which tank, how many, why.
	?>

	<?php if ( $show_closed ) : ?>
		<h2 class="fh-cr-h2"><?php esc_html_e( 'Closed groups (no fish left)', 'fishotel-misc-plugin' ); ?></h2>
		<?php $fh_table( $closed_stays, false ); ?>
	<?php endif; ?>

	<p class="fh-cr-footnote">
		<?php esc_html_e( 'One row is one group: fish of one kind that arrived together and share a tank. A group\'s days, in order: Received (the day it arrived) · Finished QT (the day it moved out of the Spa into a Clean Room tank) · Ready to ship (from this day its fish may be sold and shipped, once they stand in a Clean Room tank). Lost / Shipped / Count / Move… are written to the group\'s history (the counts can be corrected at any time — a customer\'s order itself is edited in WooCommerce). Finished QT… sets the day the group finished QT ("Still in QT" removes it). A group is ready to ship from its own date (Ready to ship…, the product page, or Dates on the phone), or else from its fish order\'s "Ready to ship" date (Fish orders tab); "Use the fish order\'s date" in Ready to ship… goes back to that one. To give many groups the same Ready to ship day at once, tick them (or "Tick all shown") and use the bar above the table: each one gets exactly what Ready to ship… gives one group, with its own History entry and Undo. Identify… / Correct fish… names the real fish and its size — the group, its fish order line (which keeps what the label said, for the mislabel stats) and the remembered box share are corrected with it; a fish nobody knows yet reads "??" and is marked "needs identifying". Edit corrects the species and the size the same way (one of the standard sizes, Settings → Sizes), and the Received date and the supplier fields. Coming Soon sets the product\'s Coming Soon countdown to end on the Ready to ship day at 09:00. A mistake is undone from the History tab. The CSV guards every cell against spreadsheet formulas.', 'fishotel-misc-plugin' ); ?>
	</p>
</div>
