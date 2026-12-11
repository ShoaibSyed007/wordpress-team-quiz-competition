<?php
/**
 * QSM compatibility adapter. The ONLY class that knows QSM's storage format.
 *
 * Verified against QSM 11.3.4:
 *  - Table {prefix}mlw_questions (question_id, quiz_id, question_name [html-escaped HTML],
 *    answer_array [serialized [text, points, correct, caption?]], question_answer_info, hints,
 *    question_type_new, question_settings [serialized], category, deleted, deleted_question_bank).
 *  - QSM_Questions::load_question( $id ) is a public static API and is used for single reads.
 *  - There is no public list/search API, so pool listing uses read-only SELECTs that mirror the
 *    filters of QSM's own question bank (deleted = 0 AND deleted_question_bank = 0).
 *
 * This class NEVER writes to QSM tables.
 *
 * Normalised question shape:
 *  id, quiz_id, type, type_label, supported, unsupported_reason, category,
 *  public { title, heading, html, image, media[], kind, multiple, options[], note }   <- safe for display
 *  host   { accepted[], correct_indexes[], info, hint }                                <- host only
 *
 * @package TQC
 */

defined( 'ABSPATH' ) || exit;

class TQC_QSM_Adapter {

	/** slug => [ label, kind (choice|open), multiple ] */
	const SUPPORTED = array(
		'0'  => array( 'Multiple Choice', 'choice', false ),
		'1'  => array( 'Multiple Choice (Horizontal)', 'choice', false ),
		'2'  => array( 'Drop Down', 'choice', false ),
		'4'  => array( 'Multiple Response', 'choice', true ),
		'10' => array( 'Multiple Response (Horizontal)', 'choice', true ),
		'13' => array( 'Polar (Yes/No)', 'choice', false ),
		'3'  => array( 'Short Answer', 'open', false ),
		'5'  => array( 'Paragraph', 'open', false ),
		'7'  => array( 'Number', 'open', false ),
		'12' => array( 'Date', 'open', false ),
		'14' => array( 'Fill In The Blank', 'open', false ),
	);

	/** slug => [ label, reason ] */
	const UNSUPPORTED = array(
		'6'  => array( 'Text/HTML Section', 'Display-only content, not a question.' ),
		'8'  => array( 'Opt-in', 'Survey field with no answer to adjudicate.' ),
		'9'  => array( 'Captcha', 'Anti-spam field, not a question.' ),
		'11' => array( 'File Upload', 'Requires a file upload, not usable live.' ),
		'15' => array( 'Matching Pairs', 'Requires an interactive QSM add-on layout.' ),
		'16' => array( 'Radio Grid', 'Grid questions cannot be presented one at a time.' ),
		'17' => array( 'Checkbox Grid', 'Grid questions cannot be presented one at a time.' ),
	);

	/* ------------------------------------------------------------------ */
	/* Availability                                                        */
	/* ------------------------------------------------------------------ */

	public static function is_available() {
		global $wpdb;
		static $ok = null;
		if ( null === $ok ) {
			$ok = class_exists( 'QSM_Questions' ) && self::table_exists( $wpdb->prefix . 'mlw_questions' );
		}
		return $ok;
	}

	public static function version() {
		global $mlwQuizMasterNext;
		if ( is_object( $mlwQuizMasterNext ) && ! empty( $mlwQuizMasterNext->version ) ) {
			return (string) $mlwQuizMasterNext->version; // the running plugin's own version
		}
		return (string) get_option( 'mlw_quiz_master_version', '' );
	}

	private static function table_exists( $table ) {
		global $wpdb;
		return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
	}

	private static function has_column( $table, $col ) {
		global $wpdb;
		static $cache = array();
		$k = $table . '.' . $col;
		if ( ! isset( $cache[ $k ] ) ) {
			$cache[ $k ] = (bool) $wpdb->get_var( $wpdb->prepare( "SHOW COLUMNS FROM {$table} LIKE %s", $col ) ); // phpcs:ignore WordPress.DB.PreparedSQL
		}
		return $cache[ $k ];
	}

	public static function supported_types() {
		$out = array();
		foreach ( self::SUPPORTED as $slug => $info ) {
			$out[ (string) $slug ] = $info[0];
		}
		return $out;
	}

	public static function type_info( $slug ) {
		$slug = (string) $slug;
		if ( isset( self::SUPPORTED[ $slug ] ) ) {
			return array( 'label' => self::SUPPORTED[ $slug ][0], 'supported' => true, 'reason' => '' );
		}
		if ( isset( self::UNSUPPORTED[ $slug ] ) ) {
			return array( 'label' => self::UNSUPPORTED[ $slug ][0], 'supported' => false, 'reason' => self::UNSUPPORTED[ $slug ][1] );
		}
		return array( 'label' => 'Type ' . $slug, 'supported' => false, 'reason' => 'Unknown or add-on question type.' );
	}

	/* ------------------------------------------------------------------ */
	/* Quizzes / categories                                                */
	/* ------------------------------------------------------------------ */

	public static function get_quizzes() {
		global $wpdb;
		if ( ! self::is_available() || ! self::table_exists( $wpdb->prefix . 'mlw_quizzes' ) ) {
			return array();
		}
		$qt   = $wpdb->prefix . 'mlw_quizzes';
		$mq   = $wpdb->prefix . 'mlw_questions';
		$bank = self::has_column( $mq, 'deleted_question_bank' ) ? ' AND q.deleted_question_bank = 0' : '';
		$rows = $wpdb->get_results( "SELECT z.quiz_id AS id, z.quiz_name AS name, COUNT(q.question_id) AS questions FROM {$qt} z LEFT JOIN {$mq} q ON q.quiz_id = z.quiz_id AND q.deleted = 0{$bank} WHERE z.deleted = 0 GROUP BY z.quiz_id, z.quiz_name ORDER BY z.quiz_name ASC", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL
		return (array) $rows;
	}

	public static function get_categories() {
		global $wpdb;
		if ( ! self::is_available() ) {
			return array();
		}
		$mq   = $wpdb->prefix . 'mlw_questions';
		$cats = $wpdb->get_col( "SELECT DISTINCT category FROM {$mq} WHERE deleted = 0 AND category <> '' ORDER BY category ASC" ); // phpcs:ignore WordPress.DB.PreparedSQL
		$tt   = $wpdb->prefix . 'mlw_question_terms';
		if ( self::table_exists( $tt ) ) {
			$terms = $wpdb->get_col( "SELECT DISTINCT tm.name FROM {$tt} t INNER JOIN {$wpdb->terms} tm ON tm.term_id = t.term_id WHERE t.taxonomy = 'qsm_category' ORDER BY tm.name ASC" ); // phpcs:ignore WordPress.DB.PreparedSQL
			$cats  = array_merge( (array) $cats, (array) $terms );
		}
		$cats = array_values( array_unique( array_filter( array_map( 'trim', (array) $cats ) ) ) );
		sort( $cats );
		return $cats;
	}

	/**
	 * Categories with the number of usable questions in each (supported types, not deleted, published).
	 * A question tagged with several categories is counted under each of them.
	 *
	 * @return array[] list of { name, count }
	 */
	public static function get_categories_with_counts() {
		$out = array();
		foreach ( self::get_categories() as $name ) {
			$out[] = array( 'name' => $name, 'count' => count( self::pool_ids( array( 'categories' => array( $name ) ) ) ) );
		}
		return $out;
	}

	/**
	 * Validate a category selection against the installed QSM. Server-side only source of truth:
	 * a selected list must be non-empty and every name must exist in QSM right now.
	 *
	 * @param string   $mode       'all' | 'selected' (| 'inherit' for rounds, which needs nothing)
	 * @param string[] $categories names
	 * @return true|WP_Error
	 */
	public static function validate_categories( $mode, $categories ) {
		if ( 'selected' !== $mode ) {
			return true;
		}
		$categories = array_values( array_filter( (array) $categories ) );
		if ( ! $categories ) {
			return new WP_Error( 'tqc_no_categories', __( 'Choose at least one question category, or switch to "All categories".', 'tqc' ), array( 'status' => 400 ) );
		}
		if ( self::is_available() ) {
			$unknown = array_diff( $categories, self::get_categories() );
			if ( $unknown ) {
				return new WP_Error(
					'tqc_unknown_category',
					/* translators: %s: category names */
					sprintf( __( 'These categories do not exist in QSM: %s', 'tqc' ), implode( ', ', $unknown ) ),
					array( 'status' => 400 )
				);
			}
		}
		return true;
	}

	/* ------------------------------------------------------------------ */
	/* Pool queries                                                        */
	/* ------------------------------------------------------------------ */

	public static function default_pool() {
		return array( 'quiz_ids' => array(), 'categories' => array(), 'category_mode' => '', 'general_every' => '', 'exclude_categories' => array(), 'include_ids' => array(), 'exclude_ids' => array() );
	}

	public static function sanitize_pool( $pool ) {
		$pool = is_array( $pool ) ? $pool : array();
		$d    = self::default_pool();
		return array(
			'quiz_ids'    => array_values( array_unique( array_filter( array_map( 'absint', (array) ( $pool['quiz_ids'] ?? array() ) ) ) ) ),
			'categories'  => array_values( array_unique( array_filter( array_map( 'sanitize_text_field', (array) ( $pool['categories'] ?? array() ) ) ) ) ),
			'general_every' => ( isset( $pool['general_every'] ) && '' !== $pool['general_every'] && is_numeric( $pool['general_every'] ) ) ? max( 0, min( 50, (int) $pool['general_every'] ) ) : '',
			'exclude_categories' => array_values( array_unique( array_filter( array_map( 'sanitize_text_field', (array) ( $pool['exclude_categories'] ?? array() ) ) ) ) ),
			// '' = not chosen (legacy: any category listed means "selected"), 'inherit' (rounds only), 'all', 'selected'.
			'category_mode' => in_array( $pool['category_mode'] ?? '', array( 'inherit', 'all', 'selected' ), true ) ? $pool['category_mode'] : '',
			'include_ids' => array_values( array_unique( array_filter( array_map( 'absint', (array) ( $pool['include_ids'] ?? $d['include_ids'] ) ) ) ) ),
			'exclude_ids' => array_values( array_unique( array_filter( array_map( 'absint', (array) ( $pool['exclude_ids'] ?? $d['exclude_ids'] ) ) ) ) ),
		);
	}

	/**
	 * Build the shared WHERE clause. Always limited to supported types.
	 */
	private static function where( $pool, $extra_exclude = array(), $search = '', &$args = array() ) {
		global $wpdb;
		$mq    = $wpdb->prefix . 'mlw_questions';
		$qz    = $wpdb->prefix . 'mlw_quizzes';
		$where = array( 'q.deleted = 0' );
		$args  = array();
		if ( self::has_column( $mq, 'deleted_question_bank' ) ) {
			$where[] = 'q.deleted_question_bank = 0';
		}
		// Exclude questions whose quiz was deleted.
		$where[] = "(z.quiz_id IS NULL OR z.deleted = 0)";
		// Unpublished questions.
		$where[] = "q.question_settings NOT LIKE '%\"isPublished\";i:0;%' AND q.question_settings NOT LIKE '%\"isPublished\";s:1:\"0\";%'";
		// Supported types only.
		$types   = array_keys( self::SUPPORTED );
		$where[] = "COALESCE(NULLIF(q.question_type_new,''), CAST(q.question_type AS CHAR)) IN (" . implode( ',', array_fill( 0, count( $types ), '%s' ) ) . ')';
		$args    = array_merge( $args, array_map( 'strval', $types ) );

		if ( ! empty( $pool['include_ids'] ) ) {
			$where[] = 'q.question_id IN (' . implode( ',', array_map( 'absint', $pool['include_ids'] ) ) . ')';
		} elseif ( ! empty( $pool['quiz_ids'] ) ) {
			$where[] = 'q.quiz_id IN (' . implode( ',', array_map( 'absint', $pool['quiz_ids'] ) ) . ')';
		}
		// Category filter. It is applied BEFORE any random draw and can never be bypassed (not even by
		// a manual include list), so a question outside the selected categories never enters the pool.
		// A question matches when its QSM category (single-category column) OR any of its QSM category
		// terms (multiple-category mode) is selected; it is one row either way, so it is counted once.
		if ( 'selected' === ( $pool['category_mode'] ?? '' ) && empty( $pool['categories'] ) ) {
			$where[] = '1 = 0'; // a category selection that lost all its categories is an empty pool, not an open one
		} elseif ( ! empty( $pool['categories'] ) ) {
			$ph    = implode( ',', array_fill( 0, count( $pool['categories'] ), '%s' ) );
			$tt    = $wpdb->prefix . 'mlw_question_terms';
			$sub   = '';
			$cargs = $pool['categories'];
			if ( self::table_exists( $tt ) ) {
				$sub   = " OR q.question_id IN (SELECT t.question_id FROM {$tt} t INNER JOIN {$wpdb->terms} tm ON tm.term_id = t.term_id WHERE t.taxonomy = 'qsm_category' AND tm.name IN ({$ph}))";
				$cargs = array_merge( $cargs, $pool['categories'] );
			}
			$where[] = "(q.category IN ({$ph}){$sub})";
			$args    = array_merge( $args, $cargs );
		}
		// Categories kept OUT of the pool (the general audience category never goes to a team).
		if ( ! empty( $pool['exclude_categories'] ) ) {
			$eph    = implode( ',', array_fill( 0, count( $pool['exclude_categories'] ), '%s' ) );
			$ett    = $wpdb->prefix . 'mlw_question_terms';
			$esub   = '';
			$eargs  = $pool['exclude_categories'];
			if ( self::table_exists( $ett ) ) {
				$esub   = " OR q.question_id IN (SELECT t.question_id FROM {$ett} t INNER JOIN {$wpdb->terms} tm ON tm.term_id = t.term_id WHERE t.taxonomy = 'qsm_category' AND tm.name IN ({$eph}))";
				$eargs = array_merge( $eargs, $pool['exclude_categories'] );
			}
			$where[] = "NOT (q.category IN ({$eph}){$esub})";
			$args    = array_merge( $args, $eargs );
		}
		$exclude = array_unique( array_map( 'absint', array_merge( (array) ( $pool['exclude_ids'] ?? array() ), (array) $extra_exclude ) ) );
		if ( $exclude ) {
			$where[] = 'q.question_id NOT IN (' . implode( ',', $exclude ) . ')';
		}
		if ( '' !== $search ) {
			$where[] = '(q.question_name LIKE %s OR q.question_id = %d)';
			$args[]  = '%' . $wpdb->esc_like( $search ) . '%';
			$args[]  = absint( $search );
		}
		return implode( ' AND ', $where );
	}

	/** @return int[] eligible question IDs. */
	public static function pool_ids( $pool, $extra_exclude = array() ) {
		global $wpdb;
		if ( ! self::is_available() ) {
			return array();
		}
		$mq    = $wpdb->prefix . 'mlw_questions';
		$qz    = $wpdb->prefix . 'mlw_quizzes';
		$args  = array();
		$where = self::where( self::sanitize_pool( $pool ), $extra_exclude, '', $args );
		$sql   = "SELECT q.question_id FROM {$mq} q LEFT JOIN {$qz} z ON z.quiz_id = q.quiz_id WHERE {$where} ORDER BY q.question_id ASC";
		$ids   = $wpdb->get_col( $args ? $wpdb->prepare( $sql, $args ) : $sql ); // phpcs:ignore WordPress.DB.PreparedSQL
		return array_map( 'intval', (array) $ids );
	}

	/**
	 * Paged search for admin pickers.
	 *
	 * @return array { items: summary[], total: int }
	 */
	public static function search( $args = array() ) {
		global $wpdb;
		if ( ! self::is_available() ) {
			return array( 'items' => array(), 'total' => 0 );
		}
		$limit  = max( 1, min( 100, (int) ( $args['limit'] ?? 30 ) ) );
		$offset = max( 0, (int) ( $args['offset'] ?? 0 ) );
		$pool   = self::sanitize_pool( $args['pool'] ?? array() );
		$wargs  = array();
		$where  = self::where( $pool, (array) ( $args['exclude'] ?? array() ), (string) ( $args['s'] ?? '' ), $wargs );
		$mq     = $wpdb->prefix . 'mlw_questions';
		$qz     = $wpdb->prefix . 'mlw_quizzes';
		$base   = "FROM {$mq} q LEFT JOIN {$qz} z ON z.quiz_id = q.quiz_id WHERE {$where}";
		$total  = (int) $wpdb->get_var( $wargs ? $wpdb->prepare( "SELECT COUNT(*) {$base}", $wargs ) : "SELECT COUNT(*) {$base}" ); // phpcs:ignore WordPress.DB.PreparedSQL
		$sql    = "SELECT q.question_id, q.quiz_id, q.question_name, q.question_type, q.question_type_new, q.category, q.question_settings, z.quiz_name {$base} ORDER BY q.question_id DESC LIMIT %d OFFSET %d";
		$rows   = $wpdb->get_results( $wpdb->prepare( $sql, array_merge( $wargs, array( $limit, $offset ) ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL
		$items  = array();
		foreach ( (array) $rows as $r ) {
			$items[] = self::summary( $r );
		}
		return array( 'items' => $items, 'total' => $total );
	}

	private static function row_type( $row ) {
		$t = isset( $row['question_type_new'] ) ? (string) $row['question_type_new'] : '';
		if ( '' === $t && isset( $row['question_type'] ) ) {
			$t = (string) $row['question_type'];
		}
		return $t;
	}

	/** Lightweight summary for lists (no kses/option parsing). */
	public static function summary( $row ) {
		$info     = self::type_info( self::row_type( $row ) );
		$settings = maybe_unserialize( $row['question_settings'] ?? '' );
		$settings = is_array( $settings ) ? $settings : array();
		$text     = trim( wp_strip_all_tags( html_entity_decode( (string) $row['question_name'], ENT_QUOTES ) ) );
		$raw      = html_entity_decode( (string) $row['question_name'], ENT_QUOTES );
		$has_media = ! empty( $settings['featureImageSrc'] ) || ! empty( $settings['featureImageID'] ) || (bool) preg_match( '/<(img|audio|video)\b|\[(audio|video)\b/i', $raw );
		return array(
			'id'        => (int) $row['question_id'],
			'quiz_id'   => (int) $row['quiz_id'],
			'quiz_name' => isset( $row['quiz_name'] ) ? (string) $row['quiz_name'] : '',
			'type'      => self::row_type( $row ),
			'type_label' => $info['label'],
			'supported' => $info['supported'],
			'category'  => (string) ( $row['category'] ?? '' ),
			'title'     => self::excerpt( $text, $has_media ),
			'has_media' => $has_media,
		);
	}

	private static function excerpt( $text, $has_media = false ) {
		$text = preg_replace( '/\s+/', ' ', $text );
		if ( '' === $text ) {
			return $has_media ? __( '[media question]', 'tqc' ) : __( '[untitled question]', 'tqc' );
		}
		return mb_strlen( $text ) > 140 ? mb_substr( $text, 0, 137 ) . '...' : $text;
	}

	/* ------------------------------------------------------------------ */
	/* Single question                                                     */
	/* ------------------------------------------------------------------ */

	/** Raw QSM row (arrays unserialised) or null. Never throws. */
	private static function load_raw( $id ) {
		global $wpdb;
		if ( ! self::is_available() ) {
			return null;
		}
		$id  = (int) $id;
		$row = null;
		try {
			$row = QSM_Questions::load_question( $id );
		} catch ( \Throwable $e ) {
			$row = null;
		}
		if ( empty( $row ) ) {
			return null;
		}
		if ( ! empty( $row['deleted'] ) || ! empty( $row['deleted_question_bank'] ) ) {
			return null;
		}
		return $row;
	}

	public static function question_exists( $id ) {
		return null !== self::load_raw( $id );
	}

	/**
	 * Normalised question, or null if it no longer exists / QSM unavailable.
	 */
	public static function get_question( $id ) {
		$row = self::load_raw( $id );
		return $row ? self::normalize( $row ) : null;
	}

	public static function normalize( $row ) {
		$type     = self::row_type( $row );
		$info     = self::type_info( $type );
		$settings = isset( $row['settings'] ) && is_array( $row['settings'] ) ? $row['settings'] : (array) maybe_unserialize( $row['question_settings'] ?? '' );
		$answers  = isset( $row['answers'] ) && is_array( $row['answers'] ) ? $row['answers'] : (array) maybe_unserialize( $row['answer_array'] ?? '' );
		$kind     = isset( self::SUPPORTED[ $type ] ) ? self::SUPPORTED[ $type ][1] : 'open';
		$multiple = isset( self::SUPPORTED[ $type ] ) ? self::SUPPORTED[ $type ][2] : false;

		$html = self::clean_html( html_entity_decode( (string) ( $row['question_name'] ?? '' ), ENT_QUOTES ) );
		if ( '14' === $type ) {
			$html = str_replace( '%BLANK%', '<span class="tqc-blank">_______</span>', $html );
		}

		$image = '';
		if ( ! empty( $settings['featureImageID'] ) ) {
			$image = (string) wp_get_attachment_url( (int) $settings['featureImageID'] );
		}
		if ( '' === $image && ! empty( $settings['featureImageSrc'] ) ) {
			$image = esc_url_raw( (string) $settings['featureImageSrc'] );
		}

		$answer_editor = isset( $settings['answerEditor'] ) ? (string) $settings['answerEditor'] : 'text';
		$options       = array();
		$correct_idx   = array();
		$accepted      = array();
		foreach ( $answers as $i => $a ) {
			$raw_text = html_entity_decode( (string) ( $a[0] ?? '' ), ENT_QUOTES );
			$is_right = ! empty( $a[2] );
			if ( 'choice' === $kind ) {
				$opt = array( 'html' => '', 'image' => '', 'caption' => '' );
				if ( 'image' === $answer_editor ) {
					$opt['image']   = esc_url_raw( trim( $raw_text ) );
					$opt['caption'] = isset( $a[3] ) ? sanitize_text_field( html_entity_decode( (string) $a[3], ENT_QUOTES ) ) : '';
				} else {
					$opt['html'] = self::clean_html( $raw_text, 'rich' === $answer_editor );
				}
				$options[] = $opt;
				if ( $is_right ) {
					$correct_idx[] = count( $options ) - 1;
				}
			} else {
				if ( '' !== trim( $raw_text ) ) {
					$accepted[] = array( 'text' => wp_strip_all_tags( $raw_text ), 'correct' => $is_right );
				}
			}
		}
		if ( 'open' === $kind && $accepted ) {
			$flagged = array_filter( $accepted, function ( $a ) {
				return $a['correct'];
			} );
			if ( $flagged ) {
				$accepted = array_values( $flagged );
			}
		}

		$media = self::extract_media( $html, $image );
		$text  = trim( wp_strip_all_tags( $html ) );

		return array(
			'id'                 => (int) $row['question_id'],
			'quiz_id'            => (int) ( $row['quiz_id'] ?? 0 ),
			'type'               => $type,
			'type_label'         => $info['label'],
			'supported'          => $info['supported'],
			'unsupported_reason' => $info['reason'],
			'category'           => (string) ( $row['category'] ?? '' ),
			'public'             => array(
				'title'    => self::excerpt( $text, ! empty( $media ) ),
				'heading'  => isset( $settings['question_title'] ) ? sanitize_text_field( (string) $settings['question_title'] ) : '',
				'html'     => $html,
				'image'    => $image,
				'media'    => $media,
				'kind'     => $kind,
				'multiple' => $multiple,
				'options'  => $options,
				'note'     => $multiple ? __( 'Select all that apply', 'tqc' ) : '',
			),
			'host'               => array(
				'accepted'        => $accepted,
				'correct_indexes' => $correct_idx,
				'info'            => self::clean_html( (string) html_entity_decode( (string) ( $row['question_answer_info'] ?? '' ), ENT_QUOTES ) ),
				'hint'            => sanitize_text_field( (string) ( $row['hints'] ?? '' ) ),
			),
			'snapshot_at'        => TQC_Database::now(),
		);
	}

	/**
	 * Sanitise question HTML: allow post-safe markup (img/audio/video included),
	 * render [audio]/[video] shortcodes, drop every other shortcode.
	 */
	public static function clean_html( $html, $allow_markup = true ) {
		$html = (string) $html;
		if ( false !== strpos( $html, '[' ) ) {
			$regex = get_shortcode_regex( array( 'audio', 'video' ) );
			$html  = preg_replace_callback(
				'/' . $regex . '/',
				function ( $m ) {
					$atts = shortcode_parse_atts( $m[3] );
					$atts = is_array( $atts ) ? $atts : array();
					return 'audio' === $m[2] ? wp_audio_shortcode( $atts ) : wp_video_shortcode( $atts );
				},
				$html
			);
			$html  = strip_shortcodes( $html );
		}
		$html = wp_kses_post( $html );
		return trim( $html );
	}

	private static function extract_media( $html, $featured ) {
		$media = array();
		if ( $featured ) {
			$media[] = array( 'kind' => 'image', 'src' => $featured );
		}
		if ( preg_match_all( '/<img\b[^>]*\bsrc=["\']([^"\']+)["\']/i', $html, $m ) ) {
			foreach ( $m[1] as $src ) {
				$media[] = array( 'kind' => 'image', 'src' => esc_url_raw( $src ) );
			}
		}
		if ( preg_match_all( '/<audio\b[^>]*?\bsrc=["\']([^"\']+)["\']|<audio\b[^>]*>.*?<source\b[^>]*\bsrc=["\']([^"\']+)["\']/is', $html, $m ) ) {
			foreach ( $m[0] as $k => $_ ) {
				$media[] = array( 'kind' => 'audio', 'src' => esc_url_raw( $m[1][ $k ] ?: $m[2][ $k ] ) );
			}
		}
		if ( preg_match_all( '/<video\b[^>]*?\bsrc=["\']([^"\']+)["\']|<video\b[^>]*>.*?<source\b[^>]*\bsrc=["\']([^"\']+)["\']/is', $html, $m ) ) {
			foreach ( $m[0] as $k => $_ ) {
				$media[] = array( 'kind' => 'video', 'src' => esc_url_raw( $m[1][ $k ] ?: $m[2][ $k ] ) );
			}
		}
		return $media;
	}

	/**
	 * Strip host-only data. Anything sent to the public display goes through this.
	 */
	public static function public_view( $normalized ) {
		return isset( $normalized['public'] ) ? $normalized['public'] : array();
	}
}
