<?php
/**
 * Popular Posts classic widget.
 *
 * @package WPSmarto\Analytics
 */

namespace WPSmarto\Analytics\Frontend;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The same list as the block, for widget areas of classic themes.
 */
final class Popular_Widget extends \WP_Widget {

	/**
	 * Sets the widget up.
	 */
	public function __construct() {
		parent::__construct(
			'smarto_analytics_popular',
			__( 'Popular Posts (Smarto Analytics)', 'smarto-analytics' ),
			array(
				'description'                 => __( 'Your most viewed posts, pages or products.', 'smarto-analytics' ),
				'customize_selective_refresh' => true,
			)
		);
	}

	/**
	 * Saved values with defaults.
	 *
	 * @param array $instance Saved values.
	 * @return array
	 */
	private static function values( $instance ) {
		return array_merge(
			array(
				'title'     => __( 'Popular posts', 'smarto-analytics' ),
				'count'     => 5,
				'period'    => '30d',
				'postType'  => 'post',
				'display'   => 'list',
				'showViews' => 1,
			),
			is_array( $instance ) ? $instance : array()
		);
	}

	/**
	 * Front end.
	 *
	 * @param array $args     Widget area markup.
	 * @param array $instance Saved values.
	 */
	public function widget( $args, $instance ) {
		$v = self::values( $instance );
		Popular_Posts::enqueue_style();
		echo $args['before_widget']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- markup from the theme's widget area.
		if ( '' !== $v['title'] ) {
			echo $args['before_title'] . esc_html( apply_filters( 'widget_title', $v['title'], $instance, $this->id_base ) ) . $args['after_title']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- markup from the theme's widget area.
		}
		echo '<div class="sa-popular">' . Popular_Posts::html( array_merge( $v, array( 'title' => '' ) ) ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped while built.
		echo $args['after_widget']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- markup from the theme's widget area.
	}

	/**
	 * Admin form.
	 *
	 * @param array $instance Saved values.
	 * @return string
	 */
	public function form( $instance ) {
		$v     = self::values( $instance );
		$types = array();
		foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $type ) {
			if ( 'attachment' !== $type->name ) {
				$types[ $type->name ] = $type->labels->name;
			}
		}
		$looks = array(
			'list'    => __( 'Numbered list', 'smarto-analytics' ),
			'cards'   => __( 'Cards with images', 'smarto-analytics' ),
			'compact' => __( 'Compact', 'smarto-analytics' ),
		);

		echo '<p><label for="' . esc_attr( $this->get_field_id( 'title' ) ) . '">' . esc_html__( 'Title:', 'smarto-analytics' ) . '</label><input class="widefat" id="' . esc_attr( $this->get_field_id( 'title' ) ) . '" name="' . esc_attr( $this->get_field_name( 'title' ) ) . '" type="text" value="' . esc_attr( $v['title'] ) . '"></p>';
		echo '<p><label for="' . esc_attr( $this->get_field_id( 'count' ) ) . '">' . esc_html__( 'Number of posts:', 'smarto-analytics' ) . '</label> <input class="tiny-text" id="' . esc_attr( $this->get_field_id( 'count' ) ) . '" name="' . esc_attr( $this->get_field_name( 'count' ) ) . '" type="number" min="1" max="20" value="' . esc_attr( (string) (int) $v['count'] ) . '"></p>';
		self::select_field( $this, 'postType', __( 'Show:', 'smarto-analytics' ), $types, $v['postType'] );
		self::select_field(
			$this,
			'period',
			__( 'Views counted over:', 'smarto-analytics' ),
			array(
				'30d' => __( 'Last 30 days', 'smarto-analytics' ),
				'all' => __( 'All time', 'smarto-analytics' ),
			),
			$v['period']
		);
		self::select_field( $this, 'display', __( 'Look:', 'smarto-analytics' ), $looks, $v['display'] );
		echo '<p><input type="checkbox" class="checkbox" id="' . esc_attr( $this->get_field_id( 'showViews' ) ) . '" name="' . esc_attr( $this->get_field_name( 'showViews' ) ) . '" value="1" ' . checked( ! empty( $v['showViews'] ), true, false ) . '> <label for="' . esc_attr( $this->get_field_id( 'showViews' ) ) . '">' . esc_html__( 'Show view counts', 'smarto-analytics' ) . '</label></p>';
		return '';
	}

	/**
	 * A select field.
	 *
	 * @param \WP_Widget $widget  Widget.
	 * @param string     $key     Field.
	 * @param string     $label   Label.
	 * @param array      $choices Value => label.
	 * @param string     $current Saved value.
	 */
	private static function select_field( $widget, $key, $label, array $choices, $current ) {
		echo '<p><label for="' . esc_attr( $widget->get_field_id( $key ) ) . '">' . esc_html( $label ) . '</label> <select class="widefat" id="' . esc_attr( $widget->get_field_id( $key ) ) . '" name="' . esc_attr( $widget->get_field_name( $key ) ) . '">';
		foreach ( $choices as $value => $text ) {
			echo '<option value="' . esc_attr( $value ) . '" ' . selected( $current, $value, false ) . '>' . esc_html( $text ) . '</option>';
		}
		echo '</select></p>';
	}

	/**
	 * Cleans saved values.
	 *
	 * @param array $new_instance New values.
	 * @param array $old_instance Old values.
	 * @return array
	 */
	public function update( $new_instance, $old_instance ) {
		$type = sanitize_key( (string) ( $new_instance['postType'] ?? 'post' ) );
		return array(
			'title'     => sanitize_text_field( (string) ( $new_instance['title'] ?? '' ) ),
			'count'     => min( 20, max( 1, (int) ( $new_instance['count'] ?? 5 ) ) ),
			'period'    => 'all' === ( $new_instance['period'] ?? '' ) ? 'all' : '30d',
			'postType'  => post_type_exists( $type ) ? $type : 'post',
			'display'   => in_array( $new_instance['display'] ?? '', Popular_Posts::DISPLAYS, true ) ? $new_instance['display'] : 'list',
			'showViews' => empty( $new_instance['showViews'] ) ? 0 : 1,
		);
	}
}
