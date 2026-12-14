<?php
/**
 * REST-API onder npo-top2000/v1, gelijk aan de routes van de Home Assistant-add-on.
 *
 * @package NPO_Top2000
 */

defined( 'ABSPATH' ) || exit;

class NPO_Top2000_REST {

	public static function init(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	public static function routes(): void {
		$ns = 'npo-top2000/v1';

		register_rest_route( $ns, '/state', array(
			'methods'             => 'GET',
			'callback'            => array( __CLASS__, 'state' ),
			'permission_callback' => '__return_true',
		) );

		register_rest_route( $ns, '/day-planning', array(
			'methods'             => 'GET',
			'callback'            => array( __CLASS__, 'day_planning' ),
			'permission_callback' => '__return_true',
		) );

		register_rest_route( $ns, '/timeline', array(
			'methods'             => 'GET',
			'callback'            => array( __CLASS__, 'timeline' ),
			'permission_callback' => '__return_true',
		) );

		register_rest_route( $ns, '/ranking', array(
			'methods'             => 'GET',
			'callback'            => array( __CLASS__, 'ranking' ),
			'permission_callback' => '__return_true',
		) );

		register_rest_route( $ns, '/search', array(
			'methods'             => 'GET',
			'callback'            => array( __CLASS__, 'search' ),
			'permission_callback' => '__return_true',
		) );

		register_rest_route( $ns, '/track/(?P<position>\d+)', array(
			'methods'             => 'GET',
			'callback'            => array( __CLASS__, 'track' ),
			'permission_callback' => '__return_true',
		) );

		register_rest_route( $ns, '/insights', array(
			'methods'             => 'GET',
			'callback'            => array( __CLASS__, 'insights' ),
			'permission_callback' => '__return_true',
		) );

		register_rest_route( $ns, '/artist', array(
			'methods'             => 'GET',
			'callback'            => array( __CLASS__, 'artist' ),
			'permission_callback' => '__return_true',
		) );

		register_rest_route( $ns, '/cover', array(
			'methods'             => 'GET',
			'callback'            => array( __CLASS__, 'cover' ),
			'permission_callback' => '__return_true',
		) );

		register_rest_route( $ns, '/votes', array(
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'votes_get' ),
				'permission_callback' => '__return_true',
			),
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'votes_post' ),
				'permission_callback' => array( __CLASS__, 'ingelogd' ),
			),
		) );

		register_rest_route( $ns, '/favorites', array(
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'favorites_get' ),
				'permission_callback' => '__return_true',
			),
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'favorites_post' ),
				'permission_callback' => array( __CLASS__, 'ingelogd' ),
			),
		) );

		register_rest_route( $ns, '/test', array(
			'methods'             => 'POST',
			'callback'            => array( __CLASS__, 'test_toggle' ),
			'permission_callback' => array( __CLASS__, 'mag_beheren' ),
		) );
	}

	public static function ingelogd(): bool {
		return is_user_logged_in();
	}

	public static function mag_beheren(): bool {
		return current_user_can( 'manage_options' );
	}

	/* ------------------------------------------------------------------
	 * Status
	 * --------------------------------------------------------------- */

	public static function state( WP_REST_Request $req ): WP_REST_Response {
		$edition = NPO_Top2000_Engine::year();
		$phase   = NPO_Top2000_Engine::phase();
		$test    = NPO_Top2000_Engine::test_active();

		$throttle = (int) get_transient( 'npo_top2000_adv_throttle' );
		if ( 'live' === $phase && time() - $throttle > 15 ) {
			set_transient( 'npo_top2000_adv_throttle', time(), 30 );
			$client = new NPO_Top2000_Client();
			$client->record_played();
		}

		$now = NPO_Top2000_Engine::live_now();
		NPO_Top2000_Engine::advance_live( $test ? self::test_payload() : $now );

		$client = new NPO_Top2000_Client();
		$program = $client->program();
		$next    = $client->next_program();

		$start = NPO_Top2000_Engine::start();
		$end   = NPO_Top2000_Engine::end();
		$nowdt = new DateTimeImmutable( 'now', NPO_Top2000_Engine::tz() );

		$ontdek       = 'countdown' === $phase;
		$reveal_start = null;
		$reveal_eind  = null;
		if ( $ontdek ) {
			$reveal_start = new DateTimeImmutable( $edition . '-12-14 12:30:00', NPO_Top2000_Engine::tz() );
			$reveal_eind  = new DateTimeImmutable( $edition . '-12-14 13:00:00', NPO_Top2000_Engine::tz() );
		}

		$recent_count = max( 1, min( 50, (int) ( $req->get_param( 'recent' ) ?: npo_top2000_option( 'recent' ) ) ) );
		$next_count   = max( 1, min( 50, (int) ( $req->get_param( 'next' ) ?: npo_top2000_option( 'next' ) ) ) );

		$now['next_tracks'] = array_slice( $now['next_tracks_extended'], 0, $next_count );

		$live = NPO_Top2000_Engine::live_state();
		$recent_tracks = 'finished' === $phase ? array() : NPO_Top2000_Engine::completed_tracks( $recent_count );
		if ( 'countdown' === $phase && ! $test ) {
			$recent_tracks = array();
		}

		$test_payload = null;
		if ( $test ) {
			$test_payload = self::test_payload();
		}

		$ticker = null;
		if ( $test && is_array( $test_payload ) && ! empty( $test_payload['matched'] ) && is_int( $test_payload['position'] ?? null ) ) {
			$ticker = self::ticker_data( $edition, $test_payload );
		} elseif ( 'live' === $phase ) {
			if ( ! empty( $now['matched'] ) && is_int( $now['position'] ?? null ) ) {
				$ticker = self::ticker_data( $edition, $now );
			} elseif ( is_array( $live['current'] ) && (int) ( $live['current']['year'] ?? 0 ) === $edition ) {
				$ticker = self::ticker_data( $edition, $live['current'] );
			}
		}

		$total   = count( NPO_Top2000_Engine::row_map( $edition ) );
		$actief  = ( 'live' === $phase || $test ) && is_int( $now['position'] ?? null ) ? (int) $now['position'] : null;
		$played  = ( null !== $actief && $total > 0 ) ? max( 0, $total - $actief ) : 0;

		$data = array(
			'year'      => $edition,
			'phase'     => $phase,
			'total'     => $total,
			'official'  => 2000 === $total,
			'now_ts'    => gmdate( 'c' ),
			'lifecycle' => array(
				'start'     => $start->format( DATE_ATOM ),
				'start_ts'  => $start->getTimestamp(),
				'end'       => $end->format( DATE_ATOM ),
				'end_ts'    => $end->getTimestamp(),
				'server'    => $nowdt->format( DATE_ATOM ),
				'server_ts' => $nowdt->getTimestamp(),
			),
			'reveal'    => array(
				'active' => $ontdek && $nowdt >= $reveal_start,
				'start'  => $reveal_start ? $reveal_start->format( DATE_ATOM ) : null,
				'end'    => $reveal_eind ? $reveal_eind->format( DATE_ATOM ) : null,
			),
			'now'       => $now,
			'program'   => is_array( $program ) ? $program : null,
			'next_program' => is_array( $next ) ? $next : null,
			'recent_tracks' => $recent_tracks,
			'ticker'    => $ticker,
			'timeline'  => array(
				'count'     => is_array( $live['current'] ) ? count( $live['timeline'] ) : 0,
				'current'   => $live['current'],
				'live_year' => is_array( $live['current'] ) ? (int) $live['current']['year'] : null,
			),
			'progress'  => array(
				'active'    => null !== $actief,
				'position'  => $actief,
				'played'    => $played,
				'remaining' => $total - $played,
				'total'     => $total,
				'percent'   => $total ? round( $played / $total * 100, 1 ) : 0,
			),
			'test'      => array(
				'active'    => $test,
				'available' => 'live' !== $phase,
				'payload'   => $test_payload,
			),
			'counts'    => array(
				'next'   => $next_count,
				'recent' => $recent_count,
			),
			'can_edit'  => self::mag_beheren(),
			'logged_in' => self::ingelogd(),
			'server'    => array(
				'stream'       => $now['connected'],
				'program'      => is_array( $program ),
				'last_contact' => (int) get_option( 'npo_top2000_last_contact', 0 ),
				'match'        => $now['matched'] ? (int) round( (float) ( $now['match_confidence'] ?? 0 ) ) : 0,
			),
		);

		return new WP_REST_Response( $data, 200 );
	}

	/**
	 * Tickergegevens: het huidige nummer en de volgende vijf noteringen.
	 *
	 * @param array<string, mixed> $current
	 * @return array<string, mixed>
	 */
	private static function ticker_data( int $edition, array $current ): array {
		$pos = (int) ( $current['position'] ?? 0 );
		if ( $pos < 1 ) {
			return array();
		}

		$map  = NPO_Top2000_Engine::row_map( $edition );
		$next = array();
		for ( $rank = $pos - 1; $rank > max( 0, $pos - 6 ); $rank-- ) {
			if ( ! isset( $map[ $rank - 1 ] ) ) {
				continue;
			}
			$r      = $map[ $rank - 1 ];
			$next[] = array(
				'position' => (int) $r['position'],
				'artist'   => (string) $r['artist'],
				'title'    => (string) $r['title'],
			);
		}

		return array(
			'position'      => $pos,
			'artist'        => (string) ( $current['artist'] ?? '' ),
			'title'         => (string) ( $current['title'] ?? '' ),
			'next'          => $next,
			'next_position' => $next[0]['position'] ?? null,
			'next_artist'   => $next[0]['artist'] ?? null,
			'next_title'    => $next[0]['title'] ?? null,
		);
	}

	/**
	 * De vaste testwaarden van de testmodus.
	 *
	 * @return array<string, mixed>
	 */
	private static function test_payload(): array {
		$edition = NPO_Top2000_Engine::year();
		$artist  = 'Billy Joel';
		$title   = "We Didn't Start the Fire";
		$found   = NPO_Top2000_Engine::find_track( $edition, $artist, $title );
		$rij     = $found[0];

		$payload = array(
			'connected'           => true,
			'playing_music'       => true,
			'metadata_status'     => 'music',
			'broadcast_type'      => 'music',
			'artist'              => $rij ? $rij['artist'] : $artist,
			'title'               => $rij ? $rij['title'] : $title,
			'image'               => '',
			'start'               => null,
			'stop'                => null,
			'start_time'          => '',
			'progress'            => 0,
			'matched'             => (bool) $rij,
			'position'            => $rij ? (int) $rij['position'] : null,
			'historical_position' => null,
			'list_year'           => $edition,
			'total'               => 2000,
			'ranking_active'      => (bool) $rij,
			'next_position'       => null,
			'next_artist'         => null,
			'next_title'          => null,
			'next_tracks'         => array(),
			'next_tracks_extended' => array(),
		);

		if ( $rij ) {
			$map  = NPO_Top2000_Engine::row_map( $edition );
			$next = array();
			$pos  = (int) $rij['position'];
			for ( $rank = $pos - 1; $rank > max( 0, $pos - 51 ); $rank-- ) {
				if ( ! isset( $map[ $rank - 1 ] ) ) {
					continue;
				}
				$r = $map[ $rank - 1 ];
				$row = array( 'position' => (int) $r['position'], 'artist' => $r['artist'], 'title' => $r['title'] );
				if ( $pos - $rank <= 5 ) {
					$row += NPO_Top2000_Engine::history_for( $edition, $r['artist'], $r['title'] );
				}
				$next[] = $row;
			}
			$payload['next_tracks_extended'] = $next;
			$payload['next_tracks']          = array_slice( $next, 0, 5 );
			$payload['next_position']        = $next[0]['position'] ?? null;
			$payload['next_artist']          = $next[0]['artist'] ?? null;
			$payload['next_title']           = $next[0]['title'] ?? null;
			$payload += NPO_Top2000_Engine::history_for( $edition, $rij['artist'], $rij['title'] );
		}

		return $payload;
	}

	/* ------------------------------------------------------------------
	 * Planning, tijdlijn, ranglijst
	 * --------------------------------------------------------------- */

	public static function day_planning( WP_REST_Request $req ): WP_REST_Response {
		$day    = $req->get_param( 'day' );
		$offset = (int) $req->get_param( 'offset' );
		$ls     = NPO_Top2000_Engine::live_state();
		$key    = 'npo_t2000_dp_' . md5( (string) $day . '|' . $offset . '|' . (int) ( $ls['current']['position'] ?? 0 ) );
		$cache  = get_transient( $key );
		if ( ! is_array( $cache ) ) {
			$cache = NPO_Top2000_Engine::day_planning( null === $day ? null : (int) $day, $offset );
			set_transient( $key, $cache, MINUTE_IN_SECONDS );
		}

		return new WP_REST_Response( $cache, 200 );
	}

	public static function timeline( WP_REST_Request $req ): WP_REST_Response {
		$offset = max( 0, (int) $req->get_param( 'offset' ) );
		$state  = NPO_Top2000_Engine::live_state();
		$year   = (int) ( $state['current']['year'] ?? NPO_Top2000_Engine::year() );
		$items  = array();

		foreach ( (array) $state['timeline'] as $t ) {
			if ( (int) ( $t['year'] ?? 0 ) !== $year ) {
				continue;
			}
			$items[] = $t;
		}

		return new WP_REST_Response(
			array(
				'year'      => $year,
				'count'     => count( $items ),
				'offset'    => $offset,
				'page_size' => 25,
				'tracks'    => array_slice( $items, $offset, 25 ),
				'current'   => $state['current'],
			),
			200
		);
	}

	public static function ranking( WP_REST_Request $req ): WP_REST_Response {
		$query  = (string) $req->get_param( 'q' );
		$offset = (int) $req->get_param( 'offset' );

		$key   = 'npo_t2000_rank_' . md5( $query . '|' . $offset );
		$cache = get_transient( $key );
		if ( ! is_array( $cache ) ) {
			$cache = NPO_Top2000_Engine::ranking_search( $query, $offset );
			set_transient( $key, $cache, 5 * MINUTE_IN_SECONDS );
		}

		return new WP_REST_Response( $cache, 200 );
	}

	/**
	 * Oude zoekroute, blijft voor bestaande knoppen.
	 */
	public static function search( WP_REST_Request $req ): WP_REST_Response {
		return self::ranking( $req );
	}

	public static function track( WP_REST_Request $req ): WP_REST_Response {
		$position = (int) $req['position'];
		$edition  = (int) $req->get_param( 'edition' );
		if ( $edition <= 0 ) {
			$edition = NPO_Top2000_Engine::year();
		}

		$data = NPO_Top2000_Engine::track( $edition, $position );
		if ( ! $data ) {
			return new WP_REST_Response( array( 'code' => 'not_found' ), 404 );
		}

		return new WP_REST_Response( $data, 200 );
	}

	public static function insights( WP_REST_Request $req ): WP_REST_Response {
		$edition = (int) $req->get_param( 'year' );
		if ( $edition <= 0 ) {
			$edition = (int) $req->get_param( 'edition' );
		}
		if ( $edition <= 0 ) {
			$edition = NPO_Top2000_Engine::year();
		}
		$editions = array();
		foreach ( NPO_Top2000_List::editions() as $e ) {
			$editions[] = (int) $e['edition'];
		}

		$key   = 'npo_t2000_ins_' . $edition;
		$cache = get_transient( $key );
		if ( ! is_array( $cache ) ) {
			$cache = NPO_Top2000_Engine::insights( $edition ) + array( 'editions' => $editions );
			set_transient( $key, $cache, 10 * MINUTE_IN_SECONDS );
		}

		return new WP_REST_Response( $cache, 200 );
	}

	public static function artist( WP_REST_Request $req ): WP_REST_Response {
		$artist = trim( (string) $req->get_param( 'artist' ) );
		if ( '' === $artist ) {
			return new WP_REST_Response( array( 'code' => 'invalid' ), 400 );
		}

		$key   = 'npo_t2000_art_' . md5( strtolower( $artist ) );
		$cache = get_transient( $key );
		if ( ! is_array( $cache ) ) {
			$cache = NPO_Top2000_Engine::artist_insights( $artist );
			set_transient( $key, $cache, HOUR_IN_SECONDS );
		}

		return new WP_REST_Response( $cache, 200 );
	}

	public static function cover( WP_REST_Request $req ): WP_REST_Response {
		$artist = trim( (string) $req->get_param( 'artist' ) );
		$title  = trim( (string) $req->get_param( 'title' ) );
		if ( '' === $artist && '' === $title ) {
			return new WP_REST_Response( array( 'url' => null ), 200 );
		}

		return new WP_REST_Response( array( 'url' => self::cover_url( $artist, $title ) ), 200 );
	}

	public static function cover_url( string $artist, string $title ): ?string {
		$key   = 'npo_c_' . md5( mb_strtolower( $artist . '|' . $title ) );
		$cache = get_transient( $key );
		if ( is_string( $cache ) ) {
			return '' === $cache ? null : $cache;
		}

		$term = urlencode( trim( $artist . ' ' . $title ) );
		$url  = 'https://itunes.apple.com/search?term=' . $term . '&entity=song&limit=1&country=NL';
		$res  = wp_remote_get( $url, array( 'timeout' => 8, 'headers' => array( 'User-Agent' => 'Top2000-WordPress/1.0' ) ) );
		$out  = null;

		if ( ! is_wp_error( $res ) && 200 === (int) wp_remote_retrieve_response_code( $res ) ) {
			$body = json_decode( (string) wp_remote_retrieve_body( $res ), true );
			if ( is_array( $body ) && ! empty( $body['results'][0]['artworkUrl100'] ) ) {
				$out = preg_replace( '/100x100bb/', '400x400bb', (string) $body['results'][0]['artworkUrl100'] );
				$out = preg_replace( '/\/100x100bb\.jpg$/', '/400x400bb.jpg', (string) $out );
			}
		}

		set_transient( $key, $out ? $out : '', WEEK_IN_SECONDS );

		return $out;
	}

	/* ------------------------------------------------------------------
	 * Stemlijsten
	 * --------------------------------------------------------------- */

	public static function votes_get( WP_REST_Request $req ): WP_REST_Response {
		$uid = get_current_user_id();
		if ( ! $uid ) {
			return new WP_REST_Response( array( 'year' => NPO_Top2000_Engine::year(), 'ready' => false, 'lists' => array() ), 200 );
		}

		return new WP_REST_Response(
			array(
				'year'  => NPO_Top2000_Engine::year(),
				'ready' => true,
				'lists' => NPO_Top2000_Engine::vote_lists_enriched( $uid ),
			),
			200
		);
	}

	public static function votes_post( WP_REST_Request $req ) {
		$uid   = get_current_user_id();
		$lists = NPO_Top2000_Engine::vote_lists( $uid );
		$actie = (string) $req->get_param( 'action' );
		$id    = preg_replace( '/[^A-Za-z0-9_\-]/', '', (string) $req->get_param( 'id' ) );
		$jaar  = NPO_Top2000_Engine::year();

		if ( 'delete' === $actie ) {
			$lists = array_values( array_filter( $lists, static function ( $l ) use ( $id ) {
				return (string) $l['id'] !== $id;
			} ) );
		} elseif ( 'rename' === $actie ) {
			$label = self::schone_label( (string) $req->get_param( 'label' ) );
			if ( is_wp_error( $label ) ) {
				return $label;
			}
			foreach ( $lists as &$l ) {
				if ( (string) $l['id'] === $id ) {
					$l['label'] = $label;
				}
			}
			unset( $l );
		} elseif ( 'add' === $actie || 'update' === $actie ) {
			$label = self::schone_label( (string) $req->get_param( 'label' ) );
			if ( is_wp_error( $label ) ) {
				return $label;
			}

			$mode = (string) $req->get_param( 'mode' );
			if ( 'url' === $mode ) {
				$items = NPO_Top2000_Engine::import_vote_url( (string) $req->get_param( 'url' ) );
			} else {
				$items = NPO_Top2000_Engine::clean_votes( self::parse_vote_lines( (string) $req->get_param( 'lines' ) ) );
			}
			if ( is_wp_error( $items ) ) {
				return $items;
			}

			$nieuw = array(
				'id'     => $id ? $id : 'lijst-' . wp_generate_password( 6, false, false ),
				'label'  => $label,
				'year'   => $jaar,
				'tracks' => $items,
			);

			$bestaat = false;
			foreach ( $lists as $i => $l ) {
				if ( (string) $l['id'] === $nieuw['id'] ) {
					$lists[ $i ] = $nieuw;
					$bestaat     = true;
				}
			}
			if ( ! $bestaat ) {
				if ( count( $lists ) >= NPO_Top2000_Engine::VOTE_LIMIT ) {
					return new WP_Error( 'npo_votes', 'Maximaal 10 stemlijsten.' );
				}
				$lists[] = $nieuw;
			}
		} else {
			return new WP_Error( 'npo_votes', 'Onbekende actie.' );
		}

		NPO_Top2000_Engine::save_vote_lists( $uid, $lists );

		return self::votes_get( $req );
	}

	/**
	 * @return string|WP_Error
	 */
	private static function schone_label( string $label ) {
		$label = trim( sanitize_text_field( $label ) );
		if ( '' === $label || mb_strlen( $label ) > 60 ) {
			return new WP_Error( 'npo_votes', 'Naam van de lijst is verplicht (maximaal 60 tekens).' );
		}

		return $label;
	}

	/**
	 * @return array<int, array{artist: string, title: string}>
	 */
	private static function parse_vote_lines( string $lines ): array {
		$items = array();
		foreach ( preg_split( '/\r\n|\r|\n/', $lines ) as $line ) {
			$line = trim( $line );
			if ( '' === $line ) {
				continue;
			}
			$delen = null;
			if ( false !== strpos( $line, '|' ) ) {
				$delen = explode( '|', $line, 2 );
			} elseif ( false !== strpos( $line, "\t" ) ) {
				$delen = explode( "\t", $line, 2 );
			}
			if ( ! $delen ) {
				continue;
			}
			$items[] = array( 'artist' => trim( $delen[0] ), 'title' => trim( $delen[1] ) );
		}

		return $items;
	}

	/* ------------------------------------------------------------------
	 * Favorietenlijsten
	 * --------------------------------------------------------------- */

	public static function favorites_get( WP_REST_Request $req ): WP_REST_Response {
		$uid = get_current_user_id();
		if ( ! $uid ) {
			return new WP_REST_Response( array( 'ready' => false, 'lists' => array() ), 200 );
		}

		return new WP_REST_Response(
			array(
				'ready' => true,
				'year'  => NPO_Top2000_Engine::year(),
				'lists' => NPO_Top2000_Engine::favorites_enriched( $uid ),
			),
			200
		);
	}

	public static function favorites_post( WP_REST_Request $req ) {
		$uid   = get_current_user_id();
		$lists = NPO_Top2000_Engine::favorites_lists( $uid );
		$actie = (string) $req->get_param( 'action' );
		$id    = preg_replace( '/[^A-Za-z0-9_\-]/', '', (string) $req->get_param( 'list_id' ) );

		if ( 'create' === $actie ) {
			if ( count( $lists ) >= 10 ) {
				return new WP_Error( 'npo_fav', 'Maximaal 10 favorietenlijsten.' );
			}
			$label = self::schone_label( (string) $req->get_param( 'label' ) );
			if ( is_wp_error( $label ) ) {
				return $label;
			}
			$lists[] = array( 'id' => 'lijst-' . wp_generate_password( 6, false, false ), 'label' => $label, 'items' => array() );
		} elseif ( 'rename' === $actie ) {
			$label = self::schone_label( (string) $req->get_param( 'label' ) );
			if ( is_wp_error( $label ) ) {
				return $label;
			}
			foreach ( $lists as &$l ) {
				if ( (string) $l['id'] === $id ) {
					$l['label'] = $label;
				}
			}
			unset( $l );
		} elseif ( 'delete' === $actie ) {
			$lists = array_values( array_filter( $lists, static function ( $l ) use ( $id ) {
				return (string) $l['id'] !== $id;
			} ) );
		} elseif ( 'add' === $actie ) {
			$artist = trim( sanitize_text_field( (string) $req->get_param( 'artist' ) ) );
			$title  = trim( sanitize_text_field( (string) $req->get_param( 'title' ) ) );
			if ( '' === $artist || mb_strlen( $artist ) > 300 || mb_strlen( $title ) > 300 ) {
				return new WP_Error( 'npo_fav', 'Ongeldige artiest of titel.' );
			}
			if ( '' === $id && $lists ) {
				$id = (string) $lists[0]['id'];
			}
			if ( '' === $id ) {
				$lists[] = array( 'id' => 'favorieten', 'label' => 'Favorieten', 'items' => array() );
				$id = 'favorieten';
			}
			foreach ( $lists as &$l ) {
				if ( (string) $l['id'] !== $id ) {
					continue;
				}
				if ( count( (array) $l['items'] ) >= 100 ) {
					return new WP_Error( 'npo_fav', 'Een lijst mag maximaal 100 nummers bevatten.' );
				}
				$key = NPO_Top2000_Engine::favorite_key( $artist, $title );
				foreach ( (array) $l['items'] as $item ) {
					if ( NPO_Top2000_Engine::favorite_key( (string) $item['artist'], (string) $item['title'] ) === $key ) {
						return new WP_Error( 'npo_fav', 'Staat al in deze lijst.' );
					}
				}
				$l['items'][] = array( 'artist' => $artist, 'title' => $title );
			}
			unset( $l );
		} elseif ( 'remove' === $actie ) {
			$artist = (string) $req->get_param( 'artist' );
			$title  = (string) $req->get_param( 'title' );
			$key    = NPO_Top2000_Engine::favorite_key( $artist, $title );
			foreach ( $lists as &$l ) {
				if ( (string) $l['id'] !== $id ) {
					continue;
				}
				$l['items'] = array_values( array_filter( (array) $l['items'], static function ( $item ) use ( $key ) {
					return NPO_Top2000_Engine::favorite_key( (string) $item['artist'], (string) $item['title'] ) !== $key;
				} ) );
			}
			unset( $l );
		} else {
			return new WP_Error( 'npo_fav', 'Onbekende actie.' );
		}

		NPO_Top2000_Engine::save_favorites_lists( $uid, $lists );

		return self::favorites_get( $req );
	}

	/* ------------------------------------------------------------------
	 * Testmodus (beheer)
	 * --------------------------------------------------------------- */

	public static function test_toggle( WP_REST_Request $req ): WP_REST_Response {
		$aan = (bool) $req->get_param( 'on' );
		if ( $aan ) {
			update_option( 'npo_top2000_testmodus', 1 );
		} else {
			delete_option( 'npo_top2000_testmodus' );
		}

		return new WP_REST_Response( array( 'active' => $aan ), 200 );
	}
}
