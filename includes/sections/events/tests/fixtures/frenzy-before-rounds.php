<?php
/**
 * frenzy.html as it was before 0.46.36.1 (the old plugin's file): the
 * rounds limit's lines taken back out, so pages-test.php and
 * snapshot-test.php can still say that everything else is the old file
 * byte for byte.
 *
 * @package FisHotel\Misc\Sections\Events
 */

/**
 * The 0.46.36.1 pieces: [ as the file has them now, as they were ].
 *
 * @return array[]
 */
function fh_frenzy_rounds_pieces() {
	return array(
		array(
<<<'FHE'
      <p class="best" id="roundsLeft" hidden></p>

FHE
			,
			''
		),
		array(
<<<'FHE'
let token = null, open = true, refused = '', quota = null;

FHE
			,
<<<'FHE'
let token = null, open = true;

FHE
		),
		array(
<<<'FHE'
onRoundStart = () => {
  token = null; refused = ''; quota = null;
  if (open) call('/start', {}).then(j => { token = j.token; quota = typeof j.left === 'number' ? {left: j.left, wait: +j.wait || 1, at: Date.now()} : null; })
    .catch(e => { refused = e.code && e.message !== 'Request failed' ? e.message : ''; });
};
onRoundEnd = async () => {
  const el = $('rank'), q = quota, ln = $('roundsLeft');
  ln.hidden = true; ln.textContent = '';
  if (!open) { el.textContent = 'Scores are closed, so this round was not saved.'; return; }
  if (!token) { el.textContent = refused ? 'This round was not saved: ' + refused : 'This round could not be saved. Check your connection and play again.'; return; }

FHE
			,
<<<'FHE'
onRoundStart = () => { token = null; if (open) call('/start', {}).then(j => { token = j.token; }).catch(() => {}); };
onRoundEnd = async () => {
  const el = $('rank');
  if (!open) { el.textContent = 'Scores are closed, so this round was not saved.'; return; }
  if (!token) { el.textContent = 'This round could not be saved. Check your connection and play again.'; return; }

FHE
		),
		array(
<<<'FHE'
    if (q && q.left <= 5) {
      const m = Math.max(1, q.wait - Math.floor((Date.now() - q.at) / 60000));
      ln.textContent = q.left > 0 ? q.left + (q.left === 1 ? ' round' : ' rounds') + ' left this hour.' : 'That was the last round this hour. Scores save again in ' + m + (m === 1 ? ' minute.' : ' minutes.');
      ln.hidden = false;
    }

FHE
			,
			''
		),
	);
}

/**
 * The text with the 0.46.36.1 pieces taken back out; null when a piece
 * is not there exactly once.
 *
 * @param string $text frenzy.html as it is.
 * @return string|null
 */
function fh_frenzy_before_rounds( $text ) {
	foreach ( fh_frenzy_rounds_pieces() as $p ) {
		if ( 1 !== substr_count( $text, $p[0] ) ) {
			return null;
		}
		$text = str_replace( $p[0], $p[1], $text );
	}
	return $text;
}
