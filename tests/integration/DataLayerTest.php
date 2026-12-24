<?php

namespace DoujinProfile\Tests\Integration;

/**
 * 作品とサークルのデータ (docs/domain.md): 並びのルールと予定、メタ・設定の正規化が、
 * wp_insert_post・update_post_meta・標準の REST のどこから書いても効くこと。
 */
final class DataLayerTest extends IntegrationTestCase {

	private const EMPTY_SHOP = array( 'product_id' => '', 'release_at' => '', 'release_at_auto' => false, 'status_without_date' => '', 'url' => '', 'label' => '', 'sponsored' => false );

	/** @var int[] 作った投稿 (tearDown で消す)。 */
	private $posts = array();

	/** @var array<string, mixed> 試験の前の設定。 */
	private $options = array();

	protected function setUp(): void {
		parent::setUp();
		$this->useSite();
		$this->loginAs( 'admin' );
		foreach ( array( 'doujin_profile_affiliate_ids', 'doujin_profile_circle_pages', 'doujin_profile_social_accounts' ) as $name ) {
			$this->options[ $name ] = get_option( $name );
		}
	}

	protected function tearDown(): void {
		$this->useSite();
		foreach ( $this->posts as $id ) {
			wp_delete_post( $id, true );
		}
		foreach ( $this->options as $name => $value ) {
			update_option( $name, $value );
		}
		parent::tearDown();
	}

	private function insert( array $postarr ): int {
		$id = wp_insert_post( $postarr + array( 'post_type' => 'post', 'post_title' => '試験の作品' ), true );
		$this->assertIsInt( $id );
		$this->posts[] = $id;

		return $id;
	}

	/** 販売先 1 件 (DLsite)。 */
	private static function dlsite( string $release_at, array $more = array() ): array {
		return $more + array( 'shop' => 'dlsite', 'product_id' => 'RJ01726121', 'release_at' => $release_at );
	}

	/** 販売先 1 件 (FANZA)。 */
	private static function fanza( string $release_at ): array {
		return self::dlsite( $release_at, array( 'shop' => 'fanza', 'product_id' => 'd_1' ) );
	}

	private static function next( int $id ): int|false {
		return wp_next_scheduled( 'doujin_profile_release', array( $id ) );
	}

	public function test_upcoming_work_is_published_now_and_sorted_first(): void {
		$id   = $this->insert(
			array(
				'post_status' => 'publish',
				'post_date'   => '2099-01-01 00:00:00', // コアはこれを予約 (future) にするが、ルールが公開に戻す
				'meta_input'  => array( 'doujin_profile_shops' => array( self::dlsite( '2099-01-01T00:00:00+09:00' ) ) ),
			)
		);
		$post = get_post( $id );
		$this->assertSame( 'publish', $post->post_status );
		$this->assertEqualsWithDelta( time(), strtotime( $post->post_date_gmt . ' UTC' ), 10 );
		$this->assertGreaterThan( 1, $post->menu_order );
	}

	public function test_first_release_becomes_the_publish_date(): void {
		$id   = $this->insert(
			array(
				'post_status' => 'publish',
				'meta_input'  => array( 'doujin_profile_shops' => array( self::dlsite( '2026-01-12' ), self::fanza( '2026-01-10' ) ) ), // 日付だけ → 日本時間の 0 時
			)
		);
		$post = get_post( $id );
		$this->assertSame( array( '2026-01-09 15:00:00', '2026-01-10 00:00:00', 0 ), array( $post->post_date_gmt, $post->post_date, $post->menu_order ) );
		$this->assertSame( '2026-01-10T00:00:00+09:00', get_post_meta( $id, 'doujin_profile_shops', true )[1]['release_at'] ); // そろえて保存される
	}

	public function test_drafts_and_works_without_shops_keep_core_dates(): void {
		$draft = get_post( $this->insert( array( 'post_status' => 'draft', 'meta_input' => array( 'doujin_profile_shops' => array( self::dlsite( '2026-01-10' ) ) ) ) ) );
		$this->assertSame( 'draft', $draft->post_status );
		$this->assertNotSame( '2026-01-09 15:00:00', $draft->post_date_gmt );

		$plain = get_post( $this->insert( array( 'post_status' => 'publish' ) ) );
		$this->assertEqualsWithDelta( time(), strtotime( $plain->post_date_gmt . ' UTC' ), 10 );
	}

	public function test_changing_shops_later_sorts_again(): void {
		$id = $this->insert( array( 'post_status' => 'publish' ) );
		update_post_meta( $id, 'doujin_profile_shops', array( self::dlsite( '2026-01-10' ) ) ); // REST と同じ順 (投稿のあとにメタ)
		$this->assertSame( '2026-01-09 15:00:00', get_post( $id )->post_date_gmt );

		update_post_meta( $id, 'doujin_profile_shops', array( self::dlsite( '2026-03-01T12:00:00+09:00' ) ) );
		$this->assertSame( '2026-03-01 03:00:00', get_post( $id )->post_date_gmt );
	}

	/** wp_update_post() に meta_input を付けたとき、メタのフックが古い投稿で保存し直して、題や状態を元に戻さないこと。 */
	public function test_saving_title_status_and_shops_together_keeps_all_of_them(): void {
		$id = $this->insert( array( 'post_status' => 'publish', 'post_title' => '前の題', 'meta_input' => array( 'doujin_profile_shops' => array( self::dlsite( '2099-01-01' ) ) ) ) );
		wp_update_post( array( 'ID' => $id, 'post_title' => '新しい題', 'post_excerpt' => '新しいあらすじ', 'meta_input' => array( 'doujin_profile_shops' => array( self::dlsite( '2099-02-01' ), self::fanza( '2099-02-01' ) ) ) ) );
		$post = get_post( $id );
		$this->assertSame( array( '新しい題', '新しいあらすじ', 'publish' ), array( $post->post_title, $post->post_excerpt, $post->post_status ) );

		wp_update_post( array( 'ID' => $id, 'post_status' => 'draft', 'meta_input' => array( 'doujin_profile_shops' => array( self::dlsite( '2026-01-10' ) ) ) ) );
		$this->assertSame( 'draft', get_post( $id )->post_status );
	}

	public function test_rest_create_applies_the_rule_and_schema(): void {
		$response = $this->rest(
			'POST',
			'/wp/v2/posts',
			array(
				'status' => 'publish',
				'title'  => 'REST の作品',
				'meta'   => array( 'doujin_profile_shops' => array( self::dlsite( '2026-01-10T00:00' ) ), 'doujin_profile_sample_pages' => array( 5, 5, 7 ) ),
			)
		);
		$this->assertSame( 201, $response->get_status(), wp_json_encode( $response->get_data() ) );
		$data          = $response->get_data();
		$this->posts[] = $data['id'];
		$this->assertSame( array( 'publish', '2026-01-09T15:00:00' ), array( $data['status'], $data['date_gmt'] ) );
		$this->assertSame( array( 'shop' => 'dlsite', 'product_id' => 'RJ01726121', 'release_at' => '2026-01-10T00:00:00+09:00' ) + array( 'shop' => '' ) + self::EMPTY_SHOP, $data['meta']['doujin_profile_shops'][0] );
		$this->assertSame( array( 5, 7 ), $data['meta']['doujin_profile_sample_pages'] );
		$this->assertArrayNotHasKey( 'doujin_shop_links', $data['meta'], '前の版のメタは REST に出さない' );

		// スキーマ: https でない URL と知らない販売サイトは REST が 400 で断る (壊れた値を保存しない)
		foreach ( array( array( 'shop' => 'booth', 'url' => 'http://insecure/' ), array( 'shop' => 'x', 'url' => 'https://x.com/' ) ) as $shop ) {
			$bad = $this->rest( 'POST', '/wp/v2/posts', array( 'title' => 'x', 'meta' => array( 'doujin_profile_shops' => array( $shop ) ) ) );
			$this->assertSame( 400, $bad->get_status(), wp_json_encode( $bad->get_data() ) );
		}
	}

	public function test_values_are_normalized_on_update_post_meta(): void {
		$id = $this->insert( array( 'post_status' => 'draft' ) );
		update_post_meta(
			$id,
			'doujin_profile_shops',
			array(
				array( 'shop' => 'fanza', 'product_id' => ' D_801879 ', 'url' => 'https://x/', 'sponsored' => 'true' ),
				array( 'shop' => 'nope', 'url' => 'https://a/', 'label' => ' <b>通販</b> ' ),
				array( 'shop' => 'dlsite', 'product_id' => 'RJ01726121', 'release_at' => 'nonsense', 'status_without_date' => 'upcoming' ),
				array( 'url' => 'http://insecure/' ),
				'junk',
			)
		);
		$this->assertEquals(
			array(
				array( 'shop' => 'fanza', 'product_id' => 'd_801879' ) + self::EMPTY_SHOP,
				array( 'shop' => 'other', 'url' => 'https://a/', 'label' => '通販' ) + self::EMPTY_SHOP,
				array( 'shop' => 'dlsite', 'product_id' => 'RJ01726121', 'status_without_date' => 'upcoming' ) + self::EMPTY_SHOP,
			),
			get_post_meta( $id, 'doujin_profile_shops', true )
		);
		update_post_meta( $id, 'doujin_profile_sample_pages', array( 3, '3', 0, 'x', 5 ) );
		$this->assertSame( array( 3, 5 ), get_post_meta( $id, 'doujin_profile_sample_pages', true ) );
	}

	public function test_a_release_is_planned_and_then_sorts_the_work(): void {
		$id = $this->insert( array( 'post_status' => 'publish', 'post_content' => '<!-- wp:doujin-profile/work-card /-->', 'meta_input' => array( 'doujin_profile_shops' => array( self::dlsite( '2099-02-01' ), self::fanza( '2099-01-01' ) ) ) ) );
		$this->assertSame( strtotime( '2099-01-01T00:00:00+09:00' ), self::next( $id ), 'いちばん近い発売日時に 1 回' );

		update_post_meta( $id, 'doujin_profile_shops', array( self::dlsite( '2099-03-01' ) ) );
		$this->assertSame( strtotime( '2099-03-01T00:00:00+09:00' ), self::next( $id ), 'メタだけの保存でも入れ替わる' );

		wp_update_post( array( 'ID' => $id, 'post_status' => 'draft' ) );
		$this->assertFalse( self::next( $id ), '下書きに戻したら無くなる' );
		wp_update_post( array( 'ID' => $id, 'post_status' => 'publish' ) );
		$this->assertNotFalse( self::next( $id ) );

		// 発売日時を過ぎたあとに予定が動いたとき (ログイン中のユーザなし)。持ち主が入れた日時なので、販売サイトは読まない。
		$this->writeShopsBehind( $id, array( self::fanza( '2026-01-10' ), self::dlsite( '2099-03-01' ) ) );
		wp_set_current_user( 0 );
		\DoujinProfile\on_release( $id );
		$post = get_post( $id );
		$this->assertSame( array( '2026-01-09 15:00:00', 0 ), array( $post->post_date_gmt, $post->menu_order ) );
		$this->assertSame( '<!-- wp:doujin-profile/work-card /-->', $post->post_content, '本文は変わらない' );
		$this->assertSame( strtotime( '2099-03-01T00:00:00+09:00' ), self::next( $id ), '次の販売先の予定が入る' );

		wp_delete_post( $id, true );
		$this->assertFalse( self::next( $id ), '消した作品の予定は残らない' );
	}

	/** フックを通さずにメタを書く (時間が過ぎたことにするため)。 */
	private function writeShopsBehind( int $id, array $shops ): void {
		global $wpdb;
		$wpdb->update( $wpdb->postmeta, array( 'meta_value' => serialize( \DoujinProfile\sanitize_shops( $shops ) ) ), array( 'post_id' => $id, 'meta_key' => 'doujin_profile_shops' ) ); // phpcs:ignore
		clean_post_cache( $id );
		wp_cache_delete( $id, 'post_meta' );
	}

	public function test_released_without_a_date_does_not_move_the_work(): void {
		$id = $this->insert( array( 'post_status' => 'publish', 'post_date' => '2025-05-01 00:00:00' ) );
		update_post_meta( $id, 'doujin_profile_shops', array( array( 'shop' => 'fanza', 'product_id' => 'd_1', 'status_without_date' => 'released' ), self::dlsite( '2099-01-01' ) ) );
		$post = get_post( $id );
		$this->assertSame( array( '2025-05-01 00:00:00', 0 ), array( $post->post_date, $post->menu_order ), '昔の作品が、ほかの販売先の日時で動かない' );
	}

	/** 戻せる期間のあいだ、前の版の古いキーにも同じ内容を書いておく (includes/data/old-version.php)。 */
	public function test_previous_version_can_still_read_everything(): void {
		update_option( 'doujin_profile_affiliate_ids', array( 'fanza' => 'ftsf-005', 'dlsite' => 'ftsf2' ) );
		$id = $this->insert( array( 'post_status' => 'publish' ) );
		update_post_meta( $id, 'doujin_profile_shops', array( array( 'shop' => 'fanza', 'product_id' => 'd_801879', 'release_at' => '2026-01-10' ), self::dlsite( '2099-01-01' ) ) );
		update_post_meta( $id, 'doujin_profile_sample_pages', array( 5, 3 ) );
		$old = static fn( string $aid ): array => array(
			array( 'service' => 'fanza', 'url' => "https://al.fanza.co.jp/?lurl=https%3A%2F%2Fwww.dmm.co.jp%2Fdc%2Fdoujin%2F-%2Fdetail%2F%3D%2Fcid%3Dd_801879%2F&af_id={$aid}&ch=toolbar&ch_id=link", 'label' => '', 'sponsored' => true ),
			array( 'service' => 'dlsite', 'url' => 'https://www.dlsite.com/maniax/announce/=/product_id/RJ01726121.html', 'label' => '', 'sponsored' => false ),
		);
		$this->assertSame( '2026-01-10T00:00:00+09:00', get_post_meta( $id, 'doujin_release_at', true ) );
		$this->assertSame( array( 5, 3 ), get_post_meta( $id, 'doujin_sample_ids', true ) );
		$this->assertSame( $old( 'ftsf-005' ), get_post_meta( $id, 'doujin_shop_links', true ) );

		update_option( 'doujin_profile_affiliate_ids', array( 'fanza' => 'other-1', 'dlsite' => 'ftsf2' ) );
		$this->assertSame( $old( 'other-1' ), get_post_meta( $id, 'doujin_shop_links', true ), 'ID を変えたら、作品も書き直す' );

		update_option( 'doujin_profile_circle_pages', array( array( 'shop' => 'dlsite', 'circle_id' => 'RG25306' ) ) );
		update_option( 'doujin_profile_social_accounts', array( array( 'service' => 'x', 'url' => 'https://x.com/a' ) ) );
		$links = get_option( 'doujin_profile_links' );
		$this->assertStringContainsString( '/aid/ftsf2/', $links['shops'][0]['url'] );
		$this->assertSame( array( array( 'service' => 'x', 'url' => 'https://x.com/a', 'label' => '', 'sponsored' => false ) ), $links['accounts'] );
	}

	/** 移し替えていない作品は、古いキーがただ 1 つの中身。ほかの保存のついでに空で上書きしない。 */
	public function test_works_that_were_not_migrated_keep_their_old_data(): void {
		$id   = $this->insert( array( 'post_status' => 'publish' ) );
		$link = array( array( 'service' => 'booth', 'url' => 'https://b/', 'label' => '', 'sponsored' => false ) );
		update_post_meta( $id, 'doujin_shop_links', $link );
		update_post_meta( $id, 'doujin_sample_ids', array( 7, 8 ) );
		update_option( 'doujin_profile_affiliate_ids', array( 'fanza' => 'other-2', 'dlsite' => '' ) );
		$this->assertSame( array( $link, array( 7, 8 ) ), array( get_post_meta( $id, 'doujin_shop_links', true ), get_post_meta( $id, 'doujin_sample_ids', true ) ) );

		update_post_meta( $id, 'doujin_profile_shops', array( self::dlsite( '2026-01-10' ) ) );
		$this->assertSame( array( 7, 8 ), get_post_meta( $id, 'doujin_sample_ids', true ), '販売先だけの保存で、サンプルを消さない' );
	}

	/** 入れ替える前から開いていたマイページの保存を、黙って捨てずに断る。 */
	public function test_saves_from_an_old_screen_are_refused(): void {
		$id    = $this->insert( array( 'post_status' => 'draft', 'post_title' => '前の題' ) );
		$posts = $this->rest( 'POST', "/wp/v2/posts/{$id}", array( 'title' => '古い画面', 'meta' => array( 'doujin_shop_links' => array(), 'doujin_release_at' => '' ) ) );
		$this->assertSame( array( 409, 'doujin_profile_old_screen' ), array( $posts->get_status(), $posts->get_data()['code'] ) );
		$this->assertSame( '前の題', get_post( $id )->post_title, '題だけが変わったりしない' );
		$this->assertSame( 409, $this->rest( 'POST', "/wp/v2/posts/{$id}", array( 'artist' => array( 5 ) ) )->get_status(), '作家だけの保存も' );
		$this->assertSame( 409, $this->rest( 'POST', '/wp/v2/settings', array( 'doujin_profile_links' => array( 'shops' => array(), 'accounts' => array() ) ) )->get_status() );
		$this->assertSame( 200, $this->rest( 'POST', "/wp/v2/posts/{$id}", array( 'title' => '新しい画面' ) )->get_status() );
		$this->assertSame( 200, $this->rest( 'GET', "/wp/v2/posts/{$id}" )->get_status() );
	}

	public function test_owner_changes_the_circle_settings(): void {
		$this->loginAs( 'owner' );
		$response = $this->rest(
			'POST',
			'/wp/v2/settings',
			array(
				'doujin_profile_affiliate_ids'   => array( 'fanza' => 'ftsf-005', 'dlsite' => 'ftsf2' ),
				'doujin_profile_circle_pages'    => array( array( 'shop' => 'dlsite', 'circle_id' => 'rg25306' ), array( 'shop' => 'melonbooks', 'url' => 'https://m/' ) ),
				'doujin_profile_social_accounts' => array( array( 'service' => 'x', 'url' => 'https://x.com/a' ) ),
			)
		);
		$this->assertSame( 200, $response->get_status(), wp_json_encode( $response->get_data() ) );
		$circle = \DoujinProfile\circle();
		$this->assertSame( array( 'fanza' => 'ftsf-005', 'dlsite' => 'ftsf2' ), $circle->affiliateIds );
		$this->assertSame( array( 'RG25306', '' ), array_column( $circle->circlePages, 'circleId' ) );
		$this->assertSame( array( 'https://x.com/a' ), array_column( $circle->socialAccounts, 'url' ) );

		foreach ( array(
			array( 'doujin_profile_affiliate_ids' => array( 'fanza' => 'a&b=c' ) ),
			array( 'doujin_profile_affiliate_ids' => array( 'booth' => 'x' ) ),
			array( 'doujin_profile_social_accounts' => array( array( 'service' => 'x', 'url' => 'http://insecure/' ) ) ),
			array( 'doujin_profile_circle_pages' => array( array( 'shop' => 'x', 'url' => 'https://x.com/' ) ) ),
		) as $bad ) {
			$this->assertSame( 400, $this->rest( 'POST', '/wp/v2/settings', $bad )->get_status(), wp_json_encode( $bad ) );
		}
	}
}
