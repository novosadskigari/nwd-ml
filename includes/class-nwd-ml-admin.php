<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WP-Admin Dashboard for NWD ML:
 * Overview & Migration, Languages, Translation Management, String Translation, Sticky Links, Settings.
 */
class NWD_ML_Admin {

	/** @var NWD_ML */
	private $ml;

	public function __construct( NWD_ML $ml ) {
		$this->ml = $ml;
	}

	public function init(): void {
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_post_nwd_ml_run_migration', array( $this, 'handle_run_migration' ) );
		add_action( 'admin_post_nwd_ml_drop_wpml_tables', array( $this, 'handle_drop_wpml_tables' ) );
		add_action( 'admin_post_nwd_ml_save_string', array( $this, 'handle_save_string' ) );
		add_action( 'admin_post_nwd_ml_revert_sticky_links', array( $this, 'handle_revert_sticky_links' ) );
		add_action( 'admin_post_nwd_ml_save_settings', array( $this, 'handle_save_settings' ) );
	}

	public function register_menu(): void {
		add_menu_page(
			__( 'NWD ML Multilingual', 'nwd-ml' ),
			'NWD ML',
			'manage_options',
			'nwd-ml',
			array( $this, 'render_page' ),
			'dashicons-translation',
			65
		);
	}

	public function render_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$tab = isset( $_GET['tab'] ) ? sanitize_key( (string) $_GET['tab'] ) : 'overview';
		$tabs = array(
			'overview' => __( 'Overview & Migration', 'nwd-ml' ),
			'tm'       => __( 'Translation Management', 'nwd-ml' ),
			'strings'  => __( 'String Translation', 'nwd-ml' ),
			'sticky'   => __( 'Sticky Links', 'nwd-ml' ),
			'settings' => __( 'Settings', 'nwd-ml' ),
		);
		?>
		<div class="wrap">
			<h1>NWD ML — Multilingual CMS Suite <small style="font-size:13px;color:#666;">v<?php echo esc_html( NWD_ML_VERSION ); ?> &middot; by <a href="https://www.niceworkdone.com" target="_blank" rel="noopener noreferrer">Nice Work Done</a></small></h1>
			<?php if ( isset( $_GET['nwd_msg'] ) ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php echo esc_html( sanitize_text_field( wp_unslash( $_GET['nwd_msg'] ) ) ); ?></p></div>
			<?php endif; ?>

			<h2 class="nav-tab-wrapper">
				<?php foreach ( $tabs as $slug => $label ) : ?>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=nwd-ml&tab=' . $slug ) ); ?>" class="nav-tab <?php echo $tab === $slug ? 'nav-tab-active' : ''; ?>">
						<?php echo esc_html( $label ); ?>
					</a>
				<?php endforeach; ?>
			</h2>

			<div style="margin-top:20px;">
				<?php
				switch ( $tab ) {
					case 'tm':
						$this->render_tab_tm();
						break;
					case 'strings':
						$this->render_tab_strings();
						break;
					case 'sticky':
						$this->render_tab_sticky();
						break;
					case 'settings':
						$this->render_tab_settings();
						break;
					default:
						$this->render_tab_overview();
						break;
				}
				?>
			</div>
		</div>
		<?php
	}

	private function render_tab_overview(): void {
		global $wpdb;
		$langs      = $this->ml->db->get_languages( false );
		$tr_count   = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$this->ml->db->t_translations}" );
		$str_count  = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$this->ml->db->t_strings}" );
		$migrated   = get_option( 'nwd_ml_migrated_from_wpml' );
		$has_wpml   = $this->ml->migrator->has_wpml_tables();
		$media_stat = $this->ml->media->get_media_stats();
		?>
		<div class="card" style="max-width:850px;padding:16px;">
			<h2><?php esc_html_e( 'System Status', 'nwd-ml' ); ?></h2>
			<table class="widefat striped">
				<tbody>
					<tr><td><strong>Active Languages</strong></td><td><?php echo count( $langs ); ?> (<?php echo esc_html( implode( ', ', array_keys( $langs ) ) ); ?>)</td></tr>
					<tr><td><strong>Total Translation Links</strong></td><td><?php echo (int) $tr_count; ?></td></tr>
					<tr><td><strong>Translated Strings</strong></td><td><?php echo (int) $str_count; ?></td></tr>
					<tr><td><strong>Media Records</strong></td><td><?php echo esc_html( wp_json_encode( $media_stat ) ); ?></td></tr>
					<tr><td><strong>Sticky Links in Content</strong></td><td><?php echo (int) $this->ml->sticky_links->count_posts_with_sticky_links(); ?> pages (auto-resolved on render)</td></tr>
				</tbody>
			</table>
		</div>

		<div class="card" style="max-width:850px;padding:16px;margin-top:16px;">
			<h2><?php esc_html_e( 'WPML Auto-Migrator', 'nwd-ml' ); ?></h2>
			<?php if ( is_array( $migrated ) ) : ?>
				<p style="color:green;"><strong>Last migration:</strong> <?php echo esc_html( $migrated['timestamp'] ?? '' ); ?> — Languages: <?php echo (int) ( $migrated['languages'] ?? 0 ); ?>, Translations: <?php echo (int) ( $migrated['translations'] ?? 0 ); ?>, Strings: <?php echo (int) ( $migrated['strings'] ?? 0 ); ?>.</p>
			<?php endif; ?>

			<?php if ( $has_wpml ) : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline-block;margin-right:10px;">
					<input type="hidden" name="action" value="nwd_ml_run_migration" />
					<?php wp_nonce_field( 'nwd_ml_run_migration' ); ?>
					<button type="submit" class="button button-primary"><?php esc_html_e( 'Re-Run WPML -> NWD ML Migration', 'nwd-ml' ); ?></button>
				</form>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline-block;" onsubmit="return confirm('Drop all legacy icl_* tables? Make sure you have a DB backup first!');">
					<input type="hidden" name="action" value="nwd_ml_drop_wpml_tables" />
					<?php wp_nonce_field( 'nwd_ml_drop_wpml_tables' ); ?>
					<button type="submit" class="button button-secondary"><?php esc_html_e( 'Drop Legacy WPML Tables (Free DB Space)', 'nwd-ml' ); ?></button>
				</form>
			<?php else : ?>
				<p><?php esc_html_e( 'No legacy WPML icl_* tables detected. Database is clean!', 'nwd-ml' ); ?></p>
			<?php endif; ?>
		</div>
		<?php
	}

	private function render_tab_tm(): void {
		global $wpdb;
		$langs = $this->ml->db->get_languages( true );
		$rows  = $wpdb->get_results(
			"SELECT tr.trid, tr.element_id, tr.language_code, p.post_title, p.post_status
			 FROM {$this->ml->db->t_translations} tr
			 INNER JOIN {$wpdb->posts} p ON p.ID = tr.element_id
			 WHERE tr.element_type = 'post_page' AND p.post_status IN ('publish','draft','private')
			 ORDER BY tr.trid DESC"
		);
		$grouped = array();
		foreach ( (array) $rows as $r ) {
			$grouped[ (int) $r->trid ][ $r->language_code ] = $r;
		}
		?>
		<h2><?php esc_html_e( 'Pages Translation Matrix', 'nwd-ml' ); ?> (<?php echo count( $grouped ); ?> groups)</h2>
		<table class="widefat striped">
			<thead>
				<tr>
					<th style="width:70px;">TRID</th>
					<?php foreach ( $langs as $code => $l ) : ?>
						<th><?php echo esc_html( $l->english_name . ' (' . strtoupper( $code ) . ')' ); ?></th>
					<?php endforeach; ?>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $grouped as $trid => $items ) : ?>
					<tr>
						<td>#<?php echo (int) $trid; ?></td>
						<?php
						$first_item = reset( $items );
						foreach ( $langs as $code => $l ) :
							?>
							<td>
								<?php if ( isset( $items[ $code ] ) ) : ?>
									<?php $it = $items[ $code ]; ?>
									<a href="<?php echo esc_url( get_edit_post_link( (int) $it->element_id ) ); ?>"><strong><?php echo esc_html( $it->post_title ); ?></strong></a>
									<small>(<?php echo esc_html( $it->post_status ); ?>)</small>
								<?php elseif ( $first_item ) : ?>
									<?php
									$create_url = wp_nonce_url(
										admin_url( 'admin-post.php?action=nwd_ml_create_translation&source_id=' . (int) $first_item->element_id . '&target_lang=' . rawurlencode( $code ) ),
										'nwd_ml_create_tr_' . (int) $first_item->element_id
									);
									?>
									<a class="button button-small" href="<?php echo esc_url( $create_url ); ?>">+ Create <?php echo esc_html( strtoupper( $code ) ); ?></a>
								<?php endif; ?>
							</td>
						<?php endforeach; ?>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}

	private function render_tab_strings(): void {
		global $wpdb;
		$langs   = $this->ml->db->get_languages( true );
		$strings = (array) $wpdb->get_results( "SELECT * FROM {$this->ml->db->t_strings} ORDER BY id DESC LIMIT 200" );
		?>
		<div class="card" style="max-width:850px;padding:16px;margin-bottom:20px;">
			<h2><?php esc_html_e( 'Add / Update String Translation', 'nwd-ml' ); ?></h2>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="nwd_ml_save_string" />
				<?php wp_nonce_field( 'nwd_ml_save_string' ); ?>
				<table class="form-table">
					<tr><th>Context</th><td><input type="text" name="context" value="default" class="regular-text" required /></td></tr>
					<tr><th>Name</th><td><input type="text" name="name" value="" class="regular-text" required /></td></tr>
					<tr><th>Original Text</th><td><textarea name="orig_value" rows="2" class="large-text" required></textarea></td></tr>
					<tr>
						<th>Target Language</th>
						<td>
							<select name="lang">
								<?php foreach ( $langs as $code => $l ) : ?>
									<option value="<?php echo esc_attr( $code ); ?>"><?php echo esc_html( $l->english_name . ' (' . $code . ')' ); ?></option>
								<?php endforeach; ?>
							</select>
						</td>
					</tr>
					<tr><th>Translated Text</th><td><textarea name="translated_value" rows="2" class="large-text" required></textarea></td></tr>
				</table>
				<button type="submit" class="button button-primary"><?php esc_html_e( 'Save String', 'nwd-ml' ); ?></button>
			</form>
		</div>

		<table class="widefat striped">
			<thead><tr><th>Context</th><th>Name</th><th>Lang</th><th>Original</th><th>Translation</th></tr></thead>
			<tbody>
				<?php foreach ( $strings as $s ) : ?>
					<tr>
						<td><?php echo esc_html( $s->context ); ?></td>
						<td><?php echo esc_html( $s->name ); ?></td>
						<td><strong><?php echo esc_html( strtoupper( $s->lang ) ); ?></strong></td>
						<td><?php echo esc_html( wp_trim_words( wp_strip_all_tags( $s->orig_value ), 15 ) ); ?></td>
						<td><?php echo esc_html( wp_trim_words( wp_strip_all_tags( $s->translated_value ), 15 ) ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}

	private function render_tab_sticky(): void {
		$count = $this->ml->sticky_links->count_posts_with_sticky_links();
		?>
		<div class="card" style="max-width:850px;padding:16px;">
			<h2><?php esc_html_e( 'Sticky Links Manager', 'nwd-ml' ); ?></h2>
			<p>Currently <strong><?php echo (int) $count; ?></strong> posts/pages contain <code>?page_id=</code> or <code>?p=</code> sticky links. NWD ML automatically resolves them to clean SEO permalinks on render.</p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return confirm('Convert all sticky links in the database to permanent pretty permalinks?');">
				<input type="hidden" name="action" value="nwd_ml_revert_sticky_links" />
				<?php wp_nonce_field( 'nwd_ml_revert_sticky_links' ); ?>
				<button type="submit" class="button button-secondary"><?php esc_html_e( 'Convert Sticky Links to Pretty Permalinks in DB', 'nwd-ml' ); ?></button>
			</form>
		</div>
		<?php
	}

	private function render_tab_settings(): void {
		$settings  = (array) get_option( 'nwd_ml_settings', array() );
		$locations = get_registered_nav_menus();
		$cur_loc   = $settings['switcher_menu_location'] ?? 'main-nav';
		?>
		<div class="card" style="max-width:700px;padding:16px;">
			<h2><?php esc_html_e( 'NWD ML Settings', 'nwd-ml' ); ?></h2>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="nwd_ml_save_settings" />
				<?php wp_nonce_field( 'nwd_ml_save_settings' ); ?>
				<table class="form-table">
					<tr>
						<th>Language Switcher Menu Location</th>
						<td>
							<select name="switcher_menu_location">
								<option value="none" <?php selected( $cur_loc, 'none' ); ?>>None</option>
								<?php foreach ( $locations as $loc => $desc ) : ?>
									<option value="<?php echo esc_attr( $loc ); ?>" <?php selected( $cur_loc, $loc ); ?>><?php echo esc_html( $desc . ' (' . $loc . ')' ); ?></option>
								<?php endforeach; ?>
							</select>
						</td>
					</tr>
				</table>
				<button type="submit" class="button button-primary"><?php esc_html_e( 'Save Settings', 'nwd-ml' ); ?></button>
			</form>
		</div>
		<?php
	}

	public function handle_run_migration(): void {
		check_admin_referer( 'nwd_ml_run_migration' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Permission denied.' );
		}
		$r = $this->ml->migrator->migrate_all();
		wp_safe_redirect( admin_url( 'admin.php?page=nwd-ml&tab=overview&nwd_msg=' . rawurlencode( "Migrated {$r['languages']} languages, {$r['translations']} translations, {$r['strings']} strings." ) ) );
		exit;
	}

	public function handle_drop_wpml_tables(): void {
		check_admin_referer( 'nwd_ml_drop_wpml_tables' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Permission denied.' );
		}
		$dropped = $this->ml->migrator->drop_legacy_wpml_tables();
		wp_safe_redirect( admin_url( 'admin.php?page=nwd-ml&tab=overview&nwd_msg=' . rawurlencode( 'Dropped ' . count( $dropped ) . ' legacy WPML tables.' ) ) );
		exit;
	}

	public function handle_save_string(): void {
		check_admin_referer( 'nwd_ml_save_string' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Permission denied.' );
		}
		$this->ml->db->save_string(
			sanitize_text_field( wp_unslash( $_POST['context'] ?? 'default' ) ),
			sanitize_text_field( wp_unslash( $_POST['name'] ?? '' ) ),
			$this->ml->router->get_default_language(),
			wp_kses_post( wp_unslash( $_POST['orig_value'] ?? '' ) ),
			sanitize_key( wp_unslash( $_POST['lang'] ?? 'sr' ) ),
			wp_kses_post( wp_unslash( $_POST['translated_value'] ?? '' ) )
		);
		wp_safe_redirect( admin_url( 'admin.php?page=nwd-ml&tab=strings&nwd_msg=' . rawurlencode( 'String saved.' ) ) );
		exit;
	}

	public function handle_revert_sticky_links(): void {
		check_admin_referer( 'nwd_ml_revert_sticky_links' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Permission denied.' );
		}
		$n = $this->ml->sticky_links->revert_sticky_links_in_db();
		wp_safe_redirect( admin_url( 'admin.php?page=nwd-ml&tab=sticky&nwd_msg=' . rawurlencode( "Converted sticky links in {$n} posts." ) ) );
		exit;
	}

	public function handle_save_settings(): void {
		check_admin_referer( 'nwd_ml_save_settings' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Permission denied.' );
		}
		$settings                           = (array) get_option( 'nwd_ml_settings', array() );
		$settings['switcher_menu_location'] = sanitize_key( wp_unslash( $_POST['switcher_menu_location'] ?? 'main-nav' ) );
		update_option( 'nwd_ml_settings', $settings, true );
		wp_safe_redirect( admin_url( 'admin.php?page=nwd-ml&tab=settings&nwd_msg=' . rawurlencode( 'Settings saved.' ) ) );
		exit;
	}
}
