<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Language Switcher: Menu item with flags, shortcode [nwd_ml_switcher], and sidebar widget.
 */
class NWD_ML_Switcher {

	/** @var NWD_ML_DB */
	private $db;

	/** @var NWD_ML_Router */
	private $router;

	public function __construct( NWD_ML_DB $db, NWD_ML_Router $router ) {
		$this->db     = $db;
		$this->router = $router;
	}

	public function init(): void {
		add_filter( 'wp_nav_menu_items', array( $this, 'append_to_nav_menu' ), 20, 2 );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_shortcode( 'nwd_ml_switcher', array( $this, 'render_shortcode' ) );
		add_shortcode( 'wpml_language_switcher', array( $this, 'render_shortcode' ) );
		add_action( 'widgets_init', array( $this, 'register_widgets' ) );
	}

	public function enqueue_assets(): void {
		wp_enqueue_style( 'nwd-ml-switcher', NWD_ML_URL . 'assets/css/nwd-ml.css', array(), NWD_ML_VERSION );
	}

	public function get_flag_url( string $code, string $flag_file = '' ): string {
		$file = '' !== $flag_file ? $flag_file : $code . '.png';
		if ( file_exists( NWD_ML_DIR . 'assets/flags/' . $file ) ) {
			return NWD_ML_URL . 'assets/flags/' . $file;
		}
		return NWD_ML_URL . 'assets/flags/' . $code . '.png';
	}

	/**
	 * Append dropdown flag language switcher to main-nav (matches existing site design).
	 */
	public function append_to_nav_menu( string $items, $args ): string {
		$settings = (array) get_option( 'nwd_ml_settings', array() );
		$location = isset( $settings['switcher_menu_location'] ) ? (string) $settings['switcher_menu_location'] : 'main-nav';
		if ( '' === $location || 'none' === $location ) {
			return $items;
		}
		if ( ! isset( $args->theme_location ) || $args->theme_location !== $location ) {
			return $items;
		}

		$langs = $this->db->get_languages( true );
		if ( count( $langs ) <= 1 ) {
			return $items;
		}

		$current = $this->router->get_current_language();
		if ( ! isset( $langs[ $current ] ) ) {
			$current = $this->router->get_default_language();
		}

		$cur_lang  = $langs[ $current ];
		$cur_url   = $this->router->get_current_url_for_language( $current );
		$cur_flag  = $this->get_flag_url( $current, (string) $cur_lang->flag );
		$cur_title = ! empty( $cur_lang->native_name ) ? $cur_lang->native_name : $cur_lang->english_name;

		$sub_items = '';
		foreach ( $langs as $code => $lang_obj ) {
			if ( $code === $current ) {
				continue;
			}
			$url   = $this->router->get_current_url_for_language( $code );
			$flag  = $this->get_flag_url( $code, (string) $lang_obj->flag );
			$title = ! empty( $lang_obj->native_name ) ? $lang_obj->native_name : $lang_obj->english_name;

			$sub_items .= sprintf(
				'<li id="menu-item-nwd-ml-%1$s" class="menu-item nwd-ml-ls-item nwd-ml-ls-item-%1$s wpml-ls-item wpml-ls-item-%1$s wpml-ls-menu-item menu-item-no-children">'
				. '<a title="%2$s" href="%3$s"><img class="nwd-ml-flag wpml-ls-flag" src="%4$s" alt="%1$s" title="%2$s" width="18" height="12" /></a>'
				. '</li>',
				esc_attr( $code ),
				esc_attr( $title ),
				esc_url( $url ),
				esc_url( $flag )
			);
		}

		$html = sprintf(
			'<li id="menu-item-nwd-ml-%1$s" class="menu-item menu-item-has-children nwd-ml-ls-item nwd-ml-ls-current wpml-ls-item wpml-ls-item-%1$s wpml-ls-current-language wpml-ls-menu-item">'
			. '<a title="%2$s" href="%3$s"><img class="nwd-ml-flag wpml-ls-flag" src="%4$s" alt="%1$s" title="%2$s" width="18" height="12" /></a>'
			. '<a class="menu-button" title="Click to Open Menu"><i class="fa fa-chevron-right"></i></a>'
			. '<ul class="sub-menu">%5$s</ul>'
			. '</li>',
			esc_attr( $current ),
			esc_attr( $cur_title ),
			esc_url( $cur_url ),
			esc_url( $cur_flag ),
			$sub_items
		);

		return $items . $html;
	}

	public function render_shortcode( $atts = array() ): string {
		$atts = shortcode_atts(
			array(
				'show_flags' => '1',
				'show_names' => '1',
			),
			(array) $atts,
			'nwd_ml_switcher'
		);

		$langs = $this->db->get_languages( true );
		if ( empty( $langs ) ) {
			return '';
		}
		$current = $this->router->get_current_language();
		$out     = '<ul class="nwd-ml-switcher-list">';
		foreach ( $langs as $code => $lang_obj ) {
			$url    = $this->router->get_current_url_for_language( $code );
			$flag   = $this->get_flag_url( $code, (string) $lang_obj->flag );
			$name   = ! empty( $lang_obj->native_name ) ? $lang_obj->native_name : $lang_obj->english_name;
			$active = ( $code === $current ) ? ' nwd-ml-active' : '';
			$out   .= '<li class="nwd-ml-switcher-item' . $active . '"><a href="' . esc_url( $url ) . '">';
			if ( '1' === (string) $atts['show_flags'] ) {
				$out .= '<img class="nwd-ml-flag" src="' . esc_url( $flag ) . '" alt="' . esc_attr( $code ) . '" width="18" height="12" /> ';
			}
			if ( '1' === (string) $atts['show_names'] ) {
				$out .= esc_html( $name );
			}
			$out .= '</a></li>';
		}
		$out .= '</ul>';
		return $out;
	}

	public function register_widgets(): void {
		register_widget( 'NWD_ML_Switcher_Widget' );
	}
}

class NWD_ML_Switcher_Widget extends WP_Widget {
	public function __construct() {
		parent::__construct(
			'nwd_ml_switcher_widget',
			__( 'NWD ML Language Switcher', 'nwd-ml' ),
			array( 'description' => __( 'Displays a language switcher with flags and names.', 'nwd-ml' ) )
		);
	}

	public function widget( $args, $instance ) {
		echo $args['before_widget'];
		if ( ! empty( $instance['title'] ) ) {
			echo $args['before_title'] . esc_html( apply_filters( 'widget_title', $instance['title'] ) ) . $args['after_title'];
		}
		echo nwd_ml()->switcher->render_shortcode(
			array(
				'show_flags' => ! empty( $instance['show_flags'] ) ? '1' : '0',
				'show_names' => ! empty( $instance['show_names'] ) ? '1' : '0',
			)
		);
		echo $args['after_widget'];
	}

	public function form( $instance ) {
		$title      = isset( $instance['title'] ) ? $instance['title'] : '';
		$show_flags = isset( $instance['show_flags'] ) ? (bool) $instance['show_flags'] : true;
		$show_names = isset( $instance['show_names'] ) ? (bool) $instance['show_names'] : true;
		?>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'title' ) ); ?>"><?php esc_html_e( 'Title:', 'nwd-ml' ); ?></label>
			<input class="widefat" id="<?php echo esc_attr( $this->get_field_id( 'title' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'title' ) ); ?>" type="text" value="<?php echo esc_attr( $title ); ?>" />
		</p>
		<p>
			<input class="checkbox" type="checkbox" <?php checked( $show_flags ); ?> id="<?php echo esc_attr( $this->get_field_id( 'show_flags' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'show_flags' ) ); ?>" />
			<label for="<?php echo esc_attr( $this->get_field_id( 'show_flags' ) ); ?>"><?php esc_html_e( 'Show flags', 'nwd-ml' ); ?></label>
		</p>
		<p>
			<input class="checkbox" type="checkbox" <?php checked( $show_names ); ?> id="<?php echo esc_attr( $this->get_field_id( 'show_names' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'show_names' ) ); ?>" />
			<label for="<?php echo esc_attr( $this->get_field_id( 'show_names' ) ); ?>"><?php esc_html_e( 'Show language names', 'nwd-ml' ); ?></label>
		</p>
		<?php
	}

	public function update( $new_instance, $old_instance ) {
		return array(
			'title'      => sanitize_text_field( $new_instance['title'] ?? '' ),
			'show_flags' => ! empty( $new_instance['show_flags'] ) ? 1 : 0,
			'show_names' => ! empty( $new_instance['show_names'] ) ? 1 : 0,
		);
	}
}
