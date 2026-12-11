<?php
/**
 * Admin area: menus, assets, and ONE dispatcher for every form post (nonce + capability checked).
 *
 * @package TQC
 */

defined( 'ABSPATH' ) || exit;

class TQC_Admin {

	const SLUG = 'tqc';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_post_tqc_action', array( __CLASS__, 'handle' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notices' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( TQC_FILE ), array( __CLASS__, 'action_links' ) );
	}

	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=tqc-competitions' ) ) . '">' . esc_html__( 'Competitions', 'tqc' ) . '</a>' );
		return $links;
	}

	public static function menu() {
		$cap = TQC_Security::CAP_MANAGE;
		add_menu_page( __( 'Team Quiz', 'tqc' ), __( 'Team Quiz', 'tqc' ), $cap, self::SLUG, array( __CLASS__, 'page_dashboard' ), 'dashicons-groups', 58 );
		add_submenu_page( self::SLUG, __( 'Dashboard', 'tqc' ), __( 'Dashboard', 'tqc' ), $cap, self::SLUG, array( __CLASS__, 'page_dashboard' ) );
		add_submenu_page( self::SLUG, __( 'Competitions', 'tqc' ), __( 'Competitions', 'tqc' ), $cap, 'tqc-competitions', array( __CLASS__, 'page_competitions' ) );
		add_submenu_page( self::SLUG, __( 'Teams', 'tqc' ), __( 'Teams', 'tqc' ), $cap, 'tqc-teams', array( __CLASS__, 'page_teams' ) );
		add_submenu_page( self::SLUG, __( 'Host Panel', 'tqc' ), __( 'Host Panel', 'tqc' ), TQC_Security::CAP_HOST, 'tqc-host', array( __CLASS__, 'page_host' ) );
		add_submenu_page( self::SLUG, __( 'Settings', 'tqc' ), __( 'Settings', 'tqc' ), $cap, 'tqc-settings', array( __CLASS__, 'page_settings' ) );
	}

	private static function is_tqc_screen( $hook ) {
		return false !== strpos( (string) $hook, 'tqc' ) || false !== strpos( (string) $hook, 'team-quiz' );
	}

	public static function assets( $hook ) {
		if ( ! self::is_tqc_screen( $hook ) ) {
			return;
		}
		$v = TQC_VERSION . '-' . filemtime( TQC_PATH . 'assets/css/tqc-admin.css' );
		wp_enqueue_style( 'tqc-admin', TQC_URL . 'assets/css/tqc-admin.css', array(), $v );
		wp_enqueue_media();
		wp_enqueue_script( 'tqc-admin', TQC_URL . 'assets/js/tqc-admin.js', array(), TQC_VERSION . '-' . filemtime( TQC_PATH . 'assets/js/tqc-admin.js' ), true );
		wp_localize_script( 'tqc-admin', 'TQC_ADMIN', array(
			'root'  => esc_url_raw( rest_url( TQC_REST_API::NS ) ),
			'nonce' => wp_create_nonce( 'wp_rest' ),
			'i18n'  => array(
				'search'  => __( 'Search QSM questions...', 'tqc' ),
				'use'     => __( 'Use', 'tqc' ),
				'none'    => __( 'No matching questions.', 'tqc' ),
				'choose'  => __( 'Choose image', 'tqc' ),
				'copied'  => __( 'Copied', 'tqc' ),
				'failed'  => __( 'Search failed.', 'tqc' ),
			),
		) );
	}

	/* ------------------------------------------------------------------ */
	/* Helpers used by the page views                                      */
	/* ------------------------------------------------------------------ */

	public static function url( $page, $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => $page ), $args ), admin_url( 'admin.php' ) );
	}

	public static function comp_url( $id, $tab = 'details', $args = array() ) {
		return self::url( 'tqc-competitions', array_merge( array( 'action' => 'edit', 'id' => (int) $id, 'tab' => $tab ), $args ) );
	}

	/** Opens a POST form to the dispatcher. */
	public static function form_open( $do, $hidden = array(), $attrs = '' ) {
		$out  = '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" ' . $attrs . '>';
		$out .= '<input type="hidden" name="action" value="tqc_action"><input type="hidden" name="tqc_do" value="' . esc_attr( $do ) . '">';
		$out .= wp_nonce_field( 'tqc_action', '_tqc_nonce', true, false );
		foreach ( $hidden as $k => $v ) {
			$out .= '<input type="hidden" name="' . esc_attr( $k ) . '" value="' . esc_attr( $v ) . '">';
		}
		return $out;
	}

	/** Small inline form containing one submit button. */
	public static function button_form( $do, $hidden, $label, $class = 'button', $confirm = '' ) {
		return self::form_open( $do, $hidden, 'class="tqc-inline"' ) . '<button type="submit" class="' . esc_attr( $class ) . '"' . ( $confirm ? ' data-confirm="' . esc_attr( $confirm ) . '"' : '' ) . '>' . esc_html( $label ) . '</button></form>';
	}

	public static function flash( $type, $message ) {
		set_transient( 'tqc_flash_' . get_current_user_id(), array( $type, $message ), 120 );
	}

	public static function notices() {
		$key  = 'tqc_flash_' . get_current_user_id();
		$data = get_transient( $key );
		if ( $data ) {
			delete_transient( $key );
			printf( '<div class="notice notice-%s is-dismissible"><p>%s</p></div>', 'ok' === $data[0] ? 'success' : ( 'warn' === $data[0] ? 'warning' : 'error' ), esc_html( $data[1] ) );
		}
		$screen = get_current_screen();
		if ( $screen && self::is_tqc_screen( $screen->id ) && ! TQC_QSM_Adapter::is_available() ) {
			echo '<div class="notice notice-warning"><p><strong>' . esc_html__( 'Quiz And Survey Master is not active.', 'tqc' ) . '</strong> ' . esc_html__( 'Live competitions keep running from saved question snapshots, but new questions cannot be allocated until QSM is reactivated.', 'tqc' ) . '</p></div>';
		}
	}

	private static function render( $view, $vars = array() ) {
		extract( $vars ); // phpcs:ignore WordPress.PHP.DontExtract
		include TQC_PATH . 'admin/pages/' . $view . '.php';
	}

	public static function page_dashboard() {
		self::guard();
		self::render( 'dashboard' );
	}

	public static function page_competitions() {
		self::guard();
		self::render( 'competitions' );
	}

	public static function page_teams() {
		self::guard();
		self::render( 'teams' );
	}

	public static function page_host() {
		if ( ! TQC_Security::can_host() ) {
			wp_die( esc_html__( 'You do not have permission to host competitions.', 'tqc' ) );
		}
		echo '<div class="wrap tqc-admin"><h1>' . esc_html__( 'Host Panel', 'tqc' ) . '</h1>';
		$id = isset( $_GET['competition'] ) ? absint( $_GET['competition'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification
		echo TQC_Host_Panel::shortcode( array( 'id' => $id ) ); // phpcs:ignore WordPress.Security.EscapeOutput
		echo '</div>';
	}

	public static function page_settings() {
		self::guard();
		self::render( 'settings' );
	}

	private static function guard() {
		if ( ! TQC_Security::can_manage() ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'tqc' ) );
		}
	}

	/* ------------------------------------------------------------------ */
	/* Form dispatcher                                                     */
	/* ------------------------------------------------------------------ */

	private static function req( $key, $default = '' ) {
		return isset( $_POST[ $key ] ) ? wp_unslash( $_POST[ $key ] ) : $default; // phpcs:ignore WordPress.Security
	}

	private static function req_int( $key ) {
		return absint( self::req( $key, 0 ) );
	}

	private static function back( $fallback ) {
		$to = wp_get_referer();
		wp_safe_redirect( $to ? $to : $fallback );
		exit;
	}

	private static function result( $res, $ok_msg, $fallback ) {
		if ( is_wp_error( $res ) ) {
			self::flash( 'err', $res->get_error_message() );
		} else {
			self::flash( 'ok', $ok_msg );
		}
		self::back( $fallback );
	}

	/** Parse pool fields from the posted form. */
	private static function pool_from_post( $prefix = 'pool' ) {
		$p = self::req( $prefix, array() );
		$p = is_array( $p ) ? $p : array();
		$csv = function ( $v ) {
			return array_filter( array_map( 'absint', preg_split( '/[\s,]+/', (string) $v ) ) );
		};
		return array(
			'quiz_ids'    => array_map( 'absint', (array) ( $p['quiz_ids'] ?? array() ) ),
			'categories'  => array_map( 'sanitize_text_field', (array) ( $p['categories'] ?? array() ) ),
			'category_mode' => sanitize_key( $p['category_mode'] ?? '' ),
			'include_ids' => $csv( $p['include_ids'] ?? '' ),
			'exclude_ids' => $csv( $p['exclude_ids'] ?? '' ),
			'general_every' => $p['general_every'] ?? '',
		);
	}

	private static function local_to_utc( $value ) {
		$value = trim( (string) $value );
		if ( '' === $value ) {
			return '';
		}
		return get_gmt_from_date( str_replace( 'T', ' ', $value ) );
	}

	public static function handle() {
		check_admin_referer( 'tqc_action', '_tqc_nonce' );
		$do      = sanitize_key( self::req( 'tqc_do' ) );
		$host_ok = in_array( $do, array( 'comp_start', 'comp_pause', 'comp_resume', 'comp_complete' ), true );
		if ( $host_ok ? ! TQC_Security::can_host() : ! TQC_Security::can_manage() ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'tqc' ), 403 );
		}
		$cid      = self::req_int( 'competition_id' );
		$fallback = self::url( 'tqc-competitions' );
		$edit     = $cid ? self::comp_url( $cid, sanitize_key( self::req( 'tab', 'details' ) ) ) : $fallback;

		switch ( $do ) {
			case 'competition_save':
				$data = array(
					'title'       => self::req( 'title' ),
					'description' => self::req( 'description' ),
					'logo_id'     => self::req_int( 'logo_id' ),
					'start_date'  => self::local_to_utc( self::req( 'start_date' ) ),
					'num_rounds'  => self::req_int( 'num_rounds' ) ?: 1,
					'settings'    => array(
						'time_limit'      => self::req_int( 'time_limit' ),
						'general_enabled' => self::req( 'general_enabled' ) ? 1 : 0,
						'general_every'   => self::req( 'general_every', 6 ),
						'general_category' => self::req( 'general_category', '' ),
						'option_first'    => self::req( 'option_first', 5 ),
						'option_gap'      => self::req( 'option_gap', 3 ),
						'scoring'         => (array) self::req( 'scoring', array() ),
						'exclude_used'    => self::req( 'exclude_used' ) ? 1 : 0,
						'public_results'  => self::req( 'public_results' ) ? 1 : 0,
						'auto_start_turn' => self::req( 'auto_start_turn' ) ? 1 : 0,
						'sound_enabled'   => self::req( 'sound_enabled' ) ? 1 : 0,
						'live_scoreboard' => self::req( 'live_scoreboard' ) ? 1 : 0,
					),
					'pool'        => self::pool_from_post(),
				);
				if ( $cid ) {
					$c = TQC_Competition_Manager::get( $cid );
					if ( $c && TQC_Competition_Manager::structure_locked( $c ) ) {
						unset( $data['num_rounds'] ); // rounds are fixed once started
					}
					$res = TQC_Competition_Manager::update( $cid, $data );
					self::result( $res, __( 'Competition saved.', 'tqc' ), $edit );
				}
				$data['team_ids'] = array_map( 'absint', (array) self::req( 'team_ids', array() ) );
				$new              = TQC_Competition_Manager::create( $data );
				if ( is_wp_error( $new ) ) {
					self::flash( 'err', $new->get_error_message() );
					self::back( self::url( 'tqc-competitions', array( 'action' => 'new' ) ) );
				}
				self::flash( 'ok', __( 'Competition created. Next: assign teams and configure rounds.', 'tqc' ) );
				wp_safe_redirect( self::comp_url( $new, 'teams' ) );
				exit;

			case 'competition_duplicate':
				$new = TQC_Competition_Manager::duplicate( $cid );
				if ( is_wp_error( $new ) ) {
					self::flash( 'err', $new->get_error_message() );
					self::back( $fallback );
				}
				self::flash( 'ok', __( 'Competition duplicated as a new draft.', 'tqc' ) );
				wp_safe_redirect( self::comp_url( $new ) );
				exit;

			case 'competition_archive':
				self::result( TQC_Competition_Manager::archive( $cid, true ), __( 'Competition archived.', 'tqc' ), $fallback );
				break;
			case 'competition_unarchive':
				self::result( TQC_Competition_Manager::archive( $cid, false ), __( 'Competition restored from the archive.', 'tqc' ), $fallback );
				break;

			case 'competition_delete':
				$c = TQC_Competition_Manager::get( $cid );
				if ( ! $c || trim( (string) self::req( 'confirm_title' ) ) !== $c['title'] ) {
					self::flash( 'err', __( 'Deletion cancelled: the typed title did not match.', 'tqc' ) );
					self::back( $fallback );
				}
				$res = TQC_Competition_Manager::delete( $cid );
				self::result( $res, __( 'Competition permanently deleted.', 'tqc' ), $fallback );
				break;

			case 'comp_ready':
				self::result( TQC_Competition_Manager::mark_ready( $cid ), __( 'Competition marked Ready.', 'tqc' ), $edit );
				break;
			case 'comp_draft':
				self::result( TQC_Competition_Manager::mark_draft( $cid ), __( 'Competition returned to Draft.', 'tqc' ), $edit );
				break;
			case 'comp_start':
				$r = TQC_Game_Controller::start_competition( $cid );
				self::result( $r, __( 'Competition started. Open the Host Panel and choose which round to start.', 'tqc' ), $edit );
				break;
			case 'comp_pause':
				self::result( TQC_Game_Controller::pause( $cid ), __( 'Competition paused.', 'tqc' ), $edit );
				break;
			case 'comp_resume':
				self::result( TQC_Game_Controller::resume( $cid ), __( 'Competition resumed.', 'tqc' ), $edit );
				break;
			case 'comp_complete':
				self::result( TQC_Game_Controller::complete( $cid, (bool) self::req( 'force' ) ), __( 'Competition completed.', 'tqc' ), $edit );
				break;

			/* ---- teams ---- */
			case 'team_save':
				$tid  = self::req_int( 'team_id' );
				$data = array( 'name' => self::req( 'name' ), 'description' => self::req( 'description' ), 'logo_id' => self::req_int( 'logo_id' ), 'color' => self::req( 'color' ) );
				$res  = $tid ? TQC_Team_Manager::update( $tid, $data ) : TQC_Team_Manager::create( $data );
				if ( ! is_wp_error( $res ) && $cid && ! $tid ) {
					TQC_Team_Manager::add_to_competition( $cid, $res );
				}
				self::result( $res, $tid ? __( 'Team saved.', 'tqc' ) : __( 'Team created.', 'tqc' ), $cid ? $edit : self::url( 'tqc-teams' ) );
				break;
			case 'team_delete':
				self::result( TQC_Team_Manager::delete( self::req_int( 'team_id' ) ), __( 'Team deleted.', 'tqc' ), self::url( 'tqc-teams' ) );
				break;
			case 'team_move':
				$ids = array_map( function ( $t ) {
					return $t['id'];
				}, TQC_Team_Manager::competition_teams( $cid ) );
				$tid = self::req_int( 'team_id' );
				$pos = array_search( $tid, $ids, true );
				$dir = 'up' === self::req( 'dir' ) ? -1 : 1;
				if ( false !== $pos && isset( $ids[ $pos + $dir ] ) ) {
					list( $ids[ $pos ], $ids[ $pos + $dir ] ) = array( $ids[ $pos + $dir ], $ids[ $pos ] );
				}
				self::result( TQC_Team_Manager::reorder_in_competition( $cid, $ids ), __( 'Turn order updated.', 'tqc' ), $edit );
				break;
			case 'team_library_move':
				$ids = array_map( function ( $t ) {
					return $t['id'];
				}, TQC_Team_Manager::all() );
				$tid = self::req_int( 'team_id' );
				$pos = array_search( $tid, $ids, true );
				$dir = 'up' === self::req( 'dir' ) ? -1 : 1;
				if ( false !== $pos && isset( $ids[ $pos + $dir ] ) ) {
					list( $ids[ $pos ], $ids[ $pos + $dir ] ) = array( $ids[ $pos + $dir ], $ids[ $pos ] );
				}
				TQC_Team_Manager::reorder( $ids );
				self::back( self::url( 'tqc-teams' ) );
				break;
			case 'comp_add_teams':
				$ids = array_map( function ( $t ) {
					return $t['id'];
				}, TQC_Team_Manager::competition_teams( $cid ) );
				$ids = array_merge( $ids, array_map( 'absint', (array) self::req( 'add_team_ids', array() ) ) );
				self::result( TQC_Team_Manager::set_competition_teams( $cid, $ids ), __( 'Teams updated.', 'tqc' ), $edit );
				break;
			case 'comp_remove_team':
				self::result( TQC_Team_Manager::remove_from_competition( $cid, self::req_int( 'team_id' ) ), __( 'Team removed from the competition.', 'tqc' ), $edit );
				break;

			/* ---- rounds ---- */
			case 'round_add':
				self::result( TQC_Round_Manager::create( $cid, array() ), __( 'Round added.', 'tqc' ), $edit );
				break;
			case 'round_save':
				$rid = self::req_int( 'round_id' );
				$tb  = array(
					'a' => array( 'score', 'correct', 'incorrect', 'manual' ),
					'b' => array( 'score', 'incorrect', 'correct', 'manual' ),
					'c' => array( 'score', 'manual' ),
				);
				$data = array(
					'title'              => self::req( 'title' ),
					'questions_per_team' => self::req_int( 'questions_per_team' ),
					'time_limit'         => self::req_int( 'time_limit' ),
					'scoring'            => (array) self::req( 'scoring', array() ),
					'pool'               => self::pool_from_post(),
					'qual_mode'          => self::req( 'qual_mode' ),
					'qual_n'             => self::req_int( 'qual_n' ),
					'qual_min_score'     => (int) self::req( 'qual_min_score', 0 ),
					'tiebreak'           => $tb[ self::req( 'tiebreak' ) ] ?? $tb['a'],
					'rank_basis'         => self::req( 'rank_basis' ),
					'qsm_quiz_id'        => self::req_int( 'qsm_quiz_id' ),
				);
				if ( self::req( 'teams_explicit' ) ) {
					$data['team_ids'] = array_map( 'absint', (array) self::req( 'team_ids', array() ) );
				}
				self::result( TQC_Round_Manager::update( $rid, $data ), __( 'Round saved.', 'tqc' ), $edit );
				break;
			case 'round_delete':
				self::result( TQC_Round_Manager::delete( self::req_int( 'round_id' ) ), __( 'Round deleted.', 'tqc' ), $edit );
				break;
			case 'round_allocate':
				self::result( TQC_Question_Allocator::allocate( self::req_int( 'round_id' ), (bool) self::req( 'reallocate' ) ), __( 'Questions allocated and saved.', 'tqc' ), $edit );
				break;
			case 'allocation_replace':
				self::result( TQC_Question_Allocator::replace( self::req_int( 'allocation_id' ), self::req_int( 'question_id' ), (bool) self::req( 'allow_reuse' ) ), __( 'Question replaced.', 'tqc' ), $edit );
				break;

			/* ---- tokens ---- */
			case 'round_rerun':
				self::result( TQC_Run_Manager::rerun_round( self::req_int( 'round_id' ), (bool) self::req( 'keep' ) ), self::req( 'keep' ) ? __( 'The round and every later round were reset. They will use the same questions.', 'tqc' ) : __( 'The round and every later round were reset. New questions will be drawn.', 'tqc' ), $edit );
				break;
			case 'comp_rerun':
				self::result( TQC_Run_Manager::rerun_competition( $cid, (bool) self::req( 'keep' ) ), __( 'The competition was reset to Ready. Start it again when you want to run it.', 'tqc' ), $edit );
				break;
			case 'screen_public':
				$on  = self::req( 'on' ) ? 1 : 0;
				$res = TQC_Competition_Manager::update( $cid, array( 'settings' => array( 'public_screen' => $on ) ) );
				self::result( $res, $on ? __( 'The live quiz link is on. Anyone with the link can watch the live screen.', 'tqc' ) : __( 'The live quiz link is off.', 'tqc' ), $edit );
				break;
			case 'token_create':
				$tok = TQC_Security::create_token( $cid, self::req( 'label', 'Presentation screen' ), (int) self::req( 'ttl_hours', 72 ) );
				if ( is_wp_error( $tok ) ) {
					self::flash( 'err', $tok->get_error_message() );
				} else {
					set_transient( 'tqc_newlink_' . get_current_user_id() . '_' . $cid, TQC_Presentation::screen_url( $cid, $tok['token'] ), 300 );
					self::flash( 'ok', __( 'Display link created. Copy it now - it is shown only once.', 'tqc' ) );
				}
				self::back( $edit );
				break;
			case 'token_revoke':
				TQC_Security::revoke_token( self::req_int( 'token_id' ) );
				self::flash( 'ok', __( 'Display link revoked.', 'tqc' ) );
				self::back( $edit );
				break;

			/* ---- settings ---- */
			case 'settings_save':
				update_option( 'tqc_delete_data_on_uninstall', self::req( 'delete_data' ) ? 1 : 0, false );
				self::flash( 'ok', __( 'Settings saved.', 'tqc' ) );
				self::back( self::url( 'tqc-settings' ) );
				break;
			case 'brand_save':
				update_option( 'tqc_brand_logo_id', absint( self::req( 'brand_logo_id' ) ), false );
				update_option( 'tqc_brand_logo_hide', self::req( 'brand_logo_hide' ) ? 1 : 0, false );
				update_option( 'tqc_logo_left_id', absint( self::req( 'logo_left_id' ) ), false );
				update_option( 'tqc_logo_right_id', absint( self::req( 'logo_right_id' ) ), false );
				self::flash( 'ok', __( 'Presentation logos saved.', 'tqc' ) );
				self::back( self::url( 'tqc-settings' ) );
				break;
			case 'demo_load':
				$res = TQC_Demo_Data::load();
				if ( is_wp_error( $res ) ) {
					self::flash( 'err', $res->get_error_message() );
					self::back( self::url( 'tqc-settings' ) );
				}
				self::flash( 'ok', sprintf( /* translators: 1 questions 2 new teams */ __( 'Demo data loaded: competition "pre-launch" with 6 teams and %1$d questions (%2$d new teams created). Round 1 is allocated.', 'tqc' ), $res['questions'], $res['teams_created'] ) );
				wp_safe_redirect( self::comp_url( $res['competition_id'], 'rounds' ) );
				exit;
				break;
			case 'create_host_page':
				$pid = wp_insert_post( array(
					'post_title'   => __( 'Quiz Host Panel', 'tqc' ),
					'post_content' => '[tqc_host_panel]',
					'post_status'  => 'private',
					'post_type'    => 'page',
				) );
				if ( $pid && ! is_wp_error( $pid ) ) {
					update_option( 'tqc_host_page_id', (int) $pid, false );
					self::flash( 'ok', __( 'A private host page was created.', 'tqc' ) );
				} else {
					self::flash( 'err', __( 'Could not create the page.', 'tqc' ) );
				}
				self::back( self::url( 'tqc-settings' ) );
				break;
		}
		self::back( $fallback );
	}
}
