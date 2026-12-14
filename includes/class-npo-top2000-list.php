<?php
/**
 * Ranglijsten: import uit xlsx/csv, zoeken, inzichten, voortgang.
 *
 * @package NPO_Top2000
 */

defined( 'ABSPATH' ) || exit;

class NPO_Top2000_List {

	public static function table(): string {
		global $wpdb;

		return $wpdb->prefix . 'npo_top2000_entries';
	}

	public static function install(): void {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table   = self::table();
		$charset = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			edition smallint(5) unsigned NOT NULL,
			position smallint(5) unsigned NOT NULL,
			artist varchar(191) NOT NULL,
			title varchar(191) NOT NULL,
			release_year smallint(5) unsigned DEFAULT NULL,
			PRIMARY KEY  (id),
			KEY edition_position (edition,position),
			KEY edition_artist (edition,artist(64))
		) {$charset};";

		dbDelta( $sql );
	}

	/**
	 * @return array<int, array{edition: int, aantal: int}>
	 */
	public static function editions(): array {
		global $wpdb;

		$table = self::table();
		$rows  = $wpdb->get_results( "SELECT edition, COUNT(*) AS aantal FROM {$table} GROUP BY edition ORDER BY edition DESC", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		return array_map(
			static function ( $row ) {
				return array(
					'edition' => (int) $row['edition'],
					'aantal'  => (int) $row['aantal'],
				);
			},
			is_array( $rows ) ? $rows : array()
		);
	}

	public static function latest_edition(): int {
		$edities = self::editions();

		return $edities ? (int) $edities[0]['edition'] : 0;
	}

	public static function count( int $edition ): int {
		global $wpdb;

		$table = self::table();

		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE edition = %d", $edition ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	public static function unique_artists( int $edition ): int {
		global $wpdb;

		$table = self::table();

		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT artist) FROM {$table} WHERE edition = %d", $edition ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * @return array<int, array<string, mixed>>
	 */
	public static function entries( int $edition, string $zoek = '', int $offset = 0, int $limit = 50 ): array {
		global $wpdb;

		$table = self::table();
		$limit = max( 1, min( 200, $limit ) );

		if ( '' !== $zoek ) {
			$like = '%' . $wpdb->esc_like( $zoek ) . '%';
			$sql  = $wpdb->prepare(
				"SELECT id, position, artist, title, release_year FROM {$table} WHERE edition = %d AND ( artist LIKE %s OR title LIKE %s ) ORDER BY position ASC LIMIT %d OFFSET %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$edition,
				$like,
				$like,
				$limit,
				$offset
			);
		} else {
			$sql = $wpdb->prepare(
				"SELECT id, position, artist, title, release_year FROM {$table} WHERE edition = %d ORDER BY position ASC LIMIT %d OFFSET %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$edition,
				$limit,
				$offset
			);
		}

		$rows = $wpdb->get_results( $sql, ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared

		return is_array( $rows ) ? $rows : array();
	}

	public static function count_search( int $edition, string $zoek ): int {
		global $wpdb;

		if ( '' === $zoek ) {
			return self::count( $edition );
		}

		$table = self::table();
		$like  = '%' . $wpdb->esc_like( $zoek ) . '%';

		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$table} WHERE edition = %d AND ( artist LIKE %s OR title LIKE %s )", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$edition,
				$like,
				$like
			)
		);
	}

	public static function positions( int $edition, int $from, int $to ): array {
		global $wpdb;

		$table = self::table();
		$rows  = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, position, artist, title, release_year FROM {$table} WHERE edition = %d AND position BETWEEN %d AND %d ORDER BY position ASC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$edition,
				$from,
				$to
			),
			ARRAY_A
		);

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Aantal noteringen per artiest, aflopend.
	 *
	 * @return array<int, array{label: string, aantal: int}>
	 */
	public static function artists( int $edition, int $offset = 0, int $limit = 5 ): array {
		global $wpdb;

		$table = self::table();
		$rows  = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT artist AS label, COUNT(*) AS aantal FROM {$table} WHERE edition = %d GROUP BY artist ORDER BY aantal DESC, label ASC LIMIT %d OFFSET %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$edition,
				max( 1, min( 50, $limit ) ),
				max( 0, $offset )
			),
			ARRAY_A
		);

		return array_map(
			static function ( $row ) {
				return array(
					'label'  => (string) $row['label'],
					'aantal' => (int) $row['aantal'],
				);
			},
			is_array( $rows ) ? $rows : array()
		);
	}

	/**
	 * Noteringen per decennium.
	 *
	 * @return array<int, array{label: string, aantal: int}>
	 */
	public static function decades( int $edition ): array {
		global $wpdb;

		$table = self::table();
		$rows  = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT (FLOOR(release_year/10)*10) AS decennium, COUNT(*) AS aantal FROM {$table} WHERE edition = %d AND release_year IS NOT NULL AND release_year > 0 GROUP BY decennium ORDER BY decennium ASC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$edition
			),
			ARRAY_A
		);

		$uit = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$dec   = (int) $row['decennium'];
			$uit[] = array(
				'label'  => $dec . "'s",
				'aantal' => (int) $row['aantal'],
			);
		}

		return $uit;
	}

	/**
	 * Stijgers, dalers, nieuw en verdwenen tussen twee edities.
	 *
	 * @return array{stijgers: array<int, array<string, mixed>>, dalers: array<int, array<string, mixed>>, nieuw: int, verdwenen: int}
	 */
	public static function movers( int $edition ): array {
		global $wpdb;

		$table  = self::table();
		$vorige = (int) $wpdb->get_var( $wpdb->prepare( "SELECT MAX(edition) FROM {$table} WHERE edition < %d", $edition ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		if ( ! $vorige ) {
			return array(
				'stijgers'  => array(),
				'dalers'    => array(),
				'nieuw'     => 0,
				'verdwenen' => 0,
			);
		}

		$stijgers = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT a.artist, a.title, a.position AS nu, b.position AS toen FROM {$table} a JOIN {$table} b ON a.artist = b.artist AND a.title = b.title AND b.edition = %d WHERE a.edition = %d AND a.position < b.position ORDER BY (b.position - a.position) DESC LIMIT 5", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$vorige,
				$edition
			),
			ARRAY_A
		);

		$dalers = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT a.artist, a.title, a.position AS nu, b.position AS toen FROM {$table} a JOIN {$table} b ON a.artist = b.artist AND a.title = b.title AND b.edition = %d WHERE a.edition = %d AND a.position > b.position ORDER BY (a.position - b.position) DESC LIMIT 5", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$vorige,
				$edition
			),
			ARRAY_A
		);

		$nieuw = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$table} a WHERE a.edition = %d AND NOT EXISTS (SELECT 1 FROM {$table} b WHERE b.edition = %d AND b.artist = a.artist AND b.title = a.title)", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$edition,
				$vorige
			)
		);

		return array(
			'stijgers'  => is_array( $stijgers ) ? $stijgers : array(),
			'dalers'    => is_array( $dalers ) ? $dalers : array(),
			'nieuw'     => $nieuw,
			'verdwenen' => (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COUNT(*) FROM {$table} b WHERE b.edition = %d AND NOT EXISTS (SELECT 1 FROM {$table} a WHERE a.edition = %d AND a.artist = b.artist AND a.title = b.title)", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$vorige,
					$edition
				)
			),
			'vorige'    => $vorige,
		);
	}

	/**
	 * Hoeveel van de gedraaide nummers staan in de lijst van deze editie.
	 *
	 * @param array<int, string> $gespeeld normalized "artiest|titel".
	 * @return array{gedraaid: int, in_lijst: int, totaal: int}
	 */
	/**
	 * De daadwerkelijk gedraaide noteringen uit de lijst, in volgorde van spelen.
	 *
	 * @param array<int, string> $gespeeld normalized "artiest|titel".
	 * @return array<int, array<string, mixed>>
	 */
	public static function played_rows( array $gespeeld, int $edition ): array {
		global $wpdb;

		if ( ! $gespeeld ) {
			return array();
		}

		$table  = self::table();
		$rijen  = $wpdb->get_results( $wpdb->prepare( "SELECT position, artist, title, release_year FROM {$table} WHERE edition = %d", $edition ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$tabel  = array();
		foreach ( is_array( $rijen ) ? $rijen : array() as $rij ) {
			$tabel[ self::normalize( $rij['artist'] . '|' . $rij['title'] ) ] = $rij;
		}

		$uit = array();
		foreach ( $gespeeld as $sleutel ) {
			if ( isset( $tabel[ $sleutel ] ) ) {
				$uit[] = $tabel[ $sleutel ];
			}
		}

		return $uit;
	}

	public static function progress( array $gespeeld, int $edition ): array {
		global $wpdb;

		$totaal = self::count( $edition );

		if ( ! $gespeeld || ! $totaal ) {
			return array( 'gedraaid' => 0, 'in_lijst' => 0, 'totaal' => $totaal );
		}

		$table   = self::table();
		$in_lijst = 0;
		$rijen   = $wpdb->get_results( $wpdb->prepare( "SELECT artist, title FROM {$table} WHERE edition = %d", $edition ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		$sleutels = array();
		foreach ( is_array( $rijen ) ? $rijen : array() as $rij ) {
			$sleutels[ self::normalize( $rij['artist'] . '|' . $rij['title'] ) ] = true;
		}

		foreach ( $gespeeld as $sleutel ) {
			if ( isset( $sleutels[ $sleutel ] ) ) {
				$in_lijst++;
			}
		}

		return array(
			'gedraaid' => count( $gespeeld ),
			'in_lijst' => $in_lijst,
			'totaal'   => $totaal,
		);
	}

	public static function normalize( string $tekst ): string {
		$tekst = strtolower( remove_accents( $tekst ) );
		$tekst = preg_replace( '/[^a-z0-9|]+/', '', $tekst );

		return (string) $tekst;
	}

	/* ---------------------------------------------------------------------
	 * Import
	 * ------------------------------------------------------------------ */

	public static function wipe_edition( int $edition ): int {
		global $wpdb;

		return (int) $wpdb->delete( self::table(), array( 'edition' => $edition ), array( '%d' ) );
	}

	/**
	 * @param array<int, array{position: int, artist: string, title: string, year: int|null}> $rijen
	 */
	public static function insert_rows( int $edition, array $rijen ): int {
		global $wpdb;

		$table   = self::table();
		$gedaan  = 0;
		$chunks  = array_chunk( $rijen, 200 );

		foreach ( $chunks as $chunk ) {
			$waarden = array();
			foreach ( $chunk as $rij ) {
				$args   = array( $edition, $rij['position'], mb_substr( $rij['artist'], 0, 190 ), mb_substr( $rij['title'], 0, 190 ) );
				$format = '(%d,%d,%s,%s,';

				if ( ! empty( $rij['year'] ) ) {
					$format .= '%d)';
					$args[]  = (int) $rij['year'];
				} else {
					$format .= 'NULL)';
				}

				$waarden[] = $wpdb->prepare( $format, $args ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			}

			$sql = "INSERT INTO {$table} (edition, position, artist, title, release_year) VALUES " . implode( ',', $waarden );
			$res = $wpdb->query( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			if ( false !== $res ) {
				$gedaan += count( $chunk );
			}
		}

		return $gedaan;
	}

	/**
	 * Officiële downloadadressen van NPO Radio 2.
	 *
	 * @return array<int, string>
	 */
	public static function official_urls(): array {
		return array(
			2020 => 'https://cms-assets.nporadio.nl/npoRadio2/TOP-2000-2020.xlsx',
			2021 => 'https://cms-assets.nporadio.nl/npoRadio2/TOP-2000-2021.xlsx?v=1639653660',
			2022 => 'https://cms-assets.nporadio.nl/npoRadio2/NPORadio2Top2000-2022.xlsx?v=1671017631',
			2023 => 'https://cms-assets.nporadio.nl/npoRadio2/Top-2000-2023.xlsx?v=1702626713',
			2024 => 'https://cms-assets.nporadio.nl/npoRadio2/NPO-Radio-2-Top-2000-2024.xlsx?v=1733863989',
			2025 => 'https://cms-assets.nporadio.nl/npoRadio2/TOP2000-2025.xls?v=1765830938',
		);
	}

	/**
	 * Historische database van Top 2000 Database (Erwin Groenhof), 1999 tot 2025.
	 */
	const ARCHIVE_URL = 'https://top2000database.wordpress.com/wp-content/uploads/2025/12/251225-top-2000-database-2025.xlsx';

	/**
	 * Leest een officieel lijstbestand (xlsx of xls) en slaat het op.
	 *
	 * @param string $bytes Bestandsinhoud.
	 * @param int    $jaar  Editie, 0 om hem uit het bestand te halen.
	 * @return array{edition: int, aantal: int}|WP_Error
	 */
	public static function import_official( string $bytes, int $jaar = 0 ) {
		$rijen = NPO_Top2000_Excel::rows( $bytes );
		if ( is_wp_error( $rijen ) ) {
			return $rijen;
		}

		$header_inhoud = array( 'notering', 'positie', 'rang', 'nummer', 'plaats' );
		$artiest_kol   = array( 'artiest', 'artist' );
		$titel_kol     = array( 'titel', 'title' );
		$jaar_kol      = array( 'jaar', 'jaartal', 'year', 'releasejaar' );

		$kop_rij   = null;
		$kolommen  = array();
		$gevonden  = 0;

		foreach ( array_slice( $rijen, 0, 12 ) as $index => $rij ) {
			$laag = array_map(
				static function ( $v ) {
					return strtolower( trim( (string) $v ) );
				},
				$rij
			);

			$pos = null;
			$kun = array();
			foreach ( $laag as $k => $v ) {
				if ( null === $pos && in_array( $v, $header_inhoud, true ) ) {
					$pos = $k;
				}
				if ( in_array( $v, $artiest_kol, true ) ) {
					$kun['artist'] = $k;
				}
				if ( in_array( $v, $titel_kol, true ) ) {
					$kun['title'] = $k;
				}
				if ( in_array( $v, $jaar_kol, true ) ) {
					$kun['year'] = $k;
				}
			}

			if ( null !== $pos && isset( $kun['artist'], $kun['title'] ) ) {
				$kolommen = array_merge( array( 'position' => $pos ), $kun );
				$kop_rij  = $index;
				break;
			}
		}

		if ( null === $kop_rij ) {
			return new WP_Error( 'npo_lijst', 'Geen kopregel met Notering, Artiest en Titel gevonden.' );
		}

		if ( ! $jaar ) {
			foreach ( array_slice( $rijen, 0, $kop_rij ) as $rij ) {
				$tekst = implode( ' ', array_map( 'strval', $rij ) );
				if ( preg_match( '/top\s*[-_.]?\s*2000[^0-9]{0,6}(\d{4})/i', $tekst, $m ) ) {
					$jaar = (int) $m[1];
					break;
				}
			}
		}

		if ( ! $jaar ) {
			return new WP_Error( 'npo_lijst', 'Het jaartal van de editie is niet gevonden. Vul het jaar in.' );
		}

		$nummers = array();
		foreach ( array_slice( $rijen, $kop_rij + 1 ) as $rij ) {
			$positie = (int) preg_replace( '/[^0-9]/', '', (string) ( $rij[ $kolommen['position'] ] ?? '' ) );
			$artiest = trim( (string) ( $rij[ $kolommen['artist'] ] ?? '' ) );
			$titel   = trim( (string) ( $rij[ $kolommen['title'] ] ?? '' ) );

			if ( $positie < 1 || $positie > 2000 || '' === $artiest || '' === $titel ) {
				continue;
			}

			$jr = null;
			if ( isset( $kolommen['year'] ) ) {
				$kaal = preg_replace( '/[^0-9]/', '', (string) ( $rij[ $kolommen['year'] ] ?? '' ) );
				if ( '' !== $kaal ) {
					$jr = (int) $kaal;
				}
			}

			$nummers[] = array(
				'position' => $positie,
				'artist'   => $artiest,
				'title'    => $titel,
				'year'     => $jr,
			);
		}

		$posities = array_column( $nummers, 'position' );
		if ( count( $nummers ) < 1 || count( array_unique( $posities ) ) !== count( $nummers ) ) {
			return new WP_Error( 'npo_lijst', 'De lijst bevat dubbele of ontbrekende plekken.' );
		}

		self::store_edition( $jaar, $nummers );

		return array(
			'edition' => $jaar,
			'aantal'  => count( $nummers ),
		);
	}

	/**
	 * Vervangt een editie in een keer.
	 *
	 * @param array<int, array{position: int, artist: string, title: string, year: int|null}> $rijen
	 */
	public static function store_edition( int $edition, array $rijen ): void {
		self::wipe_edition( $edition );
		self::insert_rows( $edition, $rijen );
	}

	/**
	 * @return array<int, int> editie => aantal noteringen.
	 */
	public static function imported_map(): array {
		$map = array();
		foreach ( self::editions() as $rij ) {
			$map[ (int) $rij['edition'] ] = (int) $rij['aantal'];
		}
		return $map;
	}

	public static function import_xlsx( string $pad ) {
		if ( ! class_exists( 'ZipArchive' ) ) {
			return new WP_Error( 'npo_zip', 'De zip-extensie van PHP ontbreekt, xlsx kan niet gelezen worden.' );
		}

		$zip = new ZipArchive();
		if ( true !== $zip->open( $pad ) ) {
			return new WP_Error( 'npo_zip', 'Kon het xlsx-bestand niet openen.' );
		}

		$shared = array();
		$xml    = $zip->getFromName( 'xl/sharedStrings.xml' );
		if ( is_string( $xml ) && '' !== $xml ) {
			$doc = simplexml_load_string( $xml );
			if ( $doc ) {
				foreach ( $doc->si as $si ) {
					$tekst = '';
					foreach ( $si->xpath( './/*[local-name()="t"]' ) as $t ) {
						$tekst .= (string) $t;
					}
					$shared[] = $tekst;
				}
			}
		}

		$edities  = array();
		$bestand  = 0;
		$sheetnum = 1;
		while ( false !== ( $sheet = $zip->getFromName( 'xl/worksheets/sheet' . $sheetnum . '.xml' ) ) ) {
			$sheetnum++;
			if ( ! is_string( $sheet ) || '' === $sheet ) {
				continue;
			}

			$doc = simplexml_load_string( $sheet );
			if ( ! $doc ) {
				continue;
			}

			$editie = null;
			$rijen  = array();

			foreach ( $doc->sheetData->row as $row ) {
				$waarden = array();
				foreach ( $row->c as $cel ) {
					$type = (string) $cel['t'];
					$v    = $cel->v;
					if ( 's' === $type ) {
						$waarden[] = isset( $shared[ (int) $v ] ) ? $shared[ (int) $v ] : '';
					} elseif ( 'inlineStr' === $type ) {
						$in = $cel->is;
						$waarden[] = $in ? (string) $in->t : '';
					} else {
						$waarden[] = null === $v ? '' : (string) $v;
					}
				}

				$eerste = trim( (string) ( $waarden[0] ?? '' ) );

				if ( preg_match( '/^notering\s+(\d{4})$/i', $eerste, $m ) ) {
					$editie = (int) $m[1];
					continue;
				}

				if ( ! $editie ) {
					continue;
				}

				$positie = (int) ( $waarden[0] ?? 0 );
				if ( $positie < 1 || $positie > 2000 ) {
					continue;
				}

				$rijen[] = array(
					'position' => $positie,
					'artist'   => trim( (string) ( $waarden[1] ?? '' ) ),
					'title'    => trim( (string) ( $waarden[2] ?? '' ) ),
					'year'     => (int) ( $waarden[3] ?? 0 ) ?: null,
				);
			}

			if ( $editie && $rijen ) {
				self::wipe_edition( $editie );
				$edities[ $editie ] = self::insert_rows( $editie, $rijen );
				$bestand++;
			}
		}

		$zip->close();

		if ( ! $edities ) {
			return new WP_Error( 'npo_xlsx', 'Geen sheets met "Notering <jaar>" gevonden in dit bestand.' );
		}

		return array(
			'edities' => $edities,
			'sheets'  => $bestand,
		);
	}

	/**
	 * @return array<string, mixed>|WP_Error
	 */
	public static function import_csv( string $pad, int $editie ) {
		$fh = fopen( $pad, 'r' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		if ( ! $fh ) {
			return new WP_Error( 'npo_csv', 'Kon het csv-bestand niet lezen.' );
		}

		$rijen = array();
		$kop   = true;

		while ( false !== ( $regel = fgetcsv( $fh, 4096, ';' ) ) ) {
			if ( $kop ) {
				$kop = false;
				if ( preg_match( '/positie|notering|artist|artiest/i', implode( ' ', array_map( 'strval', $regel ) ) ) ) {
					continue;
				}
			}

			if ( ! isset( $regel[0], $regel[1], $regel[2] ) ) {
				continue;
			}

			$positie = (int) $regel[0];
			if ( $positie < 1 || $positie > 2000 ) {
				continue;
			}

			$rijen[] = array(
				'position' => $positie,
				'artist'   => trim( (string) $regel[1] ),
				'title'    => trim( (string) $regel[2] ),
				'year'     => isset( $regel[3] ) ? ( (int) $regel[3] ?: null ) : null,
			);
		}

		fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions

		if ( ! $rijen ) {
			return new WP_Error( 'npo_csv', 'Geen bruikbare regels gevonden. Verwacht: positie;artiest;titel;jaar' );
		}

		self::wipe_edition( $editie );
		$gedaan = self::insert_rows( $editie, $rijen );

		return array( 'edities' => array( $editie => $gedaan ) );
	}
}
