<?php
/**
 * [tqc_round_results id="123" round="2"] - frozen results of confirmed rounds (qualification included).
 *
 * @package TQC
 */

defined( 'ABSPATH' ) || exit;

class TQC_Round_Results {

	public static function shortcode( $atts ) {
		$atts = shortcode_atts( array( 'id' => 0, 'round' => 0, 'token' => '' ), $atts, 'tqc_round_results' );
		$c    = TQC_Competition_Manager::get( absint( $atts['id'] ) );
		if ( ! $c ) {
			return TQC_Shortcodes::notice( __( 'Competition not found.', 'tqc' ) );
		}
		$token = TQC_Presentation::resolve_token( $atts['token'] );
		if ( ! TQC_Shortcodes::widget_access( $c, $token ) ) {
			return TQC_Shortcodes::notice( __( 'Results for this competition are not public.', 'tqc' ) );
		}
		TQC_Presentation::register_assets();
		wp_enqueue_style( 'tqc-frontend' );
		$only = absint( $atts['round'] );
		$out  = '';
		foreach ( TQC_Round_Manager::all( $c['id'] ) as $r ) {
			if ( ! TQC_Round_Manager::is_published( $r ) || ( $only && $r['round_number'] !== $only ) ) {
				continue;
			}
			$res = TQC_Qualification_Engine::public_results( $r, $c, true );
			ob_start();
			?>
			<div class="tqc-widget tqc-round-results">
				<h3><?php echo esc_html( $r['title'] ); ?></h3>
				<table>
					<thead><tr><th>#</th><th><?php esc_html_e( 'Team', 'tqc' ); ?></th><th class="num"><?php esc_html_e( 'Score', 'tqc' ); ?></th><th class="num">&#10003;</th><th class="num">&#10007;</th><th><?php esc_html_e( 'Result', 'tqc' ); ?></th></tr></thead>
					<tbody>
					<?php foreach ( array_values( $res['rows'] ) as $ri => $row ) : ?>
						<tr>
							<td><?php echo (int) ( $ri + 1 ); ?></td>
							<td><?php echo TQC_Shortcodes::team_cell( $row ); // phpcs:ignore WordPress.Security.EscapeOutput ?></td>
							<td class="num"><?php echo (int) $row['score']; ?></td>
							<td class="num"><?php echo (int) $row['correct']; ?></td>
							<td class="num"><?php echo (int) $row['incorrect']; ?></td>
							<td>
								<?php if ( 'qualified' === $row['outcome'] ) : ?>
									<span class="tqc-pill p-qualified"><?php esc_html_e( 'Qualified', 'tqc' ); ?></span>
								<?php elseif ( 'eliminated' === $row['outcome'] ) : ?>
									<span class="tqc-pill p-eliminated"><?php esc_html_e( 'Eliminated', 'tqc' ); ?></span>
								<?php elseif ( 'disqualified' === $row['outcome'] ) : ?>
									<span class="tqc-pill p-eliminated"><?php esc_html_e( 'Disqualified', 'tqc' ); ?></span>
								<?php elseif ( 'reserve' === $row['outcome'] ) : ?>
									<span class="tqc-pill p-tied"><?php esc_html_e( 'Reserve (tie-breaker)', 'tqc' ); ?></span>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			</div>
			<?php
			$out .= ob_get_clean();
		}
		return '' !== $out ? $out : TQC_Shortcodes::notice( __( 'No round results have been confirmed yet.', 'tqc' ) );
	}
}
