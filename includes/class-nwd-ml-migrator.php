<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Automatic & One-Click WPML -> NWD ML Migrator.
 * Imports languages, locales, all translation links (pages, posts, menus, categories, media),
 * and actual translated strings — leaving behind WPML's bloated icl_string_pages table.
 */
class NWD_ML_Migrator {

	/** @var NWD_ML_DB */
	private $db;

	public function __construct( NWD_ML_DB $db ) {
		$this->db = $db;
	}

	public function has_wpml_tables(): bool {
		global $wpdb;
		$t = $wpdb->prefix . 'icl_translations';
		return (bool) $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $t ) );
	}

	/**
	 * Run full idempotent migration from WPML tables into NWD ML tables.
	 *
	 * @return array<string, mixed> Migration summary report.
	 */
	public function migrate_all(): array {
		global $wpdb;
		$this->db->install_tables();

		$report = array(
			'languages'    => 0,
			'translations' => 0,
			'strings'      => 0,
			'timestamp'    => current_time( 'mysql' ),
		);

		$wpml_settings = get_option( 'icl_sitepress_settings', array() );
		$default_lang  = is_array( $wpml_settings ) && ! empty( $wpml_settings['default_language'] )
			? sanitize_key( (string) $wpml_settings['default_language'] )
			: 'en';

		// 1. Migrate active languages + locale map + native names.
		$t_icl_langs  = $wpdb->prefix . 'icl_languages';
		$t_icl_ltrans = $wpdb->prefix . 'icl_languages_translations';
		$t_icl_lmap   = $wpdb->prefix . 'icl_locale_map';

		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $t_icl_langs ) ) ) {
			$locale_map = array();
			if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $t_icl_lmap ) ) ) {
				foreach ( (array) $wpdb->get_results( "SELECT code, locale FROM {$t_icl_lmap}" ) as $lm ) {
					$locale_map[ $lm->code ] = $lm->locale;
				}
			}

			$active_langs = (array) $wpdb->get_results( "SELECT * FROM {$t_icl_langs} WHERE active = 1" );
			$order        = 1;
			foreach ( $active_langs as $l ) {
				$code        = sanitize_key( (string) $l->code );
				$native_name = (string) $l->english_name;
				if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $t_icl_ltrans ) ) ) {
					$n = $wpdb->get_var(
						$wpdb->prepare(
							"SELECT name FROM {$t_icl_ltrans} WHERE language_code = %s AND display_language_code = %s LIMIT 1",
							$code,
							$code
						)
					);
					if ( ! empty( $n ) ) {
						$native_name = (string) $n;
					}
				}
				$locale   = $locale_map[ $code ] ?? ( ! empty( $l->default_locale ) ? (string) $l->default_locale : $code );
				$hreflang = ! empty( $l->tag ) ? (string) $l->tag : $code;

				$wpdb->replace(
					$this->db->t_languages,
					array(
						'code'         => $code,
						'english_name' => (string) $l->english_name,
						'native_name'  => $native_name,
						'locale'       => $locale,
						'hreflang'     => $hreflang,
						'flag'         => $code . '.png',
						'is_default'   => ( $code === $default_lang ) ? 1 : 0,
						'is_active'    => 1,
						'sort_order'   => $order++,
					)
				);
				$report['languages']++;
			}
		}

		// 2. Migrate ALL translation links from icl_translations (exact trid preservation!).
		$t_icl_tr = $wpdb->prefix . 'icl_translations';
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $t_icl_tr ) ) ) {
			$rows = (array) $wpdb->get_results(
				"SELECT element_type, element_id, trid, language_code, source_language_code FROM {$t_icl_tr} WHERE element_id IS NOT NULL AND element_id > 0"
			);
			foreach ( $rows as $row ) {
				$wpdb->replace(
					$this->db->t_translations,
					array(
						'element_type'         => (string) $row->element_type,
						'element_id'           => (int) $row->element_id,
						'trid'                 => (int) $row->trid,
						'language_code'        => sanitize_key( (string) $row->language_code ),
						'source_language_code' => ! empty( $row->source_language_code ) ? sanitize_key( (string) $row->source_language_code ) : null,
					)
				);
				$report['translations']++;
			}
		}

		// 3. Migrate ONLY actual translated strings from icl_string_translations + icl_strings (skips 500k+ bloat!).
		$t_icl_st = $wpdb->prefix . 'icl_string_translations';
		$t_icl_s  = $wpdb->prefix . 'icl_strings';
		if (
			$wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $t_icl_st ) ) &&
			$wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $t_icl_s ) )
		) {
			$rows = (array) $wpdb->get_results(
				"SELECT st.language, st.value AS translated_value, st.status, s.context, s.name, s.value AS orig_value, s.language AS orig_lang
				 FROM {$t_icl_st} st
				 INNER JOIN {$t_icl_s} s ON s.id = st.string_id
				 WHERE st.value IS NOT NULL AND st.value != ''"
			);
			foreach ( $rows as $row ) {
				$this->db->save_string(
					(string) $row->context,
					(string) $row->name,
					(string) ( $row->orig_lang ?: $default_lang ),
					(string) $row->orig_value,
					sanitize_key( (string) $row->language ),
					(string) $row->translated_value,
					(int) $row->status
				);
				$report['strings']++;
			}
		}

		// Save default NWD ML settings.
		$settings = (array) get_option( 'nwd_ml_settings', array() );
		if ( empty( $settings ) ) {
			update_option(
				'nwd_ml_settings',
				array(
					'switcher_menu_location' => 'main-nav',
					'sticky_links_enabled'   => 1,
					'hreflang_enabled'       => 1,
				),
				true
			);
		}

		update_option( 'nwd_ml_migrated_from_wpml', $report, true );
		$this->db->flush_cache();

		return $report;
	}

	/**
	 * Drop legacy WPML icl_* tables to reclaim database space (e.g. 95+ MB of icl_string_pages bloat).
	 * Only call after verifying NWD ML migration succeeded!
	 *
	 * @return string[] List of dropped table names.
	 */
	public function drop_legacy_wpml_tables(): array {
		global $wpdb;
		$like    = $wpdb->esc_like( $wpdb->prefix . 'icl_' ) . '%';
		$tables  = (array) $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $like ) );
		$dropped = array();
		foreach ( $tables as $table ) {
			$wpdb->query( "DROP TABLE IF EXISTS `{$table}`" );
			$dropped[] = $table;
		}
		return $dropped;
	}
}
