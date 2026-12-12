<?php
/**
 * The fish order page's "Fish of this order that are already in tanks"
 * (Admin_Workbook::tie_panel() → Tie::panel()) and the guard box of
 * "Check in received fish". Drawn inside the order form; nothing here has
 * a name attribute, so a Save of the order never posts any of it.
 *
 * @package FisHotel\Misc\Sections\Clean_Room
 *
 * @var array  $order The resolved order.
 * @var array  $tie   Admin_Workbook::tie_panel(): panel, looks, guard.
 * @var string $today Site date.
 * @var string $fh_tie_part 'guard' (the box under the toolbar) or 'panel'.
 */

use FisHotel\Misc\Dates;
use FisHotel\Misc\Sections\Clean_Room\Replay;

defined( 'ABSPATH' ) || exit;

$fh_tp = isset( $tie['panel'] ) && is_array( $tie['panel'] ) ? $tie['panel'] : array();

if ( 'guard' === $fh_tie_part ) :
	if ( empty( $tie['guard'] ) ) {
		return;
	}
	?>
	<div class="fishotel-misc-notice fishotel-misc-notice--warning fh-cr-guard" id="fh-cr-guard" hidden>
		<p><strong><?php esc_html_e( 'Wait — some fish of this order look like they are already in tanks, added by hand:', 'fishotel-misc-plugin' ); ?></strong></p>
		<ul class="fh-cr-guard__lines">
			<?php foreach ( $tie['guard'] as $fh_g ) : ?>
				<li>
					<?php echo esc_html( $fh_g['text'] ); ?><br>
					<label><input type="checkbox" class="fh-cr-guard-different" value="<?php echo esc_attr( (int) $fh_g['line'] ); ?>"> <?php esc_html_e( 'these are different fish — check them in too', 'fishotel-misc-plugin' ); ?></label>
				</li>
			<?php endforeach; ?>
		</ul>
		<p><?php esc_html_e( 'Checking these lines in would put a SECOND group of the same fish in a Spa (quarantine) tank, and a check-in cannot be undone as a whole. Tie them to this order instead: "Fish of this order that are already in tanks", below.', 'fishotel-misc-plugin' ); ?></p>
		<p class="fh-cr-guard__actions">
			<button type="button" class="button button-primary fh-cr-guard-go"></button>
			<button type="button" class="button fh-cr-guard-panel"><?php esc_html_e( 'Go to the panel', 'fishotel-misc-plugin' ); ?></button>
			<button type="button" class="button-link fh-cr-guard-cancel"><?php esc_html_e( 'Cancel', 'fishotel-misc-plugin' ); ?></button>
		</p>
	</div>
	<?php
	return;
endif;

if ( empty( $fh_tp['any'] ) ) {
	return;
}
$fh_batch = Replay::is_date( $order['sale_date'] ?? null ) ? (string) $order['sale_date'] : '';
?>
<div class="fishotel-misc-card fh-cr-card fh-cr-tie" id="fh-cr-tie" data-ref="<?php echo esc_attr( (string) $order['ref'] ); ?>">
	<div class="fishotel-misc-card-header">
		<div class="fishotel-misc-card-icon"><span class="dashicons dashicons-admin-links"></span></div>
		<h2 class="fishotel-misc-card-title"><?php esc_html_e( 'Fish of this order that are already in tanks', 'fishotel-misc-plugin' ); ?></h2>
	</div>
	<p class="fishotel-misc-card-desc"><?php esc_html_e( 'These fish were put in tanks by hand, not checked in from this order. Tie each group to its line and the order counts it; the fish stay where they are.', 'fishotel-misc-plugin' ); ?></p>
	<details class="fh-cr-tie__more">
		<summary><?php esc_html_e( 'How is a match found?', 'fishotel-misc-plugin' ); ?></summary>
		<p><?php esc_html_e( 'A group is listed under a line when it holds the same fish (the same product, or the same name) in any size, was added by hand (Add fish already here, or Arrival on the phone), is on no fish order, and was put in a tank on or after this order\'s order date (with no order date: from 60 days before its Received date) and no more than 60 days after this order was received. It is ticked by itself only when it is that line\'s only group of the same size received between the order date and a week after this order\'s Received date, no other line could take it, and it holds no more fish than the line received. When the guess is wrong, untick it and pick the right group with Another group….', 'fishotel-misc-plugin' ); ?></p>
	</details>
	<details class="fh-cr-tie__more">
		<summary><?php esc_html_e( 'What does a tie change?', 'fishotel-misc-plugin' ); ?></summary>
		<p><?php esc_html_e( 'The group (and every group split off it) takes this order\'s supplier, order ref and landed cost per fish, as a checked-in group does; the line counts it as its own, so "Check in received fish" skips the line; the order\'s numbers, its live figures and the stats per batch count its fish; this order\'s Ready to ship day applies to it unless it has its own. Its tank, fish, Received and Finished QT days, reservations and shipped fish stay exactly as they are. Each tie is one History entry with its own Undo, which puts everything back.', 'fishotel-misc-plugin' ); ?></p>
	</details>
	<p class="fh-cr-tie__customers"><?php echo esc_html( (string) ( $fh_tp['customer'] ?? '' ) ); ?></p>

	<?php foreach ( $fh_tp['lines'] as $fh_tl ) : ?>
		<div class="fh-cr-tie__line" data-line="<?php echo esc_attr( $fh_tl['id'] ); ?>" data-no="<?php echo esc_attr( $fh_tl['no'] ); ?>" data-received="<?php echo esc_attr( $fh_tl['received'] ); ?>" data-doa="<?php echo esc_attr( $fh_tl['doa'] ); ?>">
			<h3 class="fh-cr-tie__head">
				<?php
				/* translators: 1: line number, 2: fish, 3: received, 4: DOA, 5: went into tanks */
				echo esc_html( sprintf( __( 'Line %1$d · %2$s — received %3$d, %4$d DOA → %5$d went into tanks', 'fishotel-misc-plugin' ), $fh_tl['no'], $fh_tl['label'], $fh_tl['received'], $fh_tl['doa'], $fh_tl['went_in'] ) );
				?>
			</h3>
			<?php foreach ( (array) ( $fh_tp['tied'][ $fh_tl['id'] ] ?? array() ) as $fh_tt ) : ?>
				<p class="fh-cr-tie__tied">
					<?php
					echo esc_html(
						null !== $fh_tt['tank']
							/* translators: 1: line number, 2: group id, 3: tank number, 4: fish alive, 5: date */
							? sprintf( __( 'Line %1$d is tied to #%2$d (Tank %3$d, %4$d alive) since %5$s.', 'fishotel-misc-plugin' ), $fh_tl['no'], $fh_tt['head'], (int) $fh_tt['tank'], $fh_tt['live'], Dates::us( $fh_tt['when'] ) )
							/* translators: 1: line number, 2: group id, 3: date */
							: sprintf( __( 'Line %1$d is tied to #%2$d (closed) since %3$s.', 'fishotel-misc-plugin' ), $fh_tl['no'], $fh_tt['head'], Dates::us( $fh_tt['when'] ) )
					);
					?>
					<button type="button" class="button button-small fh-cr-tie-undo" data-stay="<?php echo esc_attr( $fh_tt['stay'] ); ?>" data-event="<?php echo esc_attr( $fh_tt['event'] ); ?>"><?php esc_html_e( 'Undo', 'fishotel-misc-plugin' ); ?></button>
					<?php if ( Replay::is_date( $fh_tt['own_day'] ) ) : ?>
						<br><span class="fh-cr-sub fh-cr-sub--inline">
							<?php
							/* translators: %s: date */
							echo esc_html( sprintf( __( 'It keeps its own Ready to ship day %s.', 'fishotel-misc-plugin' ), Dates::us( (string) $fh_tt['own_day'] ) ) );
							?>
						</span>
						<?php if ( '' !== $fh_batch ) : ?>
							<button type="button" class="button-link fh-cr-tie-batch" data-stay="<?php echo esc_attr( $fh_tt['stay'] ); ?>">
								<?php
								/* translators: %s: date */
								echo esc_html( sprintf( __( 'Use the fish order\'s date (%s)', 'fishotel-misc-plugin' ), Dates::us( $fh_batch ) ) );
								?>
							</button>
						<?php endif; ?>
					<?php endif; ?>
				</p>
			<?php endforeach; ?>
			<ul class="fh-cr-tie__groups">
				<?php foreach ( $fh_tl['could'] as $fh_tc ) : ?>
					<li>
						<label><input type="checkbox" class="fh-cr-tie-tick" data-line="<?php echo esc_attr( $fh_tl['id'] ); ?>" data-head="<?php echo esc_attr( $fh_tc['head'] ); ?>" data-arrived="<?php echo esc_attr( $fh_tc['arrived'] ); ?>" <?php checked( $fh_tc['ticked'] ); ?>> <?php echo esc_html( $fh_tc['text'] ); ?></label>
						<?php if ( $fh_tc['why'] ) : ?>
							<span class="fh-cr-sub fh-cr-sub--inline"><?php echo esc_html( '(' . __( 'not ticked by itself:', 'fishotel-misc-plugin' ) . ' ' . implode( '; ', $fh_tc['why'] ) . ')' ); ?></span>
						<?php endif; ?>
						<?php if ( $fh_tc['warn'] ) : ?>
							<ul class="fh-cr-tie__warn">
								<?php foreach ( $fh_tc['warn'] as $fh_tw ) : ?>
									<li><?php echo esc_html( $fh_tw ); ?></li>
								<?php endforeach; ?>
							</ul>
						<?php endif; ?>
					</li>
				<?php endforeach; ?>
			</ul>
			<?php if ( '' !== $fh_tl['note'] ) : ?>
				<p class="fh-cr-sub"><?php echo esc_html( $fh_tl['note'] ); ?></p>
			<?php endif; ?>
			<?php if ( $fh_tp['others'] ) : ?>
				<label class="screen-reader-text" for="fh-cr-tie-other-<?php echo esc_attr( $fh_tl['id'] ); ?>"><?php esc_html_e( 'Another group…', 'fishotel-misc-plugin' ); ?></label>
				<select class="fh-cr-input fh-cr-tie-other" id="fh-cr-tie-other-<?php echo esc_attr( $fh_tl['id'] ); ?>" data-line="<?php echo esc_attr( $fh_tl['id'] ); ?>">
					<option value=""><?php esc_html_e( 'Another group…', 'fishotel-misc-plugin' ); ?></option>
					<?php foreach ( $fh_tp['others'] as $fh_head => $fh_text ) : ?>
						<option value="<?php echo esc_attr( (int) $fh_head ); ?>" data-arrived="<?php echo esc_attr( (int) ( $fh_tp['arrived'][ $fh_head ] ?? 0 ) ); ?>"><?php echo esc_html( $fh_text ); ?></option>
					<?php endforeach; ?>
				</select>
			<?php endif; ?>
			<p class="fh-cr-tie__count" aria-live="polite"></p>
		</div>
	<?php endforeach; ?>

	<p class="fh-cr-tie__actions">
		<button type="button" class="button button-primary fh-cr-tie-go" disabled><?php esc_html_e( 'Tie the ticked groups to this order', 'fishotel-misc-plugin' ); ?></button>
	</p>
</div>
