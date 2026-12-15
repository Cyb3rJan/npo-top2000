<?php
/**
 * Rekenlaag die de Home Assistant-versie evenaart: geschiedenis per notering,
 * inzichten per editie en artiest, dagplanning, stemlijsten, favorietenlijsten
 * en de live-geschiedenis (tijdlijn en recent afgespeeld).
 *
 * @package NPO_Top2000
 */

defined( 'ABSPATH' ) || exit;

class NPO_Top2000_Engine {

	public const ARCHIVE_MIN = 1999;
	public const VOTE_LIMIT  = 10;
	public const VOTE_MAX    = 35;

	private static $index = null;

	public static function tz(): DateTimeZone {
		static $tz = null;
		if ( null === $tz ) {
			$tz = new DateTimeZone( 'Europe/Amsterdam' );
		}

		return $tz;
	}

	public static function year(): int {
		static $jaar = null;
		if ( null === $jaar ) {
			$keuze = (int) npo_top2000_option( 'jaar' );
			$jaar  = $keuze > 0 ? $keuze : (int) NPO_Top2000_List::latest_edition();
		}

		return $jaar;
	}

	public static function start( ?int $year = null ): DateTimeImmutable {
		static $cache = array();
		$year = $year ? $year : self::year();
		if ( ! isset( $cache[ $year ] ) ) {
			$cache[ $year ] = new DateTimeImmutable( $year . '-12-25 00:00:00', self::tz() );
		}

		return $cache[ $year ];
	}

	public static function end( ?int $year = null ): DateTimeImmutable {
		static $cache = array();
		$year = $year ? $year : self::year();
		if ( ! isset( $cache[ $year ] ) ) {
			$cache[ $year ] = new DateTimeImmutable( ( $year + 1 ) . '-01-01 00:00:00', self::tz() );
		}

		return $cache[ $year ];
	}

	public static function phase( ?DateTimeImmutable $now = null ): string {
		$now = $now ? $now : new DateTimeImmutable( 'now', self::tz() );

		if ( $now < self::start() ) {
			return 'countdown';
		}

		return $now < self::end() ? 'live' : 'finished';
	}

	/* ------------------------------------------------------------------
	 * Normalisatie en vergelijkingssleutels
	 * --------------------------------------------------------------- */

	public static function normalize( string $value ): string {
		$value = mb_strtolower( $value );
		$value = remove_accents( $value );
		$value = str_replace( '&', ' and ', $value );
		$value = preg_replace( '/\s*[\(\[](albumversie|album version|single version|singleversie|radio edit|remastered)[\)\]]/', '', $value );
		$value = preg_replace( '/[^a-z0-9]/', '', $value );

		return (string) $value;
	}

	public static function artist_aliases(): array {
		return array(
			'zuccherofornaciari'     => 'zucchero',
			'zuccherosugarfornaciari' => 'zucchero',
			'thebeatles'             => 'beatles',
			'pnk'                    => 'pink',
			'blf'                    => 'blof',
			'djpaulelstak'           => 'paulelstak',
			'theproclaimers'         => 'proclaimers',
			'theweathergirls'        => 'weathergirls',
		);
	}

	public static function display_names(): array {
		$namen = array(
			'ABBA', 'a-ha', 'AC/DC', 'BLØF', 'DI-RECT', 'HAEVN', 'INXS',
			'KISS', 'OutKast', 'R.E.M.', 'RAYE', 'MGMT', 'LP', 'U2',
			'UB40', 'ZZ Top', 'P!nk', '10cc', '2Pac', 'BAP', 'HUNTR/X',
			'REO Speedwagon', 'S10', 'Beyoncé', 'Motörhead', 'FLEMMING',
			'Cuby & the Blizzards', 'Tag Team', 'Bente & BLØF', 'BLØF & Bente',
		);
		$lijst = array();
		foreach ( $namen as $naam ) {
			$lijst[ mb_strtolower( $naam ) ] = $naam;
		}
		$lijst['blof']        = 'BLØF';
		$lijst['motorhead']   = 'Motörhead';
		$lijst['bente & blof'] = 'Bente & BLØF';
		$lijst['blof & bente'] = 'BLØF & Bente';

		return $lijst;
	}

	private static function credit_parts( string $value ): array {
		$delen = preg_split( '/(\s+(?:&|feat\.?|ft\.?|featuring)\s+)/i', $value, -1, PREG_SPLIT_DELIM_CAPTURE );

		return is_array( $delen ) ? $delen : array( $value );
	}

	public static function display_artist( string $value ): string {
		$namen = self::display_names();
		$key   = mb_strtolower( trim( $value ) );
		if ( isset( $namen[ $key ] ) ) {
			return $namen[ $key ];
		}

		$delen = self::credit_parts( $value );
		if ( count( $delen ) === 1 ) {
			return $value;
		}

		$uit = '';
		foreach ( $delen as $i => $deel ) {
			if ( 0 === $i % 2 ) {
				$k     = mb_strtolower( trim( $deel ) );
				$uit  .= $namen[ $k ] ?? $deel;
			} else {
				$uit .= $deel;
			}
		}

		return $uit;
	}

	public static function normalize_artist( string $value ): string {
		$aliases = self::artist_aliases();
		$delen   = self::credit_parts( $value );
		$uit     = '';

		foreach ( $delen as $i => $deel ) {
			$norm = self::normalize( $deel );
			if ( 0 === $i % 2 ) {
				$norm = $aliases[ $norm ] ?? $norm;
			}
			$uit .= $norm;
		}

		return $uit;
	}

	public static function comparison_key( string $artist, string $title ): string {
		$a = self::normalize_artist( $artist );
		$t = self::normalize( $title );

		if ( 0 === stripos( ltrim( $artist ), 'the ' ) && 0 === strpos( $a, 'the' ) && 'thethe' !== $a ) {
			$a = substr( $a, 3 );
		}

		$artist_aliases = array(
			'djpaulelstak'   => 'paulelstak',
			'theproclaimers' => 'proclaimers',
			'theweathergirls' => 'weathergirls',
		);
		$a = $artist_aliases[ $a ] ?? $a;

		$title_aliases = array(
			'bente|kanjemezienbestezangers'               => 'kanjemezien',
			'melissaetheridge|likethewayidolive'          => 'likethewayido',
			'alanparsonsproject|theturnofafriendlycardpart1' => 'theturnofafriendlycard',
			'celinedion|itsallcomingbacktome'              => 'itsallcomingbacktomenow',
			'ub40|foodforthoughtlive'                      => 'foodforthought',
		);
		$t = $title_aliases[ $a . '|' . $t ] ?? $t;

		return $a . '|' . $t;
	}

	/* ------------------------------------------------------------------
	 * Databases
	 * --------------------------------------------------------------- */

	/**
	 * @return array<int, array<int, array<string, mixed>>>
	 */
	private static function edition_rows(): array {
		global $wpdb;
		static $edities = null;

		if ( null !== $edities ) {
			return $edities;
		}

		$edities = array();
		$rijen   = $wpdb->get_results(
			'SELECT edition, position, artist, title, release_year FROM ' . NPO_Top2000_List::table() . ' ORDER BY edition ASC, position ASC', // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			ARRAY_A
		);

		foreach ( (array) $rijen as $rij ) {
			$edities[ (int) $rij['edition'] ][] = array(
				'position'     => (int) $rij['position'],
				'artist'       => (string) $rij['artist'],
				'title'        => (string) $rij['title'],
				'release_year' => (int) $rij['release_year'],
			);
		}

		return $edities;
	}

	/**
	 * Vergelijkingssleutel naar posities per editie.
	 *
	 * @return array<int, array<string, array<int, int>>>
	 */
	public static function history_index(): array {
		if ( null !== self::$index ) {
			return self::$index;
		}

		self::$index = array();
		foreach ( self::edition_rows() as $editie => $rijen ) {
			foreach ( $rijen as $rij ) {
				$key = self::comparison_key( $rij['artist'], $rij['title'] );
				self::$index[ $editie ][ $key ][] = $rij['position'];
			}
		}

		return self::$index;
	}

	/**
	 * @return array<int, array<string, mixed>>
	 */
	public static function row_map( int $edition ): array {
		$edities = self::edition_rows();

		return isset( $edities[ $edition ] ) ? $edities[ $edition ] : array();
	}

	/**
	 * Geschiedenis van een notering, zoals in de Home Assistant-versie.
	 *
	 * @return array<string, mixed>
	 */
	public static function history_for( int $edition, string $artist, string $title ): array {
		$index = self::history_index();
		$key   = self::comparison_key( $artist, $title );

		if ( count( $index[ $edition ][ $key ] ?? array() ) !== 1 ) {
			return array();
		}

		$jaren = array_keys( $index );
		$jaren = array_values( array_filter( $jaren, static function ( $j ) use ( $edition ) {
			return $j <= $edition;
		} ) );
		sort( $jaren );

		$history = array();
		$previous_per_year = array();
		foreach ( $jaren as $jaar ) {
			$posities = $index[ $jaar ][ $key ] ?? array();
			$previous_per_year[ $jaar ] = $posities;
			if ( 1 === count( $posities ) ) {
				$history[] = array( 'year' => $jaar, 'position' => $posities[0] );
			}
		}

		$vorige   = $previous_per_year[ $edition - 1 ] ?? null;
		$vorige_p = ( $vorige && 1 === count( $vorige ) ) ? $vorige[0] : null;
		$eigen    = $index[ $edition ][ $key ][0];
		$best     = null;
		foreach ( $history as $h ) {
			if ( null === $best || $h['position'] < $best ) {
				$best = $h['position'];
			}
		}

		$alle_jaren = range( self::ARCHIVE_MIN, $edition );
		$compleet   = $jaren === $alle_jaren;
		if ( $compleet ) {
			foreach ( $previous_per_year as $posities ) {
				if ( count( $posities ) > 1 ) {
					$compleet = false;
					break;
				}
			}
		}

		return array(
			'history'                => $history,
			'history_years'          => $jaren,
			'previous_position'      => $vorige_p,
			'position_change'        => null !== $vorige_p ? $vorige_p - $eigen : null,
			'new_since_previous'     => array() === $vorige,
			'best_position'          => $best,
			'history_complete'       => $compleet,
			'history_ambiguous_years' => array_values( array_keys( array_filter( $previous_per_year, static function ( $p ) {
				return count( $p ) > 1;
			} ) ) ),
		);
	}

	/* ------------------------------------------------------------------
	 * Zoeken en inzichten
	 * --------------------------------------------------------------- */

	/**
	 * @return array<string, mixed>
	 */
	public static function find_track( int $edition, string $artist, string $title ): array {
		$rijen = self::row_map( $edition );
		$a     = self::normalize_artist( $artist );
		$t     = self::normalize( $title );
		$leeg  = array( null, null, null );

		if ( '' === $a || '' === $t ) {
			return $leeg;
		}

		$exact = array();
		foreach ( $rijen as $rij ) {
			if ( self::normalize_artist( $rij['artist'] ) === $a && self::normalize( $rij['title'] ) === $t ) {
				$exact[] = $rij;
			}
		}

		if ( 1 === count( $exact ) ) {
			return array( $exact[0], 100.0, 'exact' );
		}
		if ( count( $exact ) > 1 ) {
			return array( null, null, 'ambiguous' );
		}

		$kandidaten = array();
		foreach ( $rijen as $rij ) {
			$ra = self::normalize_artist( $rij['artist'] );
			$rt = self::normalize( $rij['title'] );
			similar_text( $a, $ra, $a_pct );
			$a_score = $a_pct / 100;
			if ( $a_score < 0.90 ) {
				continue;
			}
			similar_text( $t, $rt, $t_pct );
			$t_score = $t_pct / 100;
			if ( $t_score < 0.92 ) {
				continue;
			}
			$score = $a_score * 0.45 + $t_score * 0.55;
			if ( $score >= 0.94 ) {
				$kandidaten[] = array( $score, $rij );
			}
		}

		usort( $kandidaten, static function ( $x, $y ) {
			return $y[0] <=> $x[0];
		} );

		if ( ! $kandidaten ) {
			return $leeg;
		}
		if ( count( $kandidaten ) > 1 && ( $kandidaten[0][0] - $kandidaten[1][0] ) < 0.03 ) {
			return array( null, null, 'ambiguous' );
		}

		return array( $kandidaten[0][1], round( $kandidaten[0][0] * 100, 1 ), 'fuzzy' );
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function insights( int $edition ): array {
		$edities    = self::edition_rows();
		$rijen      = $edities[ $edition ] ?? array();
		$index      = self::history_index();
		$vorige_idx = $edition - 1;
		$heeft_vorige = isset( $edities[ $vorige_idx ] );

		$aantal    = array();
		$labels    = array();
		$decennia  = array();
		$onbekend  = 0;

		foreach ( $rijen as $rij ) {
			$key = self::normalize_artist( $rij['artist'] );
			if ( ! isset( $aantal[ $key ] ) ) {
				$aantal[ $key ] = 0;
				$labels[ $key ] = $rij['artist'];
			}
			++$aantal[ $key ];

			$jaar = $rij['release_year'];
			if ( $jaar < 1900 || $jaar > $edition ) {
				++$onbekend;
			} else {
				$dec = (int) ( floor( $jaar / 10 ) * 10 );
				$decennia[ $dec ] = ( $decennia[ $dec ] ?? 0 ) + 1;
			}
		}

		uksort( $aantal, static function ( $x, $y ) use ( $aantal ) {
			return $aantal[ $y ] <=> $aantal[ $x ] ?: strcmp( (string) $x, (string) $y );
		} );
		$top_artiesten = array();
		foreach ( array_slice( $aantal, 0, 10, true ) as $key => $n ) {
			$top_artiesten[] = array( 'artist' => $labels[ $key ], 'count' => $n );
		}

		ksort( $decennia );
		$dec_lijst = array();
		foreach ( $decennia as $dec => $n ) {
			$dec_lijst[] = array( 'decade' => $dec, 'count' => $n );
		}

		$stijgers = array();
		$dalers   = array();
		$nieuw    = array();
		$weg      = array();
		$ambiguous_current = 0;
		$ambiguous_previous = 0;

		if ( $heeft_vorige ) {
			$vorige = $index[ $vorige_idx ];
			foreach ( $rijen as $rij ) {
				$key = self::comparison_key( $rij['artist'], $rij['title'] );
				if ( count( $index[ $edition ][ $key ] ?? array() ) !== 1 ) {
					continue;
				}
				$ranks = $vorige[ $key ] ?? array();
				if ( 1 === count( $ranks ) ) {
					$delta = $ranks[0] - $rij['position'];
					if ( 0 !== $delta ) {
						$rij['previous_position'] = $ranks[0];
						$rij['change']            = $delta;
						if ( $delta > 0 ) {
							$stijgers[] = $rij;
						} else {
							$dalers[] = $rij;
						}
					}
				}
			}
			usort( $stijgers, static function ( $x, $y ) {
				return ( $y['change'] <=> $x['change'] ) ?: ( $x['position'] <=> $y['position'] );
			} );
			usort( $dalers, static function ( $x, $y ) {
				return ( $x['change'] <=> $y['change'] ) ?: ( $x['position'] <=> $y['position'] );
			} );
			$stijgers = array_slice( $stijgers, 0, 10 );
			$dalers   = array_slice( $dalers, 0, 10 );

			foreach ( $rijen as $rij ) {
				$key = self::comparison_key( $rij['artist'], $rij['title'] );
				if ( 1 === count( $index[ $edition ][ $key ] ?? array() ) && ! isset( $vorige[ $key ] ) ) {
					$nieuw[] = array( 'artist' => $rij['artist'], 'title' => $rij['title'], 'position' => $rij['position'] );
				}
			}
			foreach ( $edities[ $vorige_idx ] as $rij ) {
				$key = self::comparison_key( $rij['artist'], $rij['title'] );
				if ( 1 === count( $vorige[ $key ] ?? array() ) && ! isset( $index[ $edition ][ $key ] ) ) {
					$weg[] = array( 'artist' => $rij['artist'], 'title' => $rij['title'], 'position' => $rij['position'] );
				}
			}
			usort( $nieuw, static function ( $x, $y ) {
				return $x['position'] <=> $y['position'];
			} );
			usort( $weg, static function ( $x, $y ) {
				return $x['position'] <=> $y['position'];
			} );

			$ambiguous_keys = array();
			foreach ( $index[ $edition ] as $key => $ranks ) {
				if ( count( $ranks ) > 1 ) {
					$ambiguous_keys[ $key ] = true;
				}
			}
			foreach ( $vorige as $key => $ranks ) {
				if ( count( $ranks ) > 1 ) {
					$ambiguous_keys[ $key ] = true;
				}
			}
			foreach ( array_keys( $ambiguous_keys ) as $key ) {
				$ambiguous_current  += count( $index[ $edition ][ $key ] ?? array() );
				$ambiguous_previous += count( $vorige[ $key ] ?? array() );
			}
		}

		return array(
			'year'                 => $edition,
			'total'                => count( $rijen ),
			'artist_count'         => count( $aantal ),
			'top_artists'          => $top_artiesten,
			'decades'              => $dec_lijst,
			'unknown_release_year' => $onbekend,
			'previous_available'   => $heeft_vorige,
			'new_entries'          => $heeft_vorige ? count( $nieuw ) : null,
			'removed_entries'      => $heeft_vorige ? count( $weg ) : null,
			'incoming'             => $nieuw,
			'removed'              => $weg,
			'ambiguous_current'    => $heeft_vorige ? $ambiguous_current : null,
			'ambiguous_previous'   => $heeft_vorige ? $ambiguous_previous : null,
			'rises'                => $stijgers,
			'falls'                => $dalers,
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function artist_insights( string $artist ): array {
		$key    = self::normalize_artist( $artist );
		$edities = self::edition_rows();
		$jaren  = array_keys( $edities );
		sort( $jaren );

		$songs  = array();
		$counts = array();
		$best   = null;

		foreach ( $jaren as $jaar ) {
			$matches = array();
			foreach ( $edities[ $jaar ] as $rij ) {
				if ( self::normalize_artist( $rij['artist'] ) === $key ) {
					$matches[] = $rij;
				}
			}
			$counts[] = array( 'year' => $jaar, 'count' => count( $matches ) );

			usort( $matches, static function ( $x, $y ) {
				return $x['position'] <=> $y['position'];
			} );

			foreach ( $matches as $rij ) {
				$tkey = self::normalize( $rij['title'] );
				if ( ! isset( $songs[ $tkey ] ) ) {
					$songs[ $tkey ] = array( 'title' => $rij['title'], 'count' => 0, 'best_position' => $rij['position'], 'best_year' => $jaar );
				}
				++$songs[ $tkey ]['count'];
				if ( $rij['position'] <= $songs[ $tkey ]['best_position'] ) {
					$songs[ $tkey ]['best_position'] = $rij['position'];
					$songs[ $tkey ]['best_year']     = $jaar;
				}
				if ( null === $best || $rij['position'] <= $best['position'] ) {
					$best = array( 'position' => $rij['position'], 'year' => $jaar, 'title' => $rij['title'] );
				}
			}
		}

		$tracks = array_values( $songs );
		usort( $tracks, static function ( $x, $y ) {
			return ( $x['best_position'] <=> $y['best_position'] ) ?: strcmp( $x['title'], $y['title'] );
		} );

		$totaal = 0;
		foreach ( $counts as $c ) {
			$totaal += $c['count'];
		}

		return array(
			'artist'        => $artist,
			'years'         => $counts,
			'total'         => $totaal,
			'unique_tracks' => count( $tracks ),
			'best'          => $best,
			'tracks'        => $tracks,
		);
	}

	/* ------------------------------------------------------------------
	 * Planning en schattingen
	 * --------------------------------------------------------------- */


	/**
	 * Officiele uurblokken uit de NPO-uitzendplanning. Eerste rang per uur,
	 * 25 t/m 31 december (168 blokken). Alleen ranggrenzen, geen PDF-inhoud.
	 *
	 * @return array<int, array<int, int>>
	 */
	public static function official_starts(): array {
		return array(
			2026 => array(
				2000,
				1988,
				1972,
				1957,
				1943,
				1929,
				1913,
				1900,
				1888,
				1876,
				1864,
				1851,
				1838,
				1825,
				1813,
				1802,
				1790,
				1777,
				1765,
				1753,
				1739,
				1724,
				1710,
				1698,
				1684,
				1671,
				1656,
				1642,
				1627,
				1615,
				1605,
				1594,
				1582,
				1572,
				1560,
				1548,
				1536,
				1525,
				1515,
				1502,
				1489,
				1476,
				1464,
				1451,
				1439,
				1427,
				1415,
				1402,
				1390,
				1376,
				1362,
				1348,
				1334,
				1321,
				1307,
				1294,
				1283,
				1271,
				1259,
				1247,
				1234,
				1222,
				1212,
				1200,
				1188,
				1177,
				1165,
				1152,
				1140,
				1127,
				1115,
				1105,
				1093,
				1079,
				1066,
				1053,
				1040,
				1026,
				1012,
				1000,
				989,
				977,
				966,
				955,
				947,
				934,
				921,
				910,
				900,
				889,
				877,
				867,
				854,
				841,
				829,
				814,
				802,
				788,
				774,
				766,
				752,
				739,
				725,
				712,
				700,
				691,
				680,
				670,
				661,
				648,
				636,
				625,
				614,
				601,
				588,
				575,
				563,
				551,
				539,
				526,
				514,
				501,
				489,
				479,
				467,
				454,
				443,
				433,
				421,
				410,
				400,
				390,
				381,
				369,
				358,
				349,
				336,
				325,
				313,
				302,
				290,
				278,
				267,
				254,
				242,
				230,
				217,
				207,
				194,
				182,
				173,
				163,
				153,
				142,
				132,
				120,
				110,
				100,
				90,
				81,
				71,
				59,
				50,
				41,
				32,
				24,
				16,
				9,
			),
		);
	}

	/**
	 * Rang -> start- en eindtijd van het officiele uurblok.
	 *
	 * @return array<int, array{0: string, 1: string}>
	 */
	public static function official_hours( int $edition ): array {
		static $cache = array();
		if ( isset( $cache[ $edition ] ) ) {
			return $cache[ $edition ];
		}
		$starts = self::official_starts();
		if ( empty( $starts[ $edition ] ) || count( $starts[ $edition ] ) !== 168 ) {
			return $cache[ $edition ] = array();
		}
		$cursor = self::start( $edition );
		$lijst  = $starts[ $edition ];
		$uit    = array();
		foreach ( $lijst as $i => $rank ) {
			$next = isset( $lijst[ $i + 1 ] ) ? (int) $lijst[ $i + 1 ] : 0;
			$eind = $cursor->modify( '+1 hour' );
			for ( $p = (int) $rank; $p > $next; $p-- ) {
				$uit[ $p ] = array( $cursor->format( DATE_ATOM ), $eind->format( DATE_ATOM ) );
			}
			$cursor = $eind;
		}

		return $cache[ $edition ] = $uit;
	}

	/**
	 * Tijdvelden voor een notering: officieel uurblok of schatting als terugval.
	 *
	 * @param array{0: DateTimeImmutable, 1: ?int} $anchor
	 * @return array<string, mixed>
	 */
	public static function airtime_fields( ?int $position, array $anchor ): array {
		if ( $position && $position >= 1 && $position <= 2000 ) {
			$uren = self::official_hours( self::year() );
			if ( isset( $uren[ $position ] ) ) {
				return array(
					'broadcast_start' => $uren[ $position ][0],
					'broadcast_end'   => $uren[ $position ][1],
					'airtime_source'  => 'official',
					'estimated_time'  => null,
				);
			}
		}
		$geschat = self::estimated_playtime( $position, $anchor );

		return array(
			'broadcast_start' => null,
			'broadcast_end'   => null,
			'airtime_source'  => $geschat ? 'estimated' : null,
			'estimated_time'  => $geschat,
		);
	}

	/**
	 * @return array{0: DateTimeImmutable, 1: ?int}
	 */
	public static function anchor(): array {
		$now = new DateTimeImmutable( 'now', self::tz() );
		if ( $now < self::start() ) {
			return array( self::start(), 2000 );
		}
		if ( $now >= self::end() ) {
			return array( $now, null );
		}

		$nu = self::live_now();
		if ( ! $nu['playing_music'] || null === $nu['position'] ) {
			return array( $now, null );
		}

		return array( $now, (int) $nu['position'] );
	}

	/**
	 * @param array{0: DateTimeImmutable, 1: ?int} $anchor
	 */
	public static function estimated_playtime( ?int $position, array $anchor ): ?string {
		$edition = self::year();
		if ( count( self::row_map( $edition ) ) !== 2000 || null === $position || $position < 1 || $position > 2000 ) {
			return null;
		}

		list( $now, $rank ) = $anchor;
		if ( ! is_int( $rank ) || $position > $rank || $rank > 2000 || $rank < 1 ) {
			return null;
		}
		if ( $now != self::start() && $position === $rank ) {
			return null;
		}

		$rest   = self::end()->getTimestamp() - $now->getTimestamp();
		$offset = (int) round( $rest * ( ( $rank - $position ) / $rank ) );

		return ( new DateTimeImmutable( '@' . ( $now->getTimestamp() + $offset ) ) )->setTimezone( self::tz() )->format( DATE_ATOM );
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function day_planning( ?int $day, int $offset ): array {
		$start = self::start();
		$end   = self::end();
		$dagen = array();
		for ( $i = 0; $i < (int) $end->diff( $start )->days; $i++ ) {
			$dagen[] = $start->modify( '+' . $i . ' days' )->format( 'Y-m-d' );
		}

		$nu     = new DateTimeImmutable( 'now', self::tz() );
		$anchor = self::anchor();
		$vandaag = new DateTimeImmutable( $nu->format( 'Y-m-d' ) );
		$offset_dag = (int) ( new DateTimeImmutable( $start->format( 'Y-m-d' ) ) )->diff( $vandaag )->days;
		if ( $vandaag < new DateTimeImmutable( $start->format( 'Y-m-d' ) ) ) {
			$offset_dag = 0;
		}
		$default = max( 0, min( count( $dagen ) - 1, $offset_dag ) );
		if ( null === $day ) {
			$day = $default;
		}
		$day    = max( 0, min( count( $dagen ) - 1, $day ) );
		$offset = max( 0, min( 2000, $offset ) );

		$edition      = self::year();
		$official     = count( self::row_map( $edition ) ) === 2000;
		$has_schedule = ! empty( self::official_hours( $edition ) );

		if ( ! $official ) {
			$status = 'waiting';
		} elseif ( $nu >= $end ) {
			$status = 'finished';
		} elseif ( ! $has_schedule && ( ! is_int( $anchor[1] ) || $anchor[1] < 1 || $anchor[1] > 2000 ) ) {
			$status = 'unavailable';
		} else {
			$status = 'ready';
		}

		$rijen = array();
		if ( 'ready' === $status ) {
			$map = self::row_map( $edition );
			foreach ( array_reverse( $map ) as $rij ) {
				$positie = (int) $rij['position'];
				$air     = self::airtime_fields( $positie, $anchor );
				if ( $has_schedule && $nu >= $start && $nu < $end ) {
					if ( is_int( $anchor[1] ) && $anchor[1] >= 1 && $anchor[1] <= 2000 ) {
						if ( $positie >= $anchor[1] ) {
							continue;
						}
					} elseif ( ! empty( $air['broadcast_end'] ) && new DateTimeImmutable( $air['broadcast_end'] ) <= $nu ) {
						continue;
					}
				}
				$tijd = ! empty( $air['broadcast_start'] ) ? $air['broadcast_start'] : $air['estimated_time'];
				if ( $tijd && substr( $tijd, 0, 10 ) === $dagen[ $day ] ) {
					$rijen[] = array(
						'position'         => $positie,
						'artist'           => $rij['artist'],
						'title'            => $rij['title'],
						'estimated_time'   => $air['estimated_time'],
						'broadcast_start'  => $air['broadcast_start'],
						'broadcast_end'    => $air['broadcast_end'],
						'airtime_source'   => $air['airtime_source'],
					);
				}
			}
		}

		$offset = (int) ( floor( $offset / 50 ) * 50 );
		if ( count( $rijen ) > 0 ) {
			$offset = min( $offset, (int) ( floor( ( count( $rijen ) - 1 ) / 50 ) * 50 ) );
		}

		return array(
			'year'           => $edition,
			'days'           => $dagen,
			'day'            => $day,
			'status'         => $status,
			'schedule_source' => $has_schedule ? 'official' : 'estimated',
			'total'          => count( $rijen ),
			'offset'         => $offset,
			'page_size'      => 50,
			'tracks'         => array_slice( $rijen, $offset, 50 ),
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function ranking_search( string $query, int $offset ): array {
		$edition = self::year();
		$map     = self::row_map( $edition );
		$term    = self::normalize( $query );
		$rank_q  = ltrim( trim( $query ), '#' );

		$offset = max( 0, min( 2000, $offset ) );
		$treffers = array();
		foreach ( $map as $rij ) {
			if ( '' !== trim( $query ) ) {
				if ( ctype_digit( $rank_q ) ) {
					if ( (int) $rij['position'] !== (int) $rank_q ) {
						continue;
					}
				} elseif ( '' === $term || false === strpos( self::normalize( $rij['artist'] . ' ' . $rij['title'] ), $term ) ) {
					continue;
				}
			}
			$treffers[] = $rij;
		}

		$anchor = self::anchor();
		$uit    = array();
		foreach ( array_slice( $treffers, $offset, 50 ) as $rij ) {
			$uit[] = array(
				'position' => (int) $rij['position'],
				'artist'   => $rij['artist'],
				'title'    => $rij['title'],
			) + self::airtime_fields( (int) $rij['position'], $anchor ) + self::history_for( $edition, $rij['artist'], $rij['title'] );
		}

		return array(
			'year'     => $edition,
			'official' => count( $map ) === 2000,
			'total'    => count( $treffers ),
			'offset'   => $offset,
			'tracks'   => $uit,
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function track( int $edition, int $position ): array {
		$map = self::row_map( $edition );
		if ( ! isset( $map[ $position - 1 ] ) ) {
			return array();
		}
		$rij = $map[ $position - 1 ];
		$anchor = self::anchor();

		return array(
			'year'         => $edition,
			'position'     => (int) $rij['position'],
			'artist'       => $rij['artist'],
			'title'        => $rij['title'],
			'release_year' => (int) $rij['release_year'],
		) + self::airtime_fields( (int) $rij['position'], $anchor ) + self::history_for( $edition, $rij['artist'], $rij['title'] );
	}

	/* ------------------------------------------------------------------
	 * Live nu speelt en de tijdlijn
	 * --------------------------------------------------------------- */

	public static function test_active(): bool {
		return (bool) get_option( 'npo_top2000_testmodus' ) && 'live' !== self::phase();
	}

	/**
	 * Nu speelt met koppeling aan de lijst, plus de geschiedenis.
	 *
	 * @param bool $force_live  Gebruik testwaarden alsof het live is.
	 * @return array<string, mixed>
	 */
	public static function live_now( bool $force_live = false ): array {
		$client  = new NPO_Top2000_Client();
		$nu      = $client->now_playing();
		$edition = self::year();
		$phase   = self::phase();

		$leeg = array(
			'connected'          => false,
			'playing_music'      => false,
			'metadata_status'    => 'unknown',
			'broadcast_type'     => 'unknown',
			'artist'             => '',
			'title'              => '',
			'image'              => '',
			'start'              => null,
			'stop'               => null,
			'start_time'         => '',
			'progress'           => 0,
			'matched'            => false,
			'position'           => null,
			'historical_position' => null,
			'list_year'          => $edition,
			'total'              => 2000,
			'ranking_active'     => false,
			'next_position'      => null,
			'next_artist'        => null,
			'next_title'         => null,
			'next_tracks'        => array(),
			'next_tracks_extended' => array(),
		);

		if ( is_wp_error( $nu ) || ! is_array( $nu ) ) {
			return $leeg;
		}

		$raw    = ! empty( $nu['raw'] ) ? (string) $nu['raw'] : (string) $nu['artist'] . ' - ' . (string) $nu['title'];
		$type   = self::classify_stream_title( $raw );
		$artist = 'music' === $type['kind'] ? self::display_artist( (string) $type['artist'] ) : '';
		$titel  = 'music' === $type['kind'] ? (string) $type['title'] : '';

		$now = $leeg;
		$now['connected']      = true;
		$now['artist']         = $artist;
		$now['title']          = $titel;
		$now['image']          = (string) ( $nu['image'] ?? '' );
		$now['start']          = $nu['start'] ?? null;
		$now['stop']           = $nu['stop'] ?? null;
		$now['start_time']     = (string) ( $nu['start_time'] ?? '' );
		$now['progress']       = (int) ( $nu['progress'] ?? 0 );
		$now['playing_music']  = 'music' === $type['kind'];
		$now['metadata_status'] = $type['kind'];
		$now['broadcast_type'] = $type['kind'];
		$now['metadata_source'] = (string) ( $nu['source'] ?? 'api' );
		$now['raw_title']      = $raw;

		$matched = 'music' === $type['kind'] ? self::find_track( $edition, $artist, $titel ) : array( null, 0, '' );
		if ( null !== $matched[0] ) {
			$rij    = $matched[0];
			$pos    = (int) $rij['position'];
			$active = ( 'live' === $phase || $force_live );
			$map    = self::row_map( $edition );
			$next   = array();

			for ( $rank = $pos - 1; $rank > max( 0, $pos - 51 ); $rank-- ) {
				if ( ! isset( $map[ $rank - 1 ] ) ) {
					continue;
				}
				$r = $map[ $rank - 1 ];
				$row = array(
					'position' => (int) $r['position'],
					'artist'   => $r['artist'],
					'title'    => $r['title'],
				);
				if ( $pos - $rank <= 5 ) {
					$row += self::history_for( $edition, $r['artist'], $r['title'] );
				}
				$next[] = $row;
			}

			$now['matched']                = true;
			$now['match_method']           = $matched[2];
			$now['match_confidence']       = $matched[1];
			$now['position']               = $active ? $pos : null;
			$now['historical_position']    = $active ? null : $pos;
			$now['ranking_active']         = $active;
			$now['next_tracks_extended']   = $next;
			$now['next_tracks']            = array_slice( $next, 0, 5 );
			$now['next_position']          = $next[0]['position'] ?? null;
			$now['next_artist']            = $next[0]['artist'] ?? null;
			$now['next_title']             = $next[0]['title'] ?? null;

			if ( $active ) {
				$now += self::history_for( $edition, $rij['artist'], $rij['title'] );
			}
		}

		return $now;
	}

	/**
	 * @return array{kind: string, artist: ?string, title: ?string}
	 */
	public static function classify_stream_title( string $value ): array {
		$value = trim( $value );
		if ( '' === $value ) {
			return array( 'kind' => 'unknown', 'artist' => null, 'title' => null );
		}

		$marker = preg_replace( '/^npo\s+radio\s*2\s*[:|–—-]\s*/i', '', $value );
		$marker = mb_strtolower( preg_replace( '/\s+/', ' ', (string) $marker ) );

		if ( in_array( $marker, array( 'reclame', 'ster reclame', 'ster-reclame', 'ster - reclame', 'sterblok', 'reclameblok', 'ster reclameblok' ), true ) ) {
			return array( 'kind' => 'advertisement', 'artist' => null, 'title' => null );
		}
		if ( in_array( $marker, array( 'nos journaal', 'nos radiojournaal', 'nos nieuws', 'nos - journaal', 'nos - nieuws', 'nos nieuwsbulletin', 'nos radio nieuws' ), true ) ) {
			return array( 'kind' => 'news', 'artist' => null, 'title' => null );
		}
		if ( preg_match( '/^npo\s+radio\s*2(?:$|\s|[:|–—-])/i', $value ) ) {
			return array( 'kind' => 'program', 'artist' => null, 'title' => null );
		}

		$delen = preg_split( '/\s+[-–—]\s+/', $value, 2 );
		if ( 2 === count( $delen ) && '' !== trim( $delen[0] ) && '' !== trim( $delen[1] ) ) {
			return array( 'kind' => 'music', 'artist' => trim( $delen[0] ), 'title' => trim( $delen[1] ) );
		}

		return array( 'kind' => 'unknown', 'artist' => null, 'title' => null );
	}

	/**
	 * @return array{current: ?array<string, mixed>, tracks: array<int, array<string, mixed>>, timeline: array<int, array<string, mixed>>}
	 */
	public static function live_state(): array {
		$state = get_option( 'npo_top2000_live' );
		if ( ! is_array( $state ) || ! isset( $state['current'] ) ) {
			$state = array( 'current' => null, 'tracks' => array(), 'timeline' => array() );
		}

		return $state;
	}

	/**
	 * Legt vast welk lijstnummer nu echt draait, zonder onwaargenomen nummers te verzinnen.
	 */
	public static function advance_live( ?array $nu = null ): void {
		if ( 'live' !== self::phase() && ! self::test_active() ) {
			return;
		}

		$nu = $nu ? $nu : self::live_now();
		if ( empty( $nu['matched'] ) || ! is_int( $nu['position'] ) || $nu['position'] < 1 || $nu['position'] > 2000 ) {
			return;
		}
		if ( ! isset( $nu['artist'], $nu['title'] ) || '' === trim( (string) $nu['artist'] ) || '' === trim( (string) $nu['title'] ) ) {
			return;
		}

		$state   = self::live_state();
		$current = $state['current'];
		$edition = (int) $nu['list_year'];
		$track   = array(
			'year'     => $edition,
			'position' => (int) $nu['position'],
			'artist'   => (string) $nu['artist'],
			'title'    => (string) $nu['title'],
		);

		if ( is_array( $current ) ) {
			$nieuw = $track['year'] > (int) $current['year'];
			if ( ! $nieuw && ( $track['year'] !== (int) $current['year'] || $track['position'] >= (int) $current['position'] ) ) {
				return;
			}
		} else {
			$nieuw = true;
		}

		$waargenomen = $track + array( 'observed_at' => ( new DateTimeImmutable( 'now', self::tz() ) )->format( DATE_ATOM ) );

		$tracks = array();
		if ( ! $nieuw && is_array( $current ) ) {
			$tracks[] = $current;
			foreach ( (array) $state['tracks'] as $oud ) {
				if ( count( $tracks ) >= 3 ) {
					break;
				}
				if ( (int) ( $oud['year'] ?? 0 ) === (int) $current['year'] && (int) ( $oud['position'] ?? 0 ) !== (int) $current['position'] ) {
					$tracks[] = $oud;
				}
			}
		}

		$timeline = array( $waargenomen );
		if ( ! $nieuw ) {
			$timeline = array_merge( $timeline, array_slice( (array) $state['timeline'], 0, 1999 ) );
		}

		update_option(
			'npo_top2000_live',
			array(
				'current'  => $track,
				'tracks'   => $tracks,
				'timeline' => $timeline,
			),
			false
		);
	}

	/**
	 * Werkelijk gedraaide nummers, in de volgorde waarin ze gedraaid zijn.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function completed_tracks( int $limit = 50 ): array {
		$state   = self::live_state();
		$current = $state['current'];
		if ( ! is_array( $current ) ) {
			return array();
		}

		$rijen = array();
		foreach ( array_merge( (array) $state['timeline'], (array) $state['tracks'] ) as $t ) {
			if ( (int) ( $t['year'] ?? 0 ) !== (int) $current['year'] || (int) $t['position'] <= (int) $current['position'] ) {
				continue;
			}
			$rijen[ (int) $t['position'] ] = array(
				'year'     => (int) $t['year'],
				'position' => (int) $t['position'],
				'artist'   => (string) $t['artist'],
				'title'    => (string) $t['title'],
			);
		}

		ksort( $rijen );

		return array_slice( array_values( $rijen ), 0, max( 0, min( 50, $limit ) ) );
	}

	/* ------------------------------------------------------------------
	 * Stemlijsten
	 * --------------------------------------------------------------- */

	/**
	 * @return array<int, array<string, mixed>>
	 */
	public static function vote_lists( int $user_id ): array {
		$lijsten = get_user_meta( $user_id, 'npo_top2000_votelists', true );

		return is_array( $lijsten ) ? $lijsten : array();
	}

	public static function save_vote_lists( int $user_id, array $lijsten ): void {
		update_user_meta( $user_id, 'npo_top2000_votelists', array_slice( $lijsten, 0, self::VOTE_LIMIT ) );
	}

	/**
	 * @param array<int, array{artist: string, title: string}> $items
	 * @return array<int, array{artist: string, title: string}>|WP_Error
	 */
	public static function clean_votes( array $items ) {
		if ( count( $items ) < 1 || count( $items ) > self::VOTE_MAX ) {
			return new WP_Error( 'npo_votes', 'Kies 1 tot 35 nummers.' );
		}

		$uit  = array();
		$seen = array();
		foreach ( $items as $item ) {
			$artist = isset( $item['artist'] ) ? trim( (string) $item['artist'] ) : '';
			$title  = isset( $item['title'] ) ? trim( (string) $item['title'] ) : '';
			if ( '' === $artist || '' === $title || mb_strlen( $artist ) > 300 || mb_strlen( $title ) > 300 ) {
				return new WP_Error( 'npo_votes', 'Ongeldige artiest of titel.' );
			}
			$key = self::normalize_artist( $artist ) . '|' . self::normalize( $title );
			if ( '|' === $key || isset( $seen[ $key ] ) ) {
				return new WP_Error( 'npo_votes', 'Dubbel of ongeldig nummer.' );
			}
			$seen[ $key ] = true;
			$uit[]        = array( 'artist' => $artist, 'title' => $title );
		}

		return $uit;
	}

	/**
	 * Officiële NPO-stemlijstpagina uitlezen (Next.js payload).
	 *
	 * @return array<int, array{artist: string, title: string}>|WP_Error
	 */
	public static function import_vote_url( string $url ) {
		$url = trim( $url );
		if ( ! preg_match( '#^https://npo\.nl/luister/stem/npo-radio-2-top-2000-(\d{4})/inzending/([0-9a-fA-F]{8}(?:-[0-9a-fA-F]{4}){3}-[0-9a-fA-F]{12})$#', $url, $m ) ) {
			return new WP_Error( 'npo_votes', 'Gebruik een officiële NPO-stemlijstlink voor de ingestelde editie.' );
		}
		if ( (int) $m[1] !== self::year() ) {
			return new WP_Error( 'npo_votes', 'Gebruik een officiële NPO-stemlijstlink voor de ingestelde editie.' );
		}

		$response = wp_remote_get(
			$url,
			array(
				'timeout'             => 15,
				'redirection'         => 0,
				'limit_response_size' => 2 * 1024 * 1024,
				'headers'             => array( 'User-Agent' => 'Top2000-WordPress/1.0' ),
			)
		);
		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return new WP_Error( 'npo_votes', 'Stemlijst niet beschikbaar.' );
		}

		return self::parse_vote_page( (string) wp_remote_retrieve_body( $response ), $m[2] );
	}

	/**
	 * @return array<int, array{artist: string, title: string}>|WP_Error
	 */
	public static function parse_vote_page( string $html, string $submission ) {
		$parts = array();
		if ( preg_match_all( '#<script[^>]*>(.*?)</script>#is', $html, $scripts ) ) {
			foreach ( $scripts[1] as $script ) {
				if ( preg_match_all( '/self\.__next_f\.push\((\[.*?\])\)\s*;?/s', $script, $matches ) ) {
					foreach ( $matches[1] as $raw ) {
						$frame = json_decode( $raw, true );
						if ( is_array( $frame ) && isset( $frame[0], $frame[1] ) && 1 === $frame[0] && is_string( $frame[1] ) ) {
							$parts[] = $frame[1];
						}
					}
				}
			}
		}

		$payload = implode( '', $parts );
		if ( '' === $payload || false === strpos( $payload, $submission ) ) {
			return new WP_Error( 'npo_votes', 'Onbekende inzending.' );
		}

		$found = array();
		foreach ( explode( "\n", $payload ) as $line ) {
			$pos = strpos( $line, ':' );
			if ( false === $pos ) {
				continue;
			}
			$value = json_decode( substr( $line, $pos + 1 ), true );
			if ( null === $value ) {
				continue;
			}
			self::walk_vote_payload( $value, $found );
		}

		if ( 1 !== count( $found ) ) {
			return new WP_Error( 'npo_votes', 'Stemlijst niet herkend. Gebruik handmatige invoer.' );
		}

		return self::clean_votes( $found[0] );
	}

	private static function walk_vote_payload( $node, array &$found, int $depth = 0 ): void {
		if ( $depth > 80 ) {
			return;
		}
		if ( is_array( $node ) ) {
			if ( isset( $node['tracks'] ) && is_array( $node['tracks'] ) && $node['tracks'] ) {
				$ok = true;
				foreach ( $node['tracks'] as $t ) {
					if ( ! is_array( $t ) || ! isset( $t['artist'], $t['title'] ) ) {
						$ok = false;
						break;
					}
				}
				if ( $ok ) {
					$found[] = $node['tracks'];
				}
			}
			foreach ( $node as $child ) {
				self::walk_vote_payload( $child, $found, $depth + 1 );
			}
		}
	}

	/**
	 * Live-uitvoeringen herkennen in stemlijsttitels (zoals de HA-versie).
	 *
	 * @return array{0: string, 1: string}|null
	 */
	public static function vote_live_variant( string $title ): ?array {
		$pat = '/^(.+?)\s*(?:\((live(?:\s+(?:from|at|in|on)\s+[^()]+)?)\)?|\[(live(?:\s+(?:from|at|in|on)\s+[^\[\]]+)?)\])/i';
		// Extra anker: de volledige titel moet eindigen na de live-credit.
		if ( ! preg_match( '/^(.+?)\s*(?:\((live(?:\s+(?:from|at|in|on)\s+[^()]+)?)\)|\[(live(?:\s+(?:from|at|in|on)\s+[^\[\]]+)?)\])\s*$/i', trim( $title ), $m ) ) {
			return null;
		}
		$base   = self::normalize( $m[1] );
		$credit = self::normalize( $m[2] ?? ( $m[3] ?? '' ) );

		return ( '' !== $base && '' !== $credit ) ? array( $base, $credit ) : null;
	}

	/**
	 * @return array<int, array<string, mixed>>
	 */
	public static function vote_lists_enriched( int $user_id ): array {
		$edition = self::year();
		$time    = get_user_meta( $user_id, 'npo_top2000_votes_tijd', true );
		$map     = self::row_map( $edition );

		$exact = array();
		$live  = array();
		foreach ( $map as $rij ) {
			$a = self::normalize_artist( $rij['artist'] );
			$exact[ $a . '|' . self::normalize( $rij['title'] ) ][] = $rij;
			$variant = self::vote_live_variant( $rij['title'] );
			if ( $variant ) {
				$live[ $a . '|' . $variant[0] ][] = array( $variant[1], $rij );
			}
		}

		$anchor  = self::anchor();
		$edition_year = (int) $edition;
		$uit     = array();

		foreach ( self::vote_lists( $user_id ) as $lijst ) {
			if ( (int) ( $lijst['year'] ?? 0 ) !== $edition_year ) {
				continue;
			}

			$entries = array();
			foreach ( (array) $lijst['tracks'] as $item ) {
				$a       = self::normalize_artist( (string) $item['artist'] );
				$t       = self::normalize( (string) $item['title'] );
				$matches = $exact[ $a . '|' . $t ] ?? array();

				if ( ! $matches ) {
					$variant = self::vote_live_variant( (string) $item['title'] );
					if ( $variant ) {
						list( $base, $credit ) = $variant;
						$kandidaten = $live[ $a . '|' . $base ] ?? array();
						if ( 1 === count( $kandidaten ) ) {
							$matches = ( $credit === 'live' || $kandidaten[0][0] === 'live' ) ? array( $kandidaten[0][1] ) : array();
						} elseif ( count( $kandidaten ) > 1 ) {
							$matches = array_map( static function ( $k ) {
								return $k[1];
							}, $kandidaten );
						}
					}
				}

				$matched = 1 === count( $matches ) ? $matches[0] : null;
				$positie = $matched ? (int) $matched['position'] : null;
				$display = array(
					'artist' => self::display_artist( (string) $item['artist'] ),
					'title'  => (string) $item['title'],
				);
				if ( $matched ) {
					$display = array(
						'artist' => self::display_artist( $matched['artist'] ),
						'title'  => $matched['title'],
					);
				}

				$entries[] = $display + array(
					'position'  => $positie,
					'ambiguous' => count( $matches ) > 1,
				) + ( $positie ? self::airtime_fields( $positie, $anchor ) : array(
					'broadcast_start' => null,
					'broadcast_end'   => null,
					'airtime_source'  => null,
					'estimated_time'  => null,
				) );
			}

			$uit[] = array(
				'id'     => (string) $lijst['id'],
				'label'  => (string) $lijst['label'],
				'year'   => $edition_year,
				'tracks' => $entries,
			);
		}

		return $uit;
	}

	/* ------------------------------------------------------------------
	 * Favorietenlijsten
	 * --------------------------------------------------------------- */

	public static function favorite_key( string $artist, string $title ): string {
		return self::normalize_artist( $artist ) . '|' . self::normalize( $title );
	}

	/**
	 * @return array<int, array<string, mixed>>
	 */
	public static function favorites_lists( int $user_id ): array {
		$lijsten = get_user_meta( $user_id, 'npo_top2000_favoritelists', true );
		if ( ! is_array( $lijsten ) ) {
			$lijsten = get_user_meta( $user_id, 'npo_top2000_favexamplelists', true );
		}
		if ( ! is_array( $lijsten ) ) {
			$lijsten = array();
			$oud     = get_user_meta( $user_id, 'npo_top2000_favorites', true );
			if ( is_array( $oud ) && $oud ) {
				$items = array();
				foreach ( $oud as $item ) {
					$items[] = array( 'artist' => (string) $item['artist'], 'title' => (string) $item['title'] );
				}
				$lijsten = array(
					array( 'id' => 'favorieten', 'label' => 'Favorieten', 'items' => $items ),
				);
			}
		}

		return $lijsten;
	}

	/**
	 * @param array<int, array<string, mixed>> $lijsten
	 */
	public static function save_favorites_lists( int $user_id, array $lijsten ): void {
		update_user_meta( $user_id, 'npo_top2000_favoritelists', array_slice( $lijsten, 0, 10 ) );
	}

	/**
	 * @return array<int, array<string, mixed>>
	 */
	public static function favorites_enriched( int $user_id ): array {
		$edition = self::year();
		$map     = self::row_map( $edition );
		$state   = self::live_state();
		$current = $state['current'];
		$actief  = is_array( $current ) && (int) $current['year'] === (int) $edition ? (int) $current['position'] : null;

		$uit = array();
		foreach ( self::favorites_lists( $user_id ) as $lijst ) {
			$items = array();
			foreach ( (array) ( $lijst['items'] ?? array() ) as $item ) {
				$artist = (string) ( $item['artist'] ?? '' );
				$title  = (string) ( $item['title'] ?? '' );
				$key    = self::favorite_key( $artist, $title );

				$gevonden = array();
				foreach ( $map as $rij ) {
					if ( '' === self::normalize( $title ) ) {
						if ( self::normalize_artist( $rij['artist'] ) === self::normalize_artist( $artist ) ) {
							$gevonden[] = $rij;
						}
					} elseif ( self::favorite_key( $rij['artist'], $rij['title'] ) === $key ) {
						$gevonden[] = $rij;
					}
				}

				$pos = 1 === count( $gevonden ) ? (int) $gevonden[0]['position'] : null;
				$items[] = array(
					'artist'   => self::display_artist( $artist ),
					'title'    => $title,
					'position' => $pos,
					'played'   => null !== $pos && null !== $actief ? $pos > $actief : null,
				);
			}

			$uit[] = array(
				'id'    => (string) $lijst['id'],
				'label' => (string) $lijst['label'],
				'items' => $items,
			);
		}

		return $uit;
	}
}