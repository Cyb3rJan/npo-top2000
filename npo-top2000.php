<?php
/**
 * Plugin Name:       Top 2000 Control Center
 * Plugin URI:        https://cyb3rjan.com
 * Description:       Donker dashboard met wat NPO Radio 2 nu draait, het programma, de countdown, ranglijstvoortgang, favorieten, zoeken en inzichten uit de Top 2000-lijst. Shortcode [top2000], blok en widget.
 * Version:           2.3.0
 * Requires at least: 6.0
 * Requires PHP:      8.0
 * Author:            Svetlana
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       npo-top2000
 * Domain Path:       /languages
 */

defined( 'ABSPATH' ) || exit;

define( 'NPO_TOP2000_VERSION', '2.3.0' );
define( 'NPO_TOP2000_FILE', __FILE__ );
define( 'NPO_TOP2000_DIR', plugin_dir_path( __FILE__ ) );
define( 'NPO_TOP2000_URL', plugin_dir_url( __FILE__ ) );

require_once NPO_TOP2000_DIR . 'includes/class-npo-top2000-excel.php';
require_once NPO_TOP2000_DIR . 'includes/class-npo-top2000-list.php';
require_once NPO_TOP2000_DIR . 'includes/beheer.php';
require_once NPO_TOP2000_DIR . 'includes/class-npo-top2000-client.php';
require_once NPO_TOP2000_DIR . 'includes/class-npo-top2000-engine.php';
require_once NPO_TOP2000_DIR . 'includes/class-npo-top2000-rest.php';
require_once NPO_TOP2000_DIR . 'includes/class-npo-top2000-widget.php';
require_once NPO_TOP2000_DIR . 'includes/render.php';

/**
 * Standaardinstellingen.
 *
 * @return array<string, mixed>
 */
function npo_top2000_defaults(): array {
	return array(
		'ttl'       => 45,
		'artwork'   => 1,
		'accent'    => '#e2001a',
		'countdown' => '12-25',
		'recent'    => 4,
		'next'      => 5,
		'ticker'    => 1,
		'jaar'      => 0,
	);
}

/**
 * @return mixed
 */
function npo_top2000_option( string $key ) {
	$opties = get_option( 'npo_top2000_settings', array() );
	$opties = wp_parse_args( is_array( $opties ) ? $opties : array(), npo_top2000_defaults() );

	return $opties[ $key ] ?? null;
}

function npo_top2000_activate(): void {
	add_option( 'npo_top2000_settings', npo_top2000_defaults() );
	NPO_Top2000_List::install();
	npo_top2000_maybe_upgrade();
	if ( ! wp_next_scheduled( 'npo_top2000_warm' ) ) {
		wp_schedule_event( time() + 60, 'npo_top2000_five_minutes', 'npo_top2000_warm' );
	}
	if ( ! wp_next_scheduled( 'npo_top2000_minute' ) ) {
		wp_schedule_event( time() + 30, 'npo_top2000_one_minute', 'npo_top2000_minute' );
	}
}

function npo_top2000_maybe_upgrade(): void {
	if ( get_option( 'npo_top2000_dbversie' ) !== NPO_TOP2000_VERSION ) {
		NPO_Top2000_List::install();
		update_option( 'npo_top2000_dbversie', NPO_TOP2000_VERSION );
	}
}
add_action( 'plugins_loaded', 'npo_top2000_maybe_upgrade' );

function npo_top2000_deactivate(): void {
	$timestamp = wp_next_scheduled( 'npo_top2000_warm' );
	if ( $timestamp ) {
		wp_unschedule_event( $timestamp, 'npo_top2000_warm' );
	}
	wp_clear_scheduled_hook( 'npo_top2000_warm' );
	wp_clear_scheduled_hook( 'npo_top2000_minute' );
}

register_activation_hook( __FILE__, 'npo_top2000_activate' );
register_deactivation_hook( __FILE__, 'npo_top2000_deactivate' );

/**
 * Eigen croninterval van vijf minuten.
 *
 * @param array<string, array<string, mixed>> $schedules
 * @return array<string, array<string, mixed>>
 */
function npo_top2000_cron_schedules( array $schedules ): array {
	$schedules['npo_top2000_five_minutes'] = array(
		'interval' => 300,
		'display'  => 'Elke vijf minuten (Top 2000)',
	);
	$schedules['npo_top2000_one_minute'] = array(
		'interval' => 60,
		'display'  => 'Elke minuut (Top 2000)',
	);

	return $schedules;
}
add_filter( 'cron_schedules', 'npo_top2000_cron_schedules' );

/**
 * Houd de cache warm en onthoud wat er gedraaid is.
 */
function npo_top2000_warm_cache(): void {
	$client = new NPO_Top2000_Client();
	$client->refresh_all();
	$client->record_played();
	NPO_Top2000_Engine::advance_live();
	update_option( 'npo_top2000_last_contact', time(), false );
	npo_top2000_lijst_check();
}
add_action( 'npo_top2000_warm', 'npo_top2000_warm_cache' );

/**
 * Pollt elke minuut zodat de live-tijdlijn de uitzending volgt zodra er verkeer is.
 */
function npo_top2000_minute_poll(): void {
	if ( 'live' !== NPO_Top2000_Engine::phase() && ! NPO_Top2000_Engine::test_active() ) {
		return;
	}
	$client = new NPO_Top2000_Client();
	$client->refresh_all();
	$client->record_played();
	NPO_Top2000_Engine::advance_live();
	update_option( 'npo_top2000_last_contact', time(), false );
}
add_action( 'npo_top2000_minute', 'npo_top2000_minute_poll' );

function npo_top2000_init(): void {
	add_shortcode( 'top2000', 'npo_top2000_shortcode' );
	if ( ! wp_next_scheduled( 'npo_top2000_minute' ) ) {
		wp_schedule_event( time() + 30, 'npo_top2000_one_minute', 'npo_top2000_minute' );
	}
	if ( ! wp_next_scheduled( 'npo_top2000_warm' ) ) {
		wp_schedule_event( time() + 60, 'npo_top2000_five_minutes', 'npo_top2000_warm' );
	}

	if ( ! function_exists( 'register_block_type' ) ) {
		return;
	}

	wp_register_script(
		'npo-top2000-block',
		NPO_TOP2000_URL . 'assets/js/block.js',
		array( 'wp-blocks', 'wp-element', 'wp-components', 'wp-i18n', 'wp-block-editor', 'wp-serverSideRender' ),
		NPO_TOP2000_VERSION,
		true
	);

	register_block_type(
		NPO_TOP2000_DIR . 'block.json',
		array(
			'render_callback' => 'npo_top2000_render_block',
			'editor_script'   => 'npo-top2000-block',
		)
	);
}
add_action( 'init', 'npo_top2000_init' );

function npo_top2000_widgets_init(): void {
	register_widget( 'NPO_Top2000_Widget' );
}
add_action( 'widgets_init', 'npo_top2000_widgets_init' );

/**
 * Shortcode [top2000 edition="2025"].
 *
 * @param array<string, mixed>|string $atts
 */
function npo_top2000_shortcode( $atts ): string {
	$atts = shortcode_atts(
		array(
			'edition' => 0,
		),
		$atts,
		'top2000'
	);

	return npo_top2000_render( array( 'edition' => (int) $atts['edition'] ) );
}

function npo_top2000_assets(): void {
	$css = NPO_TOP2000_DIR . 'assets/css/top2000.css';
	$js  = NPO_TOP2000_DIR . 'assets/js/panel.js';

	wp_enqueue_style(
		'npo-top2000',
		NPO_TOP2000_URL . 'assets/css/top2000.css',
		array(),
		file_exists( $css ) ? (string) filemtime( $css ) : NPO_TOP2000_VERSION
	);

	wp_enqueue_script(
		'npo-top2000-panel',
		NPO_TOP2000_URL . 'assets/js/panel.js',
		array(),
		file_exists( $js ) ? (string) filemtime( $js ) : NPO_TOP2000_VERSION,
		true
	);

	wp_localize_script(
		'npo-top2000-panel',
		'npoTop2000',
		array(
			'rest'     => esc_url_raw( rest_url( 'npo-top2000/v1/' ) ),
			'nonce'    => wp_create_nonce( 'wp_rest' ),
			'loggedIn' => is_user_logged_in(),
			'stream'   => defined( 'NPO_TOP2000_STREAM' ) ? NPO_TOP2000_STREAM : 'https://icecast.omroep.nl/radio2-bb-mp3',
			'version'  => NPO_TOP2000_VERSION,
		)
	);
}
add_action( 'wp_enqueue_scripts', 'npo_top2000_assets' );

NPO_Top2000_REST::init();

/* -------------------------------------------------------------------------
 * Instellingen en lijstimport
 * ---------------------------------------------------------------------- */

function npo_top2000_admin_menu(): void {
	add_options_page(
		'Top 2000',
		'Top 2000',
		'manage_options',
		'npo-top2000',
		'npo_top2000_settings_page'
	);
}
add_action( 'admin_menu', 'npo_top2000_admin_menu' );

function npo_top2000_register_settings(): void {
	register_setting(
		'npo_top2000',
		'npo_top2000_settings',
		array(
			'type'              => 'array',
			'sanitize_callback' => 'npo_top2000_sanitize_settings',
			'default'           => npo_top2000_defaults(),
		)
	);
}
add_action( 'admin_init', 'npo_top2000_register_settings' );

/**
 * @param mixed $input
 * @return array<string, mixed>
 */
function npo_top2000_sanitize_settings( $input ): array {
	$input = is_array( $input ) ? $input : array();

	$ttl       = isset( $input['ttl'] ) ? (int) $input['ttl'] : 45;
	$recent    = isset( $input['recent'] ) ? (int) $input['recent'] : 4;
	$next      = isset( $input['next'] ) ? (int) $input['next'] : 5;
	$jaar      = isset( $input['jaar'] ) ? (int) $input['jaar'] : 0;
	$accent    = isset( $input['accent'] ) ? sanitize_hex_color( (string) $input['accent'] ) : '';
	$countdown = isset( $input['countdown'] ) ? (string) $input['countdown'] : '12-25';

	if ( ! preg_match( '/^\d{2}-\d{2}$/', $countdown ) ) {
		$countdown = '12-25';
	}

	return array(
		'ttl'       => max( 15, min( 600, $ttl ) ),
		'artwork'   => empty( $input['artwork'] ) ? 0 : 1,
		'accent'    => $accent ? $accent : '#e2001a',
		'countdown' => $countdown,
		'recent'    => max( 0, min( 50, $recent ) ),
		'next'      => max( 1, min( 50, $next ) ),
		'ticker'    => empty( $input['ticker'] ) ? 0 : 1,
		'jaar'      => ( $jaar >= 2000 && $jaar <= 2100 ) ? $jaar : 0,
	);
}

/**
 * Verwerkt de upload van een ranglijst.
 *
 * @return string Melding voor de adminpagina.
 */
function npo_top2000_handle_import(): string {
	if ( empty( $_FILES['npo_top2000_lijst']['tmp_name'] ) ) {
		return '';
	}

	if ( ! check_admin_referer( 'npo_top2000_import' ) ) {
		return '';
	}

	$bestand = $_FILES['npo_top2000_lijst']; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	$naam    = sanitize_file_name( (string) $bestand['name'] );
	$ext     = strtolower( pathinfo( $naam, PATHINFO_EXTENSION ) );

	$doel = wp_tempnam( 'npo-top2000' );
	if ( ! $doel || ! @move_uploaded_file( $bestand['tmp_name'], $doel ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
		return '<div class="notice notice-error"><p>Upload mislukte.</p></div>';
	}

	if ( 'xlsx' === $ext ) {
		$resultaat = NPO_Top2000_List::import_xlsx( $doel );
	} elseif ( 'xls' === $ext ) {
		$bytes     = (string) file_get_contents( $doel ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		$resultaat = NPO_Top2000_List::import_official( $bytes );
		if ( ! is_wp_error( $resultaat ) ) {
			$resultaat = array( 'edities' => array( $resultaat['edition'] => $resultaat['aantal'] ) );
		}
	} elseif ( 'csv' === $ext ) {
		$editie    = isset( $_POST['npo_top2000_editie'] ) ? (int) $_POST['npo_top2000_editie'] : (int) gmdate( 'Y' );
		$resultaat = NPO_Top2000_List::import_csv( $doel, $editie );
	} else {
		$resultaat = new WP_Error( 'npo_ext', 'Alleen .xlsx of .csv.' );
	}

	wp_delete_file( $doel );

	if ( is_wp_error( $resultaat ) ) {
		return '<div class="notice notice-error"><p>' . esc_html( $resultaat->get_error_message() ) . '</p></div>';
	}

	$regels = array();
	foreach ( (array) $resultaat['edities'] as $editie => $aantal ) {
		$regels[] = 'editie ' . (int) $editie . ': ' . (int) $aantal . ' noteringen';
	}

	return '<div class="notice notice-success"><p>Geïmporteerd, ' . esc_html( implode( ' · ', $regels ) ) . '.</p></div>';
}

function npo_top2000_settings_page(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$melding = npo_top2000_handle_import();

	if ( isset( $_POST['npo_beheer'] ) && check_admin_referer( 'npo_top2000_beheer' ) ) {
		$actie  = sanitize_key( wp_unslash( $_POST['npo_beheer'] ) );
		$jaren  = isset( $_POST['npo_jaren'] ) ? array_map( 'intval', (array) wp_unslash( $_POST['npo_jaren'] ) ) : array();
		$actie  = in_array( $actie, array( 'selectie', 'ontbrekend', 'historisch', 'nieuwste' ), true ) ? $actie : 'selectie';
		$regels = npo_top2000_beheer_actie( $actie, 'selectie' === $actie ? $jaren : array() );
		$soort  = ( $regels && false === strpos( implode( ' ', $regels ), 'lukte niet' ) && false === strpos( implode( ' ', $regels ), 'gaf 4' ) ) ? 'success' : 'warning';
		$melding .= '<div class="notice notice-' . esc_attr( $soort ) . '"><p>' . esc_html( $regels ? implode( ' · ', $regels ) : 'Niets geselecteerd.' ) . '</p></div>';
	}

	if ( isset( $_POST['npo_top2000_flush'] ) && check_admin_referer( 'npo_top2000_flush' ) ) {
		( new NPO_Top2000_Client() )->flush();
		$melding .= '<div class="notice notice-success"><p>Cache geleegd.</p></div>';
	}

	$opties  = wp_parse_args( (array) get_option( 'npo_top2000_settings', array() ), npo_top2000_defaults() );
	$edities = NPO_Top2000_List::editions();
	?>
	<div class="wrap">
		<h1>Top 2000 Control Center</h1>
		<?php echo $melding; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
		<p>Gebruik de shortcode <code>[top2000]</code>, het blok &ldquo;Top 2000&rdquo; of de widget.</p>

		<?php npo_top2000_beheer_ui(); ?>

		<h2>Eigen bestand</h2>
		<p>Heb je een lijst van ergens anders: upload hem hier.</p>

		<form method="post" enctype="multipart/form-data">
			<?php wp_nonce_field( 'npo_top2000_import' ); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="npo-lijst">Bestand</label></th>
					<td>
						<input id="npo-lijst" type="file" name="npo_top2000_lijst" accept=".xlsx,.xls,.csv">
						<p class="description">De database-xlsx met sheets als &ldquo;Notering 2025&rdquo; importeert alle edities in één keer, met cijfers per artiest en de stijgers en dalers. Een officieel .xls of .xlsx bestand van NPO Radio 2 kan ook, en een csv met <code>positie;artiest;titel;jaar</code>.</p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="npo-editie">Editie bij csv</label></th>
					<td><input id="npo-editie" type="number" class="small-text" name="npo_top2000_editie" value="<?php echo esc_attr( (string) ( $edities ? $edities[0]['edition'] : gmdate( 'Y' ) ) ); ?>"></td>
				</tr>
			</table>
			<?php submit_button( 'Importeren' ); ?>
		</form>

		<h2>Weergave</h2>
		<form method="post" action="options.php">
			<?php settings_fields( 'npo_top2000' ); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="npo-ttl">Cache in seconden</label></th>
					<td>
						<input id="npo-ttl" type="number" min="15" max="600" step="5" name="npo_top2000_settings[ttl]" value="<?php echo esc_attr( (string) $opties['ttl'] ); ?>">
						<p class="description">Hoe lang de opgehaalde radio-data bewaard blijft. 45 is een goede balans.</p>
					</td>
				</tr>
				<tr>
					<th scope="row">Hoesafbeeldingen</th>
					<td>
						<label><input type="checkbox" name="npo_top2000_settings[artwork]" value="1" <?php checked( 1, (int) $opties['artwork'] ); ?>> Albumhoes tonen</label>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="npo-accent">Accentkleur</label></th>
					<td>
						<input id="npo-accent" type="color" name="npo_top2000_settings[accent]" value="<?php echo esc_attr( (string) $opties['accent'] ); ?>">
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="npo-countdown">Afteller-datum</label></th>
					<td>
						<input id="npo-countdown" type="text" pattern="\d{2}-\d{2}" name="npo_top2000_settings[countdown]" value="<?php echo esc_attr( (string) $opties['countdown'] ); ?>" class="small-text">
						<p class="description">Maand-dag van de start van de Top 2000, standaard 12-25.</p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="npo-recent">Aantal recent gedraaid</label></th>
					<td>
						<input id="npo-recent" type="number" min="0" max="10" name="npo_top2000_settings[recent]" value="<?php echo esc_attr( (string) $opties['recent'] ); ?>">
					</td>
				</tr>
				<tr>
					<th scope="row">Tickerbalk</th>
					<td>
						<label><input type="checkbox" name="npo_top2000_settings[ticker]" value="1" <?php checked( 1, (int) $opties['ticker'] ); ?>> Ticker tonen tijdens de uitzending</label>
						<p class="description">Scrolt het huidige nummer en de volgende vijf noteringen over de pagina. Alleen zichtbaar zodra de Top 2000 begint.</p>
					</td>
				</tr>
			</table>
			<?php submit_button(); ?>
		</form>

		<h2>Onderhoud</h2>
		<form method="post">
			<?php wp_nonce_field( 'npo_top2000_flush' ); ?>
			<p><button type="submit" class="button" name="npo_top2000_flush" value="1">Cache nu legen</button></p>
		</form>
		<form method="post">
			<?php wp_nonce_field( 'npo_top2000_reset_played' ); ?>
			<p><button type="submit" class="button" name="npo_top2000_reset_played" value="1">Voortgang wissen</button></p>
		</form>
	</div>
	<?php

	if ( isset( $_POST['npo_top2000_reset_played'] ) && check_admin_referer( 'npo_top2000_reset_played' ) ) {
		delete_option( 'npo_top2000_played' );
	}
}
