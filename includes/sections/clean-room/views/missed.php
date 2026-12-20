<?php
/**
 * To do — what was missed in quarantine (0.46.39): the red box first on
 * the page, drawn only when something is open. Each line says what was
 * missed and when, and offers its answers (Missed::offers()): each a small
 * form with only what it needs — a day (a native date box held to the days
 * it may be), an amount, a reading, a reason. The server works the line
 * out again before it writes (Missed::answer()). The answers of the last
 * days stay below, grey, each with "Take back"; with nothing open they
 * stand alone, grey (no red box).
 *
 * @package FisHotel\Misc\Sections\Clean_Room
 *
 * @var array  $missed   Missed::room(): items (water, where, kind, text …), count, answered.
 * @var string $today    Site date.
 * @var array  $settings Settings.
 */

defined( 'ABSPATH' ) || exit;

use FisHotel\Misc\Dates;
use FisHotel\Misc\Sections\Clean_Room\Medications;
use FisHotel\Misc\Sections\Clean_Room\Missed;

$fh_missed_by = array();
foreach ( (array) ( $missed['items'] ?? array() ) as $fh_item ) {
	$fh_missed_by[ (string) $fh_item['water'] ][] = $fh_item;
}
?>
<?php if ( ! empty( $missed['count'] ) ) : ?>
<section id="fh-missed" class="fh-cr-missed" role="alert" aria-labelledby="fh-missed-title">
	<h2 id="fh-missed-title" class="fh-cr-missed__title"><?php echo esc_html( sprintf( /* translators: %d: missed steps */ __( 'Missed — each one needs an answer (%d)', 'fishotel-misc-plugin' ), (int) $missed['count'] ) ); ?></h2>
	<p class="fh-cr-missed__lead"><?php esc_html_e( 'Nothing here moves by itself. History keeps every answer.', 'fishotel-misc-plugin' ); ?></p>
	<?php foreach ( $fh_missed_by as $fh_water => $fh_items ) : ?>
		<ul class="fh-cr-missed__list" data-water="<?php echo esc_attr( $fh_water ); ?>">
			<?php foreach ( $fh_items as $fh_item ) : ?>
				<li class="fh-cr-missed__item is-<?php echo esc_attr( str_replace( '_', '-', (string) $fh_item['kind'] ) ); ?>" data-id="<?php echo esc_attr( (string) $fh_item['id'] ); ?>"><?php echo esc_html( (string) $fh_item['text'] ); ?>
					<div class="fh-cr-missed__answers">
						<?php foreach ( Missed::offers( $fh_item, (string) $today, (array) $settings ) as $fh_offer ) : ?>
							<form class="fh-cr-missed__form" data-verb="<?php echo esc_attr( $fh_offer['verb'] ); ?>" data-id="<?php echo esc_attr( (string) $fh_item['id'] ); ?>" data-sig="<?php echo esc_attr( Missed::sig( $fh_item ) ); ?>">
								<?php if ( null !== $fh_offer['date'] ) : ?>
									<input type="date" class="fh-cr-missed__date" name="date" required min="<?php echo esc_attr( $fh_offer['date']['min'] ); ?>" max="<?php echo esc_attr( $fh_offer['date']['max'] ); ?>" value="<?php echo esc_attr( $fh_offer['date']['value'] ); ?>" aria-label="<?php esc_attr_e( 'Day', 'fishotel-misc-plugin' ); ?>">
								<?php endif; ?>
								<?php if ( null !== $fh_offer['amount'] ) : ?>
									<input type="number" class="fh-cr-missed__amount" name="amount" min="0" step="any"<?php echo empty( $fh_offer['amount']['optional'] ) ? ' required' : ''; ?> placeholder="<?php echo esc_attr( empty( $fh_offer['amount']['optional'] ) ? __( 'amount', 'fishotel-misc-plugin' ) : __( 'amount, if none is logged that day', 'fishotel-misc-plugin' ) ); ?>" aria-label="<?php esc_attr_e( 'Amount', 'fishotel-misc-plugin' ); ?>">
									<select name="unit" aria-label="<?php esc_attr_e( 'Unit', 'fishotel-misc-plugin' ); ?>">
										<?php foreach ( Medications::UNITS as $fh_unit ) : ?>
											<option value="<?php echo esc_attr( $fh_unit ); ?>"<?php echo $fh_unit === (string) $fh_offer['amount']['unit'] ? ' selected' : ''; ?>><?php echo esc_html( $fh_unit ); ?></option>
										<?php endforeach; ?>
									</select>
								<?php endif; ?>
								<?php if ( ! empty( $fh_offer['value'] ) ) : ?>
									<input type="number" class="fh-cr-missed__value" name="value" min="0" max="10" step="0.01" required placeholder="<?php esc_attr_e( 'reading', 'fishotel-misc-plugin' ); ?>" aria-label="<?php esc_attr_e( 'Copper reading', 'fishotel-misc-plugin' ); ?>">
								<?php endif; ?>
								<?php if ( ! empty( $fh_offer['reason'] ) ) : ?>
									<input type="text" class="fh-cr-missed__reason" name="reason" minlength="3" maxlength="200" required placeholder="<?php esc_attr_e( 'why? a few words', 'fishotel-misc-plugin' ); ?>" aria-label="<?php esc_attr_e( 'Why it was not done', 'fishotel-misc-plugin' ); ?>">
								<?php endif; ?>
								<button type="submit" class="button button-small"><?php echo esc_html( $fh_offer['label'] ); ?></button>
							</form>
						<?php endforeach; ?>
					</div>
				</li>
			<?php endforeach; ?>
		</ul>
	<?php endforeach; ?>
<?php else : ?>
<section id="fh-missed" class="fh-cr-missed fh-cr-missed--quiet" aria-labelledby="fh-missed-answered-title">
<?php endif; ?>
	<?php if ( ! empty( $missed['answered'] ) ) : ?>
		<h3 id="fh-missed-answered-title" class="fh-cr-missed__subtitle"><?php esc_html_e( 'Answered lately', 'fishotel-misc-plugin' ); ?></h3>
		<ul class="fh-cr-missed__answered">
			<?php foreach ( (array) $missed['answered'] as $fh_answer ) : ?>
				<li class="fh-cr-missed__done"><?php echo esc_html( (string) $fh_answer['text'] ); ?> <span class="fh-cr-muted">(<?php echo esc_html( Dates::us( (string) $fh_answer['day'] ) ); ?>)</span> <button type="button" class="button-link fh-cr-missed-off" data-row="<?php echo esc_attr( (string) (int) $fh_answer['id'] ); ?>"><?php esc_html_e( 'Take back', 'fishotel-misc-plugin' ); ?></button></li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>
</section>
