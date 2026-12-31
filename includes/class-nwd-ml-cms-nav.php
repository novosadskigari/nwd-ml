<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * CMS Navigation Module (replaces WPML CMS Nav):
 * Provides language-aware breadcrumbs, hierarchical sidebar page-tree navigation widget, and shortcodes.
 */
class NWD_ML_CMS_Nav {

	/** @var NWD_ML_DB */
	private $db;

	/** @var NWD_ML_Router */
	private $router;

	public function __construct( NWD_ML_DB $db, NWD_ML_Router $router ) {
		$this->db     = $db;
		$this->router = $router;
	}

	public function init(): void {
		add_shortcode( 'nwd_ml_breadcrumbs', array( $this, 'render_breadcrumbs' ) );
		add_shortcode( 'nwd_ml_sidebar_nav', array( $this, 'render_sidebar_nav' ) );
		add_action( 'widgets_init', array( $this, 'register_widget' ) );

		// Legacy action hooks used by WPML CMS Nav themes.
		add_action( 'icl_navigation_breadcrumb', array( $this, 'echo_breadcrumbs' ) );
		add_action( 'icl_navigation_sidebar', array( $this, 'echo_sidebar_nav' ) );
	}

	public function register_widget(): void {
		register_widget( 'NWD_ML_CMS_Nav_Widget' );
	}

	public function echo_breadcrumbs(): void {
		echo $this->render_breadcrumbs();
	}

	public function echo_sidebar_nav(): void {
		echo $this->render_sidebar_nav();
	}

	public function render_breadcrumbs( $atts = array() ): string {
		$atts = shortcode_atts( array( 'separator' => ' &raquo; ' ), (array) $atts );
		$out  = '<nav class="nwd-ml-breadcrumbs" aria-label="Breadcrumb">';
		$out .= '<a href="' . esc_url( home_url( '/' ) ) . '">' . esc_html( get_bloginfo( 'name' ) ) . '</a>';

		if ( is_page() && ! is_front_page() ) {
			$post      = get_post();
			$ancestors = array_reverse( get_post_ancestors( $post ) );
			foreach ( $ancestors as $anc_id ) {
				$out .= $atts['separator'] . '<a href="' . esc_url( get_permalink( $anc_id ) ) . '">' . esc_html( get_the_title( $anc_id ) ) . '</a>';
			}
			$out .= $atts['separator'] . '<span>' . esc_html( get_the_title( $post ) ) . '</span>';
		} elseif ( is_single() ) {
			$out .= $atts['separator'] . '<span>' . esc_html( get_the_title() ) . '</span>';
		}

		$out .= '</nav>';
		return $out;
	}

	public function render_sidebar_nav( $atts = array() ): string {
		if ( ! is_page() ) {
			return '';
		}
		$post      = get_post();
		$ancestors = get_post_ancestors( $post );
		$root_id   = ! empty( $ancestors ) ? (int) end( $ancestors ) : (int) $post->ID;

		$children = wp_list_pages(
			array(
				'child_of' => $root_id,
				'title_li' => '',
				'echo'     => 0,
			)
		);
		if ( empty( $children ) ) {
			return '';
		}
		return '<div class="nwd-ml-cms-nav"><h4><a href="' . esc_url( get_permalink( $root_id ) ) . '">' . esc_html( get_the_title( $root_id ) ) . '</a></h4><ul>' . $children . '</ul></div>';
	}
}

class NWD_ML_CMS_Nav_Widget extends WP_Widget {
	public function __construct() {
		parent::__construct(
			'nwd_ml_cms_nav_widget',
			__( 'NWD ML Sidebar Navigation', 'nwd-ml' ),
			array( 'description' => __( 'Hierarchical page navigation for the current language section.', 'nwd-ml' ) )
		);
	}

	public function widget( $args, $instance ) {
		$html = nwd_ml()->cms_nav->render_sidebar_nav();
		if ( '' === $html ) {
			return;
		}
		echo $args['before_widget'];
		if ( ! empty( $instance['title'] ) ) {
			echo $args['before_title'] . esc_html( apply_filters( 'widget_title', $instance['title'] ) ) . $args['after_title'];
		}
		echo $html;
		echo $args['after_widget'];
	}

	public function form( $instance ) {
		$title = $instance['title'] ?? '';
		?>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'title' ) ); ?>"><?php esc_html_e( 'Title:', 'nwd-ml' ); ?></label>
			<input class="widefat" id="<?php echo esc_attr( $this->get_field_id( 'title' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'title' ) ); ?>" type="text" value="<?php echo esc_attr( $title ); ?>" />
		</p>
		<?php
	}

	public function update( $new_instance, $old_instance ) {
		return array( 'title' => sanitize_text_field( $new_instance['title'] ?? '' ) );
	}
}
