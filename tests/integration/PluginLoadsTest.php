<?php

namespace DoujinProfile\Tests\Integration;

use WP_Block_Patterns_Registry;
use WP_Block_Type_Registry;

/**
 * 本体が読み込まれ、登録 (フックと優先度・分類・メタ・設定・ブロック・パターン・REST の経路) が揃っていること。
 */
final class PluginLoadsTest extends IntegrationTestCase {

	public function test_constants_and_autoloader(): void {
		$this->assertSame( '0.1.0', DOUJIN_PROFILE_VERSION );
		$this->assertTrue( class_exists( \DoujinProfile\Domain\ShopList::class ) );
		$this->assertSame( 'doujin-profile/v1', \DoujinProfile\REST_NAMESPACE );
		$this->assertSame( array( 'doujin_profile_shops', 'doujin_profile_sample_pages', 'doujin_profile_artist' ), array( \DoujinProfile\SHOPS_META, \DoujinProfile\SAMPLE_PAGES_META, \DoujinProfile\ARTIST_TAXONOMY ) );
		$this->assertSame( array( 'doujin_profile_affiliate_ids', 'doujin_profile_circle_pages', 'doujin_profile_social_accounts' ), array( \DoujinProfile\AFFILIATE_IDS_OPTION, \DoujinProfile\CIRCLE_PAGES_OPTION, \DoujinProfile\SOCIAL_ACCOUNTS_OPTION ) );
	}

	/** 名前空間の関数が、同じ名前のコアの関数を隠していないこと (隠すと、名前空間の中の呼び出しがすり替わる)。 */
	public function test_namespaced_functions_do_not_shadow_core_functions(): void {
		$shadowed = array();
		foreach ( get_defined_functions()['user'] as $name ) {
			if ( preg_match( '/^doujinprofile\\\\([a-z0-9_]+)$/', $name, $m ) && function_exists( '\\' . $m[1] ) ) {
				$shadowed[] = $m[1];
			}
		}
		$this->assertSame( array(), $shadowed );
	}

	public function test_hooks_keep_their_callbacks_and_priorities(): void {
		$expected = array(
			array( 'init', 'register_artist_taxonomy', 10 ),
			array( 'init', 'register_work_meta', 10 ),
			array( 'init', 'register_circle_settings', 10 ),
			array( 'init', 'register_blocks', 10 ),
			array( 'init', 'register_patterns', 10 ),
			array( 'init', 'register_coming_soon', 10 ),
			array( 'wp_insert_post_data', 'apply_sort_key', 10 ),
			array( 'added_post_meta', 'on_shops_changed', 10 ),
			array( 'updated_post_meta', 'on_shops_changed', 10 ),
			array( 'wp_after_insert_post', 'schedule_release', 10 ),
			array( 'deleted_post', 'forget_release', 10 ),
			array( 'doujin_profile_release', 'on_release', 10 ),
			array( 'doujin_profile_check_releases', 'check_all_releases', 10 ),
			array( 'query_loop_block_query_vars', 'order_query_loop', 10 ),
			array( 'pre_get_posts', 'order_artist_archive', 10 ),
			array( 'pre_get_posts', 'search_works_only', 10 ),
			array( 'updated_post_meta', 'on_cover_changed', 10 ),
			array( 'wp_update_attachment_metadata', 'add_og_image', 100 ),
			array( 'wp_calculate_image_srcset_meta', 'leave_og_image_out_of_srcset', 10 ),
			array( 'updated_post_meta', 'write_old_work_on_change', 20 ),
			array( 'update_option_doujin_profile_coming_soon', 'write_old_coming_soon', 20 ),
			array( 'wp_initialize_site', 'write_old_coming_soon_of_new_site', 110 ),
			array( 'rest_request_before_callbacks', 'reject_old_screen', 10 ),
			array( 'posts_search', 'search_by_artist', 10 ),
			array( 'login_redirect', 'redirect_to_my_page', 10 ),
			array( 'admin_menu', 'add_my_page_menu', 10 ),
			array( 'admin_enqueue_scripts', 'enqueue_my_page', 10 ),
			array( 'rest_api_init', 'register_import_routes', 10 ),
			array( 'block_categories_all', 'block_category', 10 ),
			array( 'wp_initialize_site', 'on_initialize_site', 100 ),
			array( 'pre_update_option_doujin_profile_coming_soon', 'guard_coming_soon', 10 ),
			array( 'template_redirect', 'coming_soon_gate', 1 ),
			array( 'wp_head', 'age_gate_head', 1 ),
			array( 'wp_footer', 'age_gate_dialog', 1 ),
			array( 'wp_head', 'head_meta', 2 ),
			array( 'init', 'register_analytics', 10 ),
			array( 'wp_head', 'analytics_head', 1 ),
			array( 'wp_generate_attachment_metadata', 'doujin_profile_discard_original_image', 99 ),
		);
		foreach ( $expected as list( $hook, $callback, $priority ) ) {
			$name = str_starts_with( $callback, 'doujin_profile_' ) ? $callback : 'DoujinProfile\\' . $callback;
			$this->assertSame( $priority, has_filter( $hook, $name ), "{$hook} → {$name}" );
		}
	}

	public function test_data_layer_is_registered(): void {
		$this->assertFalse( taxonomy_exists( 'artist' ) );
		$taxonomy = get_taxonomy( 'doujin_profile_artist' );
		$this->assertTrue( $taxonomy->show_in_rest );
		$this->assertSame( 'artist', $taxonomy->rewrite['slug'], '作家のページの URL は変えない' );
		$this->assertContains( 'post', $taxonomy->object_type );

		$keys = get_registered_meta_keys( 'post', 'post' );
		foreach ( array( 'doujin_profile_shops' => 30, 'doujin_profile_sample_pages' => 80 ) as $key => $max ) {
			$this->assertSame( 'DoujinProfile\\can_edit_work_meta', $keys[ $key ]['auth_callback'] );
			$this->assertTrue( $keys[ $key ]['single'] );
			$this->assertSame( $max, $keys[ $key ]['show_in_rest']['schema']['maxItems'] );
		}
		$old = array_filter( array_keys( $keys ), static fn( string $key ): bool => str_starts_with( $key, 'doujin_' ) && ! str_starts_with( $key, 'doujin_profile_' ) );
		$this->assertSame( array(), $old, 'doujin_ だけの名前は登録しない' );

		$settings = get_registered_settings();
		$this->assertSame( array( 'fanza' => '', 'dlsite' => '' ), $settings['doujin_profile_affiliate_ids']['default'] );
		foreach ( array( 'doujin_profile_affiliate_ids', 'doujin_profile_circle_pages', 'doujin_profile_social_accounts', 'doujin_profile_coming_soon' ) as $name ) {
			$this->assertSame( 'doujin_profile', $settings[ $name ]['group'] );
		}
	}

	public function test_blocks_patterns_and_rest_routes_are_registered(): void {
		$blocks = WP_Block_Type_Registry::get_instance();
		foreach ( array( 'work-card', 'links', 'more-works' ) as $block ) {
			$this->assertTrue( $blocks->is_registered( "doujin-profile/{$block}" ), $block );
			$this->assertSame( 'doujin-profile', $blocks->get_registered( "doujin-profile/{$block}" )->category );
		}
		$this->assertSame( array( 'shops', 'accounts' ), $blocks->get_registered( 'doujin-profile/links' )->attributes['list']['enum'] );

		$patterns = WP_Block_Patterns_Registry::get_instance();
		$this->assertTrue( $patterns->is_registered( 'doujin-profile/profile-header' ) );
		$this->assertTrue( $patterns->is_registered( 'doujin-profile/front-page' ) );
		$this->assertStringContainsString( '<!-- wp:doujin-profile/work-card /-->', $patterns->get_registered( 'doujin-profile/front-page' )['content'] );

		$routes = rest_get_server()->get_routes( 'doujin-profile/v1' );
		foreach ( array( 'product' => array( 'GET' ), 'cover' => array( 'POST' ), 'sample-pages' => array( 'GET', 'POST' ) ) as $path => $methods ) {
			$this->assertSame( $methods, array_merge( ...array_map( static fn( array $handler ): array => array_keys( $handler['methods'] ), $routes[ "/doujin-profile/v1/works/(?P<id>\\d+)/{$path}" ] ) ), $path );
		}
	}

	public function test_my_page_data_and_url(): void {
		$this->useSite();
		$data = \DoujinProfile\my_page_data();
		$this->assertSame( array( 30, 30, 80 ), array( $data['maxLinks'], $data['maxShops'], $data['maxSamplePages'] ) );
		$this->assertSame( '/doujin-profile/v1/works/%d/sample-pages', $data['samplePagesPath'] );
		$this->assertCount( 11, $data['services'] );
		// JS の試験に渡している定義 (tests/fixtures/domain.json) が、画面に渡す本物と同じこと。
		$table = json_decode( (string) file_get_contents( dirname( self::fixtures() ) . '/src/tests/fixtures/domain.json' ), true );
		$this->assertSame( $table['shop_definitions'], json_decode( wp_json_encode( $data['shopDefinitions'] ), true ) );
		$this->assertSame( 'https://ftsf.dp.test/', $data['homeUrl'] );
		// 管理画面の URL のスキームは要求が SSL かで決まる (CLI では http)。本番は https の要求なので https になる。
		$this->assertSame( admin_url( 'admin.php?page=doujin-profile' ), \DoujinProfile\my_page_url() );
		$this->assertStringEndsWith( '://ftsf.dp.test/wp-admin/admin.php?page=doujin-profile', \DoujinProfile\my_page_url() );
		$this->assertNotNull( \DoujinProfile\build_asset( 'my-page' ) );
	}
}
