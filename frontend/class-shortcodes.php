<?php
/**
 * Shortcodes (work in Elementor's Shortcode widget, Gutenberg, classic pages):
 *   [tqc_host_panel] [tqc_presentation id=""] [tqc_leaderboard id=""] [tqc_round_results id=""] [tqc_competition_info id=""]
 * Assets are enqueued only when a shortcode is actually rendered.
 *
 * @package TQC
 */

defined( 'ABSPATH' ) || exit;

class TQC_Shortcodes {

	public static function init() {
		add_shortcode( 'tqc_host_panel', array( 'TQC_Host_Panel', 'shortcode' ) );
		add_shortcode( 'tqc_presentation', array( 'TQC_Presentation', 'shortcode' ) );
		add_shortcode( 'tqc_leaderboard', array( 'TQC_Leaderboard', 'shortcode' ) );
		add_shortcode( 'tqc_round_results', array( 'TQC_Round_Results', 'shortcode' ) );
		add_shortcode( 'tqc_competition_info', array( __CLASS__, 'competition_info' ) );
	}

	/** Visitor may see scores/results: host/manager, valid display token, or competition opted in to public results. */
	public static function widget_access( $competition, $token ) {
		if ( TQC_Security::can_host() || TQC_Security::can_manage() ) {
			return true;
		}
		if ( 'draft' === $competition['status'] ) {
			return false;
		}
		if ( ! empty( $competition['settings']['public_results'] ) ) {
			return true;
		}
		return $token && TQC_Security::verify_token( $competition['id'], $token );
	}

	public static function notice( $msg ) {
		return '<div class="tqc-widget"><p class="tqc-notice">' . esc_html( $msg ) . '</p></div>';
	}

	public static function team_cell( $row ) {
		$img = ! empty( $row['logo_url'] ) ? '<img src="' . esc_url( $row['logo_url'] ) . '" alt="">' : '';
		return '<span class="tqc-wteam">' . $img . '<span dir="auto">' . esc_html( $row['name'] ) . '</span></span>';
	}

	/** [tqc_competition_info id="123"] */
	public static function competition_info( $atts ) {
		$atts = shortcode_atts( array( 'id' => 0 ), $atts, 'tqc_competition_info' );
		$c    = TQC_Competition_Manager::get( absint( $atts['id'] ) );
		if ( ! $c || ( 'draft' === $c['status'] && ! TQC_Security::can_manage() ) ) {
			return self::notice( __( 'Competition not found.', 'tqc' ) );
		}
		TQC_Presentation::register_assets();
		wp_enqueue_style( 'tqc-frontend' );
		$teams  = TQC_Team_Manager::competition_teams( $c['id'] );
		$counts = TQC_Competition_Manager::counts( $c['id'] );
		$labels = array( 'draft' => __( 'Draft', 'tqc' ), 'ready' => __( 'Ready', 'tqc' ), 'active' => __( 'Live', 'tqc' ), 'paused' => __( 'Paused', 'tqc' ), 'completed' => __( 'Completed', 'tqc' ) );
		ob_start();
		?>
		<div class="tqc-widget tqc-info">
			<?php if ( $c['logo_url'] ) : ?>
				<img class="tqc-info-logo" src="<?php echo esc_url( $c['logo_url'] ); ?>" alt="">
			<?php endif; ?>
			<div>
				<h3><?php echo esc_html( $c['title'] ); ?></h3>
				<p>
					<span class="tqc-pill"><?php echo esc_html( $labels[ $c['status'] ] ?? $c['status'] ); ?></span>
					<?php if ( $c['start_date'] ) : ?>
						&nbsp;<?php echo esc_html( get_date_from_gmt( $c['start_date'], get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ) ); ?>
					<?php endif; ?>
					&nbsp;&middot;&nbsp;<?php echo esc_html( sprintf( /* translators: 1 rounds, 2 teams */ __( '%1$d rounds, %2$d teams', 'tqc' ), $counts['rounds'], $counts['teams'] ) ); ?>
				</p>
				<?php if ( $c['description'] ) : ?>
					<div><?php echo wp_kses_post( wpautop( $c['description'] ) ); ?></div>
				<?php endif; ?>
				<?php if ( $teams ) : ?>
					<ul class="tqc-info-teams">
						<?php foreach ( $teams as $t ) : ?>
							<li><?php echo ( $t['logo_url'] ? '<img src="' . esc_url( $t['logo_url'] ) . '" alt="">' : '' ) . esc_html( $t['name'] ); // phpcs:ignore WordPress.Security.EscapeOutput ?></li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>
			</div>
		</div>
		<?php
		return ob_get_clean();
	}
}
