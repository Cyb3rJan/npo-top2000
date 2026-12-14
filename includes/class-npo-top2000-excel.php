<?php
/**
 * Lezer voor de Excel-bestanden van NPO Radio 2 (xlsx en oud .xls).
 *
 * @package NPO_Top2000
 */

defined( 'ABSPATH' ) || exit;

/**
 * Minimale lezer, zonder externe bibliotheken, genoeg voor de
 * ranglijsten van NPO Radio 2: één blad met vier kolommen.
 */
class NPO_Top2000_Excel {

	/**
	 * Geeft de rijen van het eerste werkblad.
	 *
	 * @param string $bytes Bestandsinhoud.
	 * @return array<int, array<int, string|int|float|null>>|WP_Error
	 */
	public static function rows( string $bytes ) {
		if ( '' === $bytes || strlen( $bytes ) > 10 * 1024 * 1024 ) {
			return new WP_Error( 'npo_excel', 'Leeg bestand of groter dan 10 MB.' );
		}

		$kop = substr( $bytes, 0, 4 );

		if ( "PK\x03\x04" === $kop ) {
			return self::xlsx( $bytes );
		}

		if ( "\xD0\xCF\x11\xE0" === $kop ) {
			return self::xls( $bytes );
		}

		return new WP_Error( 'npo_excel', 'Onbekend bestandsformaat, geen xlsx en geen xls.' );
	}

	/* ---------------------------------------------------------------------
	 * xlsx
	 * ------------------------------------------------------------------ */

	/**
	 * @param string $bytes
	 * @return array<int, array<int, string|int|float|null>>|WP_Error
	 */
	private static function xlsx( string $bytes ) {
		if ( ! class_exists( 'ZipArchive' ) ) {
			return new WP_Error( 'npo_excel', 'De zip-extensie van PHP ontbreekt.' );
		}

		$tmp = wp_tempnam( 'npo-top2000.xlsx' );
		if ( ! $tmp || strlen( $bytes ) !== (int) file_put_contents( $tmp, $bytes ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
			return new WP_Error( 'npo_excel', 'Tijdelijk bestand opslaan lukte niet.' );
		}

		$zip = new ZipArchive();
		if ( true !== $zip->open( $tmp ) ) {
			wp_delete_file( $tmp );
			return new WP_Error( 'npo_excel', 'xlsx openen lukte niet.' );
		}

		$shared = array();
		$xml    = $zip->getFromName( 'xl/sharedStrings.xml' );
		if ( is_string( $xml ) ) {
			$doc = simplexml_load_string( $xml );
			if ( $doc ) {
				foreach ( $doc->si as $si ) {
					$tekst = '';
					foreach ( $si->xpath( './/*[local-name()="t"]' ) as $deel ) {
						$tekst .= (string) $deel;
					}
					$shared[] = $tekst;
				}
			}
		}

		$sheet = $zip->getFromName( 'xl/worksheets/sheet1.xml' );
		$zip->close();
		wp_delete_file( $tmp );

		if ( ! is_string( $sheet ) || '' === $sheet ) {
			return new WP_Error( 'npo_excel', 'Geen werkblad gevonden in het xlsx-bestand.' );
		}

		$doc = simplexml_load_string( $sheet );
		if ( ! $doc ) {
			return new WP_Error( 'npo_excel', 'Werkblad lezen lukte niet.' );
		}

		$rijen = array();
		foreach ( $doc->sheetData->row as $row ) {
			$waarden = array();
			foreach ( $row->c as $cel ) {
				$type = (string) $cel['t'];
				$v    = $cel->v;

				if ( 's' === $type ) {
					$waarden[] = $shared[ (int) $v ] ?? '';
				} elseif ( 'inlineStr' === $type ) {
					$waarden[] = $cel->is ? (string) $cel->is->t : '';
				} else {
					$waarden[] = null === $v ? '' : (string) $v;
				}
			}
			$rijen[] = $waarden;
		}

		return $rijen;
	}

	/* ---------------------------------------------------------------------
	 * xls (BIFF8 in een OLE2-container)
	 * ------------------------------------------------------------------ */

	/**
	 * @param string $bytes
	 * @return array<int, array<int, string|int|float|null>>|WP_Error
	 */
	private static function xls( string $bytes ) {
		$boek = self::ole_stream( $bytes, array( 'Workbook', 'Book' ) );
		if ( null === $boek ) {
			return new WP_Error( 'npo_excel', 'De werkmapstroom is niet gevonden in het xls-bestand.' );
		}

		$sst        = array();
		$blad_offset = null;
		$lengte     = strlen( $boek );
		$pos        = 0;

		while ( $pos + 4 <= $lengte ) {
			$id     = self::le16( $boek, $pos );
			$sz     = self::le16( $boek, $pos + 2 );
			$data   = substr( $boek, $pos + 4, $sz );
			$offset = $pos;
			$pos   += 4 + $sz;

			if ( 0x0085 === $id && null === $blad_offset && $sz >= 6 ) { // BOUNDSHEET.
				$start = self::le32( $data, 0 );
				$type  = ord( $data[5] );
				if ( 0 === $type ) {
					$blad_offset = $start;
				}
			} elseif ( 0x00FC === $id ) {
				$delen = array( $data );
				while ( $pos + 4 <= $lengte && 0x003C === self::le16( $boek, $pos ) ) { // CONTINUE.
					$csz    = self::le16( $boek, $pos + 2 );
					$delen[] = substr( $boek, $pos + 4, $csz );
					$pos   += 4 + $csz;
				}
				$sst = self::sst( $delen );
			} elseif ( null !== $blad_offset && $offset >= $blad_offset && 0x000A === $id ) {
				break;
			} elseif ( null !== $blad_offset && $offset < $blad_offset && 0x000A === $id ) {
				continue;
			}
		}

		if ( null === $blad_offset || $blad_offset >= $lengte ) {
			return new WP_Error( 'npo_excel', 'Geen werkblad gevonden in het xls-bestand.' );
		}

		$cellen = array();
		$pos    = $blad_offset;

		while ( $pos + 4 <= $lengte ) {
			$id   = self::le16( $boek, $pos );
			$sz   = self::le16( $boek, $pos + 2 );
			$data = substr( $boek, $pos + 4, $sz );
			$pos += 4 + $sz;

			if ( 0x000A === $id ) { // EOF.
				break;
			}

			if ( 0x00FD === $id && $sz >= 10 ) { // LABELSST.
				$rij = self::le16( $data, 0 );
				$kol = self::le16( $data, 2 );
				$idx = self::le32( $data, 6 );
				$cellen[ $rij ][ $kol ] = $sst[ $idx ] ?? '';
			} elseif ( 0x0203 === $id && $sz >= 14 ) { // NUMBER.
				$rij = self::le16( $data, 0 );
				$kol = self::le16( $data, 2 );
				$num = unpack( 'd', substr( $data, 6, 8 ) );
				$cellen[ $rij ][ $kol ] = $num[1];
			} elseif ( 0x027E === $id && $sz >= 10 ) { // RK.
				$rij = self::le16( $data, 0 );
				$kol = self::le16( $data, 2 );
				$cellen[ $rij ][ $kol ] = self::rk( self::le32( $data, 6 ) );
			} elseif ( 0x00BD === $id && $sz >= 6 ) { // MULRK.
				$rij = self::le16( $data, 0 );
				$kol = self::le16( $data, 2 );
				$n   = intdiv( $sz - 6, 6 );
				for ( $i = 0; $i < $n; $i++ ) {
					$cellen[ $rij ][ $kol + $i ] = self::rk( self::le32( $data, 4 + $i * 6 + 2 ) );
				}
			} elseif ( 0x0204 === $id && $sz >= 8 ) { // LABEL (BIFF5).
				$rij = self::le16( $data, 0 );
				$kol = self::le16( $data, 2 );
				$cch = ord( $data[6] );
				$cellen[ $rij ][ $kol ] = substr( $data, 7, $cch );
			}
		}

		if ( ! $cellen ) {
			return new WP_Error( 'npo_excel', 'Geen cellen gevonden in het xls-bestand.' );
		}

		ksort( $cellen );
		$rijen = array();
		foreach ( $cellen as $rij => $kolommen ) {
			ksort( $kolommen );
			$laatste = max( array_keys( $kolommen ) );
			$waarden = array();
			for ( $k = 0; $k <= $laatste; $k++ ) {
				$waarden[] = $kolommen[ $k ] ?? '';
			}
			$rijen[ $rij ] = $waarden;
		}

		return array_values( $rijen );
	}

	/**
	 * @param int $rk
	 * @return int|float
	 */
	private static function rk( int $rk ) {
		$delen100 = (bool) ( $rk & 0x01 );
		$is_int   = (bool) ( $rk & 0x02 );

		if ( $is_int ) {
			$waarde = $rk >> 2;
			if ( $waarde & 0x20000000 ) {
				$waarde -= 0x40000000;
			}
		} else {
			$hoog    = pack( 'V', $rk & 0xFFFFFFFC );
			$dubbel  = unpack( 'd', "\0\0\0\0" . $hoog );
			$waarde  = $dubbel[1];
		}

		return $delen100 ? $waarde / 100 : $waarde;
	}

	/**
	 * Gedeelde tekenreeksen uit de SST-record en zijn opvolgers.
	 *
	 * @param array<int, string> $delen
	 * @return array<int, string>
	 */
	private static function sst( array $delen ): array {
		$ci   = 0;
		$off  = 0;
		$n    = count( $delen );
		$uitlees = static function ( int $aantal ) use ( &$ci, &$off, $delen, $n ): string {
			$uit = '';
			while ( $aantal > 0 && $ci < $n ) {
				$stuk = substr( $delen[ $ci ], $off, $aantal );
				$uit .= $stuk;
				$off += strlen( $stuk );
				$aantal -= strlen( $stuk );
				if ( $aantal > 0 ) {
					$ci++;
					$off = 0;
				}
			}
			return $uit;
		};

		if ( strlen( $delen[0] ) < 8 ) {
			return array();
		}

		$uitlees( 4 ); // totaal aantal.
		$uniek = self::le32( $uitlees( 4 ), 0 );
		$uit   = array();

		for ( $s = 0; $s < $uniek && $ci < $n; $s++ ) {
			$kop   = $uitlees( 3 );
			if ( strlen( $kop ) < 3 ) {
				break;
			}
			$cch   = self::le16( $kop, 0 );
			$grbit = ord( $kop[2] );
			$breed = (bool) ( $grbit & 0x01 );
			$lang  = (bool) ( $grbit & 0x08 );
			$ext   = (bool) ( $grbit & 0x04 );

			if ( $lang ) {
				$uitlees( 2 );
			}
			if ( $ext ) {
				$uitlees( 4 );
			}

			$tekst   = '';
			$over    = $cch;

			while ( $over > 0 && $ci < $n ) {
				$ruimte = strlen( $delen[ $ci ] ) - $off;

				if ( $ruimte <= 0 ) {
					$ci++;
					$off = 0;
					if ( $ci >= $n ) {
						break;
					}
					$vlag = ord( $delen[ $ci ][0] );
					$breed = (bool) ( $vlag & 0x01 );
					$off = 1;
					continue;
				}

				$kan  = $breed ? intdiv( $ruimte, 2 ) : $ruimte;
				$neem = min( $over, $kan );
				$raw  = $uitlees( $neem * ( $breed ? 2 : 1 ) );
				$tekst .= $breed ? mb_convert_encoding( $raw, 'UTF-8', 'UTF-16LE' ) : $raw;
				$over  -= $neem;

				if ( $over > 0 && $ci < $n && strlen( $delen[ $ci ] ) - $off <= 0 ) {
					$ci++;
					$off = 0;
					if ( $ci >= $n ) {
						break;
					}
					$vlag  = ord( $delen[ $ci ][0] );
					$breed = (bool) ( $vlag & 0x01 );
					$off   = 1;
				}
			}

			if ( $lang ) {
				$uitlees( 4 );
			}
			if ( $ext ) {
				$uitlees( 1 );
			}

			$uit[] = $tekst;
		}

		return $uit;
	}

	/**
	 * Leest een stroom uit een OLE2-bestand (alleen wat nodig is).
	 *
	 * @param string             $bytes
	 * @param array<int, string> $namen
	 * @return string|null
	 */
	private static function ole_stream( string $bytes, array $namen ): ?string {
		if ( strlen( $bytes ) < 512 ) {
			return null;
		}

		$ssz          = 1 << self::le16( $bytes, 0x1E );
		$mssz         = 1 << self::le16( $bytes, 0x20 );
		$num_fat      = self::le32( $bytes, 0x2C );
		$dir_start    = self::le32( $bytes, 0x30 );
		$mini_cutoff  = self::le32( $bytes, 0x38 );
		$minifat_start = self::le32( $bytes, 0x3C );
		$minifat_aantal = self::le32( $bytes, 0x40 );
		$difat_start  = self::le32( $bytes, 0x44 );
		$difat_aantal = self::le32( $bytes, 0x48 );

		$sector = static function ( int $idx ) use ( $bytes, $ssz ): string {
			return substr( $bytes, 512 + $idx * $ssz, $ssz );
		};

		$fat_sectoren = array();
		for ( $i = 0; $i < 109 && $i < $num_fat; $i++ ) {
			$fat_sectoren[] = self::le32( $bytes, 0x4C + 4 * $i );
		}
		$volgend = $difat_start;
		for ( $i = 0; $i < $difat_aantal && $volgend < 0xFFFFFFF0; $i++ ) {
			$blok = $sector( $volgend );
			$n    = intdiv( $ssz, 4 ) - 1;
			for ( $j = 0; $j < $n; $j++ ) {
				$fat_sectoren[] = self::le32( $blok, 4 * $j );
			}
			$volgend = self::le32( $blok, $ssz - 4 );
		}

		$fat = array();
		foreach ( array_slice( $fat_sectoren, 0, min( count( $fat_sectoren ), $num_fat ) ) as $fs ) {
			$blok = $sector( $fs );
			$n    = intdiv( $ssz, 4 );
			for ( $j = 0; $j < $n; $j++ ) {
				$fat[] = self::le32( $blok, 4 * $j );
			}
		}

		$keten = static function ( int $start, int $max ) use ( $fat, $sector ): string {
			$uit = array();
			$idx = $start;
			$n   = 0;
			while ( $idx < 0xFFFFFFF0 && $n < $max ) {
				$uit[] = $sector( $idx );
				$idx   = $fat[ $idx ] ?? 0xFFFFFFFE;
				$n++;
			}
			return implode( '', $uit );
		};

		$map = $keten( $dir_start, 4096 );
		$root_start = null;
		$root_size  = 0;
		$gezocht    = array();
		$blokken    = str_split( $map, 128 );

		foreach ( $blokken as $blok ) {
			if ( strlen( $blok ) < 128 ) {
				continue;
			}
			$type   = ord( $blok[0x42] );
			$naaml  = self::le16( $blok, 0x40 );
			$naam   = '';

			if ( $naaml > 2 && $naaml <= 64 ) {
				$naam = mb_convert_encoding( substr( $blok, 0, $naaml - 2 ), 'UTF-8', 'UTF-16LE' );
			}

			$begin = self::le32( $blok, 0x74 );
			$groot = self::le32( $blok, 0x78 );

			if ( 5 === $type ) {
				$root_start = $begin;
				$root_size  = $groot;
			} elseif ( 2 === $type && in_array( $naam, $namen, true ) && ! isset( $gezocht[ $naam ] ) ) {
				$gezocht[ $naam ] = array( $begin, $groot );
			}
		}

		foreach ( $namen as $naam ) {
			if ( ! isset( $gezocht[ $naam ] ) ) {
				continue;
			}

			list( $begin, $groot ) = $gezocht[ $naam ];
			$groot = min( $groot, 64 * 1024 * 1024 );

			if ( $groot < $mini_cutoff && null !== $root_start ) {
				$ministroom = substr( $keten( $root_start, 4096 ), 0, max( $groot, 0 ) );
				$ministroom = $keten( $root_start, (int) ceil( max( $root_size, 1 ) / $ssz ) + 1 );

				$minifat = $keten( $minifat_start, max( 1, (int) $minifat_aantal ) * 4 );
				$mf      = array();
				$n       = intdiv( strlen( $minifat ), 4 );
				for ( $j = 0; $j < $n; $j++ ) {
					$mf[] = self::le32( $minifat, 4 * $j );
				}

				$uit = array();
				$idx = $begin;
				$tel = 0;
				while ( $idx < 0xFFFFFFF0 && $tel < 8192 ) {
					$uit[] = substr( $ministroom, $idx * $mssz, $mssz );
					$idx   = $mf[ $idx ] ?? 0xFFFFFFFE;
					$tel++;
				}

				return substr( implode( '', $uit ), 0, $groot );
			}

			return substr( $keten( $begin, (int) ceil( $groot / $ssz ) + 2 ), 0, $groot );
		}

		return null;
	}

	/**
	 * @param string $b
	 * @param int    $off
	 * @return int
	 */
	private static function le16( string $b, int $off ): int {
		if ( strlen( $b ) < $off + 2 ) {
			return 0;
		}
		$v = unpack( 'v', substr( $b, $off, 2 ) );
		return $v[1];
	}

	/**
	 * @param string $b
	 * @param int    $off
	 * @return int
	 */
	private static function le32( string $b, int $off ): int {
		if ( strlen( $b ) < $off + 4 ) {
			return 0;
		}
		$v = unpack( 'V', substr( $b, $off, 4 ) );
		return $v[1];
	}
}
