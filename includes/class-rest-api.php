<?php
/**
 * REST API: namespace tqc/v1.
 *
 * Permission levels:
 *   manage  - tqc_manage capability (setup: competitions, teams, rounds, allocation, tokens)
 *   host    - tqc_host capability   (live control)
 *   display - host/manager, or a valid read-only display token for that competition
 *   public  - display, OR anyone if the competition enables "public results" (leaderboard/results only)
 * Cookie-authenticated requests must carry the X-WP-Nonce header (enforced by WordPress core).
 *
 * @package TQC
 */

defined( 'ABSPATH' ) || exit;

class TQC_REST_API {

	const NS = 'tqc/v1';

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
	}

	/* ------------------------------------------------------------------ */
	/* Routes                                                              */
	/* ------------------------------------------------------------------ */

	private static function route( $path, $method, $callback, $permission, $args = array() ) {
		register_rest_route( self::NS, $path, array(
			'methods'             => $method,
			'callback'            => array( __CLASS__, $callback ),
			'permission_callback' => $permission,
			'args'                => $args,
		) );
	}

	public static function register_routes() {
		$manage  = array( 'TQC_Security', 'permission_manage' );
		$host    = array( 'TQC_Security', 'permission_host' );
		$display = array( 'TQC_Security', 'permission_display' );
		$public  = array( 'TQC_Security', 'permission_public_results' );
		$rround  = array( 'TQC_Security', 'permission_round_results' );
		$either  = array( __CLASS__, 'permission_host_or_manage' );
		$id      = array( 'id' => array( 'type' => 'integer', 'required' => true, 'sanitize_callback' => 'absint' ) );
		$R       = WP_REST_Server::READABLE;
		$C       = WP_REST_Server::CREATABLE;
		$E       = WP_REST_Server::EDITABLE;
		$D       = WP_REST_Server::DELETABLE;

		// Competitions.
		self::route( '/competitions', $R, 'list_competitions', $either );
		self::route( '/competitions', $C, 'create_competition', $manage );
		self::route( '/competitions/(?P<id>\d+)', $R, 'get_competition', $either, $id );
		self::route( '/competitions/(?P<id>\d+)', $E, 'update_competition', $manage, $id );
		self::route( '/competitions/(?P<id>\d+)', $D, 'delete_competition', $manage, $id );
		self::route( '/competitions/(?P<id>\d+)/duplicate', $C, 'duplicate_competition', $manage, $id );
		self::route( '/competitions/(?P<id>\d+)/archive', $C, 'archive_competition', $manage, $id );
		self::route( '/competitions/(?P<id>\d+)/unarchive', $C, 'unarchive_competition', $manage, $id );
		self::route( '/competitions/(?P<id>\d+)/ready', $C, 'ready_competition', $manage, $id );
		self::route( '/competitions/(?P<id>\d+)/draft', $C, 'draft_competition', $manage, $id );
		self::route( '/competitions/(?P<id>\d+)/start', $C, 'start_competition', $host, $id );
		self::route( '/competitions/(?P<id>\d+)/public-screen', $C, 'set_public_screen', $host, $id );
		self::route( '/competitions/(?P<id>\d+)/pause', $C, 'pause_competition', $host, $id );
		self::route( '/competitions/(?P<id>\d+)/resume', $C, 'resume_competition', $host, $id );
		self::route( '/competitions/(?P<id>\d+)/complete', $C, 'complete_competition', $host, $id );
		self::route( '/competitions/(?P<id>\d+)/view', $C, 'set_view', $host, $id );
		self::route( '/competitions/(?P<id>\d+)/adjust-score', $C, 'adjust_score', $host, $id );
		self::route( '/competitions/(?P<id>\d+)/state', $R, 'host_state', $host, $id );
		self::route( '/competitions/(?P<id>\d+)/leaderboard', $R, 'leaderboard', $public, $id );
		self::route( '/competitions/(?P<id>\d+)/events', $R, 'events', $manage, $id );
		self::route( '/competitions/(?P<id>\d+)/scores', $R, 'scores_ledger', $manage, $id );
		self::route( '/competitions/(?P<id>\d+)/teams', $C, 'set_competition_teams', $manage, $id );
		self::route( '/competitions/(?P<id>\d+)/rounds', $R, 'list_rounds', $either, $id );
		self::route( '/competitions/(?P<id>\d+)/rounds', $C, 'create_round', $either, $id );
		self::route( '/competitions/(?P<id>\d+)/tokens', $R, 'list_tokens', $manage, $id );
		self::route( '/competitions/(?P<id>\d+)/tokens', $C, 'create_token', $manage, $id );
		self::route( '/tokens/(?P<id>\d+)', $D, 'revoke_token', $manage, $id );

		// Teams.
		self::route( '/teams', $R, 'list_teams', $either );
		self::route( '/teams', $C, 'create_team', $manage );
		self::route( '/teams/reorder', $C, 'reorder_teams', $manage );
		self::route( '/teams/(?P<id>\d+)', $R, 'get_team', $either, $id );
		self::route( '/teams/(?P<id>\d+)', $E, 'update_team', $manage, $id );
		self::route( '/teams/(?P<id>\d+)', $D, 'delete_team', $manage, $id );

		// Rounds & allocation.
		self::route( '/rounds/(?P<id>\d+)', $R, 'get_round', $either, $id );
		self::route( '/rounds/(?P<id>\d+)', $E, 'update_round', $manage, $id );
		self::route( '/rounds/(?P<id>\d+)', $D, 'delete_round', $either, $id );
		self::route( '/rounds/(?P<id>\d+)/allocate', $C, 'allocate_round', $manage, $id );
		self::route( '/rounds/(?P<id>\d+)/allocation', $R, 'get_allocation', $manage, $id );
		self::route( '/rounds/(?P<id>\d+)/start', $C, 'start_round', $host, $id );
		self::route( '/rounds/(?P<id>\d+)/confirm', $C, 'confirm_round', $host, $id );
		self::route( '/rounds/(?P<id>\d+)/results', $R, 'round_results', $rround, $id );
		// v2 multi-round / reserve system (host or manager).
		self::route( '/rounds/(?P<id>\d+)/setup', $C, 'setup_round', $either, $id );
		self::route( '/rounds/(?P<id>\d+)/end', $C, 'end_round', $host, $id );
		self::route( '/rounds/(?P<id>\d+)/decisions', $C, 'round_decisions', $host, $id );
		self::route( '/rounds/(?P<id>\d+)/publish', $C, 'publish_round', $host, $id );
		self::route( '/rounds/(?P<id>\d+)/reserve', $C, 'create_reserve', $host, $id );
		self::route( '/qsm/quizzes', $R, 'qsm_quizzes', $either );
		self::route( '/allocations/(?P<id>\d+)/replace', $C, 'replace_allocation', $manage, $id );

		// Turns (live actions).
		self::route( '/turns/(?P<id>\d+)/start', $C, 'start_turn', $host, $id );
		self::route( '/turns/(?P<id>\d+)/submit', $C, 'submit_turn', $host, $id );
		self::route( '/turns/(?P<id>\d+)/next', $C, 'next_turn', $host, $id );
		self::route( '/turns/(?P<id>\d+)/timeout', $C, 'timeout_turn', $host, $id );
		self::route( '/turns/(?P<id>\d+)/timer', $C, 'timer_turn', $host, $id );

		// Presentation (read-only).
		self::route( '/display/(?P<id>\d+)/state', $R, 'display_state', $display, $id );

		// QSM adapter.
		self::route( '/qsm/status', $R, 'qsm_status', $manage );
		self::route( '/qsm/questions', $R, 'qsm_questions', $manage );
		self::route( '/qsm/questions/(?P<id>\d+)', $R, 'qsm_question', $manage, $id );
	}

	public static function permission_host_or_manage() {
		return ( TQC_Security::can_host() || TQC_Security::can_manage() ) ? true : new WP_Error( is_user_logged_in() ? 'tqc_forbidden' : 'tqc_unauthenticated', __( 'You are not allowed to perform this action.', 'tqc' ), array( 'status' => is_user_logged_in() ? 403 : 401 ) );
	}

	/* ------------------------------------------------------------------ */
	/* Helpers                                                             */
	/* ------------------------------------------------------------------ */

	private static function body( WP_REST_Request $r ) {
		$b = $r->get_json_params();
		return is_array( $b ) ? $b : (array) $r->get_body_params();
	}

	private static function nocache( $response ) {
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$response = rest_ensure_response( $response );
		$response->header( 'Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0' );
		return $response;
	}

	private static function competition_or_404( $id ) {
		$c = TQC_Competition_Manager::get( $id );
		return $c ? $c : new WP_Error( 'tqc_not_found', __( 'Competition not found.', 'tqc' ), array( 'status' => 404 ) );
	}

	public static function format_competition( $c, $detail = false ) {
		$out = array(
			'id'          => $c['id'],
			'title'       => $c['title'],
			'description' => $c['description'],
			'logo_url'    => $c['logo_url'],
			'start_date'  => $c['start_date'],
			'status'      => $c['status'],
			'archived'    => $c['archived'],
			'counts'      => TQC_Competition_Manager::counts( $c['id'] ),
			'created_at'  => $c['created_at'],
			'completed_at' => $c['completed_at'],
		);
		if ( $detail ) {
			$out['settings'] = $c['settings'];
			$out['pool']     = $c['pool'];
			$out['teams']    = array_map( array( __CLASS__, 'format_team' ), TQC_Team_Manager::competition_teams( $c['id'] ) );
			$out['rounds']   = array_map( array( __CLASS__, 'format_round' ), TQC_Round_Manager::all( $c['id'] ) );
		}
		return $out;
	}

	public static function format_team( $t ) {
		return array(
			'id'          => $t['id'],
			'uid'         => $t['uid'],
			'name'        => $t['name'],
			'description' => $t['description'],
			'logo_url'    => $t['logo_url'],
			'color'       => $t['color'],
			'status'      => $t['comp_status'] ?? null,
		);
	}

	public static function format_round( $r ) {
		unset( $r['results'] );
		return $r;
	}

	/* ------------------------------------------------------------------ */
	/* Competitions                                                        */
	/* ------------------------------------------------------------------ */

	public static function list_competitions( WP_REST_Request $r ) {
		$args = array(
			'status'   => $r->get_param( 'status' ),
			'archived' => $r->get_param( 'archived' ) ? ( 'all' === $r->get_param( 'archived' ) ? 'all' : true ) : false,
			'search'   => sanitize_text_field( (string) $r->get_param( 'search' ) ),
			'limit'    => (int) ( $r->get_param( 'per_page' ) ?: 50 ),
			'offset'   => (int) $r->get_param( 'offset' ),
		);
		return self::nocache( array_map( array( __CLASS__, 'format_competition' ), TQC_Competition_Manager::query( $args ) ) );
	}

	public static function create_competition( WP_REST_Request $r ) {
		$id = TQC_Competition_Manager::create( self::body( $r ) );
		return is_wp_error( $id ) ? $id : self::nocache( self::format_competition( TQC_Competition_Manager::get( $id ), true ) );
	}

	public static function get_competition( WP_REST_Request $r ) {
		$c = self::competition_or_404( $r['id'] );
		return is_wp_error( $c ) ? $c : self::nocache( self::format_competition( $c, true ) );
	}

	public static function update_competition( WP_REST_Request $r ) {
		$res = TQC_Competition_Manager::update( $r['id'], self::body( $r ) );
		return is_wp_error( $res ) ? $res : self::nocache( self::format_competition( TQC_Competition_Manager::get( $r['id'] ), true ) );
	}

	public static function delete_competition( WP_REST_Request $r ) {
		if ( ! $r->get_param( 'confirm' ) ) {
			return new WP_Error( 'tqc_confirm_required', __( 'Deleting a competition is permanent. Pass confirm=1 to proceed.', 'tqc' ), array( 'status' => 400 ) );
		}
		$res = TQC_Competition_Manager::delete( $r['id'] );
		return is_wp_error( $res ) ? $res : self::nocache( array( 'deleted' => true ) );
	}

	public static function duplicate_competition( WP_REST_Request $r ) {
		$id = TQC_Competition_Manager::duplicate( $r['id'] );
		return is_wp_error( $id ) ? $id : self::nocache( self::format_competition( TQC_Competition_Manager::get( $id ), true ) );
	}

	public static function archive_competition( WP_REST_Request $r ) {
		$res = TQC_Competition_Manager::archive( $r['id'], true );
		return is_wp_error( $res ) ? $res : self::nocache( array( 'archived' => true ) );
	}

	public static function unarchive_competition( WP_REST_Request $r ) {
		$res = TQC_Competition_Manager::archive( $r['id'], false );
		return is_wp_error( $res ) ? $res : self::nocache( array( 'archived' => false ) );
	}

	public static function ready_competition( WP_REST_Request $r ) {
		$res = TQC_Competition_Manager::mark_ready( $r['id'] );
		return is_wp_error( $res ) ? $res : self::nocache( array( 'status' => 'ready' ) );
	}

	public static function draft_competition( WP_REST_Request $r ) {
		$res = TQC_Competition_Manager::mark_draft( $r['id'] );
		return is_wp_error( $res ) ? $res : self::nocache( array( 'status' => 'draft' ) );
	}

	/** Switch the permanent public live link on or off. */
	public static function set_public_screen( WP_REST_Request $r ) {
		$c = self::competition_or_404( $r['id'] );
		if ( is_wp_error( $c ) ) {
			return $c;
		}
		$b   = self::body( $r );
		$on  = ! empty( $b['on'] ) ? 1 : 0;
		$res = TQC_Competition_Manager::update( $c['id'], array( 'settings' => array( 'public_screen' => $on ) ) );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		TQC_State_Manager::bump( $c['id'] );
		return self::nocache( array( 'enabled' => (bool) $on, 'url' => TQC_Presentation::public_screen_url( $c['id'] ) ) );
	}

	public static function start_competition( WP_REST_Request $r ) {
		return self::nocache( TQC_Game_Controller::start_competition( $r['id'] ) );
	}

	public static function pause_competition( WP_REST_Request $r ) {
		return self::nocache( TQC_Game_Controller::pause( $r['id'] ) );
	}

	public static function resume_competition( WP_REST_Request $r ) {
		return self::nocache( TQC_Game_Controller::resume( $r['id'] ) );
	}

	public static function complete_competition( WP_REST_Request $r ) {
		$b = self::body( $r );
		return self::nocache( TQC_Game_Controller::complete( $r['id'], ! empty( $b['force'] ) ) );
	}

	public static function set_view( WP_REST_Request $r ) {
		$b = self::body( $r );
		return self::nocache( TQC_Game_Controller::set_view( $r['id'], isset( $b['view'] ) ? (string) $b['view'] : '' ) );
	}

	public static function adjust_score( WP_REST_Request $r ) {
		$b = self::body( $r );
		return self::nocache( TQC_Game_Controller::adjust_score( $r['id'], (int) ( $b['team_id'] ?? 0 ), (int) ( $b['points'] ?? 0 ), (string) ( $b['reason'] ?? '' ) ) );
	}

	public static function host_state( WP_REST_Request $r ) {
		$since = (int) $r->get_param( 'since' );
		$state = TQC_Sync_Manager::poll( (int) $r['id'], $since, 'host' );
		return $state ? self::nocache( $state ) : new WP_Error( 'tqc_not_found', __( 'Competition not found.', 'tqc' ), array( 'status' => 404 ) );
	}

	public static function display_state( WP_REST_Request $r ) {
		$since = (int) $r->get_param( 'since' );
		$state = TQC_Sync_Manager::poll( (int) $r['id'], $since, 'display' );
		if ( ! $state ) {
			return new WP_Error( 'tqc_not_found', __( 'Competition not found.', 'tqc' ), array( 'status' => 404 ) );
		}
		$c = TQC_Competition_Manager::get( (int) $r['id'] );
		if ( 'draft' === $c['status'] && ! TQC_Security::can_host() ) {
			return new WP_Error( 'tqc_not_found', __( 'Competition not found.', 'tqc' ), array( 'status' => 404 ) );
		}
		return self::nocache( $state );
	}

	public static function leaderboard( WP_REST_Request $r ) {
		$c = self::competition_or_404( $r['id'] );
		if ( is_wp_error( $c ) ) {
			return $c;
		}
		$rows = array();
		foreach ( TQC_Scoring_Engine::leaderboard( $c['id'] ) as $row ) {
			$rows[] = array_intersect_key( $row, array_flip( array( 'team_id', 'name', 'logo_url', 'color', 'status', 'score', 'rank', 'correct', 'incorrect' ) ) );
		}
		return self::nocache( array( 'competition_id' => $c['id'], 'status' => $c['status'], 'rows' => $rows ) );
	}

	public static function events( WP_REST_Request $r ) {
		return self::nocache( TQC_Event_Logger::list_events( (int) $r['id'], min( 500, (int) ( $r->get_param( 'limit' ) ?: 100 ) ), (int) $r->get_param( 'after' ) ) );
	}

	public static function scores_ledger( WP_REST_Request $r ) {
		return self::nocache( TQC_Scoring_Engine::ledger( (int) $r['id'] ) );
	}

	public static function set_competition_teams( WP_REST_Request $r ) {
		$b   = self::body( $r );
		$res = TQC_Team_Manager::set_competition_teams( $r['id'], (array) ( $b['team_ids'] ?? array() ) );
		return is_wp_error( $res ) ? $res : self::nocache( self::format_competition( TQC_Competition_Manager::get( $r['id'] ), true ) );
	}

	/* ------------------------------------------------------------------ */
	/* Tokens                                                              */
	/* ------------------------------------------------------------------ */

	public static function list_tokens( WP_REST_Request $r ) {
		return self::nocache( TQC_Security::list_tokens( (int) $r['id'] ) );
	}

	public static function create_token( WP_REST_Request $r ) {
		$c = self::competition_or_404( $r['id'] );
		if ( is_wp_error( $c ) ) {
			return $c;
		}
		$b   = self::body( $r );
		$res = TQC_Security::create_token( $c['id'], (string) ( $b['label'] ?? 'Presentation screen' ), isset( $b['ttl_hours'] ) ? (int) $b['ttl_hours'] : 72 );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$res['url'] = TQC_Presentation::screen_url( $c['id'], $res['token'] );
		return self::nocache( $res );
	}

	public static function revoke_token( WP_REST_Request $r ) {
		return TQC_Security::revoke_token( (int) $r['id'] ) ? self::nocache( array( 'revoked' => true ) ) : new WP_Error( 'tqc_not_found', __( 'Token not found.', 'tqc' ), array( 'status' => 404 ) );
	}

	/* ------------------------------------------------------------------ */
	/* Teams                                                               */
	/* ------------------------------------------------------------------ */

	public static function list_teams() {
		return self::nocache( array_map( array( __CLASS__, 'format_team' ), TQC_Team_Manager::all() ) );
	}

	public static function get_team( WP_REST_Request $r ) {
		$t = TQC_Team_Manager::get( $r['id'] );
		return $t ? self::nocache( self::format_team( $t ) ) : new WP_Error( 'tqc_not_found', __( 'Team not found.', 'tqc' ), array( 'status' => 404 ) );
	}

	public static function create_team( WP_REST_Request $r ) {
		$id = TQC_Team_Manager::create( self::body( $r ) );
		return is_wp_error( $id ) ? $id : self::nocache( self::format_team( TQC_Team_Manager::get( $id ) ) );
	}

	public static function update_team( WP_REST_Request $r ) {
		$res = TQC_Team_Manager::update( $r['id'], self::body( $r ) );
		return is_wp_error( $res ) ? $res : self::nocache( self::format_team( TQC_Team_Manager::get( $r['id'] ) ) );
	}

	public static function delete_team( WP_REST_Request $r ) {
		$res = TQC_Team_Manager::delete( $r['id'] );
		return is_wp_error( $res ) ? $res : self::nocache( array( 'deleted' => true ) );
	}

	public static function reorder_teams( WP_REST_Request $r ) {
		$b = self::body( $r );
		TQC_Team_Manager::reorder( (array) ( $b['order'] ?? array() ) );
		return self::nocache( array( 'ok' => true ) );
	}

	/* ------------------------------------------------------------------ */
	/* Rounds & allocation                                                 */
	/* ------------------------------------------------------------------ */

	public static function list_rounds( WP_REST_Request $r ) {
		return self::nocache( array_map( array( __CLASS__, 'format_round' ), TQC_Round_Manager::all( (int) $r['id'] ) ) );
	}

	public static function create_round( WP_REST_Request $r ) {
		$b = self::body( $r );
		unset( $b['kind'], $b['parent_round_id'] ); // reserve quizzes are created through /rounds/{id}/reserve
		$id = TQC_Round_Manager::create( (int) $r['id'], $b );
		if ( ! is_wp_error( $id ) ) {
			TQC_State_Manager::bump( (int) $r['id'] );
		}
		return is_wp_error( $id ) ? $id : self::nocache( self::format_round( TQC_Round_Manager::get( $id ) ) );
	}

	public static function get_round( WP_REST_Request $r ) {
		$round = TQC_Round_Manager::get( $r['id'] );
		return $round ? self::nocache( self::format_round( $round ) ) : new WP_Error( 'tqc_not_found', __( 'Round not found.', 'tqc' ), array( 'status' => 404 ) );
	}

	public static function update_round( WP_REST_Request $r ) {
		$res = TQC_Round_Manager::update( $r['id'], self::body( $r ) );
		return is_wp_error( $res ) ? $res : self::nocache( self::format_round( TQC_Round_Manager::get( $r['id'] ) ) );
	}

	public static function delete_round( WP_REST_Request $r ) {
		$round = TQC_Round_Manager::get( $r['id'] );
		$res   = TQC_Round_Manager::delete( $r['id'] );
		if ( ! is_wp_error( $res ) && $round ) {
			TQC_State_Manager::bump( $round['competition_id'] );
		}
		return is_wp_error( $res ) ? $res : self::nocache( array( 'deleted' => true ) );
	}

	/** Host-side setup of a not-yet-started round: title, QSM quiz, teams, questions per team, time. */
	public static function setup_round( WP_REST_Request $r ) {
		$res = TQC_Round_Manager::setup( (int) $r['id'], self::body( $r ) );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$round = TQC_Round_Manager::get( (int) $r['id'] );
		return self::nocache( array( 'ok' => true, 'state' => TQC_State_Manager::build( $round['competition_id'], 'host' ) ) );
	}

	public static function end_round( WP_REST_Request $r ) {
		return self::nocache( TQC_Game_Controller::end_round( (int) $r['id'] ) );
	}

	public static function round_decisions( WP_REST_Request $r ) {
		$b = self::body( $r );
		return self::nocache( TQC_Game_Controller::decisions( (int) $r['id'], is_array( $b['decisions'] ?? null ) ? $b['decisions'] : array() ) );
	}

	public static function publish_round( WP_REST_Request $r ) {
		$b = self::body( $r );
		return self::nocache( TQC_Game_Controller::publish_round( (int) $r['id'], is_array( $b['decisions'] ?? null ) ? $b['decisions'] : null ) );
	}

	public static function create_reserve( WP_REST_Request $r ) {
		return self::nocache( TQC_Game_Controller::create_reserve( (int) $r['id'], self::body( $r ) ) );
	}

	public static function qsm_quizzes() {
		return self::nocache( array_map( function ( $q ) {
			return array( 'id' => (int) $q['id'], 'name' => (string) $q['name'], 'questions' => (int) $q['questions'] );
		}, TQC_QSM_Adapter::get_quizzes() ) );
	}

	public static function allocate_round( WP_REST_Request $r ) {
		$b   = self::body( $r );
		$res = TQC_Question_Allocator::allocate( $r['id'], ! empty( $b['reallocate'] ) );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		return self::nocache( array( 'allocated' => true, 'plan' => array_diff_key( TQC_Question_Allocator::plan( $r['id'] ), array( 'ids' => 1 ) ) ) );
	}

	public static function get_allocation( WP_REST_Request $r ) {
		$out = array();
		foreach ( TQC_Question_Allocator::for_round( $r['id'] ) as $a ) {
			$out[] = array(
				'id'           => $a['id'],
				'team_id'      => $a['team_id'],
				'seq'          => $a['seq'],
				'question_id'  => $a['qsm_question_id'],
				'title'        => $a['snapshot']['public']['title'] ?? '',
				'type'         => $a['snapshot']['type_label'] ?? '',
				'status'       => $a['status'],
			);
		}
		return self::nocache( array( 'allocations' => $out, 'plan' => array_diff_key( (array) TQC_Question_Allocator::plan( $r['id'] ), array( 'ids' => 1 ) ) ) );
	}

	public static function replace_allocation( WP_REST_Request $r ) {
		$b   = self::body( $r );
		$res = TQC_Question_Allocator::replace( $r['id'], (int) ( $b['question_id'] ?? 0 ), ! empty( $b['allow_reuse'] ) );
		return is_wp_error( $res ) ? $res : self::nocache( array( 'replaced' => true ) );
	}

	public static function start_round( WP_REST_Request $r ) {
		return self::nocache( TQC_Game_Controller::start_round( $r['id'] ) );
	}

	public static function confirm_round( WP_REST_Request $r ) {
		$b   = self::body( $r );
		$ids = array_key_exists( 'qualified_team_ids', $b ) && is_array( $b['qualified_team_ids'] ) ? $b['qualified_team_ids'] : null;
		return self::nocache( TQC_Game_Controller::confirm_round( $r['id'], $ids ) );
	}

	public static function round_results( WP_REST_Request $r ) {
		$round = TQC_Round_Manager::get( $r['id'] );
		if ( ! $round ) {
			return new WP_Error( 'tqc_not_found', __( 'Round not found.', 'tqc' ), array( 'status' => 404 ) );
		}
		$c = TQC_Competition_Manager::get( $round['competition_id'] );
		if ( TQC_Security::can_host() || TQC_Security::can_manage() ) {
			return self::nocache( TQC_Qualification_Engine::results( $round, $c ) );
		}
		// Display tokens / public visitors only ever see PUBLISHED results (v2 privacy rule).
		if ( ! TQC_Round_Manager::is_published( $round ) ) {
			return new WP_Error( 'tqc_not_published', __( 'The results of this round have not been published.', 'tqc' ), array( 'status' => 403 ) );
		}
		return self::nocache( TQC_Qualification_Engine::public_results( $round, $c, true ) );
	}

	/* ------------------------------------------------------------------ */
	/* Turns                                                               */
	/* ------------------------------------------------------------------ */

	public static function start_turn( WP_REST_Request $r ) {
		return self::nocache( TQC_Game_Controller::start_turn( $r['id'] ) );
	}

	public static function submit_turn( WP_REST_Request $r ) {
		$b = self::body( $r );
		return self::nocache( TQC_Game_Controller::submit( $r['id'], isset( $b['decision'] ) ? (string) $b['decision'] : '', isset( $b['request_id'] ) ? (string) $b['request_id'] : '' ) );
	}

	public static function next_turn( WP_REST_Request $r ) {
		return self::nocache( TQC_Game_Controller::next( $r['id'] ) );
	}

	public static function timeout_turn( WP_REST_Request $r ) {
		return self::nocache( TQC_Game_Controller::timeout( $r['id'] ) );
	}

	public static function timer_turn( WP_REST_Request $r ) {
		$b = self::body( $r );
		return self::nocache( TQC_Game_Controller::timer( $r['id'], isset( $b['action'] ) ? (string) $b['action'] : '' ) );
	}

	/* ------------------------------------------------------------------ */
	/* QSM                                                                 */
	/* ------------------------------------------------------------------ */

	public static function qsm_status() {
		return self::nocache( array(
			'available' => TQC_QSM_Adapter::is_available(),
			'version'   => TQC_QSM_Adapter::version(),
			'quizzes'   => TQC_QSM_Adapter::get_quizzes(),
			'categories' => TQC_QSM_Adapter::get_categories(),
			'category_counts' => TQC_QSM_Adapter::get_categories_with_counts(),
			'types'     => TQC_QSM_Adapter::supported_types(),
		) );
	}

	public static function qsm_questions( WP_REST_Request $r ) {
		return self::nocache( TQC_QSM_Adapter::search( array(
			's'       => sanitize_text_field( (string) $r->get_param( 's' ) ),
			'limit'   => (int) ( $r->get_param( 'limit' ) ?: 20 ),
			'offset'  => (int) $r->get_param( 'offset' ),
			'pool'    => array( 'quiz_ids' => (array) $r->get_param( 'quiz_ids' ), 'categories' => (array) $r->get_param( 'categories' ) ),
			'exclude' => array_map( 'absint', (array) $r->get_param( 'exclude' ) ),
		) ) );
	}

	public static function qsm_question( WP_REST_Request $r ) {
		$q = TQC_QSM_Adapter::get_question( $r['id'] );
		return $q ? self::nocache( $q ) : new WP_Error( 'tqc_not_found', __( 'Question not found or QSM unavailable.', 'tqc' ), array( 'status' => 404 ) );
	}
}
