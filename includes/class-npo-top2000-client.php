<?php
/**
 * Ophaallaag voor de NPO Radio 2 API, met transient-cache en een stale fallback.
 *
 * @package NPO_Top2000
 */

defined( 'ABSPATH' ) || exit;

class NPO_Top2000_Client {

	public const TRACKS_URL     = 'https://www.nporadio2.nl/api/tracks';
	public const BROADCASTS_URL = 'https://www.nporadio2.nl/api/broadcasts';

	private const USER_AGENT = 'Top2000-WordPress/1.0 (+https://cyb3rjan.com)';

	/**
	 * Tijdzone van de zender. De API levert lokale Nederlandse tijden zonder offset.
	 */
	public static function tz(): DateTimeZone {
		return new DateTimeZone( 'Europe/Amsterdam' );
	}

	private function ttl(): int {
		$ttl = (int) npo_top2000_option( 'ttl' );

		return $ttl > 0 ? $ttl : 45;
	}

	/**
	 * @return array<int, array<string, mixed>>|WP_Error
	 */
	private function fetch( string $url ) {
		$response = wp_remote_get(
			$url,
			array(
				'timeout'     => 6,
				'redirection' => 2,
				'headers'     => array(
					'Accept'     => 'application/json',
					'User-Agent' => self::USER_AGENT,
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( 200 !== $code ) {
			return new WP_Error( 'npo_http', sprintf( 'NPO API gaf http %d', $code ) );
		}

		$body = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $body ) || ! isset( $body['data'] ) || ! is_array( $body['data'] ) ) {
			return new WP_Error( 'npo_json', 'Onverwacht antwoord van de NPO API' );
		}

		return $body['data'];
	}

	/**
	 * Cache met een langlevende kopie als de API even niet meewerkt.
	 *
	 * @return array<int, array<string, mixed>>|WP_Error
	 */
	private function cached( string $key, string $url ) {
		$transient = 'npo_top2000_' . $key;
		$hit       = get_transient( $transient );

		if ( is_array( $hit ) ) {
			return $hit;
		}

		$data = $this->fetch( $url );
		if ( is_wp_error( $data ) ) {
			$stale = get_option( 'npo_top2000_stale_' . $key );
			if ( is_array( $stale ) && $stale ) {
				return $stale;
			}

			return $data;
		}

		set_transient( $transient, $data, $this->ttl() );
		update_option( 'npo_top2000_stale_' . $key, $data, false );

		return $data;
	}

	/**
	 * @return array<int, array<string, mixed>>|WP_Error
	 */
	public function tracks() {
		return $this->cached( 'tracks', self::TRACKS_URL );
	}

	/**
	 * @return array<int, array<string, mixed>>|WP_Error
	 */
	public function broadcasts() {
		return $this->cached( 'broadcasts', self::BROADCASTS_URL );
	}

	/**
	 * Normaliseert een tijdsveld uit de API naar een DateTimeImmutable.
	 */
	private function moment( string $waarde ): ?DateTimeImmutable {
		$datum = DateTimeImmutable::createFromFormat( 'Y-m-d\TH:i:s', $waarde, self::tz() );
		if ( $datum instanceof DateTimeImmutable ) {
			return $datum;
		}

		try {
			return new DateTimeImmutable( $waarde, self::tz() );
		} catch ( Exception $e ) {
			return null;
		}
	}

	/**
	 * Het nummer dat nu speelt.
	 *
	 * @return array<string, mixed>|WP_Error|null
	 */
	public function now_playing() {
		$tracks = $this->tracks();
		if ( is_wp_error( $tracks ) || ! $tracks ) {
			return $tracks;
		}

		$nu    = new DateTimeImmutable( 'now', self::tz() );
		$actief = null;

		foreach ( $tracks as $track ) {
			$start = isset( $track['startdatetime'] ) ? $this->moment( (string) $track['startdatetime'] ) : null;
			$stop  = isset( $track['enddatetime'] ) ? $this->moment( (string) $track['enddatetime'] ) : null;
			if ( ! $start || ! $stop ) {
				continue;
			}
			if ( $nu >= $start && $nu <= $stop ) {
				$actief = array( 'track' => $track, 'start' => $start, 'stop' => $stop );
				break;
			}
		}

		if ( ! $actief ) {
			$eerste = $tracks[0];
			$start  = isset( $eerste['startdatetime'] ) ? $this->moment( (string) $eerste['startdatetime'] ) : null;
			$stop   = isset( $eerste['enddatetime'] ) ? $this->moment( (string) $eerste['enddatetime'] ) : null;
			if ( ! $start || ! $stop ) {
				return null;
			}
			$actief = array( 'track' => $eerste, 'start' => $start, 'stop' => $stop );
		}

		$duur     = max( 1, $actief['stop']->getTimestamp() - $actief['start']->getTimestamp() );
		$verstreken = $nu->getTimestamp() - $actief['start']->getTimestamp();
		$percentage = max( 0, min( 100, (int) round( $verstreken / $duur * 100 ) ) );

		return array(
			'artist'      => (string) ( $actief['track']['artist'] ?? '' ),
			'title'       => (string) ( $actief['track']['title'] ?? '' ),
			'image'       => (string) ( $actief['track']['image_url_400x400'] ?? ( $actief['track']['image_url_200x200'] ?? '' ) ),
			'start'       => $actief['start']->format( DATE_ATOM ),
			'stop'        => $actief['stop']->format( DATE_ATOM ),
			'start_raw'   => (string) ( $actief['track']['startdatetime'] ?? '' ),
			'start_time'  => $actief['start']->format( 'H:i' ),
			'stop_time'   => $actief['stop']->format( 'H:i' ),
			'progress'    => $percentage,
		);
	}

	/**
	 * Het programma dat nu loopt, of anders het volgende.
	 *
	 * @return array<string, mixed>|WP_Error|null
	 */
	public function program() {
		$items = $this->broadcasts();
		if ( is_wp_error( $items ) || ! $items ) {
			return $items;
		}

		$nu        = new DateTimeImmutable( 'now', self::tz() );
		$gevonden  = null;
		$volgende  = null;

		foreach ( $items as $item ) {
			$start = isset( $item['startdatetime'] ) ? $this->moment( (string) $item['startdatetime'] ) : null;
			$stop  = isset( $item['stopdatetime'] ) ? $this->moment( (string) $item['stopdatetime'] ) : null;
			if ( ! $start || ! $stop ) {
				continue;
			}

			if ( $nu >= $start && $nu <= $stop ) {
				$gevonden = array( 'item' => $item, 'start' => $start, 'stop' => $stop, 'live' => true );
				break;
			}

			if ( $start > $nu && ( null === $volgende || $start < $volgende['start'] ) ) {
				$volgende = array( 'item' => $item, 'start' => $start, 'stop' => $stop, 'live' => false );
			}
		}

		$actief = $gevonden ? $gevonden : $volgende;
		if ( ! $actief ) {
			return null;
		}

		return array(
			'title'       => (string) ( $actief['item']['title'] ?? '' ),
			'presenters'  => (string) ( $actief['item']['presenters'] ?? '' ),
			'broadcaster' => (string) ( $actief['item']['broadcaster'] ?? '' ),
			'image'       => (string) ( $actief['item']['image_url_400x400'] ?? ( $actief['item']['image_url_200x200'] ?? '' ) ),
			'start'       => $actief['start']->format( DATE_ATOM ),
			'stop'        => $actief['stop']->format( DATE_ATOM ),
			'timeframe'   => $actief['start']->format( 'H:i' ) . ' - ' . $actief['stop']->format( 'H:i' ),
			'start_time'  => $actief['start']->format( 'H:i' ),
			'progress'    => max( 0, min( 100, (int) round( ( $nu->getTimestamp() - $actief['start']->getTimestamp() ) / max( 1, $actief['stop']->getTimestamp() - $actief['start']->getTimestamp() ) * 100 ) ) ),
			'live'        => (bool) $actief['live'],
		);
	}

	/**
	 * Het eerstvolgende programma na het huidige.
	 *
	 * @return array<string, mixed>|null
	 */
	public function next_program(): ?array {
		$items = $this->broadcasts();
		if ( is_wp_error( $items ) || ! $items ) {
			return null;
		}

		$nu      = new DateTimeImmutable( 'now', self::tz() );
		$gevonden = null;
		$start_g  = null;

		foreach ( $items as $item ) {
			$start = isset( $item['startdatetime'] ) ? $this->moment( (string) $item['startdatetime'] ) : null;
			if ( ! $start || $start <= $nu ) {
				continue;
			}

			if ( null === $start_g || $start < $start_g ) {
				$gevonden = $item;
				$start_g  = $start;
			}
		}

		if ( ! $gevonden || ! $start_g ) {
			return null;
		}

		return array(
			'title'      => (string) ( $gevonden['title'] ?? '' ),
			'presenters' => (string) ( $gevonden['presenters'] ?? '' ),
			'start_time' => $start_g->format( 'H:i' ),
		);
	}

	/**
	 * Laatst gedraaide nummers, zonder het nummer dat nu speelt.
	 *
	 * @param int         $aantal      Aantal regels.
	 * @param string|null $skip_start  startdatetime van het huidige nummer, wordt overgeslagen.
	 * @return array<int, array<string, mixed>>
	 */
	public function recent( int $aantal = 4, ?string $skip_start = null ): array {
		$aantal = max( 0, min( 10, $aantal ) );
		if ( 0 === $aantal ) {
			return array();
		}

		$tracks = $this->tracks();
		if ( is_wp_error( $tracks ) || ! $tracks ) {
			return array();
		}

		$nu     = new DateTimeImmutable( 'now', self::tz() );
		$uit    = array();
		$gedaan = ( null === $skip_start );

		foreach ( $tracks as $track ) {
			$start = isset( $track['startdatetime'] ) ? $this->moment( (string) $track['startdatetime'] ) : null;
			$stop  = isset( $track['enddatetime'] ) ? $this->moment( (string) $track['enddatetime'] ) : null;
			if ( ! $start || ! $stop ) {
				continue;
			}

			$is_huidig = ( null !== $skip_start && (string) $track['startdatetime'] === $skip_start )
				|| ( $nu >= $start && $nu <= $stop );

			if ( ! $gedaan && $is_huidig ) {
				$gedaan = true;
				continue;
			}

			$uit[] = array(
				'artist' => (string) ( $track['artist'] ?? '' ),
				'title'  => (string) ( $track['title'] ?? '' ),
				'time'   => $start->format( 'H:i' ),
			);

			if ( count( $uit ) >= $aantal ) {
				break;
			}
		}

		return $uit;
	}

	/**
	 * Afteller naar de start van de Top 2000.
	 *
	 * @return array<string, mixed>
	 */
	public function countdown(): array {
		$instelling = (string) npo_top2000_option( 'countdown' );
		if ( ! preg_match( '/^(\d{2})-(\d{2})$/', $instelling, $m ) ) {
			$m = array( '', '12', '25' );
		}

		$tz      = self::tz();
		$nu      = new DateTimeImmutable( 'now', $tz );
		$doel    = $nu->setDate( (int) $nu->format( 'Y' ), (int) $m[1], (int) $m[2] )->setTime( 0, 0 );

		if ( $doel <= $nu ) {
			$doel = $doel->modify( '+1 year' );
		}

		$seconden = max( 0, $doel->getTimestamp() - $nu->getTimestamp() );

		return array(
			'seconds' => $seconden,
			'days'    => (int) floor( $seconden / DAY_IN_SECONDS ),
			'hours'   => (int) floor( ( $seconden % DAY_IN_SECONDS ) / HOUR_IN_SECONDS ),
			'minutes' => (int) floor( ( $seconden % HOUR_IN_SECONDS ) / MINUTE_IN_SECONDS ),
			'target'  => $doel->format( DATE_ATOM ),
			'label'   => wp_date( 'j F', $doel->getTimestamp(), $tz ),
		);
	}

	/**
	 * Ververs alles (cron).
	 */
	public function refresh_all(): void {
		$this->flush();
		$this->tracks();
		$this->broadcasts();
	}

	/**
	 * Onthoudt welk nummer nu speelt, zodat de voortgang over de hele uitzendweek loopt.
	 */
	/**
	 * Alleen tijdens de uitzending tellen (25 december 00:00 tot 1 januari 00:00),
	 * anders telt gewone Radio 2-airplay in december als "gedraaid".
	 */
	public function uitzending_bezig(): bool {
		$md = (int) wp_date( 'md' );

		return $md >= 1225 && $md <= 1231;
	}

	public function record_played(): void {
		if ( ! $this->uitzending_bezig() ) {
			return;
		}

		$nu = $this->now_playing();
		if ( ! is_array( $nu ) || empty( $nu['artist'] ) || empty( $nu['title'] ) ) {
			return;
		}

		$gespeeld = $this->played_keys();
		$sleutel  = NPO_Top2000_List::normalize( $nu['artist'] . '|' . $nu['title'] );

		if ( ! in_array( $sleutel, $gespeeld, true ) ) {
			$gespeeld[] = $sleutel;
			update_option( 'npo_top2000_played', array_slice( $gespeeld, -2100 ), false );
		}
	}

	/**
	 * @return array<int, string>
	 */
	public function played_keys(): array {
		if ( ! $this->uitzending_bezig() ) {
			// Oude tellingen van voor de uitzending opruimen, anders blijft de teller staan.
			if ( get_option( 'npo_top2000_played' ) ) {
				delete_option( 'npo_top2000_played' );
			}

			return array();
		}

		$gespeeld = get_option( 'npo_top2000_played', array() );

		return is_array( $gespeeld ) ? $gespeeld : array();
	}

	public function flush(): void {
		foreach ( array( 'tracks', 'broadcasts' ) as $key ) {
			delete_transient( 'npo_top2000_' . $key );
		}
	}
}
