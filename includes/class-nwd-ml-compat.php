<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Lightweight SitePress global object shim so third-party plugins (e.g. Multi Rating,
 * Yoast SEO, Gravity Forms, WPBakery) that check `function_exists('icl_object_id')`
 * and then call `$sitepress->get_default_language()` work seamlessly without legacy WPML.
 */
class NWD_ML_SitePress_Compat {

	/** @var NWD_ML */
	private $ml;

	public function __construct( NWD_ML $ml ) {
		$this->ml = $ml;
	}

	public function get_default_language(): string {
		return $this->ml->router->get_default_language();
	}

	public function get_current_language(): string {
		return $this->ml->router->get_current_language();
	}

	public function switch_lang( $code = null ): void {
		if ( null === $code || '' === $code ) {
			$code = $this->get_default_language();
		}
		$this->ml->router->set_current_language( (string) $code );
	}

	public function get_active_languages( $refresh = false, $major_first = false, $order_by = 'english_name' ): array {
		$langs = $this->ml->db->get_languages( true );
		$out   = array();
		foreach ( $langs as $code => $l ) {
			$out[ $code ] = array(
				'code'           => $code,
				'id'             => $code,
				'english_name'   => $l->english_name,
				'native_name'    => $l->native_name,
				'display_name'   => $l->native_name ?: $l->english_name,
				'default_locale' => $l->locale,
				'tag'            => $l->hreflang ?: $code,
				'active'         => 1,
			);
		}
		return $out;
	}

	public function get_object_id( $element_id, $element_type = 'post', $return_original_if_missing = false, $ulanguage_code = null ) {
		return apply_filters( 'wpml_object_id', $element_id, $element_type, $return_original_if_missing, $ulanguage_code );
	}

	public function get_element_trid( $element_id, $element_type = 'post_post' ) {
		$details = $this->ml->db->get_element_details( (int) $element_id, (string) $element_type );
		return $details ? (int) $details->trid : false;
	}

	public function get_element_translations( $trid, $element_type = 'post_post' ): array {
		return $this->ml->db->get_translations_by_trid( (int) $trid, (string) $element_type );
	}

	public function get_element_language_details( $element_id, $element_type = 'post_post' ) {
		return $this->ml->db->get_element_details( (int) $element_id, (string) $element_type );
	}

	public function language_url( $code = false ): string {
		$lang = $code ? (string) $code : $this->get_current_language();
		$home = trailingslashit( (string) get_option( 'home' ) );
		return ( $lang === $this->get_default_language() ) ? $home : trailingslashit( $this->ml->router->add_lang_prefix( $home, $lang ) );
	}

	public function convert_url( $url, $code = null ): string {
		$target = $code ? (string) $code : $this->get_current_language();
		return $this->ml->router->add_lang_prefix( $this->ml->router->strip_lang_prefix( (string) $url ), $target );
	}

	public function get_setting( $key, $default = false ) {
		$settings = (array) get_option( 'nwd_ml_settings', array() );
		return $settings[ $key ] ?? $default;
	}

	public function __call( $name, $arguments ) {
		return null;
	}
}

/**
 * WPML Compatibility Layer:
 * Provides standard WPML hooks, filters, global $sitepress shim, and helper functions when legacy WPML is deactivated.
 */
class NWD_ML_Compat {

	public static function init( NWD_ML $ml ): void {
		global $sitepress;
		if ( ! isset( $sitepress ) || ! is_object( $sitepress ) ) {
			$sitepress = new NWD_ML_SitePress_Compat( $ml );
		}

		if ( ! defined( 'ICL_LANGUAGE_CODE' ) ) {
			define( 'ICL_LANGUAGE_CODE', $ml->router->get_current_language() );
		}

		add_filter(
			'wpml_current_language',
			static function () use ( $ml ) {
				return $ml->router->get_current_language();
			}
		);

		add_filter(
			'wpml_default_language',
			static function () use ( $ml ) {
				return $ml->router->get_default_language();
			}
		);

		add_filter(
			'wpml_object_id',
			static function ( $element_id, $element_type = 'post', $return_original_if_missing = false, $ulanguage_code = null ) use ( $ml ) {
				$target = $ulanguage_code ?: $ml->router->get_current_language();
				$type   = ( 0 === strpos( (string) $element_type, 'post_' ) || 0 === strpos( (string) $element_type, 'tax_' ) )
					? (string) $element_type
					: ( taxonomy_exists( (string) $element_type ) ? 'tax_' . $element_type : 'post_' . $element_type );
				return $ml->db->get_translated_element_id( (int) $element_id, $type, (string) $target, (bool) $return_original_if_missing );
			},
			10,
			4
		);

		add_filter(
			'wpml_active_languages',
			static function ( $empty = null, $args = array() ) use ( $ml ) {
				$langs = $ml->db->get_languages( true );
				$cur   = $ml->router->get_current_language();
				$out   = array();
				foreach ( $langs as $code => $l ) {
					$out[ $code ] = array(
						'code'             => $code,
						'id'               => $code,
						'native_name'      => $l->native_name,
						'translated_name'  => $l->english_name,
						'active'           => ( $code === $cur ) ? 1 : 0,
						'default_locale'   => $l->locale,
						'url'              => $ml->router->get_current_url_for_language( $code ),
						'country_flag_url' => $ml->switcher->get_flag_url( $code, (string) $l->flag ),
						'language_code'    => $code,
					);
				}
				return $out;
			},
			10,
			2
		);

		add_filter(
			'wpml_permalink',
			static function ( $url, $lang = null ) use ( $ml ) {
				$target = $lang ?: $ml->router->get_current_language();
				return $ml->router->add_lang_prefix( $ml->router->strip_lang_prefix( (string) $url ), (string) $target );
			},
			10,
			2
		);

		add_filter(
			'wpml_translate_single_string',
			static function ( $original_value, $domain, $name, $language_code = null ) use ( $ml ) {
				return $ml->strings->translate( (string) $domain, (string) $name, (string) $original_value, $language_code );
			},
			10,
			4
		);

		add_action(
			'wpml_switch_language',
			static function ( $lang = null ) use ( $ml ) {
				if ( $lang ) {
					$ml->router->set_current_language( (string) $lang );
				}
			},
			10,
			1
		);
	}
}

if ( ! function_exists( 'icl_object_id' ) ) {
	function icl_object_id( $element_id, $element_type = 'post', $return_original_if_missing = false, $ulanguage_code = null ) {
		return apply_filters( 'wpml_object_id', $element_id, $element_type, $return_original_if_missing, $ulanguage_code );
	}
}

if ( ! function_exists( 'icl_get_languages' ) ) {
	function icl_get_languages( $args = '' ) {
		return apply_filters( 'wpml_active_languages', null, $args );
	}
}

if ( ! function_exists( 'icl_t' ) ) {
	function icl_t( $context, $name, $value = false ) {
		return apply_filters( 'wpml_translate_single_string', (string) $value, (string) $context, (string) $name );
	}
}

if ( ! function_exists( 'icl_translate' ) ) {
	function icl_translate( $context, $name, $value = false, $allow_empty_value = false, &$has_translation = null, $target_lang = null ) {
		return apply_filters( 'wpml_translate_single_string', (string) $value, (string) $context, (string) $name, $target_lang );
	}
}

if ( ! function_exists( 'icl_register_string' ) ) {
	function icl_register_string( $context, $name, $value ) {
		return true;
	}
}
