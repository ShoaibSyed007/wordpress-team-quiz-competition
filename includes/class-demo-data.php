<?php
/**
 * One-click demo data: 6 teams, a QSM question bank (48 Islamic-knowledge multiple-choice questions)
 * and a ready-to-run 3-round competition named "pre-launch".
 *
 * Only ADDS data. QSM gets one new quiz; existing quizzes/questions are never modified.
 *
 * @package TQC
 */

defined( 'ABSPATH' ) || exit;

class TQC_Demo_Data {

	const OPT_QUIZ = 'tqc_demo_quiz_id';
	const OPT_COMP = 'tqc_demo_competition_id';

	/** [question, correct, wrong1, wrong2, wrong3, host-only explanation] */
	public static function questions() {
		return array(
			array( 'How many pillars of Islam are there?', '5', '4', '6', '7', 'Shahadah, Salah, Zakat, Sawm and Hajj.' ),
			array( 'In which month do Muslims fast?', 'Ramadan', 'Shawwal', 'Muharram', 'Rajab', 'Fasting in Ramadan is the fourth pillar.' ),
			array( 'In which city was the Prophet Muhammad (peace be upon him) born?', 'Makkah', 'Madinah', 'Taif', 'Jerusalem', '' ),
			array( 'How many surahs (chapters) does the Quran have?', '114', '110', '120', '99', '' ),
			array( 'What is the first surah of the Quran?', 'Al-Fatihah', 'Al-Baqarah', 'Al-Ikhlas', 'An-Nas', '' ),
			array( 'What is the longest surah of the Quran?', 'Al-Baqarah', 'Al-Imran', 'An-Nisa', 'Al-Maidah', '' ),
			array( 'Towards which building do Muslims face when praying?', 'The Kaaba', 'Masjid an-Nabawi', 'Masjid al-Aqsa', 'Mount Arafat', 'The Kaaba in Makkah is the qiblah.' ),
			array( 'How many obligatory daily prayers are there?', '5', '3', '4', '6', 'Fajr, Dhuhr, Asr, Maghrib and Isha.' ),
			array( 'Which angel brought revelation to the Prophets?', 'Jibreel (Gabriel)', 'Mikail (Michael)', 'Israfil', 'Malik', '' ),
			array( 'In which cave did the first revelation come to the Prophet (peace be upon him)?', 'Hira', 'Thawr', 'Uhud', 'Safa', 'Cave Hira on Jabal an-Nur near Makkah.' ),
			array( 'Which prophet was commanded to build the Ark?', 'Nuh (Noah)', 'Ibrahim (Abraham)', 'Musa (Moses)', 'Isa (Jesus)', '' ),
			array( 'Which prophet was swallowed by a great fish?', 'Yunus (Jonah)', 'Ayyub (Job)', 'Yusuf (Joseph)', 'Sulaiman (Solomon)', '' ),
			array( 'Which prophet, with his son Ismail, raised the foundations of the Kaaba?', 'Ibrahim (Abraham)', 'Nuh (Noah)', 'Musa (Moses)', 'Dawud (David)', '' ),
			array( 'Who was the first prophet?', 'Adam', 'Nuh', 'Ibrahim', 'Idris', '' ),
			array( 'Who is the final Messenger of Allah?', 'Muhammad (peace be upon him)', 'Isa (Jesus)', 'Musa (Moses)', 'Ibrahim (Abraham)', 'Khatam an-Nabiyyin, the Seal of the Prophets.' ),
			array( 'Which book was revealed to Prophet Musa (Moses)?', 'The Tawrat (Torah)', 'The Injil', 'The Zabur', 'The Quran', '' ),
			array( 'Which book was revealed to Prophet Dawud (David)?', 'The Zabur (Psalms)', 'The Tawrat', 'The Injil', 'The Quran', '' ),
			array( 'Which book was revealed to Prophet Isa (Jesus)?', 'The Injil (Gospel)', 'The Zabur', 'The Tawrat', 'The Quran', '' ),
			array( 'Who was the first caliph after the Prophet (peace be upon him)?', 'Abu Bakr as-Siddiq', 'Umar ibn al-Khattab', 'Uthman ibn Affan', 'Ali ibn Abi Talib', '' ),
			array( 'Who was the second caliph of Islam?', 'Umar ibn al-Khattab', 'Abu Bakr as-Siddiq', 'Uthman ibn Affan', 'Ali ibn Abi Talib', '' ),
			array( 'What does "Hijrah" refer to?', 'Migration from Makkah to Madinah', 'The pilgrimage to Makkah', 'The night journey', 'The conquest of Makkah', '' ),
			array( 'The Islamic (Hijri) calendar begins from which event?', 'The Hijrah', 'The birth of the Prophet', 'The first revelation', 'The Battle of Badr', '' ),
			array( 'Who was the first wife of the Prophet (peace be upon him)?', 'Khadijah bint Khuwaylid', 'Aisha bint Abi Bakr', 'Hafsa bint Umar', 'Zaynab bint Jahsh', '' ),
			array( "Which mosque was the destination of the Prophet's Night Journey (Isra)?", 'Masjid al-Aqsa', 'Masjid al-Haram', 'Quba Mosque', 'Masjid an-Nabawi', 'From Masjid al-Haram to Masjid al-Aqsa.' ),
			array( 'Which festival comes after the month of Ramadan?', 'Eid al-Fitr', 'Eid al-Adha', 'Ashura', 'Mawlid', '' ),
			array( 'What does Eid al-Adha commemorate?', "Ibrahim's willingness to sacrifice his son", 'The first revelation', 'The Hijrah', 'The Battle of Badr', '' ),
			array( 'What percentage of qualifying savings is paid as annual Zakat?', '2.5%', '1%', '5%', '10%', '' ),
			array( 'What is the pilgrimage to Makkah called?', 'Hajj', 'Umrah only', 'Ziyarah', "Sa'i", 'Hajj is obligatory once for those who are able.' ),
			array( 'Ayat al-Kursi is found in which surah?', 'Al-Baqarah', 'Al-Imran', 'Yasin', 'Al-Kahf', 'Surah Al-Baqarah, verse 255.' ),
			array( 'How many verses does Surah Al-Ikhlas have?', '4', '3', '5', '6', '' ),
			array( 'What is the name of the sacred well near the Kaaba?', 'Zamzam', 'Kawthar', 'Salsabil', 'Rumah', '' ),
			array( 'On which plain do pilgrims stand on the Day of Arafah?', 'Arafat', 'Mina', 'Muzdalifah', 'Safa', '' ),
			array( 'Which was the first mosque built in Islam?', 'Quba Mosque', 'Masjid al-Aqsa', 'Masjid al-Qiblatayn', 'Masjid al-Jinn', "Built on the Prophet's arrival at Madinah." ),
			array( 'In which Hijri year was the Battle of Badr fought?', '2 AH', '1 AH', '3 AH', '5 AH', '' ),
			array( 'Who cared for the Prophet (peace be upon him) after the death of his mother, before his uncle Abu Talib?', 'Abdul Muttalib', 'Abu Lahab', 'Hamza', 'Abbas', '' ),
			array( 'Who was the first muezzin (caller to prayer) of Islam?', 'Bilal ibn Rabah', 'Salman al-Farisi', 'Abu Hurairah', 'Zaid ibn Thabit', '' ),
			array( 'Which of these is one of the four sacred months?', 'Rajab', 'Ramadan', 'Shaban', 'Shawwal', 'Muharram, Rajab, Dhul-Qadah and Dhul-Hijjah.' ),
			array( 'In which language was the Quran revealed?', 'Arabic', 'Hebrew', 'Aramaic', 'Persian', '' ),
			array( 'Roughly how many prophets are mentioned by name in the Quran?', '25', '12', '40', '124', '' ),
			array( 'Which surah is named after an insect, the ant?', 'An-Naml', 'Al-Fil', 'Al-Ankabut', 'An-Nahl', 'An-Naml means "the Ant".' ),
			array( 'Which prophet was given the ability to understand the speech of birds and ants?', 'Sulaiman (Solomon)', 'Dawud (David)', 'Yusuf (Joseph)', 'Yaqub (Jacob)', '' ),
			array( 'Which companion was known as "the Sword of Allah"?', 'Khalid ibn al-Walid', 'Hamza ibn Abdul Muttalib', 'Saad ibn Abi Waqqas', 'Amr ibn al-As', '' ),
			array( 'Which prophet was thrown into a well by his brothers?', 'Yusuf (Joseph)', 'Yunus (Jonah)', 'Yaqub (Jacob)', 'Ismail (Ishmael)', '' ),
			array( 'Who was the mother of Prophet Isa (Jesus)?', 'Maryam (Mary)', 'Hajar (Hagar)', 'Asiyah', 'Sarah', 'Surah Maryam is named after her.' ),
			array( 'What is the "Night of Power", better than a thousand months, called?', 'Laylat al-Qadr', 'Laylat al-Mawlid', "Laylat al-Bara'ah", 'Laylat al-Isra', '' ),
			array( 'What is the declaration of faith in Islam called?', 'Shahadah', 'Takbir', 'Tasbih', 'Talbiyah', '' ),
			array( 'What is the ritual washing before prayer called?', 'Wudu', 'Ghusl', 'Tayammum', 'Adhan', '' ),
			array( 'Which congregational prayer is held on Fridays?', 'Jumuah', 'Tarawih', 'Eid prayer', 'Janazah', '' ),
		);
	}

	/**
	 * @return array|WP_Error { competition_id, quiz_id, questions, teams_created }
	 */
	public static function load() {
		global $wpdb, $mlwQuizMasterNext;

		if ( ! TQC_QSM_Adapter::is_available() || ! class_exists( 'QSM_Questions' ) || empty( $mlwQuizMasterNext ) ) {
			return new WP_Error( 'tqc_no_qsm', __( 'Quiz And Survey Master must be active to load demo data.', 'tqc' ) );
		}
		$existing = (int) get_option( self::OPT_COMP, 0 );
		if ( $existing && TQC_Competition_Manager::get( $existing ) ) {
			return new WP_Error( 'tqc_demo_exists', __( 'Demo data is already loaded (competition "pre-launch" exists).', 'tqc' ) );
		}

		// 1. Question bank: reuse a previously created demo quiz if it still has its questions.
		$quiz_id = (int) get_option( self::OPT_QUIZ, 0 );
		$have    = $quiz_id ? (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}mlw_questions WHERE quiz_id = %d AND deleted = 0", $quiz_id ) ) : 0; // phpcs:ignore WordPress.DB.PreparedSQL
		$created = 0;
		if ( $have < 40 ) {
			$mlwQuizMasterNext->quizCreator->create_quiz( 'Pre-launch Islamic Knowledge Bank', 0 );
			// insert_id is unreliable here (QSM inserts its quiz post afterwards), so look the new quiz up by name.
			$quiz_id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT MAX(quiz_id) FROM {$wpdb->prefix}mlw_quizzes WHERE quiz_name = %s", 'Pre-launch Islamic Knowledge Bank' ) ); // phpcs:ignore WordPress.DB.PreparedSQL
			if ( ! $quiz_id ) {
				return new WP_Error( 'tqc_demo_quiz', __( 'Could not create the demo quiz in QSM.', 'tqc' ) );
			}
			foreach ( self::questions() as $i => $q ) {
				$opts = array( $q[2], $q[3], $q[4] );
				$pos  = $i % 4;
				array_splice( $opts, $pos, 0, array( $q[1] ) );
				$answers = array();
				foreach ( $opts as $k => $o ) {
					$answers[] = ( $k === $pos ) ? array( $o, 1, 1 ) : array( $o, 0, 0 );
				}
				$id = QSM_Questions::create_question(
					array( 'quiz_id' => $quiz_id, 'type' => '0', 'name' => $q[0], 'answer_info' => $q[5], 'hint' => '', 'category' => 'Islamic Knowledge' ),
					$answers,
					array( 'required' => 1 )
				);
				if ( $id ) {
					$created++;
				}
			}
			update_option( self::OPT_QUIZ, $quiz_id, false );
		}

		// 2. Teams (reuse by name).
		$team_ids = array();
		$new      = 0;
		foreach ( array( 'Team A', 'Team B', 'Team C', 'Team D', 'Team E', 'Team F' ) as $name ) {
			$tid = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . TQC_Database::table( 'teams' ) . ' WHERE name = %s', $name ) ); // phpcs:ignore WordPress.DB.PreparedSQL
			if ( ! $tid ) {
				$tid = TQC_Team_Manager::create( array( 'name' => $name, 'color' => '#16a34a' ) );
				if ( is_wp_error( $tid ) ) {
					return $tid;
				}
				$new++;
			}
			$team_ids[] = (int) $tid;
		}

		// 3. Competition, 3 rounds x 3 questions per team.
		$cid = TQC_Competition_Manager::create( array(
			'title'       => 'pre-launch',
			'description' => 'Demo competition: 6 teams, 3 rounds (6 -> 4 -> 2 teams), Islamic knowledge questions.',
			'num_rounds'  => 3,
			'team_ids'    => $team_ids,
			'settings'    => array( 'time_limit' => 30 ),
			'pool'        => array( 'quiz_ids' => array( $quiz_id ) ),
		) );
		if ( is_wp_error( $cid ) ) {
			return $cid;
		}
		$advance = array( 4, 2, 0 );
		foreach ( TQC_Round_Manager::all( $cid ) as $i => $r ) {
			TQC_Round_Manager::update( $r['id'], array( 'questions_per_team' => 3, 'time_limit' => 30, 'qual_mode' => 'top_n', 'qual_n' => $advance[ $i ] ?? 0 ) );
		}
		$rounds = TQC_Round_Manager::all( $cid );
		if ( $rounds ) {
			TQC_Question_Allocator::allocate( $rounds[0]['id'] );
		}
		update_option( self::OPT_COMP, (int) $cid, false );

		return array( 'competition_id' => (int) $cid, 'quiz_id' => $quiz_id, 'questions' => $created ? $created : $have, 'teams_created' => $new );
	}
}
