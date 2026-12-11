<?php
/** Rounds & question allocation tab. Included from competitions.php ($c, $locked available). */
defined( 'ABSPATH' ) || exit;

$rounds = TQC_Round_Manager::all( $c['id'] );
$teams  = TQC_Team_Manager::competition_teams( $c['id'] );
$tnames = array();
foreach ( $teams as $t ) {
	$tnames[ $t['id'] ] = $t['name'];
}
$quizzes = TQC_QSM_Adapter::get_quizzes();
$rtitles = array();
foreach ( $rounds as $rr ) {
	$rtitles[ $rr['id'] ] = $rr['title'];
}
$modes = array( 'top_n' => __( 'Top N teams by score', 'tqc' ), 'min_score' => __( 'Minimum qualifying score', 'tqc' ), 'combined' => __( 'Minimum score AND top N', 'tqc' ), 'manual' => __( 'Manual qualification by host', 'tqc' ) );
$tbs   = array( 'a' => __( 'Score, then more correct, then fewer incorrect, then host decides', 'tqc' ), 'b' => __( 'Score, then fewer incorrect, then more correct, then host decides', 'tqc' ), 'c' => __( 'Score only, then host decides', 'tqc' ) );
?>
<?php if ( $locked ) : ?><p class="description"><?php esc_html_e( 'The competition has started. Rounds that have not begun can still be configured, allocated and have their questions replaced; started rounds are read-only. Rounds are started, ended and published from the Host Panel.', 'tqc' ); ?></p><?php endif; ?>
<p class="description"><?php esc_html_e( 'Give every round its own QSM quiz. Questions used in one round are never used again in this competition. Reserve (tie-breaker) quizzes are created from the Host Panel when teams tie.', 'tqc' ); ?></p>
<?php foreach ( $rounds as $r ) :
	$editable = in_array( $r['status'], array( 'draft', 'allocated' ), true );
	$tb       = (array) $r['tiebreak'];
	$tbkey    = ( $tb === array( 'score', 'incorrect', 'correct', 'manual' ) ) ? 'b' : ( ( $tb === array( 'score', 'manual' ) || $tb === array( 'score' ) ) ? 'c' : 'a' );
	$plan     = $editable ? TQC_Question_Allocator::plan( $r['id'] ) : null;
	$cat_eff  = TQC_QSM_Adapter::is_available() ? TQC_Round_Manager::effective_categories( $r, $c ) : null;
	$cat_label = $cat_eff ? ( 'selected' === $cat_eff['mode'] ? implode( ', ', $cat_eff['categories'] ) : __( 'All categories', 'tqc' ) ) : '';
	if ( $cat_eff && 'competition' === $cat_eff['source'] ) {
		$cat_label .= ' (' . __( 'from the competition', 'tqc' ) . ')';
	}
	$cat_bad = $plan && $plan['available'] < $plan['needed'];
	?>
	<div class="tqc-card tqc-round" id="round-<?php echo (int) $r['id']; ?>">
		<h2><?php echo esc_html( $r['title'] ); ?> <?php echo tqc_badge( $r['status'] ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
			<?php if ( 'reserve' === $r['kind'] ) : ?><span class="tqc-badge tqc-badge-reserve"><?php echo esc_html( sprintf( /* translators: %s parent round */ __( 'Reserve quiz for %s', 'tqc' ), $rtitles[ $r['parent_round_id'] ] ?? '#' . $r['parent_round_id'] ) ); ?></span><?php endif; ?>
			<?php if ( TQC_Round_Manager::is_published( $r ) ) : ?><span class="tqc-badge"><?php esc_html_e( 'Results published', 'tqc' ); ?></span><?php elseif ( 'review' === $r['status'] ) : ?><span class="tqc-badge"><?php esc_html_e( 'Ended - results private', 'tqc' ); ?></span><?php endif; ?>
		</h2>
		<?php echo TQC_Admin::form_open( 'round_save', array( 'competition_id' => $c['id'], 'round_id' => $r['id'], 'tab' => 'rounds' ) ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
		<fieldset <?php disabled( ! $editable ); ?>>
			<div class="tqc-grid tqc-grid-4">
				<label><?php esc_html_e( 'Round title', 'tqc' ); ?><input type="text" name="title" value="<?php echo esc_attr( $r['title'] ); ?>"></label>
				<label><?php esc_html_e( 'Questions per team', 'tqc' ); ?><input type="number" min="1" max="50" name="questions_per_team" value="<?php echo (int) $r['questions_per_team']; ?>"></label>
				<?php if ( ! empty( $c['settings']['general_enabled'] ) && 'reserve' !== $r['kind'] ) : $rg = TQC_QSM_Adapter::sanitize_pool( $r['pool'] )['general_every']; ?>
					<label title="<?php esc_attr_e( 'Blank = use the competition setting. 0 = no general audience question in this round.', 'tqc' ); ?>"><?php esc_html_e( 'General audience after every N questions', 'tqc' ); ?><input type="number" min="0" max="50" name="pool[general_every]" value="<?php echo '' === $rg ? '' : (int) $rg; ?>" placeholder="<?php echo (int) ( $c['settings']['general_every'] ?? 6 ); ?>"></label>
				<?php endif; ?>
				<label><?php esc_html_e( 'Seconds per question', 'tqc' ); ?><input type="number" min="5" max="3600" name="time_limit" value="<?php echo (int) $r['time_limit']; ?>"></label>
				<label><?php esc_html_e( 'Rank by', 'tqc' ); ?><select name="rank_basis"><option value="round" <?php selected( $r['rank_basis'], 'round' ); ?>><?php esc_html_e( 'This round only', 'tqc' ); ?></option><option value="cumulative" <?php selected( $r['rank_basis'], 'cumulative' ); ?>><?php esc_html_e( 'Cumulative total', 'tqc' ); ?></option></select></label>
			</div>
			<div class="tqc-grid tqc-grid-2">
				<label><?php esc_html_e( 'QSM quiz for this round', 'tqc' ); ?>
					<select name="qsm_quiz_id">
						<option value="0"><?php esc_html_e( '- Use the question pool settings below -', 'tqc' ); ?></option>
						<?php foreach ( $quizzes as $qz ) : ?><option value="<?php echo (int) $qz['id']; ?>" <?php selected( (int) $r['qsm_quiz_id'], (int) $qz['id'] ); ?>><?php echo esc_html( $qz['name'] . ' (' . (int) $qz['questions'] . ')' ); ?></option><?php endforeach; ?>
					</select>
				</label>
				<div>
					<input type="hidden" name="teams_explicit" value="1">
					<span><?php esc_html_e( 'Participating teams', 'tqc' ); ?></span>
					<?php
					$sel = $r['team_ids'] ? $r['team_ids'] : array_map( function ( $t ) {
						return (int) $t['id'];
					}, TQC_Question_Allocator::round_teams( $c['id'], $r ) );
					foreach ( $teams as $t ) :
						?>
						<label class="tqc-teamcheck"><input type="checkbox" name="team_ids[]" value="<?php echo (int) $t['id']; ?>" <?php checked( in_array( (int) $t['id'], $sel, true ) ); ?>> <?php echo esc_html( $t['name'] ); ?><?php echo 'eliminated' === $t['comp_status'] ? ' <em>(' . esc_html__( 'disqualified', 'tqc' ) . ')</em>' : ''; ?></label>
					<?php endforeach; ?>
				</div>
			</div>
			<h4><?php esc_html_e( 'Scoring override (leave blank to inherit the competition defaults)', 'tqc' ); ?></h4>
			<?php tqc_scoring_fields( $r['scoring'], $c['settings']['scoring'] ); ?>
			<h4><?php esc_html_e( 'Qualification rules (advisory)', 'tqc' ); ?></h4>
			<p class="description"><?php esc_html_e( 'After a round ends these rules are pre-selected on the host panel. The host can change any team before publishing. Teams tied at the cut-off are left for the host or a reserve quiz.', 'tqc' ); ?></p>
			<div class="tqc-grid tqc-grid-4">
				<label><?php esc_html_e( 'Mode', 'tqc' ); ?><select name="qual_mode"><?php foreach ( $modes as $k => $l ) : ?><option value="<?php echo esc_attr( $k ); ?>" <?php selected( $r['qual_mode'], $k ); ?>><?php echo esc_html( $l ); ?></option><?php endforeach; ?></select></label>
				<label><?php esc_html_e( 'Teams advancing (N)', 'tqc' ); ?><input type="number" min="0" name="qual_n" value="<?php echo (int) $r['qual_n']; ?>"></label>
				<label><?php esc_html_e( 'Minimum score', 'tqc' ); ?><input type="number" name="qual_min_score" value="<?php echo (int) $r['qual_min_score']; ?>"></label>
				<label><?php esc_html_e( 'Tie-break rule', 'tqc' ); ?><select name="tiebreak"><?php foreach ( $tbs as $k => $l ) : ?><option value="<?php echo esc_attr( $k ); ?>" <?php selected( $tbkey, $k ); ?>><?php echo esc_html( $l ); ?></option><?php endforeach; ?></select></label>
			</div>
			<p class="description"><?php esc_html_e( 'A tie across the qualification cut-off is never resolved automatically: the host chooses before confirming.', 'tqc' ); ?></p>
			<?php if ( $cat_eff ) : ?>
				<p class="tqc-plan <?php echo $cat_bad ? 'tqc-bad' : ''; ?>">
					<strong><?php esc_html_e( 'Question categories:', 'tqc' ); ?></strong>
					<?php echo esc_html( $cat_label ); ?>
					<?php if ( ! $editable ) : ?><em>(<?php esc_html_e( 'locked since the round started', 'tqc' ); ?>)</em><?php endif; ?>
					<?php if ( $plan ) : ?><br><?php echo esc_html( sprintf( /* translators: 1 eligible, 2 needed */ __( '%1$d eligible questions in these categories; %2$d needed.', 'tqc' ), $plan['in_categories'], $plan['needed'] ) ); ?><?php endif; ?>
					<?php if ( $cat_bad ) : ?><br><strong><?php esc_html_e( 'Warning: the selected categories do not contain enough questions. The round cannot start until you add questions, pick more categories or reduce the questions per team.', 'tqc' ); ?></strong><?php endif; ?>
				</p>
			<?php endif; ?>
			<details <?php echo $editable ? '' : 'open'; ?>><summary><?php esc_html_e( 'Question categories and pool override for this round (optional)', 'tqc' ); ?></summary>
				<?php tqc_pool_fields( TQC_QSM_Adapter::sanitize_pool( $r['pool'] ), false, true ); ?></details>
		</fieldset>
		<p>
			<?php if ( $editable ) : ?><button class="button button-primary"><?php esc_html_e( 'Save round', 'tqc' ); ?></button><?php endif; ?>
		</p>
		</form>
		<?php if ( $editable && 'completed' !== $c['status'] && count( $rounds ) > 1 ) { echo TQC_Admin::button_form( 'round_delete', array( 'competition_id' => $c['id'], 'round_id' => $r['id'], 'tab' => 'rounds' ), __( 'Delete round', 'tqc' ), 'button button-link-delete', __( 'Delete this round?', 'tqc' ) ); } // phpcs:ignore WordPress.Security.EscapeOutput ?>

		<?php if ( 'reserve' !== $r['kind'] && ! $editable && 'active' !== $r['status'] ) : ?>
			<div class="tqc-rerun">
				<strong><?php esc_html_e( 'Run this round again', 'tqc' ); ?></strong>
				<span class="description"><?php esc_html_e( 'Clears this round\'s scores and answers (and those of every later round), saves them under Previous runs, and puts the round back before it starts.', 'tqc' ); ?></span>
				<?php
				echo TQC_Admin::button_form( 'round_rerun', array( 'competition_id' => $c['id'], 'round_id' => $r['id'], 'keep' => 1, 'tab' => 'rounds' ), __( 'Re-run with the same questions', 'tqc' ), 'button', __( 'Reset this round and every later round, and run it again with the same questions?', 'tqc' ) ); // phpcs:ignore WordPress.Security.EscapeOutput
				echo TQC_Admin::button_form( 'round_rerun', array( 'competition_id' => $c['id'], 'round_id' => $r['id'], 'keep' => 0, 'tab' => 'rounds' ), __( 'Re-run with new questions', 'tqc' ), 'button', __( 'Reset this round and every later round, and draw new questions?', 'tqc' ) ); // phpcs:ignore WordPress.Security.EscapeOutput
				?>
			</div>
		<?php elseif ( 'active' === $r['status'] ) : ?>
			<p class="description"><?php esc_html_e( 'This round is running. End it from the Host Panel to be able to run it again.', 'tqc' ); ?></p>
		<?php endif; ?>

		<h3><?php esc_html_e( 'Question allocation', 'tqc' ); ?></h3>
		<?php if ( $editable && $plan ) : ?>
			<p class="tqc-plan <?php echo ( $plan['shortage'] > 0 ) ? 'tqc-bad' : ''; ?>">
				<?php echo esc_html( sprintf( /* translators: 1 teams, 2 per team, 3 needed, 4 available, 5 excluded */ __( '%1$d teams x %2$d questions = %3$d needed; %4$d eligible questions available (%5$d excluded as used in earlier rounds).', 'tqc' ), $plan['teams'], $plan['per_team'], $plan['needed'], $plan['available'], $plan['excluded_used'] ) ); ?>
				<?php if ( ! empty( $plan['general_needed'] ) ) : ?><br><?php echo esc_html( sprintf( /* translators: 1 needed 2 available */ __( 'General audience questions: %1$d needed, %2$d available.', 'tqc' ), $plan['general_needed'], $plan['general_available'] ) ); ?><?php if ( $plan['general_available'] < $plan['general_needed'] ) : ?> <strong class="tqc-bad"><?php esc_html_e( 'Not enough general audience questions: add some to that category or lower the count.', 'tqc' ); ?></strong><?php endif; ?><?php endif; ?>
				<?php if ( $plan['shortage'] > 0 ) : ?><strong> <?php echo esc_html( sprintf( /* translators: %d shortage */ __( 'Shortage: %d. The round cannot start until you add questions or reduce the quantity.', 'tqc' ), $plan['shortage'] ) ); ?></strong><?php endif; ?>
			</p>
			<?php if ( 'draft' === $r['status'] ) : ?><p class="description"><?php esc_html_e( 'If you do not allocate in advance, questions are drawn automatically when the host starts this round.', 'tqc' ); ?></p><?php endif; ?>
			<p>
				<?php if ( 'draft' === $r['status'] ) { echo TQC_Admin::button_form( 'round_allocate', array( 'competition_id' => $c['id'], 'round_id' => $r['id'], 'tab' => 'rounds' ), __( 'Allocate questions', 'tqc' ), 'button button-primary' ); // phpcs:ignore WordPress.Security.EscapeOutput
				} else { echo TQC_Admin::button_form( 'round_allocate', array( 'competition_id' => $c['id'], 'round_id' => $r['id'], 'tab' => 'rounds', 'reallocate' => 1 ), __( 'Re-allocate (new random draw)', 'tqc' ), 'button', __( 'Discard the saved allocation and draw new questions?', 'tqc' ) ); } // phpcs:ignore WordPress.Security.EscapeOutput ?>
			</p>
		<?php endif; ?>
		<?php
		$allocs = TQC_Question_Allocator::for_round( $r['id'] );
		if ( $allocs ) :
			$by = array();
			foreach ( $allocs as $a ) {
				$by[ $a['team_id'] ][ $a['seq'] ] = $a;
			}
			$missing = $editable ? TQC_Question_Allocator::missing_sources( $r['id'] ) : array();
			?>
			<?php $gen_rows = array_values( array_filter( $allocs, function ( $a ) { return (int) $a['team_id'] < 1; } ) ); $by = array_filter( $by, function ( $k ) { return (int) $k > 0; }, ARRAY_FILTER_USE_KEY ); if ( $gen_rows ) : ?>
				<p><strong><?php esc_html_e( 'General audience questions (no points):', 'tqc' ); ?></strong> <?php foreach ( $gen_rows as $gr ) : ?><code>#<?php echo (int) $gr['qsm_question_id']; ?></code> <?php endforeach; ?></p>
			<?php endif; ?>
			<table class="widefat striped tqc-alloc"><thead><tr><th><?php esc_html_e( 'Team', 'tqc' ); ?></th><?php for ( $q = 1; $q <= $r['questions_per_team']; $q++ ) : ?><th><?php echo esc_html( 'Q' . $q ); ?></th><?php endfor; ?></tr></thead><tbody>
			<?php foreach ( $by as $tid => $cells ) : ?>
				<tr><th><?php echo esc_html( $tnames[ $tid ] ?? '#' . $tid ); ?></th>
				<?php for ( $q = 1; $q <= $r['questions_per_team']; $q++ ) : $a = $cells[ $q ] ?? null; ?>
					<td><?php if ( $a ) : ?>
						<code>#<?php echo (int) $a['qsm_question_id']; ?></code> <small><?php echo esc_html( $a['snapshot']['type_label'] ?? '' ); ?></small><br>
						<span dir="auto"><?php echo esc_html( $a['snapshot']['public']['title'] ?? '' ); ?></span>
						<?php if ( in_array( $a['id'], $missing, true ) ) : ?><br><span class="tqc-bad"><?php esc_html_e( 'Source missing in QSM - snapshot will be used', 'tqc' ); ?></span><?php endif; ?>
						<?php if ( $editable ) : ?>
							<?php echo TQC_Admin::form_open( 'allocation_replace', array( 'competition_id' => $c['id'], 'allocation_id' => $a['id'], 'tab' => 'rounds' ), 'class="tqc-replace"' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
								<input type="number" min="1" name="question_id" placeholder="<?php esc_attr_e( 'QSM ID', 'tqc' ); ?>" required>
								<button class="button button-small"><?php esc_html_e( 'Replace', 'tqc' ); ?></button>
								<div class="tqc-qsearch" data-tqc-qsearch></div>
							</form>
						<?php endif; ?>
					<?php endif; ?></td>
				<?php endfor; ?></tr>
			<?php endforeach; ?></tbody></table>
		<?php elseif ( ! $editable ) : ?><p class="description"><?php esc_html_e( 'No allocation recorded.', 'tqc' ); ?></p><?php endif; ?>
	</div>
<?php endforeach; ?>
<?php if ( 'completed' !== $c['status'] ) { echo TQC_Admin::button_form( 'round_add', array( 'competition_id' => $c['id'], 'tab' => 'rounds' ), __( 'Add round', 'tqc' ), 'button button-secondary' ); } // phpcs:ignore WordPress.Security.EscapeOutput ?>
