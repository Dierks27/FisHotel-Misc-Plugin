<?php
/**
 * The "Clean room" meta box on the classic product edit screen: the facts
 * the fish page will read, a sale-date row for each open stay of this
 * product (saved with the product's Update button — Admin::save_meta_box()),
 * the closed stays, and a link to the board.
 *
 * Each open stay shows its fish order (linked), tank, check-in, live
 * count and size (when it has one), and a date picker holding its effective sale date —
 * labelled "from the batch" (the fish order's "Goes on sale") or
 * "own date" — with "Use the batch date" to drop its own date. The
 * hidden "shown" value is what the picker showed, so an untouched picker
 * (say, showing the batch's date) writes nothing.
 *
 * @package FisHotel\Misc\Sections\Clean_Room
 *
 * @var int     $product_id   Product ID.
 * @var array[] $stays        Stays of this product (open first), each with what is held from it (Admin::product_stays()).
 * @var array   $facts        Store::product_facts().
 * @var string  $board_url    Stays tab URL.
 * @var int     $release_ts   The product's Coming Soon release timestamp (0 = none).
 * @var string  $nonce_action The sale dates' nonce action (Admin::NONCE_PRODUCT + the product id).
 * @var string  $today        Site date.
 * @var string  $fish_page    What the fish page shows and why (Admin::fish_page_line()).
 */

defined( 'ABSPATH' ) || exit;

use FisHotel\Misc\Dates;
use FisHotel\Misc\Sections\Clean_Room\Admin;
use FisHotel\Misc\Sections\Clean_Room\Admin_Workbook;
use FisHotel\Misc\Sections\Clean_Room\Clean_Room;
use FisHotel\Misc\Sections\Clean_Room\Past_Due;
use FisHotel\Misc\Sections\Clean_Room\Replay;
use FisHotel\Misc\Sections\Clean_Room\Reserve;
use FisHotel\Misc\Sections\Clean_Room\Sizes;

$fh_open   = array();
$fh_closed = array();
foreach ( $stays as $fh_stay ) {
	if ( 'closed' === $fh_stay['status'] ) {
		$fh_closed[] = $fh_stay;
	} else {
		$fh_open[] = $fh_stay;
	}
}
?>
<div class="fh-cr-metabox">
	<?php if ( ! $stays ) : ?>
		<p class="fh-cr-metabox__muted"><?php esc_html_e( 'No fish of this product are in the tanks yet. They show up here once they are received into a tank: from their fish order (Systems → Fish orders), or on a tank\'s phone screen with this product picked as the fish.', 'fishotel-misc-plugin' ); ?></p>
	<?php else : ?>
		<p class="fh-cr-metabox__facts">
			<strong><?php echo esc_html( sprintf( /* translators: %d: fish alive */ __( '%d fish alive', 'fishotel-misc-plugin' ), (int) $facts['live_total'] ) ); ?></strong>
			<?php $fh_box = Admin::product_box_counts( $stays ); // For sale = not reserved (orders, by hand): a fish sold is never counted as for sale. Groups counted by the badge they show, as on the Board. ?>
			· <?php echo esc_html( sprintf( /* translators: %d: groups */ _n( '%d group in QT', '%d groups in QT', $fh_box['groups']['in_qt'], 'fishotel-misc-plugin' ), $fh_box['groups']['in_qt'] ) ); ?>
			· <?php echo esc_html( sprintf( /* translators: %d: groups */ _n( '%d group finished QT', '%d groups finished QT', $fh_box['groups']['cleared'], 'fishotel-misc-plugin' ), $fh_box['groups']['cleared'] ) ); ?>
			· <?php echo esc_html( sprintf( /* translators: %d: fish */ __( '%d fish ready', 'fishotel-misc-plugin' ), (int) $fh_box['for_sale'] ) ); ?>
			<?php if ( $fh_box['reserved'] > 0 ) : ?>
				· <?php echo esc_html( sprintf( /* translators: %d: fish */ __( '%d fish reserved', 'fishotel-misc-plugin' ), (int) $fh_box['reserved'] ) ); ?>
			<?php endif; ?>
			<?php if ( $fh_box['on_invoice'] > 0 ) : // Held for invoices the customer has not paid yet (the Invoices section). ?>
				· <?php echo esc_html( sprintf( /* translators: %d: fish */ __( '%d fish on an unpaid invoice', 'fishotel-misc-plugin' ), (int) $fh_box['on_invoice'] ) ); ?>
			<?php endif; ?>
		</p>
		<?php foreach ( $stays as $fh_stay ) : // Fish promised more than once (one fish on two invoices, a split, a loss): said, with what to do. ?>
			<?php if ( '' !== Admin::over_html( array( $fh_stay ) ) ) : ?>
				<p class="fh-cr-metabox__warn">
					<strong><?php echo esc_html( (string) $fh_stay['species'] . ( ! empty( $fh_stay['tank_number'] ) ? ' · ' . sprintf( /* translators: %d: tank number */ __( 'Tank %d', 'fishotel-misc-plugin' ), (int) $fh_stay['tank_number'] ) : '' ) . ( 'closed' === (string) $fh_stay['status'] ? ' · ' . __( 'closed', 'fishotel-misc-plugin' ) : '' ) ); ?>:</strong>
					<?php echo esc_html( Reserve::over_text( array( $fh_stay ) ) ); ?>
					<?php echo Admin::invoice_html( $fh_stay ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by invoice_html(). The invoices to open. ?>
				</p>
			<?php endif; ?>
		<?php endforeach; ?>
		<?php foreach ( isset( $stock_notes ) ? (array) $stock_notes : array() as $fh_stock ) : // A warning only: the shop's stock is never written. ?>
			<p class="fh-cr-metabox__warn"><strong><?php echo esc_html( $fh_stock['text'] . ( '' !== (string) $fh_stock['size_slug'] ? ' (' . $fh_stock['label'] . ')' : '' ) ); ?></strong></p>
		<?php endforeach; ?>
		<?php if ( ! empty( $facts['next'] ) ) : ?>
			<p class="fh-cr-metabox__muted">
				<?php
				if ( ! empty( $facts['next']['sale_ready'] ) && 0 === $fh_box['for_sale'] && $fh_box['on_invoice'] > 0 ) {
					esc_html_e( 'None left to sell: every fish is reserved for an order or held for an invoice that is not paid yet.', 'fishotel-misc-plugin' );
				} elseif ( ! empty( $facts['next']['sale_ready'] ) && 0 === $fh_box['for_sale'] && $fh_box['reserved'] > 0 ) {
					esc_html_e( 'Every fish that is ready is reserved: they stay in their tank until their order ships.', 'fishotel-misc-plugin' );
				} elseif ( ! empty( $facts['next']['sale_ready'] ) && 0 === $fh_box['for_sale'] ) {
					// Its Ready to ship day has come, but none stands in a Clean Room tank: not ready (the one rule).
					esc_html_e( 'None ready yet: the Ready to ship day has come, but these fish are still in the Spa. They are ready once they stand in a Clean Room tank.', 'fishotel-misc-plugin' );
				} elseif ( ! empty( $facts['next']['sale_ready'] ) ) {
					/* translators: 1: tank path */
					echo esc_html( sprintf( __( 'Ready now (%s).', 'fishotel-misc-plugin' ), $facts['next']['tank'] ) );
				} elseif ( null !== $facts['next']['sale_ready_date'] ) {
					/* translators: 1: date, 2: tank path */
					echo esc_html( sprintf( __( 'Next ready %1$s (%2$s).', 'fishotel-misc-plugin' ), Dates::us( $facts['next']['sale_ready_date'] ), $facts['next']['tank'] ) );
				} else {
					esc_html_e( 'No ready-to-ship date set yet, so none of these fish are for sale. Set it on their fish order (Systems → Fish orders → "Ready to ship"), or give one group its own date below.', 'fishotel-misc-plugin' );
				}
				?>
			</p>
		<?php endif; ?>

		<?php if ( $fh_open ) : ?>
			<?php wp_nonce_field( $nonce_action, Admin::NONCE_PRODUCT_FIELD, false ); ?>
			<p class="fh-cr-metabox__head"><?php esc_html_e( 'Ready-to-ship dates', 'fishotel-misc-plugin' ); ?></p>
			<ul class="fh-cr-metabox__list fh-cr-metabox__sales">
				<?php foreach ( $fh_open as $fh_stay ) : ?>
					<?php
					$fh_id    = (int) $fh_stay['id'];
					$fh_field = Admin::SALE_FIELD . '[' . $fh_id . ']';
					$fh_input = 'fh-cr-sale-' . $fh_id;
					$fh_words = Admin::sale_words( $fh_stay );
					$fh_own   = Replay::is_date( $fh_stay['sale_ready_override'] ) ? (string) $fh_stay['sale_ready_override'] : '';
					$fh_batch = Replay::is_date( $fh_stay['batch_sale_date'] ) ? (string) $fh_stay['batch_sale_date'] : '';
					?>
					<?php $fh_late = Past_Due::of( $fh_stay ); // ACTION NEEDED: a planned day its customers see has passed. ?>
					<li class="fh-cr-metabox__sale<?php echo $fh_late ? ' is-pastdue' : ''; ?>">
						<div>
							<?php echo Admin::badge_html( $fh_stay ) . ( $fh_late ? ' ' . Admin::action_html( $fh_late ) : '' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by badge_html() and action_html(). ?>
							<?php echo Admin::past_due_html( $fh_late, true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by past_due_html(). What is past due and what to do. ?>
							<?php if ( ! empty( $fh_stay['reserved'] ) ) : // "1 of 2 reserved (#1234)": the Board's and the Stays tab's tag. ?>
								<span class="fh-cr-reserved"><?php echo esc_html( Reserve::stage_text( $fh_stay ) ); ?></span>
							<?php endif; ?>
							<?php echo Admin::invoice_html( $fh_stay ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by invoice_html(). "1 held for <customer>'s invoice (12/1/26), not paid yet" → the invoice. ?>
							<?php if ( ! empty( $fh_stay['batch_order_id'] ) ) : ?>
								<a href="<?php echo esc_url( Admin_Workbook::order_url( (int) $fh_stay['batch_order_id'] ) ); ?>"><?php echo esc_html( (string) $fh_stay['batch_order_ref'] ); ?></a>
							<?php else : ?>
								<span class="fh-cr-metabox__muted" title="<?php esc_attr_e( 'This group was not received from a fish order (it was added by hand, on the phone, or imported), so there is no fish order to open. Its ready-to-ship date is set here.', 'fishotel-misc-plugin' ); ?>"><?php echo esc_html( in_array( (string) ( $fh_stay['source'] ?? '' ), array( '', 'order' ), true ) ? __( 'not from a fish order', 'fishotel-misc-plugin' ) : sprintf( /* translators: %s: where the group came from ("added by hand") */ __( 'not from a fish order (%s)', 'fishotel-misc-plugin' ), Admin::source_label( (string) $fh_stay['source'] ) ) ); ?></span>
							<?php endif; ?>
							<?php if ( $fh_stay['tank_number'] ) : ?>
								· <a href="<?php echo esc_url( Clean_Room::front_desk_url( (int) $fh_stay['tank_number'] ) ); ?>" target="_blank" rel="noopener"><?php echo esc_html( sprintf( /* translators: %d: tank number */ __( 'Tank %d', 'fishotel-misc-plugin' ), (int) $fh_stay['tank_number'] ) ); ?></a>
							<?php endif; ?>
						</div>
						<div class="fh-cr-metabox__muted">
							<?php
							echo esc_html(
								Replay::is_date( $fh_stay['checkin_date'] ?? null )
									/* translators: 1: check-in date, 2: fish alive */
									? sprintf( __( 'Received %1$s · %2$d alive', 'fishotel-misc-plugin' ), Admin::checkin_text( $fh_stay ), (int) $fh_stay['qty_live'] )
									/* translators: %d: fish alive */
									: sprintf( __( 'Received date unknown · %d alive', 'fishotel-misc-plugin' ), (int) $fh_stay['qty_live'] )
							);
							?>
							<?php if ( '' !== Admin::day_text( $fh_stay ) ) : ?>
								· <?php echo esc_html( Admin::day_text( $fh_stay ) ); ?>
							<?php endif; ?>
							<?php if ( '' !== Sizes::text( $fh_stay ) ) : ?>
								· <?php echo esc_html( Sizes::text( $fh_stay ) ); ?>
							<?php endif; ?>
						</div>
						<label class="fh-cr-metabox__date" for="<?php echo esc_attr( $fh_input ); ?>">
							<span><?php esc_html_e( 'Ready to ship', 'fishotel-misc-plugin' ); ?></span>
							<input type="date" id="<?php echo esc_attr( $fh_input ); ?>" name="<?php echo esc_attr( $fh_field . '[date]' ); ?>" value="<?php echo esc_attr( $fh_words['date'] ); ?>" min="<?php echo esc_attr( Replay::SALE_DATE_MIN ); ?>" max="<?php echo esc_attr( Replay::sale_date_max( (string) $today ) ); ?>">
						</label>
						<input type="hidden" name="<?php echo esc_attr( $fh_field . '[shown]' ); ?>" value="<?php echo esc_attr( $fh_words['date'] ); ?>">
						<span class="fh-cr-metabox__muted">
							<?php echo esc_html( '' !== $fh_words['date'] ? $fh_words['source'] : $fh_words['text'] ); ?>
							<?php if ( '' !== $fh_words['hint'] ) : ?>
								· <button type="button" class="button-link fh-cr-suggest-date" data-target="<?php echo esc_attr( $fh_input ); ?>" data-date="<?php echo esc_attr( (string) $fh_stay['sale_ready_suggested'] ); ?>"><?php echo esc_html( $fh_words['hint'] ); ?></button>
							<?php endif; ?>
						</span>
						<?php if ( '' !== $fh_own ) : ?>
							<label class="fh-cr-metabox__batch">
								<input type="checkbox" name="<?php echo esc_attr( $fh_field . '[batch]' ); ?>" value="1">
								<?php
								echo esc_html(
									'' !== $fh_batch
										/* translators: %s: the batch's sale date */
										? sprintf( __( 'Use the fish order\'s date (%s)', 'fishotel-misc-plugin' ), Dates::us( $fh_batch ) )
										: __( 'Use the fish order\'s date (none set yet)', 'fishotel-misc-plugin' )
								);
								?>
							</label>
						<?php endif; ?>
					</li>
				<?php endforeach; ?>
			</ul>
			<p class="fh-cr-metabox__muted"><?php esc_html_e( 'Saved when you press Update. From this date on the group counts as ready to ship here; the shop itself (stock, visibility) does not change by itself.', 'fishotel-misc-plugin' ); ?></p>
		<?php endif; ?>

		<?php if ( $fh_closed ) : ?>
			<p class="fh-cr-metabox__head"><?php esc_html_e( 'Closed groups (no fish left)', 'fishotel-misc-plugin' ); ?></p>
			<ul class="fh-cr-metabox__list">
				<?php foreach ( $fh_closed as $fh_stay ) : ?>
					<li>
						<?php echo Admin::badge_html( $fh_stay ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by badge_html(). ?>
						<strong><?php echo esc_html( $fh_stay['qty_live'] ); ?></strong>/<?php echo esc_html( $fh_stay['qty_arrived'] ); ?>
						· <?php echo esc_html( Admin::checkin_text( $fh_stay ) ); ?>
						<?php if ( ! empty( $fh_stay['batch_order_ref'] ) ) : ?>
							· <?php echo esc_html( (string) $fh_stay['batch_order_ref'] ); ?>
						<?php endif; ?>
					</li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>
	<?php endif; ?>
	<?php if ( $release_ts > 0 ) : ?>
		<p class="fh-cr-metabox__muted"><?php echo esc_html( sprintf( /* translators: %s: date/time */ __( 'Coming Soon countdown ends: %s', 'fishotel-misc-plugin' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $release_ts ) ) ); ?></p>
	<?php endif; ?>
	<?php if ( isset( $fish_page ) && '' !== (string) $fish_page ) : ?>
		<p class="fh-cr-metabox__fishpage"><?php echo esc_html( (string) $fish_page ); ?></p>
		<?php if ( false !== strpos( (string) $fish_page, __( 'Fish groups tab', 'fishotel-misc-plugin' ) ) ) : ?>
			<?php
			$fh_first_open = 0;
			foreach ( $stays as $fh_stay ) {
				if ( 'closed' !== (string) ( $fh_stay['status'] ?? '' ) ) {
					$fh_first_open = (int) $fh_stay['id'];
					break;
				}
			}
			?>
			<p><a href="<?php echo esc_url( Admin::page_url( 'stays' ) . ( $fh_first_open > 0 ? '#fh-cr-stay-' . $fh_first_open : '' ) ); ?>"><?php esc_html_e( 'Open the Fish groups tab to press Coming Soon', 'fishotel-misc-plugin' ); ?> &rarr;</a></p>
		<?php endif; ?>
	<?php endif; ?>
	<p><a href="<?php echo esc_url( $board_url ); ?>"><?php esc_html_e( 'Open the Systems board', 'fishotel-misc-plugin' ); ?> &rarr;</a></p>
	<p class="fh-cr-metabox__muted"><?php esc_html_e( 'Customers never see these numbers. The fish page shows only its saved quarantine dates, and only while the setting "Show real quarantine dates on fish pages" is on.', 'fishotel-misc-plugin' ); ?></p>
</div>
