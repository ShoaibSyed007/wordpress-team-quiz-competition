<?php
/**
 * Re-run a round (and everything after it) or a whole competition, as many times as needed, so a
 * host can rehearse and check the quiz end to end.
 *
 * A re-run:
 *  - archives what happened first (leaderboard + round list) in the event log, so earlier runs are
 *    never lost ("Previous runs" on the Results tab);
 *  - deletes the turns, answers and scores of the rounds being re-run, and the reserve quizzes created
 *    for them;
 *  - puts those rounds back before they started, either keeping the same questions (same draw, same
 *    team order) or discarding the draw so a fresh one is made;
 *  - brings back teams that were disqualified in those rounds;
 *  - returns the live screen to idle.
 *
 * Rounds are never re-run while one is live on the screen (end it first).
 *
 * @package TQC
 */

defined( 'ABSPATH' ) || exit;

class TQC_Run_Manager {

	/**
	 * Re-run one round and every round after it.
	 *
	 * @param bool $keep_questions true = same questions again; false = draw new ones.
	 * @return true|WP_Error
	 */
	public static function rerun_round( $round_id, $keep_questions = true ) {
		$round = TQC_Round_Manager::get( $round_id );
		if ( ! $round ) {
			return new WP_Error( 'tqc_not_found', __( 'Round not found.', 'tqc' ), array( 'status' => 404 ) );
		}
		if ( 'reserve' === $round['kind'] ) {
			return new WP_Error( 'tqc_invalid', __( 'A reserve quiz cannot be re-run on its own. Re-run its round instead.', 'tqc' ), array( 'status' => 400 ) );
		}
		return self::reset( (int) $round['competition_id'], (int) $round['round_number'], (bool) $keep_questions, false );
	}

	/**
	 * Re-run the whole competition from the start. It goes back to "Ready", ready to be started again.
	 *
	 * @return true|WP_Error
	 */
	public static function rerun_competition( $competition_id, $keep_questions = true ) {
		return self::reset( (int) $competition_id, 1, (bool) $keep_questions, true );
	}

	private static function reset( $competition_id, $from_number, $keep_questions, $whole ) {
		global $wpdb;
		$c = TQC_Competition_Manager::get( $competition_id );
		if ( ! $c ) {
			return new WP_Error( 'tqc_not_found', __( 'Competition not found.', 'tqc' ), array( 'status' => 404 ) );
		}
		return TQC_Database::with_lock( $competition_id, function () use ( $c, $competition_id, $from_number, $keep_questions, $whole, $wpdb ) {
			$rounds = TQC_Round_Manager::all( $competition_id );
			foreach ( $rounds as $r ) {
				if ( 'active' === $r['status'] ) {
					return new WP_Error(
						'tqc_round_live',
						/* translators: %s: round title */
						sprintf( __( '"%s" is running. End it from the Host Panel before re-running.', 'tqc' ), $r['title'] ),
						array( 'status' => 409 )
					);
				}
			}

			// The rounds that are re-run: this one and every later one (reserve quizzes included).
			$ids      = array();
			$reserves = array();
			foreach ( $rounds as $r ) {
				if ( 'reserve' === $r['kind'] ) {
					continue;
				}
				if ( (int) $r['round_number'] >= $from_number ) {
					$ids[] = (int) $r['id'];
				}
			}
			foreach ( $rounds as $r ) {
				if ( 'reserve' === $r['kind'] && ( in_array( (int) $r['parent_round_id'], $ids, true ) || (int) $r['round_number'] >= $from_number ) ) {
					$reserves[] = (int) $r['id'];
				}
			}
			if ( ! $ids ) {
				return new WP_Error( 'tqc_invalid', __( 'There is nothing to re-run.', 'tqc' ), array( 'status' => 400 ) );
			}

			// 1. Keep a record of this run before wiping it.
			$board = array();
			foreach ( TQC_Scoring_Engine::leaderboard( $competition_id ) as $row ) {
				$board[] = array( 'name' => $row['name'], 'score' => (int) $row['score'], 'correct' => (int) ( $row['correct'] ?? 0 ), 'incorrect' => (int) ( $row['incorrect'] ?? 0 ) );
			}
			$played = array();
			foreach ( $rounds as $r ) {
				if ( in_array( (int) $r['id'], array_merge( $ids, $reserves ), true ) && ! in_array( $r['status'], array( 'draft', 'allocated' ), true ) ) {
					$played[] = array( 'title' => $r['title'], 'status' => $r['status'], 'kind' => $r['kind'] );
				}
			}
			TQC_Event_Logger::log( $competition_id, 'run_archived', array(
				'scope'       => $whole ? 'competition' : 'from_round_' . $from_number,
				'leaderboard' => $board,
				'rounds'      => $played,
			) );

			$all = array_merge( $ids, $reserves );
			$in  = implode( ',', array_map( 'intval', $all ) );
			$t   = array(
				'answers' => TQC_Database::table( 'answers' ),
				'turns'   => TQC_Database::table( 'turns' ),
				'scores'  => TQC_Database::table( 'scores' ),
				'alloc'   => TQC_Database::table( 'question_allocations' ),
				'rounds'  => TQC_Database::table( 'rounds' ),
				'ct'      => TQC_Database::table( 'competition_teams' ),
			);

			// 2. Wipe what the run produced.
			$wpdb->query( "DELETE FROM {$t['answers']} WHERE competition_id = " . (int) $competition_id . " AND round_id IN ({$in})" ); // phpcs:ignore WordPress.DB.PreparedSQL
			$wpdb->query( "DELETE FROM {$t['turns']} WHERE competition_id = " . (int) $competition_id . " AND round_id IN ({$in})" ); // phpcs:ignore WordPress.DB.PreparedSQL
			$wpdb->query( "DELETE FROM {$t['scores']} WHERE competition_id = " . (int) $competition_id . ( $whole ? '' : " AND round_id IN ({$in})" ) ); // phpcs:ignore WordPress.DB.PreparedSQL

			// 3. Reserve quizzes belong to the run: remove them (and their draws).
			if ( $reserves ) {
				$rin = implode( ',', array_map( 'intval', $reserves ) );
				$wpdb->query( "DELETE FROM {$t['alloc']} WHERE round_id IN ({$rin})" ); // phpcs:ignore WordPress.DB.PreparedSQL
				$wpdb->query( "DELETE FROM {$t['rounds']} WHERE id IN ({$rin})" ); // phpcs:ignore WordPress.DB.PreparedSQL
			}

			// 4. Put the regular rounds back before they started.
			$now = TQC_Database::now();
			foreach ( $ids as $rid ) {
				$has_draw = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . $t['alloc'] . ' WHERE round_id = ' . (int) $rid ); // phpcs:ignore WordPress.DB.PreparedSQL
				if ( ! $keep_questions || ! $has_draw ) {
					$wpdb->delete( $t['alloc'], array( 'round_id' => $rid ) );
					$status = 'draft';
				} else {
					$wpdb->update( $t['alloc'], array( 'status' => 'allocated', 'updated_at' => $now ), array( 'round_id' => $rid ) );
					$status = 'allocated';
				}
				$row = array( 'status' => $status, 'results' => '', 'decisions' => '', 'started_at' => null, 'review_at' => null, 'completed_at' => null, 'published_at' => null, 'updated_at' => $now );
				if ( 'draft' === $status ) {
					$row['seed'] = '';
				}
				// A round that had locked its categories when it started is editable again, so release the lock.
				$cur = TQC_Round_Manager::get( $rid );
				if ( $cur && is_array( $cur['pool'] ) && isset( $cur['pool']['locked'] ) ) {
					unset( $cur['pool']['locked'] );
					$row['pool'] = $cur['pool'] ? TQC_Database::json_encode( $cur['pool'] ) : '';
				}
				$wpdb->update( $t['rounds'], $row, array( 'id' => $rid ) );
			}

			// 5. Renumber so round numbers stay contiguous after the reserve quizzes went.
			foreach ( TQC_Round_Manager::all( $competition_id ) as $i => $r ) {
				if ( (int) $r['round_number'] !== $i + 1 ) {
					$wpdb->update( $t['rounds'], array( 'round_number' => 1000 + $i ), array( 'id' => $r['id'] ) ); // avoid the unique (competition, number) key while moving
				}
			}
			foreach ( TQC_Round_Manager::all( $competition_id ) as $i => $r ) {
				if ( (int) $r['round_number'] !== $i + 1 ) {
					$wpdb->update( $t['rounds'], array( 'round_number' => $i + 1 ), array( 'id' => $r['id'] ) );
				}
			}

			// 6. Teams disqualified in the re-run rounds are back in.
			if ( $whole ) {
				$wpdb->query( "UPDATE {$t['ct']} SET status = 'active', eliminated_round_id = 0 WHERE competition_id = " . (int) $competition_id ); // phpcs:ignore WordPress.DB.PreparedSQL
			} else {
				$wpdb->query( "UPDATE {$t['ct']} SET status = 'active', eliminated_round_id = 0 WHERE competition_id = " . (int) $competition_id . " AND eliminated_round_id IN ({$in})" ); // phpcs:ignore WordPress.DB.PreparedSQL
			}

			// 7. The competition itself: a whole re-run returns to Ready; a completed one reopens.
			if ( $whole ) {
				$wpdb->update( TQC_Database::table( 'competitions' ), array( 'status' => 'ready', 'completed_at' => null, 'updated_at' => $now ), array( 'id' => $competition_id ) );
			} elseif ( 'completed' === $c['status'] ) {
				$wpdb->update( TQC_Database::table( 'competitions' ), array( 'status' => 'active', 'completed_at' => null, 'updated_at' => $now ), array( 'id' => $competition_id ) );
			}

			// 8. The screens go back to idle.
			TQC_State_Manager::bump( $competition_id, array( 'phase' => 'idle', 'current_round_id' => 0, 'current_turn_id' => 0, 'feedback' => null, 'view' => 'auto' ) );
			TQC_Event_Logger::log( $competition_id, $whole ? 'competition_rerun' : 'round_rerun', array( 'from_round' => $from_number, 'keep_questions' => $keep_questions ? 1 : 0 ) );
			return true;
		} );
	}

	/** Archived earlier runs, newest first. */
	public static function history( $competition_id ) {
		$out = array();
		foreach ( (array) TQC_Event_Logger::list_events( $competition_id, 200, 0, array( 'run_archived' ) ) as $e ) {
			$out[] = array( 'at' => $e['created_at'] ?? '', 'payload' => (array) ( $e['payload'] ?? array() ) );
		}
		usort( $out, function ( $a, $b ) {
			return strcmp( $b['at'], $a['at'] );
		} );
		return $out;
	}
}
