<?php
defined( 'ABSPATH' ) || exit;
$host_page = (int) get_option( 'tqc_host_page_id', 0 );
?>
<div class="wrap tqc-admin">
	<h1><?php esc_html_e( 'Team Quiz Settings', 'tqc' ); ?></h1>
	<div class="tqc-card">
		<h2><?php esc_html_e( 'Data retention', 'tqc' ); ?></h2>
		<?php echo TQC_Admin::form_open( 'settings_save' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
			<label><input type="checkbox" name="delete_data" value="1" <?php checked( 1, (int) get_option( 'tqc_delete_data_on_uninstall', 0 ) ); ?>> <?php esc_html_e( 'Delete ALL competition data (teams, competitions, scores, history) when the plugin is uninstalled.', 'tqc' ); ?></label>
			<p class="description"><?php esc_html_e( 'Leave unchecked (default) to keep all data when the plugin is deleted. Deactivating never removes data. QSM questions are never touched.', 'tqc' ); ?></p>
			<p><button class="button button-primary"><?php esc_html_e( 'Save settings', 'tqc' ); ?></button></p>
		</form>
	</div>
	<div class="tqc-card">
		<h2><?php esc_html_e( 'Host access', 'tqc' ); ?></h2>
		<p><?php esc_html_e( 'Only users with the "tqc_host" capability (administrators by default) can run a live competition. Teams never log in. Use a role editor plugin to grant the capability to another user.', 'tqc' ); ?></p>
		<?php if ( $host_page && 'trash' !== get_post_status( $host_page ) ) : ?>
			<p><?php esc_html_e( 'Host page:', 'tqc' ); ?> <a href="<?php echo esc_url( get_permalink( $host_page ) ); ?>"><?php echo esc_html( get_the_title( $host_page ) ); ?></a> (<?php echo esc_html( get_post_status( $host_page ) ); ?>)</p>
		<?php else : ?>
			<?php echo TQC_Admin::button_form( 'create_host_page', array(), __( 'Create private host page', 'tqc' ), 'button' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
		<?php endif; ?>
	</div>
	<div class="tqc-card">
		<h2><?php esc_html_e( 'Presentation screen logos', 'tqc' ); ?></h2>
		<p class="description"><?php esc_html_e( 'Three places at the top of the projector screen: a left logo, the middle emblem, and a right logo. Each image is scaled to fit its place without stretching (a square or wide PNG/SVG with a transparent background works best). Leave a place empty to hide it.', 'tqc' ); ?></p>
		<?php echo TQC_Admin::form_open( 'brand_save' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
			<?php require_once __DIR__ . '/partials.php'; ?>
			<div class="tqc-grid tqc-grid-3">
				<div><strong><?php esc_html_e( 'Left logo', 'tqc' ); ?></strong><br><?php tqc_media_field( 'logo_left_id', (int) get_option( 'tqc_logo_left_id', 0 ), __( 'Choose left logo', 'tqc' ) ); ?></div>
				<div><strong><?php esc_html_e( 'Middle emblem', 'tqc' ); ?></strong><br><?php tqc_media_field( 'brand_logo_id', (int) get_option( 'tqc_brand_logo_id', 0 ), __( 'Choose emblem', 'tqc' ) ); ?>
					<p><label><input type="checkbox" name="brand_logo_hide" value="1" <?php checked( 1, (int) get_option( 'tqc_brand_logo_hide', 0 ) ); ?>> <?php esc_html_e( 'Hide the middle emblem', 'tqc' ); ?></label></p></div>
				<div><strong><?php esc_html_e( 'Right logo', 'tqc' ); ?></strong><br><?php tqc_media_field( 'logo_right_id', (int) get_option( 'tqc_logo_right_id', 0 ), __( 'Choose right logo', 'tqc' ) ); ?></div>
			</div>
			<p><button class="button button-primary"><?php esc_html_e( 'Save logos', 'tqc' ); ?></button></p>
		</form>
	</div>
	<div class="tqc-card">
		<h2><?php esc_html_e( 'Demo data', 'tqc' ); ?></h2>
		<p><?php esc_html_e( 'Creates 6 teams (Team A-F), a QSM question bank of 48 Islamic-knowledge multiple-choice questions, and a ready-to-run 3-round competition named "pre-launch" with Round 1 allocated. Existing QSM quizzes are not changed. Requires Quiz And Survey Master.', 'tqc' ); ?></p>
		<?php echo TQC_Admin::button_form( 'demo_load', array(), __( 'Load demo data', 'tqc' ), 'button button-primary', __( 'Create the demo teams, questions and the "pre-launch" competition?', 'tqc' ) ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
	</div>
	<div class="tqc-card">
		<h2><?php esc_html_e( 'Shortcodes', 'tqc' ); ?></h2>
		<table class="widefat striped"><tbody>
			<tr><td><code>[tqc_host_panel]</code></td><td><?php esc_html_e( 'Live host control panel (login + host capability required).', 'tqc' ); ?></td></tr>
			<tr><td><code>[tqc_presentation id="123" token="..."]</code></td><td><?php esc_html_e( 'Read-only presentation screen. A standalone full-screen page is also available from each competition (Live tab).', 'tqc' ); ?></td></tr>
			<tr><td><code>[tqc_leaderboard id="123"]</code></td><td><?php esc_html_e( 'Overall standings (needs "public results" enabled, or a token).', 'tqc' ); ?></td></tr>
			<tr><td><code>[tqc_round_results id="123" round="1"]</code></td><td><?php esc_html_e( 'Confirmed round results and qualification.', 'tqc' ); ?></td></tr>
			<tr><td><code>[tqc_competition_info id="123"]</code></td><td><?php esc_html_e( 'Title, logo, description, status and teams.', 'tqc' ); ?></td></tr>
		</tbody></table>
	</div>
	<div class="tqc-card">
		<h2><?php esc_html_e( 'System', 'tqc' ); ?></h2>
		<p>TQC <?php echo esc_html( TQC_VERSION ); ?> &middot; DB schema <?php echo (int) TQC_Migrations::installed_version(); ?>/<?php echo (int) TQC_Database::SCHEMA_VERSION; ?> &middot; WP <?php echo esc_html( get_bloginfo( 'version' ) ); ?> &middot; PHP <?php echo esc_html( PHP_VERSION ); ?> &middot; QSM <?php echo esc_html( TQC_QSM_Adapter::is_available() ? TQC_QSM_Adapter::version() : __( 'inactive', 'tqc' ) ); ?></p>
	</div>
</div>
