<?php
/**
 * [tqc_leaderboard id="123" live="1" token=""] - overall standings, refreshed every few seconds.
 *
 * @package TQC
 */

defined( 'ABSPATH' ) || exit;

class TQC_Leaderboard {

	public static function rows_html( $rows ) {
		$html = '';
		foreach ( array_values( $rows ) as $i => $r ) {
			$html .= '<tr class="' . ( 'eliminated' === $r['status'] ? 'tqc-out' : '' ) . '"><td>' . ( $i + 1 ) . '</td><td>' . TQC_Shortcodes::team_cell( $r ) . '</td><td class="num">' . (int) $r['score'] . '</td><td class="num">' . (int) $r['correct'] . '</td><td class="num">' . (int) $r['incorrect'] . '</td></tr>';
		}
		return $html;
	}

	public static function shortcode( $atts ) {
		$atts = shortcode_atts( array( 'id' => 0, 'live' => '1', 'token' => '' ), $atts, 'tqc_leaderboard' );
		$c    = TQC_Competition_Manager::get( absint( $atts['id'] ) );
		if ( ! $c ) {
			return TQC_Shortcodes::notice( __( 'Competition not found.', 'tqc' ) );
		}
		$token = TQC_Presentation::resolve_token( $atts['token'] );
		if ( ! TQC_Shortcodes::widget_access( $c, $token ) ) {
			return TQC_Shortcodes::notice( __( 'The leaderboard for this competition is not public.', 'tqc' ) );
		}
		TQC_Presentation::register_assets();
		wp_enqueue_style( 'tqc-frontend' );
		$live = '0' !== (string) $atts['live'];
		if ( $live ) {
			wp_enqueue_script( 'tqc-widgets' );
		}
		$rows = TQC_Scoring_Engine::leaderboard( $c['id'] );
		ob_start();
		?>
		<div class="tqc-widget tqc-leaderboard" data-tqc-leaderboard="<?php echo (int) $c['id']; ?>" data-live="<?php echo $live ? '1' : '0'; ?>" data-root="<?php echo esc_url( rest_url( TQC_REST_API::NS ) ); ?>" data-token="<?php echo esc_attr( $token ); ?>">
			<h3><?php echo esc_html( $c['title'] ); ?> &mdash; <?php esc_html_e( 'Leaderboard', 'tqc' ); ?></h3>
			<table>
				<thead><tr><th>#</th><th><?php esc_html_e( 'Team', 'tqc' ); ?></th><th class="num"><?php esc_html_e( 'Score', 'tqc' ); ?></th><th class="num">&#10003;</th><th class="num">&#10007;</th></tr></thead>
				<tbody><?php echo self::rows_html( $rows ); // phpcs:ignore WordPress.Security.EscapeOutput ?></tbody>
			</table>
		</div>
		<?php
		return ob_get_clean();
	}
}
