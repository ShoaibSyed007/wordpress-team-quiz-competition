<?php
/**
 * Presentation (projector) screen: read-only. Available as
 *  - a standalone page  /?tqc_screen=ID&tqc_token=TOKEN   (no theme, no Elementor)
 *  - the [tqc_presentation id="ID" token="TOKEN"] shortcode.
 * It only ever calls GET /display/{id}/state, which is whitelisted server side.
 *
 * @package TQC
 */

defined( 'ABSPATH' ) || exit;

class TQC_Presentation {

	public static function init_screen_route() {
		add_action( 'template_redirect', array( __CLASS__, 'maybe_render_screen' ), 1 );
	}

	/** The permanent live link (works only while the competition's public live link is switched on). */
	public static function public_screen_url( $competition_id ) {
		return add_query_arg( array( 'tqc_screen' => (int) $competition_id ), home_url( '/' ) );
	}

	public static function screen_url( $competition_id, $token ) {
		return add_query_arg( array( 'tqc_screen' => (int) $competition_id, 'tqc_token' => $token ), home_url( '/' ) );
	}

	/** Strings used by display.js (translatable). */
	public static function i18n() {
		return array(
			'paused' => __( 'Paused', 'tqc' ), 'start' => __( 'Click to start the show', 'tqc' ), 'start_hint' => __( 'Enables sound and full-screen controls', 'tqc' ),
			'correct_answer' => __( 'The correct answer', 'tqc' ), 'sound' => __( 'Sound', 'tqc' ), 'sound_on' => __( 'Sound on', 'tqc' ), 'sound_off' => __( 'Sound off', 'tqc' ),
			'fullscreen' => __( 'Full screen', 'tqc' ), 'exit_fs' => __( 'Exit full screen', 'tqc' ), 'round' => __( 'Round', 'tqc' ),
			'now_playing' => __( 'Now playing', 'tqc' ), 'question' => __( 'Question', 'tqc' ), 'turn' => __( 'Turn', 'tqc' ),
			'get_ready' => __( 'Get ready...', 'tqc' ), 'team' => __( 'Team', 'tqc' ), 'score' => __( 'Score', 'tqc' ), 'result' => __( 'Result', 'tqc' ),
			'qualified' => __( 'Qualified', 'tqc' ), 'eliminated' => __( 'Eliminated', 'tqc' ), 'pending' => __( 'Awaiting host', 'tqc' ),
			'round_results' => __( 'Round results', 'tqc' ), 'qualification' => __( 'Qualification', 'tqc' ), 'results' => __( 'Results', 'tqc' ),
			'awaiting' => __( 'Awaiting host confirmation', 'tqc' ), 'next_soon' => __( 'The next round will begin shortly.', 'tqc' ),
			'final' => __( 'Final leaderboard', 'tqc' ), 'pts' => __( 'pts', 'tqc' ), 'waiting' => __( 'The competition will begin shortly', 'tqc' ),
			'welcome' => __( 'Welcome!', 'tqc' ), 'scoreboard' => __( 'Scoreboard', 'tqc' ), 'correct' => __( 'Correct!', 'tqc' ),
			'incorrect' => __( 'Incorrect', 'tqc' ), 'timeup' => __( "Time's up!", 'tqc' ),
			'offline' => __( 'Connection lost - reconnecting...', 'tqc' ), 'badtoken' => __( 'This display link is invalid, expired or has been revoked.', 'tqc' ),
			'notfound' => __( 'Competition not found.', 'tqc' ),
			// v1.1
			'disqualified' => __( 'Disqualified', 'tqc' ),
			'disqualified_teams' => __( 'Disqualified teams', 'tqc' ),
			'ended' => __( 'completed', 'tqc' ),
			'official_results' => __( 'Official results', 'tqc' ),
			'qualified_teams' => __( 'Qualified teams', 'tqc' ),
			'reserve' => __( 'Reserve', 'tqc' ),
			'reserve_mode' => __( 'Reserve Quiz', 'tqc' ),
			'reserve_results' => __( 'Reserve Quiz results', 'tqc' ),
			'reserve_teams' => __( 'Reserve teams — tie-breaker to follow', 'tqc' ),
			'reserve_teams_short' => __( 'Reserve teams', 'tqc' ),
			'results_soon' => __( 'The results will be announced shortly.', 'tqc' ),
			'st_ended' => __( 'Round ended', 'tqc' ),
			'st_final' => __( 'Final results', 'tqc' ),
			'st_live' => __( 'Live', 'tqc' ),
			'st_results' => __( 'Results announced', 'tqc' ),
			'st_waiting' => __( 'Waiting', 'tqc' ),
			'teams' => __( 'Participating Teams', 'tqc' ),
			'total_teams' => __( 'Total Teams', 'tqc' ),
			'general_audience' => __( 'General Audience', 'tqc' ),
			'general_for' => __( 'Question for everyone', 'tqc' ),
			'general_note' => __( 'No points', 'tqc' ),
		);
	}

	/** Left / right header logos (empty string when not set). */
	public static function side_logo_url( $side ) {
		$id  = (int) get_option( 'left' === $side ? 'tqc_logo_left_id' : 'tqc_logo_right_id', 0 );
		$url = $id ? wp_get_attachment_image_url( $id, 'full' ) : '';
		return (string) apply_filters( 'tqc_side_logo_url', $url ? esc_url_raw( $url ) : '', $side );
	}

	/**
	 * Logo shown at the top of the presentation screen: the Settings override if set, else the bundled logo.
	 * Filter `tqc_brand_logo_url` can change or empty it. Returns '' when hidden.
	 */
	public static function brand_logo_url() {
		if ( get_option( 'tqc_brand_logo_hide' ) ) {
			return '';
		}
		$id  = (int) get_option( 'tqc_brand_logo_id', 0 );
		$url = $id ? wp_get_attachment_image_url( $id, 'full' ) : '';
		if ( ! $url ) {
			$url = TQC_URL . 'assets/img/logo.png';
		}
		return (string) apply_filters( 'tqc_brand_logo_url', esc_url_raw( $url ) );
	}

	private static function config( $competition_id, $token ) {
		$cfg = array(
			'brandLogo'     => self::brand_logo_url(),
			'brandHidden'   => (bool) get_option( 'tqc_brand_logo_hide' ),
			'logoLeft'      => self::side_logo_url( 'left' ),
			'logoRight'     => self::side_logo_url( 'right' ),
			'brandAlt'      => get_bloginfo( 'name' ),
			'root'          => esc_url_raw( rest_url( TQC_REST_API::NS ) ),
			'competitionId' => (int) $competition_id,
			'token'         => (string) $token,
			// Seconds between one answer option appearing and the next, so everyone can read them.
			'optionDelay'   => TQC_Timer::option_delay(),
			'optionFirst'   => TQC_Timer::OPTION_FIRST_S,
			'i18n'          => self::i18n(),
		);
		if ( is_user_logged_in() && TQC_Security::can_host() ) {
			$cfg['nonce']      = wp_create_nonce( 'wp_rest' );
			$cfg['refreshUrl'] = admin_url( 'admin-ajax.php?action=rest-nonce' );
		}
		return $cfg;
	}

	private static function json_for_script( $data ) {
		return wp_json_encode( $data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT );
	}

	public static function register_assets() {
		$v = function ( $rel ) {
			return TQC_VERSION . '-' . ( file_exists( TQC_PATH . $rel ) ? filemtime( TQC_PATH . $rel ) : '0' );
		};
		wp_register_style( 'tqc-frontend', TQC_URL . 'assets/css/tqc-frontend.css', array(), $v( 'assets/css/tqc-frontend.css' ) );
		wp_register_script( 'tqc-common', TQC_URL . 'assets/js/tqc-common.js', array(), $v( 'assets/js/tqc-common.js' ), true );
		wp_register_script( 'tqc-display', TQC_URL . 'assets/js/tqc-display.js', array( 'tqc-common' ), $v( 'assets/js/tqc-display.js' ), true );
		wp_register_script( 'tqc-host', TQC_URL . 'assets/js/tqc-host.js', array( 'tqc-common' ), $v( 'assets/js/tqc-host.js' ), true );
		wp_register_script( 'tqc-widgets', TQC_URL . 'assets/js/tqc-widgets.js', array( 'tqc-common' ), $v( 'assets/js/tqc-widgets.js' ), true );
	}

	/** Token precedence: shortcode attribute, then ?tqc_token. */
	public static function resolve_token( $attr_token = '' ) {
		$token = $attr_token ? $attr_token : ( isset( $_GET['tqc_token'] ) ? wp_unslash( $_GET['tqc_token'] ) : '' ); // phpcs:ignore WordPress.Security.NonceVerification
		return substr( preg_replace( '/[^A-Za-z0-9]/', '', (string) $token ), 0, 80 );
	}

	/** May the current visitor see the display of this competition? */
	public static function can_view( $competition_id, $token ) {
		if ( TQC_Security::can_host() || TQC_Security::can_manage() ) {
			return true;
		}
		if ( ! TQC_Security::rate_limit( 'bad_' . TQC_Security::client_ip(), 30, 60, true ) ) {
			return false;
		}
		if ( $token && TQC_Security::verify_token( $competition_id, $token ) ) {
			return true;
		}
		if ( TQC_Security::public_screen_enabled( $competition_id ) ) {
			return true;
		}
		TQC_Security::rate_limit( 'bad_' . TQC_Security::client_ip(), 30, 60 );
		return false;
	}

	/** Standalone page without theme. */
	public static function maybe_render_screen() {
		if ( ! isset( $_GET['tqc_screen'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		$cid   = absint( wp_unslash( $_GET['tqc_screen'] ) ); // phpcs:ignore WordPress.Security.NonceVerification
		$token = self::resolve_token();
		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow' );
		header( 'Referrer-Policy: no-referrer' );
		header( 'Content-Type: text/html; charset=utf-8' );
		$c = TQC_Competition_Manager::get( $cid );
		if ( ! $c || ! self::can_view( $cid, $token ) ) {
			status_header( 403 );
			echo '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex"><title>' . esc_html__( 'Display unavailable', 'tqc' ) . '</title></head><body style="font-family:system-ui;background:#0b1220;color:#fff;display:flex;min-height:100vh;align-items:center;justify-content:center;text-align:center"><p>' . esc_html__( 'This display link is invalid, expired or has been revoked.', 'tqc' ) . '</p></body></html>';
			exit;
		}
		self::register_assets();
		$ver = function ( $h ) {
			global $wp_scripts, $wp_styles;
			return ( isset( $wp_scripts->registered[ $h ] ) ? $wp_scripts->registered[ $h ]->ver : ( isset( $wp_styles->registered[ $h ] ) ? $wp_styles->registered[ $h ]->ver : TQC_VERSION ) );
		};
		?>
<!doctype html>
<html lang="<?php echo esc_attr( get_bloginfo( 'language' ) ); ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<meta name="referrer" content="no-referrer">
<title><?php echo esc_html( $c['title'] ); ?></title>
<link rel="stylesheet" href="<?php echo esc_url( TQC_URL . 'assets/css/tqc-frontend.css?ver=' . $ver( 'tqc-frontend' ) ); ?>">
</head>
<body class="tqc-screen">
<div id="tqc-display-root" data-tqc-display></div>
<script type="application/json" id="tqc-display-config"><?php echo self::json_for_script( self::config( $cid, $token ) ); // phpcs:ignore WordPress.Security.EscapeOutput ?></script>
<script src="<?php echo esc_url( TQC_URL . 'assets/js/tqc-common.js?ver=' . $ver( 'tqc-common' ) ); ?>"></script>
<script src="<?php echo esc_url( TQC_URL . 'assets/js/tqc-display.js?ver=' . $ver( 'tqc-display' ) ); ?>"></script>
</body>
</html>
		<?php
		exit;
	}

	/** [tqc_presentation id="123" token="..."] */
	public static function shortcode( $atts ) {
		$atts = shortcode_atts( array( 'id' => 0, 'token' => '' ), $atts, 'tqc_presentation' );
		$cid  = absint( $atts['id'] );
		$c    = $cid ? TQC_Competition_Manager::get( $cid ) : null;
		if ( ! $c ) {
			return '<div class="tqc-widget"><p class="tqc-notice">' . esc_html__( 'Presentation: competition not found.', 'tqc' ) . '</p></div>';
		}
		$token = self::resolve_token( $atts['token'] );
		if ( ! self::can_view( $cid, $token ) ) {
			return '<div class="tqc-widget"><p class="tqc-notice">' . esc_html__( 'This presentation requires a valid display link.', 'tqc' ) . '</p></div>';
		}
		self::register_assets();
		wp_enqueue_style( 'tqc-frontend' );
		wp_enqueue_script( 'tqc-display' );
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		return '<div id="tqc-display-root" data-tqc-display></div><script type="application/json" id="tqc-display-config">' . self::json_for_script( self::config( $cid, $token ) ) . '</script>';
	}
}
