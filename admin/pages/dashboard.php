<?php
defined( 'ABSPATH' ) || exit;
require_once __DIR__ . '/partials.php';
$all    = TQC_Competition_Manager::query( array( 'archived' => 'all', 'limit' => 200 ) );
$live   = array_filter( $all, function ( $c ) { return in_array( $c['status'], array( 'active', 'paused' ), true ); } );
$tcount = count( TQC_Team_Manager::all() );
$qsm    = TQC_QSM_Adapter::is_available();
$host_page = (int) get_option( 'tqc_host_page_id', 0 );
?>
<div class="wrap tqc-admin">
	<h1><?php esc_html_e( 'Team Quiz Competition', 'tqc' ); ?></h1>
	<div class="tqc-cards">
		<div class="tqc-card"><h3><?php esc_html_e( 'QSM question bank', 'tqc' ); ?></h3>
			<?php if ( $qsm ) : ?>
				<p><span class="tqc-badge tqc-b-active"><?php esc_html_e( 'Connected', 'tqc' ); ?></span> QSM <?php echo esc_html( TQC_QSM_Adapter::version() ); ?></p>
				<p><?php echo esc_html( sprintf( /* translators: 1 quizzes 2 questions */ __( '%1$d quizzes, %2$d usable questions', 'tqc' ), count( TQC_QSM_Adapter::get_quizzes() ), count( TQC_QSM_Adapter::pool_ids( TQC_QSM_Adapter::default_pool() ) ) ) ); ?></p>
			<?php else : ?>
				<p><span class="tqc-badge tqc-b-paused"><?php esc_html_e( 'Not active', 'tqc' ); ?></span></p>
				<p><?php esc_html_e( 'Install and activate Quiz And Survey Master to allocate questions.', 'tqc' ); ?></p>
			<?php endif; ?>
		</div>
		<div class="tqc-card"><h3><?php esc_html_e( 'Competitions', 'tqc' ); ?></h3><p class="tqc-big"><?php echo (int) count( $all ); ?></p><p><?php echo (int) count( $live ); ?> <?php esc_html_e( 'live now', 'tqc' ); ?></p><a class="button button-primary" href="<?php echo esc_url( TQC_Admin::url( 'tqc-competitions', array( 'action' => 'new' ) ) ); ?>"><?php esc_html_e( 'New competition', 'tqc' ); ?></a></div>
		<div class="tqc-card"><h3><?php esc_html_e( 'Teams', 'tqc' ); ?></h3><p class="tqc-big"><?php echo (int) $tcount; ?></p><p><?php esc_html_e( 'No accounts or registration needed.', 'tqc' ); ?></p><a class="button" href="<?php echo esc_url( TQC_Admin::url( 'tqc-teams' ) ); ?>"><?php esc_html_e( 'Manage teams', 'tqc' ); ?></a></div>
		<div class="tqc-card"><h3><?php esc_html_e( 'Host panel', 'tqc' ); ?></h3>
			<p><a class="button button-primary" href="<?php echo esc_url( TQC_Admin::url( 'tqc-host' ) ); ?>"><?php esc_html_e( 'Open host panel', 'tqc' ); ?></a></p>
			<?php if ( $host_page && 'trash' !== get_post_status( $host_page ) ) : ?>
				<p><a href="<?php echo esc_url( get_permalink( $host_page ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Front-end host page', 'tqc' ); ?></a></p>
			<?php else : ?>
				<p class="description"><?php esc_html_e( 'Tip: create a front-end host page under Settings.', 'tqc' ); ?></p>
			<?php endif; ?>
		</div>
	</div>
	<h2><?php esc_html_e( 'Live and recent competitions', 'tqc' ); ?></h2>
	<table class="widefat striped"><thead><tr><th><?php esc_html_e( 'Competition', 'tqc' ); ?></th><th><?php esc_html_e( 'Status', 'tqc' ); ?></th><th><?php esc_html_e( 'Teams / Rounds', 'tqc' ); ?></th><th></th></tr></thead><tbody>
	<?php foreach ( array_slice( $all, 0, 8 ) as $c ) : $n = TQC_Competition_Manager::counts( $c['id'] ); ?>
		<tr><td><a href="<?php echo esc_url( TQC_Admin::comp_url( $c['id'] ) ); ?>"><strong><?php echo esc_html( $c['title'] ); ?></strong></a></td><td><?php echo tqc_badge( $c['status'] ); // phpcs:ignore WordPress.Security.EscapeOutput ?></td><td><?php echo (int) $n['teams']; ?> / <?php echo (int) $n['rounds']; ?></td>
		<td><?php if ( in_array( $c['status'], array( 'active', 'paused' ), true ) ) : ?><a class="button button-small button-primary" href="<?php echo esc_url( TQC_Admin::url( 'tqc-host', array( 'competition' => $c['id'] ) ) ); ?>"><?php esc_html_e( 'Host', 'tqc' ); ?></a><?php endif; ?></td></tr>
	<?php endforeach; if ( ! $all ) : ?><tr><td colspan="4"><?php esc_html_e( 'No competitions yet.', 'tqc' ); ?></td></tr><?php endif; ?>
	</tbody></table>
</div>
