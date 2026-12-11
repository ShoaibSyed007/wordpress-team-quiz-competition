<?php
/**
 * Synchronisation layer (v1: REST polling).
 *
 * Contract with clients:
 *  - every payload carries `version` (monotonic) and `server_time_ms`;
 *  - clients send ?since=<last rendered version>; if nothing changed the server answers with a tiny
 *    {changed:false} payload (still carrying server_time_ms for clock-drift correction);
 *  - clients MUST ignore any payload whose version is lower than one they already rendered.
 *
 * To add WebSockets/SSE later, hook `tqc_state_changed` (fired on every version bump) and push the
 * same payload built by TQC_State_Manager::build(); this class is the only polling-specific code.
 *
 * @package TQC
 */

defined( 'ABSPATH' ) || exit;

class TQC_Sync_Manager {

	/**
	 * @param string $context 'host' or 'display'
	 * @return array|null
	 */
	public static function poll( $competition_id, $since, $context ) {
		// Check existence first: row()/ensure() would otherwise create an orphan state row for a deleted id.
		if ( ! TQC_Competition_Manager::get( $competition_id ) ) {
			return null;
		}
		TQC_State_Manager::resolve_expiry( $competition_id );
		$row = TQC_State_Manager::row( $competition_id );
		if ( ! $row ) {
			return null;
		}
		if ( $since > 0 && (int) $since === $row['version'] ) {
			return array(
				'changed'        => false,
				'version'        => $row['version'],
				'server_time_ms' => TQC_Timer::now(),
			);
		}
		$state            = TQC_State_Manager::build( $competition_id, $context );
		$state['changed'] = true;
		return $state;
	}
}
