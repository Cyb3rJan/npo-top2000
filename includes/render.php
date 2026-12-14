<?php
/**
 * Het Top 2000 Control Center: hetzelfde dashboard als het Home Assistant-paneel.
 * De kaarten worden door assets/js/panel.js gevuld via de REST-API.
 *
 * @package NPO_Top2000
 */

defined( 'ABSPATH' ) || exit;

if ( ! defined( 'NPO_TOP2000_STREAM' ) ) {
	define( 'NPO_TOP2000_STREAM', 'https://icecast.omroep.nl/radio2-bb-mp3' );
}

/**
 * Kaartdefinitie: sleutel, titel en of hij standaard zichtbaar is.
 *
 * @return array<string, array{title: string, core: bool}>
 */
function npo_top2000_card_defs(): array {
	return array(
		'music'     => array( 'title' => 'Nu op de radio', 'core' => true ),
		'program'   => array( 'title' => 'Radioprogramma', 'core' => true ),
		'countdown' => array( 'title' => 'Countdown', 'core' => true ),
		'tracks'    => array( 'title' => 'Volgende nummers', 'core' => true ),
		'recent'    => array( 'title' => 'Recent afgespeeld', 'core' => false ),
		'progress'  => array( 'title' => 'Ranglijstvoortgang', 'core' => true ),
		'timeline'  => array( 'title' => 'Live tijdlijn', 'core' => false ),
		'planning'  => array( 'title' => 'Dagplanning', 'core' => false ),
		'votes'     => array( 'title' => 'Mijn stemlijst', 'core' => false ),
		'favorites' => array( 'title' => 'Favorieten', 'core' => false ),
		'ranking'   => array( 'title' => 'Ranglijst zoeken', 'core' => false ),
		'insights'  => array( 'title' => 'Top 2000 Insights', 'core' => false ),
		'monitor'   => array( 'title' => 'Servermonitoring', 'core' => false ),
	);
}

/**
 * @param array<string, mixed> $atts
 */
function npo_top2000_render( array $atts ): string {
	$edities = NPO_Top2000_List::editions();
	$editie  = (int) ( $atts['edition'] ?? 0 );
	if ( ! $editie ) {
		$editie = (int) NPO_Top2000_Engine::year();
	}
	$defs = npo_top2000_card_defs();

	ob_start();
	?>
	<div class="npo-app" data-edition="<?php echo esc_attr( (string) $editie ); ?>"
		style="--cc-rood:<?php echo esc_attr( (string) npo_top2000_option( 'accent' ) ); ?>"
		data-next="<?php echo esc_attr( (string) npo_top2000_option( 'next' ) ); ?>"
		data-recent="<?php echo esc_attr( (string) npo_top2000_option( 'recent' ) ); ?>"
		data-artwork="<?php echo esc_attr( (string) (int) npo_top2000_option( 'artwork' ) ); ?>">

		<header class="npo-top">
			<div class="npo-brand">
				<span class="npo-logo">TOP<br>2000</span>
				<span class="npo-brandtxt">Control Center</span>
			</div>
			<div class="npo-chips">
				<span class="npo-chip" data-chip="phase">…</span>
				<span class="npo-chip" data-chip="year">Lijst <?php echo esc_html( (string) $editie ); ?></span>
				<span class="npo-chip npo-chip--test" data-chip="mode" hidden>TESTMODUS</span>
			</div>
			<div class="npo-tools">
				<button type="button" class="npo-tool" data-tool="spoiler" title="Spoiler-vrij" aria-pressed="false">👁</button>
				<button type="button" class="npo-tool" data-tool="compact" title="Compacte weergave" aria-pressed="false">▦</button>
				<button type="button" class="npo-tool" data-tool="tv" title="Volledig scherm">⛶</button>
				<button type="button" class="npo-tool" data-tool="layout" title="Indeling bewerken">✎</button>
				<button type="button" class="npo-tool" data-tool="refresh" title="Vernieuwen">↻</button>
			</div>
		</header>

		<?php if ( (int) npo_top2000_option( 'ticker' ) ) : ?>
		<div class="npo-ticker" data-ticker hidden aria-label="Top 2000 ticker">
			<span class="npo-ticker__label">TOP 2000</span>
			<div class="npo-ticker__viewport">
				<div class="npo-ticker__track" data-ticker-track></div>
			</div>
		</div>
		<?php endif; ?>

		<div class="npo-reveal" data-reveal hidden></div>

		<main class="npo-grid">
			<?php foreach ( $defs as $key => $def ) : ?>
				<section class="npo-card" data-card="<?php echo esc_attr( $key ); ?>" data-name="<?php echo esc_attr( $def['title'] ); ?>">
					<h2 class="npo-card__kop"><?php echo esc_html( $def['title'] ); ?></h2>
					<div class="npo-card__body" data-body="<?php echo esc_attr( $key ); ?>">
						<p class="npo-muted">Laden…</p>
					</div>
				</section>
			<?php endforeach; ?>
		</main>

		<footer class="npo-foot">
			<span>Top 2000 Control Center · lijst <?php echo esc_html( (string) $editie ); ?></span>
			<span data-updated></span>
		</footer>

		<div class="npo-modal" data-modal hidden>
			<div class="npo-modal__box" role="dialog" aria-modal="true">
				<div class="npo-modal__top">
					<h3 data-modal-title></h3>
					<button type="button" class="npo-x" data-modal-close aria-label="Sluiten">×</button>
				</div>
				<div class="npo-modal__body" data-modal-body></div>
			</div>
		</div>

		<div class="npo-toast" data-toast hidden></div>
	</div>
	<?php
	return (string) ob_get_clean();
}

/**
 * Compacte widgetweergave.
 */
function npo_top2000_render_compact(): string {
	$editie = (int) NPO_Top2000_Engine::year();

	return '<div class="npo-compact" data-compact data-edition="' . esc_attr( (string) $editie ) . '"><span class="npo-compact__kop">Top 2000</span> <span class="npo-compact__tekst" data-compact-tekst>Laden…</span></div>';
}

/**
 * @param array<string, mixed> $attributes
 */
function npo_top2000_render_block( array $attributes = array() ): string {
	return npo_top2000_render( array( 'edition' => (int) ( $attributes['edition'] ?? 0 ) ) );
}
