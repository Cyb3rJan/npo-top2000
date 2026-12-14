<?php
/**
 * Widget voor klassieke thema's.
 *
 * @package NPO_Top2000
 */

defined( 'ABSPATH' ) || exit;

class NPO_Top2000_Widget extends WP_Widget {

	public function __construct() {
		parent::__construct(
			'npo_top2000_widget',
			'Top 2000',
			array( 'description' => 'Nu op NPO Radio 2, programma, afteller en recent gedraaid.' )
		);
	}

	/**
	 * @param array<string, mixed> $args
	 * @param array<string, mixed> $instance
	 */
	public function widget( $args, $instance ): void {
		$titel = isset( $instance['title'] ) ? (string) $instance['title'] : '';

		echo $args['before_widget'] ?? ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

		if ( $titel ) {
			echo ( $args['before_title'] ?? '' ) . esc_html( $titel ) . ( $args['after_title'] ?? '' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}

		echo npo_top2000_render_compact(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

		echo $args['after_widget'] ?? ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/**
	 * @param array<string, mixed> $new_instance
	 * @param array<string, mixed> $old_instance
	 * @return array<string, mixed>
	 */
	public function update( $new_instance, $old_instance ): array {
		return array(
			'title'  => sanitize_text_field( (string) ( $new_instance['title'] ?? '' ) ),
			'show'   => sanitize_text_field( (string) ( $new_instance['show'] ?? 'now,program,countdown,recent' ) ),
			'recent' => max( 0, min( 10, (int) ( $new_instance['recent'] ?? 4 ) ) ),
		);
	}

	/**
	 * @param array<string, mixed> $instance
	 */
	public function form( $instance ): void {
		$titel  = (string) ( $instance['title'] ?? '' );
		$show   = (string) ( $instance['show'] ?? 'now,program,countdown,recent' );
		$recent = (int) ( $instance['recent'] ?? 4 );
		?>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'title' ) ); ?>">Titel</label>
			<input class="widefat" id="<?php echo esc_attr( $this->get_field_id( 'title' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'title' ) ); ?>" type="text" value="<?php echo esc_attr( $titel ); ?>">
		</p>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'show' ) ); ?>">Onderdelen (komma)</label>
			<input class="widefat" id="<?php echo esc_attr( $this->get_field_id( 'show' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'show' ) ); ?>" type="text" value="<?php echo esc_attr( $show ); ?>">
		</p>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'recent' ) ); ?>">Aantal recent</label>
			<input class="tiny-text" id="<?php echo esc_attr( $this->get_field_id( 'recent' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'recent' ) ); ?>" type="number" min="0" max="10" value="<?php echo esc_attr( (string) $recent ); ?>">
		</p>
		<?php
	}
}
