<?php
/** "Live & Links" and "Results & History" tabs. Included from competitions.php. */
defined( 'ABSPATH' ) || exit;

if ( 'live' === $tab ) :
	$nl_key  = 'tqc_newlink_' . get_current_user_id() . '_' . $c['id'];
	$newlink = get_transient( $nl_key );
	if ( $newlink ) {
		delete_transient( $nl_key );
	}
	$tokens = TQC_Security::list_tokens( $c['id'] );
	$st     = $c['status'];
	$rounds = TQC_Round_Manager::all( $c['id'] );
	?>
	<div class="tqc-card">
		<h2><?php esc_html_e( 'Lifecycle', 'tqc' ); ?>: <?php echo tqc_badge( $st ); // phpcs:ignore WordPress.Security.EscapeOutput ?></h2>
		<p class="description"><?php esc_html_e( 'Draft > Ready > Active <> Paused > Completed. Starting the competition makes it live; the host then starts, ends and publishes each round (and any reserve quiz) from the Host Panel.', 'tqc' ); ?></p>
		<p class="tqc-actions">
			<?php
			if ( 'draft' === $st ) { echo TQC_Admin::button_form( 'comp_ready', array( 'competition_id' => $c['id'], 'tab' => 'live' ), __( 'Mark Ready', 'tqc' ), 'button button-primary' ); } // phpcs:ignore WordPress.Security.EscapeOutput
			if ( 'ready' === $st ) {
				echo TQC_Admin::button_form( 'comp_start', array( 'competition_id' => $c['id'], 'tab' => 'live' ), __( 'Start competition', 'tqc' ), 'button button-primary', __( 'Start the competition now? No round starts until the host chooses one.', 'tqc' ) ); // phpcs:ignore WordPress.Security.EscapeOutput
				echo TQC_Admin::button_form( 'comp_draft', array( 'competition_id' => $c['id'], 'tab' => 'live' ), __( 'Back to Draft', 'tqc' ), 'button' ); // phpcs:ignore WordPress.Security.EscapeOutput
			}
			if ( 'active' === $st ) { echo TQC_Admin::button_form( 'comp_pause', array( 'competition_id' => $c['id'], 'tab' => 'live' ), __( 'Pause', 'tqc' ), 'button' ); } // phpcs:ignore WordPress.Security.EscapeOutput
			if ( 'paused' === $st ) { echo TQC_Admin::button_form( 'comp_resume', array( 'competition_id' => $c['id'], 'tab' => 'live' ), __( 'Resume', 'tqc' ), 'button button-primary' ); } // phpcs:ignore WordPress.Security.EscapeOutput
			if ( in_array( $st, array( 'active', 'paused' ), true ) ) {
				echo TQC_Admin::button_form( 'comp_complete', array( 'competition_id' => $c['id'], 'tab' => 'live' ), __( 'Complete', 'tqc' ), 'button', __( 'Complete the competition?', 'tqc' ) ); // phpcs:ignore WordPress.Security.EscapeOutput
				echo TQC_Admin::button_form( 'comp_complete', array( 'competition_id' => $c['id'], 'tab' => 'live', 'force' => 1 ), __( 'Force-complete (end early)', 'tqc' ), 'button button-link-delete', __( 'End now? Unfinished rounds are frozen as they are.', 'tqc' ) ); // phpcs:ignore WordPress.Security.EscapeOutput
				?>
				<a class="button button-primary" href="<?php echo esc_url( TQC_Admin::url( 'tqc-host', array( 'competition' => $c['id'] ) ) ); ?>"><?php esc_html_e( 'Open host panel', 'tqc' ); ?></a>
			<?php } ?>
		</p>
		<?php if ( in_array( $st, array( 'active', 'paused', 'completed' ), true ) ) : ?>
		<p class="tqc-actions tqc-rerun"><strong><?php esc_html_e( 'Run it again (rehearsal)', 'tqc' ); ?></strong>
			<?php
			echo TQC_Admin::button_form( 'comp_rerun', array( 'competition_id' => $c['id'], 'keep' => 1, 'tab' => 'live' ), __( 'Re-run competition (same questions)', 'tqc' ), 'button', __( 'Reset ALL scores, answers and results and run the whole competition again with the same questions? The current run is saved under Previous runs.', 'tqc' ) ); // phpcs:ignore WordPress.Security.EscapeOutput
			echo TQC_Admin::button_form( 'comp_rerun', array( 'competition_id' => $c['id'], 'keep' => 0, 'tab' => 'live' ), __( 'Re-run competition (new questions)', 'tqc' ), 'button', __( 'Reset ALL scores, answers and results and draw new questions for every round?', 'tqc' ) ); // phpcs:ignore WordPress.Security.EscapeOutput
			?>
		</p>
		<p class="description"><?php esc_html_e( 'A re-run saves the current standings under Previous runs (Results & History), clears the scores, and returns the competition to Ready so you can start it again. You can do this as many times as you like.', 'tqc' ); ?></p>
		<?php endif; ?>
		<?php if ( 'ready' === $st && ! $rounds ) : ?><p class="tqc-bad"><?php esc_html_e( 'Create at least one round on the Rounds tab before starting.', 'tqc' ); ?></p><?php endif; ?>
	</div>

	<div class="tqc-card">
		<h2><?php esc_html_e( 'Presentation screen (projector / TV)', 'tqc' ); ?></h2>
		<p><?php esc_html_e( 'Create a read-only link and open it on the second display. Links are shown only once, expire, and can be revoked. They never expose answers or host controls.', 'tqc' ); ?></p>
		<?php if ( $newlink ) : ?>
			<div class="tqc-newlink"><strong><?php esc_html_e( 'New link (copy it now):', 'tqc' ); ?></strong><br>
				<input type="text" readonly value="<?php echo esc_attr( $newlink ); ?>" onfocus="this.select()" class="large-text"> <a class="button button-primary" target="_blank" rel="noopener" href="<?php echo esc_url( $newlink ); ?>"><?php esc_html_e( 'Open screen', 'tqc' ); ?></a></div>
		<?php endif; ?>
		<?php echo TQC_Admin::form_open( 'token_create', array( 'competition_id' => $c['id'], 'tab' => 'live' ), 'class="tqc-inline"' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
			<input type="text" name="label" value="Presentation screen" maxlength="100"> <label><?php esc_html_e( 'Valid for', 'tqc' ); ?> <select name="ttl_hours"><option value="12">12 h</option><option value="72" selected>72 h</option><option value="168">7 days</option><option value="720">30 days</option></select></label>
			<button class="button"><?php esc_html_e( 'Create display link', 'tqc' ); ?></button></form>
		<table class="widefat striped" style="margin-top:12px"><thead><tr><th><?php esc_html_e( 'Label', 'tqc' ); ?></th><th><?php esc_html_e( 'Created', 'tqc' ); ?></th><th><?php esc_html_e( 'Expires', 'tqc' ); ?></th><th><?php esc_html_e( 'Last used', 'tqc' ); ?></th><th><?php esc_html_e( 'Status', 'tqc' ); ?></th><th></th></tr></thead><tbody>
		<?php foreach ( $tokens as $t ) :
			$dead = ! empty( $t['revoked_at'] ) || ( ! empty( $t['expires_at'] ) && strtotime( $t['expires_at'] . ' UTC' ) < time() );
			?>
			<tr><td><?php echo esc_html( $t['label'] ); ?></td><td><?php echo esc_html( tqc_show_dt( $t['created_at'] ) ); ?></td><td><?php echo $t['expires_at'] ? esc_html( tqc_show_dt( $t['expires_at'] ) ) : esc_html__( 'never', 'tqc' ); ?></td><td><?php echo $t['last_used_at'] ? esc_html( tqc_show_dt( $t['last_used_at'] ) ) : '&mdash;'; ?></td>
			<td><?php echo ! empty( $t['revoked_at'] ) ? esc_html__( 'Revoked', 'tqc' ) : ( $dead ? esc_html__( 'Expired', 'tqc' ) : esc_html__( 'Valid', 'tqc' ) ); ?></td>
			<td><?php if ( empty( $t['revoked_at'] ) ) { echo TQC_Admin::button_form( 'token_revoke', array( 'competition_id' => $c['id'], 'token_id' => $t['id'], 'tab' => 'live' ), __( 'Revoke', 'tqc' ), 'button button-small button-link-delete', __( 'Revoke this link? Screens using it stop updating.', 'tqc' ) ); } // phpcs:ignore WordPress.Security.EscapeOutput ?></td></tr>
		<?php endforeach; if ( ! $tokens ) : ?><tr><td colspan="6"><?php esc_html_e( 'No display links yet.', 'tqc' ); ?></td></tr><?php endif; ?>
		</tbody></table>
		<p class="description"><?php printf( /* translators: %s shortcode */ esc_html__( 'Elementor / pages: add a Shortcode widget with %s', 'tqc' ), '<code>[tqc_presentation id="' . (int) $c['id'] . '" token="YOUR_TOKEN"]</code>' ); // phpcs:ignore WordPress.Security.EscapeOutput ?></p>
	</div>

	<div class="tqc-card">
		<h2><?php esc_html_e( 'Danger zone', 'tqc' ); ?></h2>
		<?php if ( ! in_array( $st, array( 'active', 'paused' ), true ) ) : ?>
			<?php echo TQC_Admin::form_open( 'competition_delete', array( 'competition_id' => $c['id'] ), 'class="tqc-inline"' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
				<label><?php esc_html_e( 'Type the competition title to permanently delete it and all its history:', 'tqc' ); ?> <input type="text" name="confirm_title" autocomplete="off"></label>
				<button class="button button-link-delete" data-confirm="<?php esc_attr_e( 'This permanently deletes all rounds, scores and history of this competition. Continue?', 'tqc' ); ?>"><?php esc_html_e( 'Delete permanently', 'tqc' ); ?></button></form>
		<?php else : ?><p class="description"><?php esc_html_e( 'A live competition cannot be deleted. Complete it first.', 'tqc' ); ?></p><?php endif; ?>
	</div>

<?php else : /* results */ ?>
	<?php
	$lb     = TQC_Scoring_Engine::leaderboard( $c['id'] );
	$rounds = TQC_Round_Manager::all( $c['id'] );
	$events = TQC_Event_Logger::list_events( $c["id"], 60 );
	?>
	<div class="tqc-card">
		<h2><?php esc_html_e( 'Standings', 'tqc' ); ?></h2>
		<table class="widefat striped"><thead><tr><th>#</th><th><?php esc_html_e( 'Team', 'tqc' ); ?></th><th><?php esc_html_e( 'Score', 'tqc' ); ?></th><th>&#10003;</th><th>&#10007;</th><th><?php esc_html_e( 'Timeouts', 'tqc' ); ?></th><th><?php esc_html_e( 'Status', 'tqc' ); ?></th></tr></thead><tbody>
		<?php foreach ( array_values( $lb ) as $li => $r ) : ?><tr><td><?php echo (int) ( $li + 1 ); ?></td><td><strong><?php echo esc_html( $r['name'] ); ?></strong></td><td><?php echo (int) $r['score']; ?></td><td><?php echo (int) ( $r['correct'] ?? 0 ); ?></td><td><?php echo (int) ( $r['incorrect'] ?? 0 ); ?></td><td><?php echo (int) ( $r['timeouts'] ?? 0 ); ?></td><td><?php echo esc_html( $r['status'] ?? '' ); ?></td></tr><?php endforeach; ?>
		<?php if ( ! $lb ) : ?><tr><td colspan="7"><?php esc_html_e( 'No teams.', 'tqc' ); ?></td></tr><?php endif; ?>
		</tbody></table>
		<p class="description"><?php printf( /* translators: %s shortcodes */ esc_html__( 'Embed with %1$s and %2$s.', 'tqc' ), '<code>[tqc_leaderboard id="' . (int) $c['id'] . '"]</code>', '<code>[tqc_round_results id="' . (int) $c['id'] . '"]</code>' ); // phpcs:ignore WordPress.Security.EscapeOutput ?></p>
	</div>
	<?php $runs = TQC_Run_Manager::history( $c['id'] ); if ( $runs ) : ?>
	<div class="tqc-card">
		<h2><?php esc_html_e( 'Previous runs', 'tqc' ); ?></h2>
		<table class="widefat striped"><thead><tr><th><?php esc_html_e( 'Saved (UTC)', 'tqc' ); ?></th><th><?php esc_html_e( 'Rounds played', 'tqc' ); ?></th><th><?php esc_html_e( 'Final standings', 'tqc' ); ?></th></tr></thead><tbody>
		<?php foreach ( $runs as $run ) :
			$lb_old = (array) ( $run['payload']['leaderboard'] ?? array() );
			$parts  = array();
			foreach ( array_slice( $lb_old, 0, 5 ) as $i => $row ) {
				$parts[] = ( $i + 1 ) . '. ' . ( $row['name'] ?? '' ) . ' (' . (int) ( $row['score'] ?? 0 ) . ')';
			}
			?>
			<tr><td><?php echo esc_html( $run['at'] ); ?></td><td><?php echo (int) count( (array) ( $run['payload']['rounds'] ?? array() ) ); ?></td><td><?php echo esc_html( implode( '  ·  ', $parts ) ?: '-' ); ?></td></tr>
		<?php endforeach; ?></tbody></table>
	</div>
	<?php endif; ?>
	<?php foreach ( $rounds as $r ) :
		if ( in_array( $r['status'], array( 'draft', 'allocated' ), true ) ) { continue; }
		$res = TQC_Qualification_Engine::results( $r, $c );
		if ( is_wp_error( $res ) || empty( $res['rows'] ) ) { continue; }
		?>
		<div class="tqc-card"><h3><?php echo esc_html( $r['title'] ); ?> <?php echo tqc_badge( $r['status'] ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
			<?php if ( 'reserve' === $r['kind'] ) : ?><span class="tqc-badge tqc-badge-reserve"><?php esc_html_e( 'Reserve quiz', 'tqc' ); ?></span><?php endif; ?>
			<span class="tqc-badge"><?php echo TQC_Round_Manager::is_published( $r ) ? esc_html__( 'Published', 'tqc' ) : esc_html__( 'Private', 'tqc' ); ?></span></h3>
			<?php if ( ! empty( $res['tie_groups'] ) ) : ?><p class="description"><?php echo esc_html( sprintf( /* translators: %d number of tie groups */ __( 'Equal final marks: %d tie group(s).', 'tqc' ), count( $res['tie_groups'] ) ) ); ?></p><?php endif; ?>
		<table class="widefat striped"><thead><tr><th>#</th><th><?php esc_html_e( 'Team', 'tqc' ); ?></th><th><?php esc_html_e( 'Round pts', 'tqc' ); ?></th><th><?php esc_html_e( 'Total pts', 'tqc' ); ?></th><th>&#10003;</th><th>&#10007;</th><th><?php esc_html_e( 'Outcome', 'tqc' ); ?></th></tr></thead><tbody>
		<?php foreach ( array_values( $res['rows'] ) as $ri => $row ) : ?><tr><td><?php echo (int) ( $ri + 1 ); ?></td><td><?php echo esc_html( $row['name'] ?? '' ); ?></td><td><?php echo (int) ( $row['round_points'] ?? $row['score'] ?? 0 ); ?></td><td><?php echo (int) ( $row['total_points'] ?? $row['total'] ?? 0 ); ?></td><td><?php echo (int) ( $row['correct'] ?? 0 ); ?></td><td><?php echo (int) ( $row['incorrect'] ?? 0 ); ?></td><td><?php echo esc_html( $row['outcome'] ?? '' ); ?></td></tr><?php endforeach; ?>
		</tbody></table></div>
	<?php endforeach; ?>
	<div class="tqc-card">
		<h2><?php esc_html_e( 'Audit log (latest)', 'tqc' ); ?></h2>
		<table class="widefat striped tqc-log"><thead><tr><th><?php esc_html_e( 'When (UTC)', 'tqc' ); ?></th><th><?php esc_html_e( 'Event', 'tqc' ); ?></th><th><?php esc_html_e( 'Details', 'tqc' ); ?></th><th><?php esc_html_e( 'User', 'tqc' ); ?></th></tr></thead><tbody>
		<?php foreach ( (array) $events as $e ) : $u = ! empty( $e['user_id'] ) ? get_userdata( $e['user_id'] ) : null; ?>
			<tr><td><?php echo esc_html( $e['created_at'] ?? '' ); ?></td><td><code><?php echo esc_html( $e['type'] ?? '' ); ?></code></td><td><?php echo esc_html( wp_json_encode( $e['payload'] ?? array() ) ); ?></td><td><?php echo $u ? esc_html( $u->user_login ) : '&mdash;'; ?></td></tr>
		<?php endforeach; if ( ! $events ) : ?><tr><td colspan="4"><?php esc_html_e( 'No events yet.', 'tqc' ); ?></td></tr><?php endif; ?></tbody></table>
	</div>
<?php endif; ?>
