<?php
/** Shared admin view helpers. */
defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'tqc_status_label' ) ) {
	function tqc_status_label( $s ) {
		$m = array( 'draft' => __( 'Draft', 'tqc' ), 'ready' => __( 'Ready', 'tqc' ), 'active' => __( 'Active', 'tqc' ), 'paused' => __( 'Paused', 'tqc' ), 'completed' => __( 'Completed', 'tqc' ),
			'allocated' => __( 'Allocated', 'tqc' ), 'review' => __( 'In review', 'tqc' ) );
		return isset( $m[ $s ] ) ? $m[ $s ] : $s;
	}
	function tqc_badge( $s ) {
		return '<span class="tqc-badge tqc-b-' . esc_attr( $s ) . '">' . esc_html( tqc_status_label( $s ) ) . '</span>';
	}
	function tqc_local_dt( $utc ) {
		return $utc ? get_date_from_gmt( $utc, 'Y-m-d\TH:i' ) : '';
	}
	function tqc_show_dt( $utc ) {
		return $utc ? get_date_from_gmt( $utc, get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ) : '&mdash;';
	}
	/** Media picker for a logo. */
	function tqc_media_field( $name, $id, $label ) {
		$url = $id ? wp_get_attachment_image_url( $id, 'thumbnail' ) : '';
		?>
		<div class="tqc-media" data-tqc-media>
			<input type="hidden" name="<?php echo esc_attr( $name ); ?>" value="<?php echo (int) $id; ?>">
			<img src="<?php echo esc_url( $url ); ?>" alt="" <?php echo $url ? '' : 'hidden'; ?>>
			<button type="button" class="button" data-pick><?php echo esc_html( $label ); ?></button>
			<button type="button" class="button-link" data-clear <?php echo $id ? '' : 'hidden'; ?>><?php esc_html_e( 'Remove', 'tqc' ); ?></button>
		</div>
		<?php
	}
	/** Scoring inputs. $values may be partial (round override); $defaults shown as placeholders. */
	function tqc_scoring_fields( $values, $defaults = array() ) {
		$fields = array(
			'correct'             => __( 'Correct answer', 'tqc' ),
			'incorrect'           => __( 'Incorrect (negative = penalty)', 'tqc' ),
			'timeout'             => __( 'Timeout', 'tqc' ),
			'speed_bonus_points'  => __( 'Speed bonus points', 'tqc' ),
			'speed_bonus_seconds' => __( 'Bonus if answered within (s)', 'tqc' ),
		);
		echo '<div class="tqc-grid tqc-grid-5">';
		foreach ( $fields as $k => $label ) {
			$v = isset( $values[ $k ] ) ? $values[ $k ] : '';
			printf(
				'<label>%s<input type="number" step="1" name="scoring[%s]" value="%s" placeholder="%s"></label>',
				esc_html( $label ),
				esc_attr( $k ),
				esc_attr( $v ),
				esc_attr( isset( $defaults[ $k ] ) ? $defaults[ $k ] : '' )
			);
		}
		echo '</div>';
	}
	/** The permanent live quiz link, shown at the top of every competition tab. */
	function tqc_live_link_box( $c ) {
		$on  = ! empty( $c['settings']['public_screen'] );
		$url = TQC_Presentation::public_screen_url( $c['id'] );
		echo '<div class="tqc-livelink' . ( $on ? ' is-on' : '' ) . '"><strong>' . esc_html__( 'Live quiz link', 'tqc' ) . '</strong>';
		if ( $on ) {
			echo '<input type="text" readonly id="tqc-live-url" value="' . esc_attr( $url ) . '" onfocus="this.select()">';
			echo '<button type="button" class="button button-primary" data-tqc-copy="#tqc-live-url">' . esc_html__( 'Copy link', 'tqc' ) . '</button> ';
			echo '<a class="button" target="_blank" rel="noopener" href="' . esc_url( $url ) . '">' . esc_html__( 'Open live screen', 'tqc' ) . '</a> ';
			echo TQC_Admin::button_form( 'screen_public', array( 'competition_id' => $c['id'], 'on' => 0, 'tab' => isset( $_GET['tab'] ) ? sanitize_key( $_GET['tab'] ) : 'details' ), __( 'Turn link off', 'tqc' ), 'button button-link-delete', __( 'Turn the live link off? Anyone using it will lose the live screen.', 'tqc' ) ); // phpcs:ignore WordPress.Security.NonceVerification,WordPress.Security.EscapeOutput
			echo '<p class="description">' . esc_html__( 'Anyone who has this link can watch the live screen (read-only). They never see answers before a turn ends, or any host control. Share it with the audience or open it on the projector.', 'tqc' ) . '</p>';
		} else {
			echo '<span class="description">' . esc_html__( 'Create one permanent link anyone can open to watch the live quiz (no token to copy each time).', 'tqc' ) . '</span> ';
			echo TQC_Admin::button_form( 'screen_public', array( 'competition_id' => $c['id'], 'on' => 1, 'tab' => isset( $_GET['tab'] ) ? sanitize_key( $_GET['tab'] ) : 'details' ), __( 'Create live quiz link', 'tqc' ), 'button button-primary' ); // phpcs:ignore WordPress.Security.NonceVerification,WordPress.Security.EscapeOutput
		}
		echo '</div>';
	}

	/**
	 * Question-category restriction. Categories come live from the installed QSM (never hardcoded).
	 * Competition: All / selected. Round ($round = true): also "same as the competition".
	 * $locked shows the setting read-only (a round that has started).
	 */
	function tqc_category_fields( $pool, $round = false ) {
		$cats = TQC_QSM_Adapter::get_categories_with_counts();
		$p    = TQC_QSM_Adapter::sanitize_pool( $pool );
		if ( $round ) {
			$mode = ( 'all' === $p['category_mode'] || 'selected' === $p['category_mode'] ) ? $p['category_mode'] : ( $p['categories'] ? 'selected' : 'inherit' );
		} else {
			$mode = TQC_Round_Manager::category_config( $p )['mode'];
		}
		$opts = array( 'all' => __( 'All categories', 'tqc' ), 'selected' => __( 'Only the categories ticked below (one or several)', 'tqc' ) );
		if ( $round ) {
			$opts = array( 'inherit' => __( 'Same as the competition', 'tqc' ) ) + $opts;
		}
		echo '<div class="tqc-catmode" data-tqc-catmode><strong>' . esc_html__( 'Question categories', 'tqc' ) . '</strong>';
		echo '<p class="description">' . esc_html__( 'Categories are read live from QSM. Questions outside the chosen categories are never drawn.', 'tqc' ) . '</p>';
		foreach ( $opts as $val => $label ) {
			printf( '<label class="tqc-radio"><input type="radio" name="pool[category_mode]" value="%s" %s> %s</label>', esc_attr( $val ), checked( $mode, $val, false ), esc_html( $label ) );
		}
		echo '<div class="tqc-checks" data-tqc-cats>';
		foreach ( $cats as $c ) {
			printf( '<label><input type="checkbox" name="pool[categories][]" value="%s" %s> %s <small>(%d)</small></label>', esc_attr( $c['name'] ), checked( in_array( $c['name'], (array) $p['categories'], true ), true, false ), esc_html( $c['name'] ), (int) $c['count'] );
		}
		if ( ! $cats ) {
			echo '<em>' . esc_html__( 'No question categories found in QSM.', 'tqc' ) . '</em>';
		}
		echo '</div></div>';
	}

	/** Quiz checkboxes + category restriction + manual include/exclude. */
	function tqc_pool_fields( $pool, $with_manual = true, $round = false ) {
		$quizzes = TQC_QSM_Adapter::get_quizzes();
		if ( ! TQC_QSM_Adapter::is_available() ) {
			echo '<p class="description">' . esc_html__( 'QSM is not active; the question pool cannot be configured now.', 'tqc' ) . '</p>';
			return;
		}
		echo '<div class="tqc-pool"><strong>' . esc_html__( 'Quizzes (empty = all)', 'tqc' ) . '</strong><div class="tqc-checks">';
		foreach ( $quizzes as $q ) {
			printf( '<label><input type="checkbox" name="pool[quiz_ids][]" value="%d" %s> %s <small>(%d)</small></label>', (int) $q['id'], checked( in_array( (int) $q['id'], (array) $pool['quiz_ids'], true ), true, false ), esc_html( $q['name'] ), (int) $q['questions'] );
		}
		if ( ! $quizzes ) {
			echo '<em>' . esc_html__( 'No QSM quizzes found.', 'tqc' ) . '</em>';
		}
		echo '</div>';
		tqc_category_fields( $pool, $round );
		if ( $with_manual ) {
			printf(
				'<label>%s<input type="text" name="pool[include_ids]" value="%s" placeholder="12, 15, 18"></label><label>%s<input type="text" name="pool[exclude_ids]" value="%s" placeholder="4, 9"></label>',
				esc_html__( 'Use ONLY these QSM question IDs (optional)', 'tqc' ),
				esc_attr( implode( ', ', (array) $pool['include_ids'] ) ),
				esc_html__( 'Never use these QSM question IDs (optional)', 'tqc' ),
				esc_attr( implode( ', ', (array) $pool['exclude_ids'] ) )
			);
		}
		echo '</div>';
	}
}
