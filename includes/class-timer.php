<?php
/**
 * Server-authoritative timer. All values are epoch milliseconds (UTC) computed on the server.
 * Browsers only render a countdown from (deadline_ms - server_time_ms); they never decide expiry.
 *
 * A turn is "running" when status=active and paused_remaining_ms IS NULL.
 *
 * @package TQC
 */

defined( 'ABSPATH' ) || exit;

class TQC_Timer {

	/** Seconds before the first option appears, and the time one option takes to fade in. */
	const OPTION_FIRST_S = 0.6;
	const OPTION_FADE_S  = 0.6;

	/** Seconds between one option appearing and the next (the screen uses the same value). */
	public static function option_delay() {
		return max( 0, (float) apply_filters( 'tqc_option_delay', 3.0 ) );
	}

	/** [first, gap] in seconds for a competition's settings (falls back to 5 s and the 3 s default). */
	public static function option_timing( $settings = null ) {
		$s     = is_array( $settings ) ? $settings : array();
		$first = isset( $s['option_first'] ) && is_numeric( $s['option_first'] ) ? (float) $s['option_first'] : 5.0;
		$gap   = isset( $s['option_gap'] ) && is_numeric( $s['option_gap'] ) ? (float) $s['option_gap'] : self::option_delay();
		return array( max( 0, min( 60, $first ) ), max( 0, min( 60, $gap ) ) );
	}

	/**
	 * Milliseconds the presentation screen needs to show every answer option, one by one. The turn's clock
	 * only starts counting down after this, so a team never loses time while the options are still arriving.
	 * Questions without options (typed answers) have no lead time.
	 */
	public static function reveal_lead_ms( $snapshot, $settings = null ) {
		$pub = ( is_array( $snapshot ) && isset( $snapshot['public'] ) && is_array( $snapshot['public'] ) ) ? $snapshot['public'] : array();
		$n   = ( 'choice' === ( $pub['kind'] ?? '' ) && ! empty( $pub['options'] ) ) ? count( $pub['options'] ) : 0;
		if ( $n < 1 ) {
			return 0;
		}
		list( $first, $gap ) = self::option_timing( $settings );
		return (int) round( ( $first + ( $n - 1 ) * $gap + self::OPTION_FADE_S ) * 1000 );
	}

	public static function now() {
		return TQC_Database::now_ms();
	}

	public static function is_paused( $turn ) {
		return null !== $turn['paused_remaining_ms'] && '' !== $turn['paused_remaining_ms'];
	}

	public static function is_running( $turn ) {
		return 'active' === $turn['status'] && ! self::is_paused( $turn );
	}

	public static function remaining_ms( $turn, $now = null ) {
		if ( 'active' !== $turn['status'] ) {
			return 0;
		}
		if ( self::is_paused( $turn ) ) {
			return max( 0, (int) $turn['paused_remaining_ms'] );
		}
		$now = null === $now ? self::now() : $now;
		return max( 0, (int) $turn['deadline_ms'] - $now );
	}

	public static function is_expired( $turn, $now = null ) {
		return self::is_running( $turn ) && self::remaining_ms( $turn, $now ) <= 0;
	}

	/** Fields to write to begin counting down. */
	public static function start_fields( $duration_ms, $lead_ms = 0 ) {
		$now = self::now();
		return array(
			'status'              => 'active',
			'duration_ms'         => (int) $duration_ms,
			'started_ms'          => $now,
			// The deadline includes the reveal lead; screens show the full time until the lead is over.
			'deadline_ms'         => $now + max( 0, (int) $lead_ms ) + (int) $duration_ms,
			'paused_remaining_ms' => null,
		);
	}

	public static function pause_fields( $turn ) {
		return array( 'paused_remaining_ms' => self::remaining_ms( $turn ) );
	}

	public static function resume_fields( $turn ) {
		return array(
			'deadline_ms'         => self::now() + max( 0, (int) $turn['paused_remaining_ms'] ),
			'paused_remaining_ms' => null,
		);
	}

	/** Client-facing timer description. */
	public static function describe( $turn ) {
		if ( ! $turn ) {
			return null;
		}
		$now = self::now();
		return array(
			'duration_ms'  => (int) $turn['duration_ms'],
			'deadline_ms'  => (int) $turn['deadline_ms'],
			'remaining_ms' => self::remaining_ms( $turn, $now ),
			'running'      => self::is_running( $turn ),
			'paused'       => 'active' === $turn['status'] && self::is_paused( $turn ),
			'server_time_ms' => $now,
		);
	}
}
