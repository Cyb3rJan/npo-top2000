<?php
/**
 * Beheer: officiële lijsten ophalen en automatisch binnenhalen.
 *
 * @package NPO_Top2000
 */

defined( 'ABSPATH' ) || exit;

/**
 * Jaartallen in het keuzelijstje.
 *
 * @return array<int, int>
 */
function npo_top2000_lijst_jaren(): array {
	$nu = (int) current_time( 'Y' );

	return range( 1999, $nu + 1 );
}

/**
 * @return array<int, string>
 */
function npo_top2000_bronnen(): array {
	return NPO_Top2000_List::official_urls();
}

/**
 * @param string $url
 * @return string|WP_Error
 */
function npo_top2000_http_get( string $url ) {
	$antwoord = wp_remote_get(
		$url,
		array(
			'timeout'    => 25,
			'redirection' => 5,
			'user-agent' => 'Top 2000 Control Center WordPress plugin',
			'headers'    => array( 'Accept' => '*/*' ),
		)
	);

	if ( is_wp_error( $antwoord ) ) {
		return $antwoord;
	}

	$code = (int) wp_remote_retrieve_response_code( $antwoord );
	if ( $code < 200 || $code >= 300 ) {
		return new WP_Error( 'npo_http', 'De server gaf ' . $code . ' op ' . $url );
	}

	return (string) wp_remote_retrieve_body( $antwoord );
}

/**
 * Zoekt het lijstbestand van een jaar op de site van NPO Radio 2.
 *
 * @param int $jaar
 * @return string Lege string als er nog niets staat.
 */
function npo_top2000_ontdek_url( int $jaar ): string {
	$cache = get_transient( 'npo_top2000_ontdek_' . $jaar );
	if ( is_string( $cache ) && '' !== $cache ) {
		return $cache;
	}

	$chart = npo_top2000_http_get( 'https://www.nporadio2.nl/api/charts/npo-radio-2-top-2000-van-' . $jaar . '-12-25' );
	if ( is_string( $chart ) ) {
		$data = json_decode( $chart, true );
		$url  = $data['downloadUrls']['excelUrl'] ?? '';
		if ( is_string( $url ) && preg_match( '~\.xlsx?(\?|$)~i', $url ) ) {
			delete_transient( 'npo_top2000_ontdek_' . $jaar );
			return esc_url_raw( $url );
		}
	}

	$pagina = 'https://www.nporadio2.nl/top2000';
	$html   = npo_top2000_http_get( $pagina );
	$home   = npo_top2000_http_get( 'https://www.nporadio2.nl/' );
	$basis  = 'https://www.nporadio2.nl';

	$kandidaten = array( $pagina, $basis );
	$gevonden   = '';

	$teksten = array( is_string( $html ) ? $html : '', is_string( $home ) ? $home : '' );
	if ( is_string( $html ) ) {
		$links = array();
		if ( preg_match_all( '~href="([^"]*top[^"]*2000[^"]*)"~i', $html, $m ) ) {
			foreach ( $m[1] as $pad ) {
				$url = 0 === strpos( $pad, 'http' ) ? $pad : $basis . ( 0 === strpos( $pad, '/' ) ? $pad : '/' . $pad );
				if ( 0 === strpos( $url, $basis ) && ! in_array( $url, $kandidaten, true ) ) {
					$kandidaten[] = $url;
				}
			}
		}
	}

	foreach ( array_slice( $kandidaten, 0, 8 ) as $index => $url ) {
		if ( 0 === $index ) {
			continue;
		}
		$body = npo_top2000_http_get( $url );
		if ( is_string( $body ) ) {
			$teksten[] = $body;
		}
	}

	foreach ( $teksten as $tekst ) {
		if ( preg_match_all( '~https://cms-assets\.nporadio\.nl/[^"\'\s<>]+\.xlsx?(?:\?[^"\'\s<>]*)?~i', $tekst, $m ) ) {
			foreach ( $m[0] as $asset ) {
				if ( false !== strpos( $asset, (string) $jaar ) ) {
					$gevonden = html_entity_decode( $asset );
					break 2;
				}
			}
		}
	}

	if ( '' === $gevonden ) {
		set_transient( 'npo_top2000_ontdek_' . $jaar, '', 10 * MINUTE_IN_SECONDS );
	}

	return $gevonden;
}

/**
 * Downloadt een lijst en slaat hem op.
 *
 * @param string $url
 * @param int    $jaar
 * @return array{edition: int, aantal: int}|WP_Error
 */
function npo_top2000_importeer_url( string $url, int $jaar = 0 ) {
	$bytes = npo_top2000_http_get( $url );
	if ( is_wp_error( $bytes ) ) {
		return $bytes;
	}

	return NPO_Top2000_List::import_official( $bytes, $jaar );
}

/**
 * Doet wat er op de beheerpagina geklikt is.
 *
 * @param string          $actie selectie, ontbrekend, historisch, nieuwste, jaar.
 * @param array<int, int> $jaren
 * @return array<int, string> regels voor de melding.
 */
function npo_top2000_beheer_actie( string $actie, array $jaren ): array {
	$bronnen = NPO_Top2000_List::official_urls();
	$heeft   = NPO_Top2000_List::imported_map();
	$regels  = array();

	if ( 'historisch' === $actie ) {
		$bytes = npo_top2000_http_get( NPO_Top2000_List::ARCHIVE_URL );
		if ( is_wp_error( $bytes ) ) {
			return array( 'Historische database: ' . $bytes->get_error_message() );
		}

		$pad = wp_tempnam( 'npo-archief.xlsx' );
		if ( ! $pad || strlen( $bytes ) !== (int) file_put_contents( $pad, $bytes ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
			return array( 'Historische database: tijdelijk bestand opslaan lukte niet.' );
		}

		$resultaat = NPO_Top2000_List::import_xlsx( $pad );
		wp_delete_file( $pad );

		if ( is_wp_error( $resultaat ) ) {
			return array( 'Historische database: ' . $resultaat->get_error_message() );
		}

		foreach ( (array) $resultaat['edities'] as $jaar => $aantal ) {
			$regels[] = 'editie ' . (int) $jaar . ': ' . (int) $aantal . ' noteringen';
		}

		return $regels;
	}

	$nu = (int) current_time( 'Y' );

	if ( 'nieuwste' === $actie ) {
		$jaren = array( $nu );
	} elseif ( 'ontbrekend' === $actie ) {
		$jaren = array_keys( $bronnen );
		foreach ( $bronnen as $jaar => $url ) {
			if ( ! empty( $heeft[ $jaar ] ) ) {
				unset( $jaren[ array_search( $jaar, $jaren, true ) ] );
			}
		}
	}

	foreach ( $jaren as $jaar ) {
		$jaar = (int) $jaar;
		$url  = $bronnen[ $jaar ] ?? '';

		if ( ! $url && $jaar === $nu ) {
			$url = npo_top2000_ontdek_url( $jaar );
		}

		if ( ! $url ) {
			if ( $jaar === $nu ) {
				$regels[] = 'editie ' . $jaar . ': nog geen lijst gevonden op nporadio2.nl';
			}
			continue;
		}

		$resultaat = npo_top2000_importeer_url( $url, $jaar );
		if ( is_wp_error( $resultaat ) ) {
			$regels[] = 'editie ' . $jaar . ': ' . $resultaat->get_error_message();
		} else {
			$regels[] = 'editie ' . (int) $resultaat['edition'] . ': ' . (int) $resultaat['aantal'] . ' noteringen geïmporteerd';
		}
	}

	return $regels;
}

/**
 * Kijkt tijdens de cron of de lijst van dit jaar al online staat.
 */
function npo_top2000_lijst_check(): void {
	$jaar = (int) current_time( 'Y' );

	if ( ! empty( NPO_Top2000_List::imported_map()[ $jaar ] ) ) {
		return;
	}

	$maand = (int) current_time( 'n' );
	if ( $maand < 12 ) {
		return;
	}

	if ( get_transient( 'npo_top2000_lijst_check' ) ) {
		return;
	}
	set_transient( 'npo_top2000_lijst_check', 1, 10 * MINUTE_IN_SECONDS );

	$url = npo_top2000_ontdek_url( $jaar );
	if ( ! $url ) {
		return;
	}

	$resultaat = npo_top2000_importeer_url( $url, $jaar );
	if ( is_wp_error( $resultaat ) ) {
		return;
	}

	update_option( 'npo_top2000_auto_resultaat', current_time( 'mysql' ), false );

	wp_mail(
		get_option( 'admin_email' ),
		'Top 2000: lijst ' . $jaar . ' staat in WordPress',
		'De plattegrond van ' . $jaar . ' is automatisch geïmporteerd met ' . (int) $resultaat['aantal'] . ' noteringen.'
	);
}

/**
 * De beheerpagina.
 */
function npo_top2000_beheer_ui(): void {
	$heeft   = NPO_Top2000_List::imported_map();
	$bronnen = npo_top2000_bronnen();
	$jaren   = array_reverse( npo_top2000_lijst_jaren() );
	$laatst  = get_option( 'npo_top2000_auto_resultaat' );
	?>
	<h2>Serverbeheer</h2>
	<p>Deze pagina haalt de lijsten op bij NPO Radio 2 en zet ze in de database. Een editie die je al hebt wordt overschreven.</p>

	<form method="post">
		<?php wp_nonce_field( 'npo_top2000_beheer' ); ?>
		<table class="widefat striped" style="max-width:640px">
			<thead>
				<tr>
					<th style="width:32px"></th>
					<th>Jaar</th>
					<th>Bron</th>
					<th>In de database</th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $jaren as $jaar ) : ?>
					<?php $heeft_jaar = ! empty( $heeft[ $jaar ] ); ?>
					<tr>
						<td><input type="checkbox" name="npo_jaren[]" value="<?php echo esc_attr( (string) $jaar ); ?>" <?php disabled( empty( $bronnen[ $jaar ] ) && $jaar < (int) current_time( 'Y' ) ); ?>></td>
						<td><strong><?php echo (int) $jaar; ?></strong></td>
						<td>
							<?php
							if ( ! empty( $bronnen[ $jaar ] ) ) {
								echo 'officieel bestand';
							} elseif ( $jaar < 2020 ) {
								echo 'historische database';
							} elseif ( $jaar === (int) current_time( 'Y' ) ) {
								echo 'wordt gezocht';
							} else {
								echo 'geen bron';
							}
							?>
						</td>
						<td>
							<?php
							if ( $heeft_jaar ) {
								echo esc_html( $heeft[ $jaar ] . ' noteringen' );
							} elseif ( $jaar < 2020 ) {
								echo 'via historische database';
							} else {
								echo 'nog niet';
							}
							?>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>

		<p class="submit">
			<button type="submit" class="button button-primary" name="npo_beheer" value="selectie">Importeer geselecteerde officiële edities</button>
			<button type="submit" class="button" name="npo_beheer" value="ontbrekend">Importeer alle ontbrekende officiële edities</button>
			<button type="submit" class="button" name="npo_beheer" value="historisch">Importeer historische database 1999 tot en met <?php echo (int) current_time( 'Y' ) - 1; ?></button>
			<button type="submit" class="button" name="npo_beheer" value="nieuwste">Zoek de lijst van dit jaar</button>
		</p>
	</form>

	<p>
		De automatische controle draait elke vijf minuten in december en pakt de nieuwe lijst zodra de link op nporadio2.nl staat.
		<?php if ( $laatst ) : ?>
			Laatst automatisch geïmporteerd: <?php echo esc_html( (string) $laatst ); ?>.
		<?php endif; ?>
	</p>
	<?php
}
