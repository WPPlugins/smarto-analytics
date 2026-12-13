<?php
/**
 * Popular Posts block and shortcodes.
 *
 * @package WPSmarto\Analytics
 */

namespace WPSmarto\Analytics\Frontend;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Lists the most viewed posts from the counts the hourly task stores on
 * each post, so the front end runs one ordinary WP_Query.
 */
final class Popular_Posts {

	const DISPLAYS = array( 'list', 'cards', 'compact' );

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_action( 'widgets_init', array( __CLASS__, 'register_widget' ) );
		Auto_Insert::init();
	}

	/**
	 * Classic widget, for themes with widget areas.
	 */
	public static function register_widget() {
		register_widget( Popular_Widget::class );
	}

	/**
	 * Loads the list styles where a shortcode, widget or automatic list prints.
	 */
	public static function enqueue_style() {
		wp_enqueue_style( 'smarto-analytics-popular-posts-style' );
	}

	/**
	 * Registers the block and shortcodes.
	 */
	public static function register() {
		register_block_type(
			SMARTO_ANALYTICS_PATH . 'assets/blocks/popular-posts',
			array( 'render_callback' => array( __CLASS__, 'render_block' ) )
		);
		if ( function_exists( 'wp_set_script_translations' ) ) {
			wp_set_script_translations( 'smarto-analytics-popular-posts-editor-script', 'smarto-analytics' );
		}
		add_shortcode( 'smarto_analytics_popular', array( __CLASS__, 'shortcode' ) );
		add_shortcode( 'smarto_analytics_views', array( __CLASS__, 'views_shortcode' ) );
	}

	/**
	 * Block render.
	 *
	 * @param array $attributes Block attributes.
	 * @return string
	 */
	public static function render_block( $attributes ) {
		$wrapper = function_exists( 'get_block_wrapper_attributes' ) ? get_block_wrapper_attributes( array( 'class' => 'sa-popular' ) ) : 'class="sa-popular"';
		return '<div ' . $wrapper . '>' . self::html( (array) $attributes ) . '</div>';
	}

	/**
	 * [smarto_analytics_popular count="5" period="30d" type="post" views="yes" title="" display="list"].
	 *
	 * @param array $atts Attributes.
	 * @return string
	 */
	public static function shortcode( $atts ) {
		$atts = shortcode_atts(
			array(
				'count'   => 5,
				'period'  => '30d',
				'type'    => 'post',
				'views'   => 'yes',
				'title'   => '',
				'display' => 'list',
			),
			$atts,
			'smarto_analytics_popular'
		);
		self::enqueue_style();
		return '<div class="sa-popular">' . self::html(
			array(
				'count'     => (int) $atts['count'],
				'period'    => $atts['period'],
				'postType'  => $atts['type'],
				'showViews' => 'no' !== $atts['views'],
				'title'     => $atts['title'],
				'display'   => $atts['display'],
			)
		) . '</div>';
	}

	/**
	 * [smarto_analytics_views id="" period="30d"]: one post's view count.
	 *
	 * @param array $atts Attributes.
	 * @return string
	 */
	public static function views_shortcode( $atts ) {
		$atts    = shortcode_atts(
			array(
				'id'     => 0,
				'period' => '30d',
			),
			$atts,
			'smarto_analytics_views'
		);
		$post_id = $atts['id'] ? absint( $atts['id'] ) : (int) get_the_ID();
		if ( ! $post_id || 'publish' !== get_post_status( $post_id ) || post_password_required( $post_id ) ) {
			return '';
		}
		$views = 'all' === $atts['period'] ? smarto_analytics_get_total_views( $post_id ) : smarto_analytics_get_views( $post_id );
		/* translators: %s: number of views. */
		return '<span class="sa-views">' . esc_html( sprintf( _n( '%s view', '%s views', $views, 'smarto-analytics' ), number_format_i18n( $views ) ) ) . '</span>';
	}

	/**
	 * The list.
	 *
	 * @param array $a count, period (30d|all), postType, showViews, title, display (list|cards|compact), hideEmpty.
	 * @return string
	 */
	public static function html( array $a ) {
		$count = min( 20, max( 1, (int) ( $a['count'] ?? 5 ) ) );
		$key   = 'all' === ( $a['period'] ?? '30d' ) ? '_smarto_analytics_views_total' : '_smarto_analytics_views_30d';
		$type  = sanitize_key( (string) ( $a['postType'] ?? 'post' ) );
		if ( ! post_type_exists( $type ) || ! is_post_type_viewable( $type ) ) {
			$type = 'post';
		}

		$query = new \WP_Query(
			array(
				'post_type'           => $type,
				'post_status'         => 'publish',
				'posts_per_page'      => $count + 1,
				'has_password'        => false,
				'ignore_sticky_posts' => true,
				'no_found_rows'       => true,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- reads one indexed meta key, limited to a few posts.
				'meta_key'            => $key,
				'orderby'             => 'meta_value_num',
				'order'               => 'DESC',
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- only posts that have views.
				'meta_query'          => array(
					array(
						'key'     => $key,
						'value'   => 0,
						'compare' => '>',
						'type'    => 'NUMERIC',
					),
				),
			)
		);

		$out = '';
		if ( ! empty( $a['title'] ) ) {
			$out .= '<h2 class="sa-popular-title">' . esc_html( $a['title'] ) . '</h2>';
		}
		$current = is_singular() ? (int) get_queried_object_id() : 0;
		$posts   = array_slice(
			array_values(
				array_filter(
					$query->posts,
					static function ( $post ) use ( $current ) {
						return (int) $post->ID !== $current;
					}
				)
			),
			0,
			$count
		);
		if ( ! $posts ) {
			if ( ! empty( $a['hideEmpty'] ) ) {
				return '';
			}
			return $out . '<p class="sa-popular-empty">' . esc_html__( 'No popular posts yet.', 'smarto-analytics' ) . '</p>';
		}

		$display = (string) ( $a['display'] ?? 'list' );
		$display = in_array( $display, self::DISPLAYS, true ) ? $display : 'list';
		$tag     = 'cards' === $display ? 'ul' : 'ol';
		$out    .= '<' . $tag . ' class="sa-popular-list is-' . esc_attr( $display ) . '">';
		foreach ( $posts as $post ) {
			$views = (int) get_post_meta( $post->ID, $key, true );
			$link  = esc_url( get_permalink( $post ) );
			$extra = self::price( $post );
			if ( ! empty( $a['showViews'] ) ) {
				/* translators: %s: number of views. */
				$extra .= ' <span class="sa-popular-views">' . esc_html( sprintf( _n( '%s view', '%s views', $views, 'smarto-analytics' ), number_format_i18n( $views ) ) ) . '</span>';
			}
			if ( 'cards' === $display ) {
				$image = get_the_post_thumbnail(
					$post,
					'medium',
					array(
						'loading' => 'lazy',
						'alt'     => '',
					)
				);
				$out  .= '<li class="sa-popular-card"><a href="' . $link . '"><span class="sa-popular-thumb' . ( $image ? '' : ' is-empty' ) . '">' . $image . '</span><span class="sa-popular-name">' . esc_html( get_the_title( $post ) ) . '</span></a>';
				$out  .= '' !== trim( $extra ) ? '<span class="sa-popular-meta">' . $extra . '</span>' : '';
			} else {
				$out .= '<li><a href="' . $link . '">' . esc_html( get_the_title( $post ) ) . '</a>' . $extra;
			}
			$out .= '</li>';
		}
		return $out . '</' . $tag . '>';
	}

	/**
	 * A product's price, for popular products.
	 *
	 * @param \WP_Post $post Post.
	 * @return string
	 */
	private static function price( $post ) {
		if ( 'product' !== $post->post_type || ! function_exists( 'wc_get_product' ) ) {
			return '';
		}
		$product = wc_get_product( $post );
		if ( ! $product || '' === $product->get_price_html() ) {
			return '';
		}
		return ' <span class="sa-popular-price">' . wp_kses_post( $product->get_price_html() ) . '</span>';
	}
}
