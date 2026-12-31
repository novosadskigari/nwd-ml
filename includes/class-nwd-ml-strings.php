<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * String Translation (zero frontend DB writes!) + Multilingual Text Widget (text_icl compatible).
 */
class NWD_ML_Strings {

	/** @var NWD_ML_DB */
	private $db;

	/** @var NWD_ML_Router */
	private $router;

	public function __construct( NWD_ML_DB $db, NWD_ML_Router $router ) {
		$this->db     = $db;
		$this->router = $router;
	}

	public function init(): void {
		// Register text_icl multilingual widget so existing footer widgets keep working seamlessly.
		add_action( 'widgets_init', array( $this, 'register_multilingual_text_widget' ), 1 );

		// Lightweight gettext translation filter (reads from per-request memory cache ONLY, never writes to DB).
		add_filter( 'gettext', array( $this, 'filter_gettext' ), 20, 3 );

		// Widget visibility by language (supports icl_language or nwd_ml_language).
		add_filter( 'widget_display_callback', array( $this, 'filter_widget_by_language' ), 5, 3 );
	}

	public function register_multilingual_text_widget(): void {
		if ( ! class_exists( 'WP_Widget_Text_Icl' ) ) {
			register_widget( 'NWD_ML_Widget_Text_Icl' );
		}
	}

	public function translate( string $context, string $name, string $original, ?string $lang = null ): string {
		$target = $lang ?: $this->router->get_current_language();
		if ( 'all' === $target ) {
			return $original;
		}
		$map = $this->db->get_strings_for_lang( $target );
		$k1  = $context . '::' . $name;
		if ( isset( $map[ $k1 ] ) && '' !== $map[ $k1 ] ) {
			return $map[ $k1 ];
		}
		$k2 = 'val::' . md5( $original );
		if ( isset( $map[ $k2 ] ) && '' !== $map[ $k2 ] ) {
			return $map[ $k2 ];
		}
		return $original;
	}

	public function filter_gettext( string $translation, string $text, string $domain ): string {
		if ( is_admin() ) {
			return $translation;
		}
		$lang = $this->router->get_current_language();
		if ( 'all' === $lang ) {
			return $translation;
		}
		$map = $this->db->get_strings_for_lang( $lang );
		if ( empty( $map ) ) {
			return $translation;
		}
		$k = 'val::' . md5( $text );
		if ( isset( $map[ $k ] ) && '' !== $map[ $k ] ) {
			return $map[ $k ];
		}
		return $translation;
	}

	public function filter_widget_by_language( $instance, $widget, $args ) {
		if ( ! is_array( $instance ) || is_admin() ) {
			return $instance;
		}
		$w_lang = $instance['icl_language'] ?? ( $instance['nwd_ml_language'] ?? 'multilingual' );
		if ( '' === $w_lang || 'multilingual' === $w_lang || 'all' === $w_lang ) {
			return $instance;
		}
		if ( $w_lang !== $this->router->get_current_language() ) {
			return false;
		}
		return $instance;
	}
}

/**
 * Drop-in replacement for WPML's WP_Widget_Text_Icl using the exact same `text_icl` option base
 * (`widget_text_icl`) so existing multilingual footer/sidebar widgets work with zero changes.
 */
class NWD_ML_Widget_Text_Icl extends WP_Widget {

	public function __construct() {
		parent::__construct(
			'text_icl',
			__( 'Multilingual Text (NWD ML)', 'nwd-ml' ),
			array(
				'classname'   => 'widget_text_icl',
				'description' => __( 'Arbitrary text or HTML displayed for a specific language.', 'nwd-ml' ),
			),
			array( 'width' => 400, 'height' => 350 )
		);
	}

	public function widget( $args, $instance ) {
		$w_lang = $instance['icl_language'] ?? 'multilingual';
		if ( 'multilingual' !== $w_lang && 'all' !== $w_lang && $w_lang !== nwd_ml()->router->get_current_language() ) {
			return;
		}

		$title = apply_filters( 'widget_title', $instance['title'] ?? '', $instance, $this->id_base );
		$text  = apply_filters( 'widget_text', $instance['text'] ?? '', $instance, $this );

		echo $args['before_widget'];
		if ( ! empty( $title ) ) {
			echo $args['before_title'] . $title . $args['after_title'];
		}
		echo '<div class="textwidget">';
		echo ! empty( $instance['filter'] ) ? wpautop( $text ) : $text;
		echo '</div>';
		echo $args['after_widget'];
	}

	public function form( $instance ) {
		$title  = $instance['title'] ?? '';
		$text   = $instance['text'] ?? '';
		$filter = ! empty( $instance['filter'] );
		$w_lang = $instance['icl_language'] ?? 'multilingual';
		$langs  = nwd_ml()->db->get_languages( true );
		?>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'title' ) ); ?>"><?php esc_html_e( 'Title:', 'nwd-ml' ); ?></label>
			<input class="widefat" id="<?php echo esc_attr( $this->get_field_id( 'title' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'title' ) ); ?>" type="text" value="<?php echo esc_attr( $title ); ?>" />
		</p>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'text' ) ); ?>"><?php esc_html_e( 'Content:', 'nwd-ml' ); ?></label>
			<textarea class="widefat" rows="8" id="<?php echo esc_attr( $this->get_field_id( 'text' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'text' ) ); ?>"><?php echo esc_textarea( $text ); ?></textarea>
		</p>
		<p>
			<input id="<?php echo esc_attr( $this->get_field_id( 'filter' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'filter' ) ); ?>" type="checkbox" <?php checked( $filter ); ?> />
			<label for="<?php echo esc_attr( $this->get_field_id( 'filter' ) ); ?>"><?php esc_html_e( 'Automatically add paragraphs', 'nwd-ml' ); ?></label>
		</p>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'icl_language' ) ); ?>"><?php esc_html_e( 'Display on language:', 'nwd-ml' ); ?></label>
			<select id="<?php echo esc_attr( $this->get_field_id( 'icl_language' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'icl_language' ) ); ?>">
				<option value="multilingual" <?php selected( $w_lang, 'multilingual' ); ?>><?php esc_html_e( 'All languages', 'nwd-ml' ); ?></option>
				<?php foreach ( $langs as $code => $lang_obj ) : ?>
					<option value="<?php echo esc_attr( $code ); ?>" <?php selected( $w_lang, $code ); ?>><?php echo esc_html( $lang_obj->english_name . ' (' . $code . ')' ); ?></option>
				<?php endforeach; ?>
			</select>
		</p>
		<?php
	}

	public function update( $new_instance, $old_instance ) {
		return array(
			'title'        => sanitize_text_field( $new_instance['title'] ?? '' ),
			'text'         => current_user_can( 'unfiltered_html' ) ? ( $new_instance['text'] ?? '' ) : wp_kses_post( $new_instance['text'] ?? '' ),
			'filter'       => ! empty( $new_instance['filter'] ),
			'icl_language' => sanitize_key( $new_instance['icl_language'] ?? 'multilingual' ),
		);
	}
}
