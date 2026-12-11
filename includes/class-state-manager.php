<?php
/**
 * Competition game state: the single source of truth for host panel and presentation screen.
 *
 * game_state.version increases on EVERY mutation. Clients remember the highest version they have
 * rendered and ignore anything older (stale response protection).
 *
 * Phases: idle (waiting / between rounds) | turn (a round or reserve quiz is live) |
 *         round_review (round ended, results private) | results (published results announced) | completed.
 * Turn status: pending | active | answered | timed_out | closed.
 *
 * @package TQC
 */

defined( 'ABSPATH' ) || exit;

class TQC_State_Manager {

	/* ------------------------------------------------------------------ */
	/* Row access                                                          */
	/* ------------------------------------------------------------------ */

	public static function ensure( $competition_id ) {
		global $wpdb;
		$t = TQC_Database::table( 'game_state' );
		$wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$t} (competition_id, version, phase, view, updated_at) VALUES (%d, 1, 'idle', 'auto', %s)", $competition_id, TQC_Database::now() ) ); // phpcs:ignore WordPress.DB.PreparedSQL
	}

	public static function row( $competition_id ) {
		global $wpdb;
		$t   = TQC_Database::table( 'game_state' );
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE competition_id = %d", $competition_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL
		if ( ! $row ) {
			self::ensure( $competition_id );
			$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE competition_id = %d", $competition_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL
		}
		if ( $row ) {
			$row['version']          = (int) $row['version'];
			$row['current_round_id'] = (int) $row['current_round_id'];
			$row['current_turn_id']  = (int) $row['current_turn_id'];
			$row['feedback']         = TQC_Database::json_decode( $row['feedback'], null );
		}
		return $row;
	}

	/**
	 * Increment the version and optionally change fields. Returns the new version.
	 */
	public static function bump( $competition_id, $fields = array() ) {
		global $wpdb;
		self::ensure( $competition_id );
		$t    = TQC_Database::table( 'game_state' );
		$sets = array( 'version = version + 1', 'updated_at = %s' );
		$args = array( TQC_Database::now() );
		foreach ( array( 'phase', 'view' ) as $f ) {
			if ( isset( $fields[ $f ] ) ) {
				$sets[] = "{$f} = %s";
				$args[] = $fields[ $f ];
			}
		}
		foreach ( array( 'current_round_id', 'current_turn_id' ) as $f ) {
			if ( isset( $fields[ $f ] ) ) {
				$sets[] = "{$f} = %d";
				$args[] = (int) $fields[ $f ];
			}
		}
		if ( array_key_exists( 'feedback', $fields ) ) {
			if ( null === $fields['feedback'] ) {
				$sets[] = 'feedback = NULL';
			} else {
				$sets[] = 'feedback = %s';
				$args[] = TQC_Database::json_encode( $fields['feedback'] );
			}
		}
		$args[] = (int) $competition_id;
		$wpdb->query( $wpdb->prepare( "UPDATE {$t} SET " . implode( ', ', $sets ) . ' WHERE competition_id = %d', $args ) ); // phpcs:ignore WordPress.DB.PreparedSQL
		$version = (int) $wpdb->get_var( $wpdb->prepare( "SELECT version FROM {$t} WHERE competition_id = %d", $competition_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL
		/**
		 * Fires after every state mutation. A future WebSocket/SSE transport can hook here.
		 */
		do_action( 'tqc_state_changed', (int) $competition_id, $version );
		return $version;
	}

	/* ------------------------------------------------------------------ */
	/* Turns                                                               */
	/* ------------------------------------------------------------------ */

	public static function hydrate_turn( $row ) {
		if ( ! $row ) {
			return null;
		}
		foreach ( array( 'id', 'competition_id', 'round_id', 'team_id', 'allocation_id', 'seq', 'turn_order', 'duration_ms' ) as $k ) {
			$row[ $k ] = (int) $row[ $k ];
		}
		$row['started_ms']  = (int) $row['started_ms'];
		$row['deadline_ms'] = (int) $row['deadline_ms'];
		return $row;
	}

	public static function get_turn( $turn_id ) {
		global $wpdb;
		return self::hydrate_turn( $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . TQC_Database::table( 'turns' ) . ' WHERE id = %d', $turn_id ), ARRAY_A ) ); // phpcs:ignore WordPress.DB.PreparedSQL
	}

	public static function turns_for_round( $round_id ) {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . TQC_Database::table( 'turns' ) . ' WHERE round_id = %d ORDER BY turn_order ASC', $round_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL
		return array_map( array( __CLASS__, 'hydrate_turn' ), (array) $rows );
	}

	/**
	 * Finalise an expired turn. Cheap pre-check without locking; the real work happens under the
	 * same lock the answer path uses, so a turn is finalised by exactly one of them.
	 */
	public static function resolve_expiry( $competition_id ) {
		global $wpdb;
		$t   = TQC_Database::table( 'turns' );
		$now = TQC_Timer::now();
		$id  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$t} WHERE competition_id = %d AND status = 'active' AND paused_remaining_ms IS NULL AND deadline_ms <= %d LIMIT 1", $competition_id, $now ) ); // phpcs:ignore WordPress.DB.PreparedSQL
		if ( $id ) {
			TQC_Game_Controller::expire_turn( $id );
		}
	}

	/* ------------------------------------------------------------------ */
	/* Payloads                                                            */
	/* ------------------------------------------------------------------ */

	/** Whitelist: the ONLY question fields that may reach a public screen. */
	/**
	 * The right answer, for the result screen after a wrong answer or a timeout. Only ever called once the
	 * turn is resolved. Choice questions return the correct option(s); open questions the accepted text.
	 */
	public static function reveal_answer( $snapshot ) {
		$pub  = isset( $snapshot['public'] ) && is_array( $snapshot['public'] ) ? $snapshot['public'] : array();
		$host = isset( $snapshot['host'] ) && is_array( $snapshot['host'] ) ? $snapshot['host'] : array();
		$out  = array( 'kind' => (string) ( $pub['kind'] ?? 'open' ), 'options' => array(), 'accepted' => array() );
		if ( 'choice' === $out['kind'] ) {
			foreach ( (array) ( $host['correct_indexes'] ?? array() ) as $i ) {
				$o = $pub['options'][ $i ] ?? null;
				if ( $o ) {
					$out['options'][] = array( 'index' => (int) $i, 'html' => (string) ( $o['html'] ?? '' ), 'image' => (string) ( $o['image'] ?? '' ), 'caption' => (string) ( $o['caption'] ?? '' ) );
				}
			}
		} else {
			foreach ( array_slice( (array) ( $host['accepted'] ?? array() ), 0, 3 ) as $a ) {
				if ( ! empty( $a['text'] ) ) {
					$out['accepted'][] = (string) $a['text'];
				}
			}
		}
		return $out;
	}

	public static function public_question( $snapshot ) {
		$p = isset( $snapshot['public'] ) && is_array( $snapshot['public'] ) ? $snapshot['public'] : array();
		$options = array();
		foreach ( (array) ( $p['options'] ?? array() ) as $o ) {
			$options[] = array(
				'html'    => (string) ( $o['html'] ?? '' ),
				'image'   => (string) ( $o['image'] ?? '' ),
				'caption' => (string) ( $o['caption'] ?? '' ),
			);
		}
		return array(
			'heading'  => (string) ( $p['heading'] ?? '' ),
			'html'     => (string) ( $p['html'] ?? '' ),
			'image'    => (string) ( $p['image'] ?? '' ),
			'media'    => array_values( (array) ( $p['media'] ?? array() ) ),
			'kind'     => (string) ( $p['kind'] ?? 'open' ),
			'multiple' => ! empty( $p['multiple'] ),
			'note'     => (string) ( $p['note'] ?? '' ),
			'options'  => $options,
		);
	}

	public static function public_team( $team ) {
		return $team ? array( 'id' => (int) $team['id'], 'name' => $team['name'], 'logo_url' => $team['logo_url'], 'color' => $team['color'] ) : null;
	}

	private static function public_board( $rows ) {
		$out = array();
		foreach ( $rows as $r ) {
			$out[] = array(
				'team_id'  => $r['team_id'],
				'name'     => $r['name'],
				'logo_url' => $r['logo_url'],
				'color'    => $r['color'],
				'status'   => $r['status'],
				'score'    => $r['score'],
				'rank'     => $r['rank'],
			);
		}
		return $out;
	}

	/** Allowed host actions for the current state (UI convenience; server re-validates every action). */
	private static function allowed( $c, $st, $turn, $rounds ) {
		$status = $c['status'];
		$ts     = $turn ? $turn['status'] : '';
		$next   = self::next_round( $rounds );
		$first  = $rounds ? $rounds[0] : null;
		return array(
			'start_competition' => 'ready' === $status && (bool) $first,
			'pause'             => 'active' === $status,
			'resume'            => 'paused' === $status,
			'complete'          => in_array( $status, array( 'active', 'paused' ), true ),
			'submit'            => 'active' === $status && 'active' === $ts,
			'next'              => 'active' === $status && in_array( $ts, array( 'answered', 'timed_out' ), true ),
			'start_turn'        => 'active' === $status && 'pending' === $ts,
			'timer_pause'       => 'active' === $status && 'active' === $ts && $turn && TQC_Timer::is_running( $turn ),
			'timer_resume'      => 'active' === $status && 'active' === $ts && $turn && TQC_Timer::is_paused( $turn ),
			'start_round'       => 'active' === $status && 'turn' !== $st['phase'] && $next && in_array( $next['status'], array( 'draft', 'allocated' ), true ),
			'confirm_round'     => 'active' === $status && 'round_review' === $st['phase'],
			'end_round'         => in_array( $status, array( 'active', 'paused' ), true ) && 'turn' === $st['phase'],
			'adjust_score'      => in_array( $status, array( 'active', 'paused' ), true ),
			'set_view'          => 'draft' !== $status,
		);
	}

	/* ------------------------------------------------------------------ */
	/* Host-only round management data (v2)                                */
	/* ------------------------------------------------------------------ */

	private static function host_quizzes() {
		static $cache = null;
		if ( null === $cache ) {
			$cache = array();
			foreach ( TQC_QSM_Adapter::get_quizzes() as $q ) {
				$cache[] = array( 'id' => (int) $q['id'], 'name' => (string) $q['name'], 'questions' => (int) $q['questions'] );
			}
		}
		return $cache;
	}

	private static function host_rounds( $c, $rounds ) {
		$quiz_names = array();
		foreach ( self::host_quizzes() as $q ) {
			$quiz_names[ $q['id'] ] = $q['name'];
		}
		$out = array();
		$reg = 0;
		foreach ( $rounds as $r ) {
			if ( 'regular' === $r['kind'] ) {
				$reg++;
			}
			$teams = array();
			foreach ( TQC_Question_Allocator::round_teams( $c['id'], $r ) as $t ) {
				$teams[] = (int) $t['id'];
			}
			$editable = TQC_Round_Manager::is_editable( $r );
			$start    = $editable ? TQC_Game_Controller::can_start_round( $r ) : false;
			$plan     = null;
			if ( $editable ) {
				$p    = TQC_Question_Allocator::plan( $r['id'] );
				$plan = is_wp_error( $p ) ? null : array_diff_key( $p, array( 'ids' => 1 ) );
			}
			$out[] = array(
				'id'                 => $r['id'],
				'number'             => 'regular' === $r['kind'] ? $reg : 0,
				'title'              => $r['title'],
				'status'             => $r['status'],
				'kind'               => $r['kind'],
				'parent_round_id'    => $r['parent_round_id'],
				'qsm_quiz_id'        => $r['qsm_quiz_id'],
				'quiz_name'          => $r['qsm_quiz_id'] ? ( $quiz_names[ $r['qsm_quiz_id'] ] ?? '#' . $r['qsm_quiz_id'] ) : '',
				'team_ids'           => $teams,
				'teams_explicit'     => ! empty( $r['team_ids'] ),
				'questions_per_team' => $r['questions_per_team'],
				'time_limit'         => $r['time_limit'],
				'editable'           => $editable,
				'published'          => TQC_Round_Manager::is_published( $r ),
				'can_start'          => true === $start,
				'start_blocker'      => is_wp_error( $start ) ? $start->get_error_message() : '',
				'plan'               => $plan,
			);
		}
		return $out;
	}

	/** Private results of every ended / published round, with decisions and tie information. */
	private static function host_results( $c, $rounds ) {
		$out = array();
		foreach ( $rounds as $r ) {
			if ( ! in_array( $r['status'], array( 'review', 'completed' ), true ) ) {
				continue;
			}
			$res  = TQC_Qualification_Engine::results( $r, $c );
			$rows = array();
			foreach ( (array) ( $res['rows'] ?? array() ) as $row ) {
				$rows[] = array(
					'team_id'      => (int) $row['team_id'],
					'name'         => (string) $row['name'],
					'round_points' => (int) ( $row['round_points'] ?? $row['score'] ?? 0 ),
					'total_points' => (int) ( $row['total_points'] ?? 0 ),
					'score'        => (int) ( $row['score'] ?? 0 ),
					'correct'      => (int) ( $row['correct'] ?? 0 ),
					'incorrect'    => (int) ( $row['incorrect'] ?? 0 ),
					'timeouts'     => (int) ( $row['timeouts'] ?? 0 ),
					'rank'         => (int) ( $row['rank'] ?? 0 ),
					'tie_group'    => (int) ( $row['tie_group'] ?? -1 ),
					'suggested'    => (string) ( $row['outcome'] ?? '' ),
					'decision'     => 'review' === $r['status'] ? ( $r['decisions'][ (int) $row['team_id'] ] ?? '' ) : (string) ( $row['outcome'] ?? '' ),
				);
			}
			$out[] = array(
				'round_id'    => $r['id'],
				'round_title' => $r['title'],
				'kind'        => $r['kind'],
				'status'      => $r['status'],
				'published'   => TQC_Round_Manager::is_published( $r ),
				'rank_basis'  => $r['rank_basis'],
				'rows'        => $rows,
				'tie_groups'  => (array) ( $res['tie_groups'] ?? array() ),
				'reserve'     => 'regular' === $r['kind'] ? TQC_Qualification_Engine::reserve_overview( $r, $c, $res ) : null,
			);
		}
		return $out;
	}

	/** Each team's qualification history (published decisions) and pending tie-breakers. */
	private static function host_team_status( $c, $rounds ) {
		$hist = array();
		foreach ( $rounds as $r ) {
			if ( 'completed' !== $r['status'] ) {
				continue;
			}
			foreach ( (array) ( $r['results']['rows'] ?? array() ) as $row ) {
				$hist[ (int) $row['team_id'] ][] = array( 'round_id' => $r['id'], 'round_title' => $r['title'], 'kind' => $r['kind'], 'outcome' => (string) ( $row['outcome'] ?? '' ) );
			}
		}
		$out = array();
		foreach ( TQC_Team_Manager::competition_teams( $c['id'] ) as $t ) {
			$h     = $hist[ (int) $t['id'] ] ?? array();
			$last  = $h ? end( $h ) : null;
			$out[] = array(
				'id'      => (int) $t['id'],
				'name'    => $t['name'],
				'status'  => $t['comp_status'],
				'latest'  => $last,
				'history' => $h,
			);
		}
		return $out;
	}

	/** First round that has not been confirmed yet. */
	public static function next_round( $rounds ) {
		foreach ( $rounds as $r ) {
			if ( 'regular' === ( $r['kind'] ?? 'regular' ) && 'completed' !== $r['status'] ) {
				return $r;
			}
		}
		return null;
	}

	/**
	 * Build the state payload.
	 *
	 * @param string $context 'display' (public, whitelisted) or 'host' (adds privileged data).
	 */
	public static function build( $competition_id, $context = 'display' ) {
		$c = TQC_Competition_Manager::get( $competition_id );
		if ( ! $c ) {
			return null;
		}
		self::resolve_expiry( $c['id'] );
		$c      = TQC_Competition_Manager::get( $competition_id ); // may have changed
		$st     = self::row( $c['id'] );
		$rounds = TQC_Round_Manager::all( $c['id'] );
		$turn   = $st['current_turn_id'] ? self::get_turn( $st['current_turn_id'] ) : null;
		$round  = null;
		foreach ( $rounds as $r ) {
			if ( $r['id'] === $st['current_round_id'] ) {
				$round = $r;
			}
		}
		$team  = $turn ? TQC_Team_Manager::get( $turn['team_id'] ) : null;
		$alloc = $turn ? TQC_Question_Allocator::get_allocation( $turn['allocation_id'] ) : null;

		$turn_total = $turn ? count( self::turns_for_round( $turn['round_id'] ) ) : 0;
		$turn_out   = null;
		if ( $turn ) {
			$turn_out = array(
				'id'         => $turn['id'],
				'order'      => $turn['turn_order'],
				'of'         => $turn_total,
				'seq'        => $turn['seq'],
				'general'    => (int) $turn['team_id'] < 1,
				'per_team'   => $round ? $round['questions_per_team'] : 0,
				'status'     => $turn['status'],
				'resolution' => $turn['resolution'],
				'timer'      => TQC_Timer::describe( $turn ),
			);
		}

		$question = null;
		if ( $turn && $alloc && in_array( $turn['status'], array( 'active', 'answered', 'timed_out' ), true ) ) {
			$question = self::public_question( $alloc['snapshot'] );
		}

		$feedback = null;
		if ( $turn && $st['feedback'] && (int) ( $st['feedback']['turn_id'] ?? 0 ) === $turn['id'] && in_array( $turn['status'], array( 'answered', 'timed_out' ), true ) ) {
			$feedback = $st['feedback'];
			if ( 'correct' !== ( $feedback['result'] ?? '' ) && $alloc ) {
				$feedback['reveal'] = self::reveal_answer( $alloc['snapshot'] ); // the turn is over, so the answer is no longer a secret
			}
		}

		$board = TQC_Scoring_Engine::leaderboard( $c['id'] );

		// Only PUBLISHED results ever reach the public payload (v2). While a round is ended but not
		// published, the screen just says so; private results stay in the host block.
		$round_results = null;
		if ( 'results' === $st['phase'] && $round ) {
			$round_results = TQC_Qualification_Engine::announcement( $round );
		}

		// Live scores are private on the screen unless the host shows the scoreboard, the competition
		// opts in, or the competition is completed (final leaderboard).
		$show_scores  = 'host' === $context || 'scoreboard' === $st['view'] || ! empty( $c['settings']['live_scoreboard'] ) || 'completed' === $c['status'];
		$regular      = array_values( array_filter( $rounds, function ( $r ) {
			return 'regular' === $r['kind'];
		} ) );
		$round_teams  = array();
		$round_number = 0;
		if ( $round ) {
			foreach ( TQC_Question_Allocator::round_teams( $c['id'], $round ) as $t ) {
				$round_teams[] = self::public_team( $t );
			}
			if ( in_array( $round['status'], array( 'active', 'review', 'completed' ), true ) ) {
				// Teams that actually played (allocations), so a later change cannot alter history.
				$played = array();
				foreach ( TQC_Question_Allocator::for_round( $round['id'] ) as $a ) {
					$played[ $a['team_id'] ] = true;
				}
				if ( $played ) {
					$round_teams = array_values( array_filter( array_map( array( __CLASS__, 'public_team' ), TQC_Team_Manager::competition_teams( $c['id'] ) ), function ( $t ) use ( $played ) {
						return isset( $played[ $t['id'] ] );
					} ) );
				}
			}
			foreach ( $regular as $i => $r ) {
				if ( $r['id'] === $round['id'] ) {
					$round_number = $i + 1;
				}
			}
		}

		$state = array(
			'competition'    => array(
				'id'          => $c['id'],
				'title'       => $c['title'],
				'logo_url'    => $c['logo_url'],
				'status'      => $c['status'],
				'sound'       => ! empty( $c['settings']['sound_enabled'] ),
				'option_first' => TQC_Timer::option_timing( $c['settings'] )[0],
				'option_gap'   => TQC_Timer::option_timing( $c['settings'] )[1],
			),
			'version'        => $st['version'],
			'last_event_id'  => TQC_Event_Logger::last_id( $c['id'] ),
			'server_time_ms' => TQC_Timer::now(),
			'phase'          => $st['phase'],
			'view'           => $st['view'],
			'round'          => $round ? array(
				'id'       => $round['id'],
				'number'   => $round_number ? $round_number : $round['round_number'],
				'title'    => $round['title'],
				'total'    => count( $regular ),
				'status'   => $round['status'],
				'per_team' => $round['questions_per_team'],
				'kind'     => $round['kind'],
				'teams'    => $round_teams,
			) : null,
			'team'           => ( $turn && (int) $turn['team_id'] < 1 ) ? array( 'id' => 0, 'name' => __( 'General Audience', 'tqc' ), 'logo_url' => '', 'color' => '', 'general' => true ) : self::public_team( $team ),
			'turn'           => $turn_out,
			'question'       => $question,
			'feedback'       => $feedback,
			'scoreboard'     => $show_scores ? self::public_board( $board ) : array(),
			'round_results'  => $round_results,
			'final'          => 'completed' === $c['status'] ? self::public_board( $board ) : null,
		);

		if ( 'host' === $context ) {
			$state['host'] = self::host_block( $c, $st, $rounds, $round, $turn, $alloc, $board );
		}
		return $state;
	}

	private static function host_block( $c, $st, $rounds, $round, $turn, $alloc, $board ) {
		$turns_list = array();
		if ( $round ) {
			$names = array();
			foreach ( TQC_Team_Manager::competition_teams( $c['id'] ) as $t ) {
				$names[ $t['id'] ] = $t['name'];
			}
			foreach ( self::turns_for_round( $round['id'] ) as $t ) {
				$turns_list[] = array(
					'id'         => $t['id'],
					'order'      => $t['turn_order'],
					'team_id'    => $t['team_id'],
					'team'       => (int) $t['team_id'] < 1 ? __( 'General Audience', 'tqc' ) : ( $names[ $t['team_id'] ] ?? '#' . $t['team_id'] ),
					'seq'        => $t['seq'],
					'status'     => $t['status'],
					'resolution' => $t['resolution'],
				);
			}
		}
		$q = null;
		if ( $alloc && $turn && in_array( $turn['status'], array( 'pending', 'active', 'answered', 'timed_out' ), true ) ) {
			$snap = $alloc['snapshot'];
			$q    = array(
				'qsm_id'     => (int) $alloc['qsm_question_id'],
				'type_label' => $snap['type_label'] ?? '',
				'title'      => $snap['public']['title'] ?? '',
				'host'       => $snap['host'] ?? array(),
				'source_ok'  => TQC_QSM_Adapter::is_available() ? TQC_QSM_Adapter::question_exists( (int) $alloc['qsm_question_id'] ) : false,
			);
		}
		$review = null;
		if ( 'round_review' === $st['phase'] && $round ) {
			$review = TQC_Qualification_Engine::results( $round, $c );
		}
		$next = self::next_round( $rounds );
		return array(
			'allowed'     => self::allowed( $c, $st, $turn, $rounds ),
			'live_link'   => array(
				'enabled' => ! empty( $c['settings']['public_screen'] ),
				'url'     => TQC_Presentation::public_screen_url( $c['id'] ),
			),
			'question'    => $q,
			'turns'       => $turns_list,
			'rounds'      => self::host_rounds( $c, $rounds ),
			'results'     => self::host_results( $c, $rounds ),
			'quizzes'     => self::host_quizzes(),
			'team_status' => self::host_team_status( $c, $rounds ),
			'next_round'  => $next ? array( 'id' => $next['id'], 'number' => $next['round_number'], 'title' => $next['title'], 'status' => $next['status'] ) : null,
			'review'      => $review,
			'teams'       => array_map( function ( $t ) {
				return array( 'id' => $t['id'], 'name' => $t['name'], 'status' => $t['comp_status'] );
			}, TQC_Team_Manager::competition_teams( $c['id'] ) ),
			'can_manage'  => TQC_Security::can_manage(),
			'qsm_active'  => TQC_QSM_Adapter::is_available(),
		);
	}
}
