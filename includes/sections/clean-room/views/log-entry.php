<?php
/**
 * One entry of the tank log open on the History tab (0.46.44): the form
 * that changes it, or the question before it is removed. Drawn only when
 * the address names one. js/temp-tanks-admin.js posts it.
 *
 * @package FisHotel\Misc\Sections\Clean_Room
 *
 * @var array $log Log_Edit::history().
 */

defined( 'ABSPATH' ) || exit;

use FisHotel\Misc\Dates;
use FisHotel\Misc\Sections\Clean_Room\Admin_Temp;
use FisHotel\Misc\Sections\Clean_Room\Log_Edit;

$fh_open = $log['open'];
if ( null === $fh_open ) {
	return;
}
$fh_from  = (string) $log['asked']['from'];
$fh_close = 'todo' === $fh_from ? Admin_Temp::todo_url() : Log_Edit::history_url( $log['args'] );
$fh_entry = $fh_open['entry'] ?? null;
?>
<section class="fh-cr-log-open" aria-labelledby="fh-cr-log-open-title">
	<?php if ( '' !== (string) $fh_open['why'] ) : ?>
		<p id="fh-cr-log-open-title"><?php echo esc_html( $fh_open['why'] ); ?> <a href="<?php echo esc_url( $fh_close ); ?>"><?php esc_html_e( 'Close', 'fishotel-misc-plugin' ); ?></a></p>
	<?php else : ?>
		<h3 id="fh-cr-log-open-title"><?php echo esc_html( sprintf( 'edit' === $fh_open['verb'] ? /* translators: 1: the entry, 2: date, 3: the water */ __( 'Edit: %1$s of %2$s, %3$s', 'fishotel-misc-plugin' ) : /* translators: 1: the entry, 2: date, 3: the water */ __( 'Remove: %1$s of %2$s, %3$s', 'fishotel-misc-plugin' ), $fh_entry['text'], Dates::us( $fh_entry['day'] ), $fh_open['where'] ) ); ?></h3>
		<form class="fh-cr-log-form" data-act="<?php echo esc_attr( 'edit' === $fh_open['verb'] ? 'log_edit' : 'log_remove' ); ?>" data-id="<?php echo esc_attr( $fh_entry['id'] ); ?>" data-sig="<?php echo esc_attr( $fh_entry['sig'] ); ?>" data-from="<?php echo esc_attr( $fh_from ); ?>"<?php foreach ( $log['args'] as $fh_arg => $fh_val ) : ?> data-<?php echo esc_attr( $fh_arg ); ?>="<?php echo esc_attr( $fh_val ); ?>"<?php endforeach; ?> onsubmit="return false;">
			<?php if ( 'edit' === $fh_open['verb'] ) : ?>
				<label><?php esc_html_e( 'Day', 'fishotel-misc-plugin' ); ?>
					<input type="date" name="day" class="fh-cr-input" required min="<?php echo esc_attr( min( $fh_entry['min'], $fh_entry['day'] ) ); ?>" max="<?php echo esc_attr( max( $fh_entry['max'], $fh_entry['day'] ) ); ?>" value="<?php echo esc_attr( $fh_entry['day'] ); ?>"></label>
				<?php if ( 'dose' === $fh_entry['kind'] ) : ?>
					<label><?php esc_html_e( 'Amount', 'fishotel-misc-plugin' ); ?>
						<input type="text" inputmode="decimal" autocomplete="off" size="6" maxlength="8" name="amount" class="fh-cr-input" value="<?php echo esc_attr( $fh_entry['amount'] ); ?>"></label>
					<select name="unit" class="fh-cr-input" aria-label="<?php esc_attr_e( 'Unit', 'fishotel-misc-plugin' ); ?>">
						<?php foreach ( $fh_entry['units'] as $fh_unit ) : ?>
							<option value="<?php echo esc_attr( $fh_unit ); ?>"<?php echo $fh_unit === $fh_entry['unit'] ? ' selected' : ''; ?>><?php echo esc_html( $fh_unit ); ?></option>
						<?php endforeach; ?>
					</select>
				<?php elseif ( 'copper' === $fh_entry['kind'] ) : ?>
					<label><?php esc_html_e( 'Reading', 'fishotel-misc-plugin' ); ?>
						<input type="text" inputmode="decimal" autocomplete="off" size="6" maxlength="8" name="value" class="fh-cr-input" value="<?php echo esc_attr( $fh_entry['value'] ); ?>"></label>
				<?php elseif ( 'note' === $fh_entry['kind'] ) : ?>
					<label class="fh-cr-log-form__note"><?php esc_html_e( 'Note', 'fishotel-misc-plugin' ); ?>
						<textarea name="note" class="fh-cr-input" rows="3" maxlength="2000"><?php echo esc_textarea( $fh_entry['note'] ); ?></textarea></label>
				<?php endif; ?>
				<button type="submit" class="button button-primary"><?php esc_html_e( 'Save', 'fishotel-misc-plugin' ); ?></button>
				<a href="<?php echo esc_url( $fh_close ); ?>"><?php esc_html_e( 'Cancel', 'fishotel-misc-plugin' ); ?></a>
				<?php if ( '' !== $fh_entry['hint'] ) : ?>
					<p class="fh-cr-sub"><?php echo esc_html( $fh_entry['hint'] ); ?></p>
				<?php endif; ?>
				<p class="fh-cr-sub"><?php esc_html_e( 'Wrong medication or wrong building? Remove it and log the right one.', 'fishotel-misc-plugin' ); ?>
					<a href="<?php echo esc_url( Log_Edit::history_url( $log['args'] + array( 'remove' => (string) $fh_entry['id'], 'from' => $fh_from ) ) ); ?>"><?php esc_html_e( 'Remove', 'fishotel-misc-plugin' ); ?></a></p>
			<?php else : ?>
				<p><?php echo esc_html( $fh_entry['ask'] ); ?></p>
				<button type="submit" class="button button-primary"><?php esc_html_e( 'Yes, remove it', 'fishotel-misc-plugin' ); ?></button>
				<a class="button" href="<?php echo esc_url( $fh_close ); ?>"><?php esc_html_e( 'No, keep it', 'fishotel-misc-plugin' ); ?></a>
			<?php endif; ?>
		</form>
	<?php endif; ?>
</section>
