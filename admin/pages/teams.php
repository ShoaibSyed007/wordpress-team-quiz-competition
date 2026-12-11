<?php
defined( 'ABSPATH' ) || exit;
require_once __DIR__ . '/partials.php';
$edit_id = isset( $_GET['edit'] ) ? absint( $_GET['edit'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification
$editing = $edit_id ? TQC_Team_Manager::get( $edit_id ) : null;
$teams   = TQC_Team_Manager::all();
?>
<div class="wrap tqc-admin">
	<h1><?php esc_html_e( 'Teams', 'tqc' ); ?></h1>
	<p class="description"><?php esc_html_e( 'Teams are created here by the administrator. Participants never register or log in.', 'tqc' ); ?></p>
	<div class="tqc-two">
		<div class="tqc-card">
			<h2><?php echo $editing ? esc_html__( 'Edit team', 'tqc' ) : esc_html__( 'Add team', 'tqc' ); ?></h2>
			<?php echo TQC_Admin::form_open( 'team_save', array( 'team_id' => $editing ? $editing['id'] : 0 ) ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
				<p><label><?php esc_html_e( 'Team name', 'tqc' ); ?><br><input type="text" class="regular-text" name="name" required maxlength="190" value="<?php echo esc_attr( $editing ? $editing['name'] : '' ); ?>"></label></p>
				<p><label><?php esc_html_e( 'Description', 'tqc' ); ?><br><textarea name="description" rows="3" class="large-text"><?php echo esc_textarea( $editing ? $editing['description'] : '' ); ?></textarea></label></p>
				<p><label><?php esc_html_e( 'Colour', 'tqc' ); ?> <input type="color" name="color" value="<?php echo esc_attr( $editing && $editing['color'] ? $editing['color'] : '#2563eb' ); ?>"></label></p>
				<p><?php esc_html_e( 'Logo', 'tqc' ); ?><br><?php tqc_media_field( 'logo_id', $editing ? $editing['logo_id'] : 0, __( 'Choose logo', 'tqc' ) ); ?></p>
				<p><button class="button button-primary"><?php echo $editing ? esc_html__( 'Save team', 'tqc' ) : esc_html__( 'Add team', 'tqc' ); ?></button>
				<?php if ( $editing ) : ?><a class="button" href="<?php echo esc_url( TQC_Admin::url( 'tqc-teams' ) ); ?>"><?php esc_html_e( 'Cancel', 'tqc' ); ?></a><?php endif; ?></p>
			</form>
		</div>
		<div class="tqc-card">
			<h2><?php esc_html_e( 'Team library', 'tqc' ); ?> (<?php echo (int) count( $teams ); ?>)</h2>
			<table class="widefat striped"><thead><tr><th>#</th><th></th><th><?php esc_html_e( 'Team', 'tqc' ); ?></th><th><?php esc_html_e( 'Order', 'tqc' ); ?></th><th></th></tr></thead><tbody>
			<?php foreach ( array_values( $teams ) as $i => $t ) : ?>
				<tr><td><strong><?php echo (int) ( $i + 1 ); ?></strong></td>
					<td><?php echo $t['logo_url'] ? '<img class="tqc-thumb" src="' . esc_url( $t['logo_url'] ) . '" alt="">' : '<span class="tqc-dot" style="background:' . esc_attr( $t['color'] ? $t['color'] : '#999' ) . '"></span>'; // phpcs:ignore WordPress.Security.EscapeOutput ?></td>
					<td><strong><?php echo esc_html( $t['name'] ); ?></strong><br><small><?php echo esc_html( wp_trim_words( $t['description'], 12 ) ); ?></small></td>
					<td><?php echo TQC_Admin::button_form( 'team_library_move', array( 'team_id' => $t['id'], 'dir' => 'up' ), "\u{2191}", 'button button-small' ); // phpcs:ignore WordPress.Security.EscapeOutput ?><?php echo TQC_Admin::button_form( 'team_library_move', array( 'team_id' => $t['id'], 'dir' => 'down' ), "\u{2193}", 'button button-small' ); // phpcs:ignore WordPress.Security.EscapeOutput ?></td>
					<td><a class="button button-small" href="<?php echo esc_url( TQC_Admin::url( 'tqc-teams', array( 'edit' => $t['id'] ) ) ); ?>"><?php esc_html_e( 'Edit', 'tqc' ); ?></a>
					<?php echo TQC_Admin::button_form( 'team_delete', array( 'team_id' => $t['id'] ), __( 'Delete', 'tqc' ), 'button button-small button-link-delete', __( 'Delete this team? It will be removed from draft competitions.', 'tqc' ) ); // phpcs:ignore WordPress.Security.EscapeOutput ?></td>
				</tr>
			<?php endforeach; if ( ! $teams ) : ?><tr><td colspan="5"><?php esc_html_e( 'No teams yet.', 'tqc' ); ?></td></tr><?php endif; ?>
			</tbody></table>
		</div>
	</div>
</div>
