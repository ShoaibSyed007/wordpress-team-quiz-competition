<?php
defined( 'ABSPATH' ) || exit;
require_once __DIR__ . '/partials.php';

$action = isset( $_GET['action'] ) ? sanitize_key( $_GET['action'] ) : 'list'; // phpcs:ignore WordPress.Security.NonceVerification
$cid    = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification
$tab    = isset( $_GET['tab'] ) ? sanitize_key( $_GET['tab'] ) : 'details'; // phpcs:ignore WordPress.Security.NonceVerification

/* ------------------------------ LIST ------------------------------ */
if ( 'edit' !== $action && 'new' !== $action ) :
	$filter = isset( $_GET['status'] ) ? sanitize_key( $_GET['status'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
	$list   = TQC_Competition_Manager::query( array(
		'status'   => in_array( $filter, TQC_Competition_Manager::STATUSES, true ) ? $filter : '',
		'archived' => 'archived' === $filter,
		'limit'    => 200,
	) );
	?>
	<div class="wrap tqc-admin">
		<h1 class="wp-heading-inline"><?php esc_html_e( 'Competitions', 'tqc' ); ?></h1>
		<a href="<?php echo esc_url( TQC_Admin::url( 'tqc-competitions', array( 'action' => 'new' ) ) ); ?>" class="page-title-action"><?php esc_html_e( 'Add New', 'tqc' ); ?></a>
		<hr class="wp-header-end">
		<ul class="subsubsub">
			<li><a href="<?php echo esc_url( TQC_Admin::url( 'tqc-competitions' ) ); ?>" class="<?php echo '' === $filter ? 'current' : ''; ?>"><?php esc_html_e( 'All', 'tqc' ); ?></a> |</li>
			<?php foreach ( TQC_Competition_Manager::STATUSES as $s ) : ?>
				<li><a href="<?php echo esc_url( TQC_Admin::url( 'tqc-competitions', array( 'status' => $s ) ) ); ?>" class="<?php echo $filter === $s ? 'current' : ''; ?>"><?php echo esc_html( tqc_status_label( $s ) ); ?></a> |</li>
			<?php endforeach; ?>
			<li><a href="<?php echo esc_url( TQC_Admin::url( 'tqc-competitions', array( 'status' => 'archived' ) ) ); ?>" class="<?php echo 'archived' === $filter ? 'current' : ''; ?>"><?php esc_html_e( 'Archived', 'tqc' ); ?></a></li>
		</ul>
		<table class="wp-list-table widefat fixed striped">
			<thead><tr><th><?php esc_html_e( 'Competition', 'tqc' ); ?></th><th><?php esc_html_e( 'Status', 'tqc' ); ?></th><th><?php esc_html_e( 'Start', 'tqc' ); ?></th><th><?php esc_html_e( 'Teams', 'tqc' ); ?></th><th><?php esc_html_e( 'Rounds', 'tqc' ); ?></th><th><?php esc_html_e( 'Winner', 'tqc' ); ?></th><th><?php esc_html_e( 'Actions', 'tqc' ); ?></th></tr></thead>
			<tbody>
			<?php foreach ( $list as $c ) :
				$n = TQC_Competition_Manager::counts( $c['id'] );
				$w = TQC_Competition_Manager::winner( $c );
				?>
				<tr>
					<td><a href="<?php echo esc_url( TQC_Admin::comp_url( $c['id'] ) ); ?>"><strong><?php echo esc_html( $c['title'] ); ?></strong></a></td>
					<td><?php echo tqc_badge( $c['status'] ); // phpcs:ignore WordPress.Security.EscapeOutput ?></td>
					<td><?php echo $c['start_date'] ? esc_html( tqc_show_dt( $c['start_date'] ) ) : '&mdash;'; ?></td>
					<td><?php echo (int) $n['teams']; ?></td><td><?php echo (int) $n['rounds']; ?></td>
					<td><?php echo $w ? esc_html( $w['name'] . ' (' . $w['score'] . ')' ) : '&mdash;'; ?></td>
					<td>
						<a class="button button-small" href="<?php echo esc_url( TQC_Admin::comp_url( $c['id'] ) ); ?>"><?php esc_html_e( 'Edit', 'tqc' ); ?></a>
						<?php if ( in_array( $c['status'], array( 'active', 'paused' ), true ) ) : ?><a class="button button-small button-primary" href="<?php echo esc_url( TQC_Admin::url( 'tqc-host', array( 'competition' => $c['id'] ) ) ); ?>"><?php esc_html_e( 'Host', 'tqc' ); ?></a><?php endif; ?>
						<?php echo TQC_Admin::button_form( 'competition_duplicate', array( 'competition_id' => $c['id'] ), __( 'Duplicate', 'tqc' ), 'button button-small' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
						<?php if ( $c['archived'] ) : echo TQC_Admin::button_form( 'competition_unarchive', array( 'competition_id' => $c['id'] ), __( 'Restore', 'tqc' ), 'button button-small' ); // phpcs:ignore WordPress.Security.EscapeOutput
						elseif ( ! in_array( $c['status'], array( 'active', 'paused' ), true ) ) : echo TQC_Admin::button_form( 'competition_archive', array( 'competition_id' => $c['id'] ), __( 'Archive', 'tqc' ), 'button button-small' ); endif; // phpcs:ignore WordPress.Security.EscapeOutput ?>
					</td>
				</tr>
			<?php endforeach; if ( ! $list ) : ?><tr><td colspan="7"><?php esc_html_e( 'No competitions found.', 'tqc' ); ?></td></tr><?php endif; ?>
			</tbody>
		</table>
	</div>
	<?php
	return;
endif;

/* ------------------------------ NEW / EDIT ------------------------------ */
$c = 'edit' === $action ? TQC_Competition_Manager::get( $cid ) : null;
if ( 'edit' === $action && ! $c ) {
	echo '<div class="wrap"><h1>' . esc_html__( 'Competition not found', 'tqc' ) . '</h1></div>';
	return;
}
$locked = $c && TQC_Competition_Manager::structure_locked( $c );
$def    = TQC_Competition_Manager::default_settings();
$s      = $c ? $c['settings'] : $def;
$pool   = $c ? $c['pool'] : TQC_QSM_Adapter::default_pool();
$tabs   = array( 'details' => __( 'Details', 'tqc' ), 'teams' => __( 'Teams', 'tqc' ), 'rounds' => __( 'Rounds & Questions', 'tqc' ), 'live' => __( 'Live & Links', 'tqc' ), 'results' => __( 'Results & History', 'tqc' ) );
?>
<div class="wrap tqc-admin">
	<h1><?php echo $c ? esc_html( $c['title'] ) : esc_html__( 'New competition', 'tqc' ); ?> <?php echo $c ? tqc_badge( $c['status'] ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput ?></h1>
	<p><a href="<?php echo esc_url( TQC_Admin::url( 'tqc-competitions' ) ); ?>">&larr; <?php esc_html_e( 'All competitions', 'tqc' ); ?></a></p>
	<?php if ( $c ) : tqc_live_link_box( $c ); endif; ?>
	<?php if ( $c ) : ?>
		<nav class="nav-tab-wrapper">
			<?php foreach ( $tabs as $k => $label ) : ?>
				<a class="nav-tab <?php echo $tab === $k ? 'nav-tab-active' : ''; ?>" href="<?php echo esc_url( TQC_Admin::comp_url( $c['id'], $k ) ); ?>"><?php echo esc_html( $label ); ?></a>
			<?php endforeach; ?>
		</nav>
	<?php endif; ?>

	<?php if ( ! $c || 'details' === $tab ) : ?>
		<?php echo TQC_Admin::form_open( 'competition_save', array( 'competition_id' => $c ? $c['id'] : 0, 'tab' => 'details' ) ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
		<div class="tqc-card">
			<h2><?php esc_html_e( 'Competition details', 'tqc' ); ?></h2>
			<table class="form-table"><tbody>
				<tr><th><label for="tqc-title"><?php esc_html_e( 'Title', 'tqc' ); ?></label></th><td><input id="tqc-title" class="regular-text" type="text" name="title" required value="<?php echo esc_attr( $c ? $c['title'] : '' ); ?>"></td></tr>
				<tr><th><label><?php esc_html_e( 'Description', 'tqc' ); ?></label></th><td><textarea name="description" rows="4" class="large-text"><?php echo esc_textarea( $c ? $c['description'] : '' ); ?></textarea></td></tr>
				<tr><th><?php esc_html_e( 'Logo / featured image', 'tqc' ); ?></th><td><?php tqc_media_field( 'logo_id', $c ? $c['logo_id'] : 0, __( 'Choose image', 'tqc' ) ); ?></td></tr>
				<tr><th><label><?php esc_html_e( 'Start date', 'tqc' ); ?></label></th><td><input type="datetime-local" name="start_date" value="<?php echo esc_attr( tqc_local_dt( $c ? $c['start_date'] : '' ) ); ?>"></td></tr>
				<tr><th><label><?php esc_html_e( 'Number of rounds', 'tqc' ); ?></label></th><td>
					<input type="number" min="1" max="50" name="num_rounds" value="<?php echo (int) ( $c ? TQC_Competition_Manager::counts( $c['id'] )['rounds'] : 3 ); ?>" <?php disabled( $locked ); ?>>
					<p class="description"><?php esc_html_e( 'Reducing the number only removes trailing rounds that have not started.', 'tqc' ); ?></p></td></tr>
			</tbody></table>
		</div>
		<div class="tqc-card">
			<h2><?php esc_html_e( 'Settings', 'tqc' ); ?></h2>
			<p><label><?php esc_html_e( 'Default time per question (seconds)', 'tqc' ); ?> <input type="number" min="5" max="3600" name="time_limit" value="<?php echo (int) $s['time_limit']; ?>"></label></p>
			<h4><?php esc_html_e( 'General audience questions', 'tqc' ); ?></h4>
			<?php $gen_cats = TQC_QSM_Adapter::is_available() ? TQC_QSM_Adapter::get_categories() : array(); $gen_sel = (string) ( $s['general_category'] ?? '' ); ?>
			<p><label><input type="checkbox" name="general_enabled" value="1" <?php checked( ! empty( $s['general_enabled'] ) ); ?>> <?php esc_html_e( 'Ask general audience questions during the quiz', 'tqc' ); ?></label></p>
			<p>
				<label><?php esc_html_e( 'Ask one after every', 'tqc' ); ?> <input type="number" min="1" max="50" name="general_every" value="<?php echo (int) ( $s['general_every'] ?? 6 ); ?>" style="width:70px"> <?php esc_html_e( 'team questions', 'tqc' ); ?></label><br>
				<label><?php esc_html_e( 'Take them from the category', 'tqc' ); ?>
					<select name="general_category"><option value=""><?php esc_html_e( '- choose a category -', 'tqc' ); ?></option>
					<?php foreach ( $gen_cats as $gc ) : ?><option value="<?php echo esc_attr( $gc ); ?>" <?php selected( $gen_sel, $gc ); ?>><?php echo esc_html( $gc ); ?></option><?php endforeach; ?>
					<?php if ( '' !== $gen_sel && ! in_array( $gen_sel, $gen_cats, true ) ) : ?><option value="<?php echo esc_attr( $gen_sel ); ?>" selected><?php echo esc_html( $gen_sel ); ?></option><?php endif; ?>
					</select></label>
			</p>
			<p class="description"><?php esc_html_e( 'Ticked: after every N team questions the screen shows a question for the audience, marked General Audience. It scores nobody. These questions are taken only from the chosen category, and that category is never given to teams (even when this box is not ticked). Unticked: no general audience questions are shown.', 'tqc' ); ?></p>
			<h4><?php esc_html_e( 'Answer options on the screen', 'tqc' ); ?></h4>
			<p>
				<label><?php esc_html_e( 'Show option A this many seconds after the question appears', 'tqc' ); ?> <input type="number" min="0" max="60" step="0.5" name="option_first" value="<?php echo esc_attr( (string) ( $s['option_first'] ?? 5 ) ); ?>" style="width:80px"></label><br>
				<label><?php esc_html_e( 'Gap between option A, B, C and D (seconds)', 'tqc' ); ?> <input type="number" min="0" max="60" step="0.5" name="option_gap" value="<?php echo esc_attr( (string) ( $s['option_gap'] ?? 3 ) ); ?>" style="width:80px"></label>
			</p>
			<p class="description"><?php esc_html_e( 'Gives everyone time to read the question first. The turn clock starts only after the last option is on screen, so a team never loses time while options appear. Applies to the next turn that starts. Use 0 for no delay.', 'tqc' ); ?></p>
			<h4><?php esc_html_e( 'Default scoring', 'tqc' ); ?></h4>
			<?php tqc_scoring_fields( $s['scoring'] ); ?>
			<p><label><input type="checkbox" name="exclude_used" value="1" <?php checked( ! empty( $s['exclude_used'] ) ); ?>> <?php esc_html_e( 'Never reuse questions from earlier rounds of this competition', 'tqc' ); ?></label><br>
			<label><input type="checkbox" name="auto_start_turn" value="1" <?php checked( ! empty( $s['auto_start_turn'] ) ); ?>> <?php esc_html_e( 'Start each turn timer automatically', 'tqc' ); ?></label><br>
			<label><input type="checkbox" name="sound_enabled" value="1" <?php checked( ! empty( $s['sound_enabled'] ) ); ?>> <?php esc_html_e( 'Sounds enabled by default on the presentation screen', 'tqc' ); ?></label><br>
			<label><input type="checkbox" name="live_scoreboard" value="1" <?php checked( ! empty( $s['live_scoreboard'] ) ); ?>> <?php esc_html_e( 'Show live scores on the presentation screen during rounds (off: scores stay private until the host publishes results or shows the scoreboard)', 'tqc' ); ?></label><br>
			<label><input type="checkbox" name="public_results" value="1" <?php checked( ! empty( $s['public_results'] ) ); ?>> <?php esc_html_e( 'Make leaderboard & round results shortcodes public (no token needed)', 'tqc' ); ?></label></p>
		</div>
		<div class="tqc-card">
			<h2><?php esc_html_e( 'Question pool (from QSM)', 'tqc' ); ?></h2>
			<p class="description"><?php esc_html_e( 'Questions are read from the QSM question bank and never modified. Only supported question types are eligible.', 'tqc' ); ?></p>
			<?php tqc_pool_fields( $pool ); ?>
			<?php if ( $c && TQC_QSM_Adapter::is_available() ) :
				$cc  = TQC_Round_Manager::category_config( $c['pool'] );
				$cnt = count( TQC_QSM_Adapter::pool_ids( array_merge( $c['pool'], array( 'categories' => $cc['categories'], 'category_mode' => $cc['mode'] ) ) ) );
				?>
				<p class="tqc-plan <?php echo 0 === $cnt ? 'tqc-bad' : ''; ?>">
					<?php echo esc_html( 'selected' === $cc['mode'] ? sprintf( /* translators: %s categories */ __( 'Saved categories: %s.', 'tqc' ), implode( ', ', $cc['categories'] ) ) : __( 'Saved categories: all.', 'tqc' ) ); ?>
					<strong><?php echo (int) $cnt; ?></strong> <?php esc_html_e( 'eligible questions with the saved pool settings.', 'tqc' ); ?>
					<?php if ( 0 === $cnt ) : ?><strong> <?php esc_html_e( 'Warning: no questions are available, so no round can start.', 'tqc' ); ?></strong><?php endif; ?>
				</p>
				<p class="description"><?php esc_html_e( 'Rounds can override this below in Rounds & Questions. Changing the categories discards saved draws of rounds that have not started; rounds that have started keep the categories they started with.', 'tqc' ); ?></p>
			<?php endif; ?>
		</div>
		<?php if ( ! $c ) : ?>
		<div class="tqc-card">
			<h2><?php esc_html_e( 'Teams', 'tqc' ); ?></h2>
			<div class="tqc-checks">
			<?php foreach ( TQC_Team_Manager::all() as $t ) : ?><label><input type="checkbox" name="team_ids[]" value="<?php echo (int) $t['id']; ?>"> <?php echo esc_html( $t['name'] ); ?></label><?php endforeach; ?>
			<?php if ( ! TQC_Team_Manager::all() ) : ?><em><?php esc_html_e( 'No teams yet - you can create them on the next screen.', 'tqc' ); ?></em><?php endif; ?>
			</div>
		</div>
		<?php endif; ?>
		<p><button class="button button-primary button-large" <?php disabled( $c && 'completed' === $c['status'] ); ?>><?php echo $c ? esc_html__( 'Save competition', 'tqc' ) : esc_html__( 'Create competition', 'tqc' ); ?></button></p>
		</form>

	<?php elseif ( 'teams' === $tab ) :
		$assigned = TQC_Team_Manager::competition_teams( $c['id'] );
		$ids      = array_column( $assigned, 'id' );
		$free     = array_filter( TQC_Team_Manager::all(), function ( $t ) use ( $ids ) { return ! in_array( $t['id'], $ids, true ); } );
		?>
		<div class="tqc-card">
			<h2><?php esc_html_e( 'Teams in this competition (turn order)', 'tqc' ); ?></h2>
			<?php if ( $locked ) : ?><p class="description"><?php esc_html_e( 'The competition has started; the team list is locked.', 'tqc' ); ?></p><?php endif; ?>
			<table class="widefat striped"><thead><tr><th>#</th><th><?php esc_html_e( 'Team', 'tqc' ); ?></th><th><?php esc_html_e( 'Status', 'tqc' ); ?></th><th></th></tr></thead><tbody>
			<?php foreach ( $assigned as $i => $t ) : ?>
				<tr><td><?php echo (int) ( $i + 1 ); ?></td><td><?php echo $t['logo_url'] ? '<img class="tqc-thumb" src="' . esc_url( $t['logo_url'] ) . '" alt=""> ' : ''; // phpcs:ignore WordPress.Security.EscapeOutput ?><strong><?php echo esc_html( $t['name'] ); ?></strong></td><td><?php echo esc_html( $t['comp_status'] ); ?></td>
				<td><?php if ( ! $locked ) :
					echo TQC_Admin::button_form( 'team_move', array( 'competition_id' => $c['id'], 'tab' => 'teams', 'team_id' => $t['id'], 'dir' => 'up' ), "\u{2191}", 'button button-small' ); // phpcs:ignore WordPress.Security.EscapeOutput
					echo TQC_Admin::button_form( 'team_move', array( 'competition_id' => $c['id'], 'tab' => 'teams', 'team_id' => $t['id'], 'dir' => 'down' ), "\u{2193}", 'button button-small' ); // phpcs:ignore WordPress.Security.EscapeOutput
					echo TQC_Admin::button_form( 'comp_remove_team', array( 'competition_id' => $c['id'], 'tab' => 'teams', 'team_id' => $t['id'] ), __( 'Remove', 'tqc' ), 'button button-small button-link-delete' ); // phpcs:ignore WordPress.Security.EscapeOutput
				endif; ?></td></tr>
			<?php endforeach; if ( ! $assigned ) : ?><tr><td colspan="4"><?php esc_html_e( 'No teams assigned yet.', 'tqc' ); ?></td></tr><?php endif; ?>
			</tbody></table>
		</div>
		<?php if ( ! $locked ) : ?>
		<div class="tqc-two">
			<div class="tqc-card"><h3><?php esc_html_e( 'Add existing teams', 'tqc' ); ?></h3>
				<?php if ( $free ) : echo TQC_Admin::form_open( 'comp_add_teams', array( 'competition_id' => $c['id'], 'tab' => 'teams' ) ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
					<div class="tqc-checks"><?php foreach ( $free as $t ) : ?><label><input type="checkbox" name="add_team_ids[]" value="<?php echo (int) $t['id']; ?>"> <?php echo esc_html( $t['name'] ); ?></label><?php endforeach; ?></div>
					<p><button class="button"><?php esc_html_e( 'Add selected', 'tqc' ); ?></button></p></form>
				<?php else : ?><p class="description"><?php esc_html_e( 'All library teams are already assigned.', 'tqc' ); ?></p><?php endif; ?>
			</div>
			<div class="tqc-card"><h3><?php esc_html_e( 'Create a new team and add it', 'tqc' ); ?></h3>
				<?php echo TQC_Admin::form_open( 'team_save', array( 'competition_id' => $c['id'], 'tab' => 'teams', 'team_id' => 0 ) ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
					<p><input type="text" name="name" required maxlength="190" placeholder="<?php esc_attr_e( 'Team name', 'tqc' ); ?>"> <input type="color" name="color" value="#2563eb"></p>
					<p><?php tqc_media_field( 'logo_id', 0, __( 'Choose logo', 'tqc' ) ); ?></p>
					<p><button class="button button-primary"><?php esc_html_e( 'Create & add', 'tqc' ); ?></button></p></form>
			</div>
		</div>
		<?php endif; ?>

	<?php elseif ( 'rounds' === $tab ) :
		include __DIR__ . '/rounds.php';
	elseif ( 'live' === $tab || 'results' === $tab ) :
		include __DIR__ . '/controller.php';
	endif; ?>
</div>
