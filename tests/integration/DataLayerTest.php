<?php

namespace DoujinProfile\Tests\Integration;

/**
 * 作品のデータ層 (spec §6.0、docs/shops-design.md): 並びのルール (公開日時 = いちばん早い発売日時と今の早いほう) と並べ直しの予定、
 * メタ・設定の正規化が、wp_insert_post・update_post_meta・標準の REST のどこから書いても効くこと。
 */
final class DataLayerTest extends IntegrationTestCase {

	/** @var int[] 作った投稿 (tearDown で消す)。 */
	private $posts = array();

	protected function setUp(): void {
		parent::setUp();
		$this->useSite();
		$this->loginAs( 'admin' );
	}

	protected function tearDown(): void {
		foreach ( $this->posts as $id ) {
			wp_delete_post( $id, true );
		}
		$this->posts = array();
		parent::tearDown();
	}

	private function insert( array $postarr ): int {
		$id = wp_insert_post( $postarr + array( 'post_type' => 'post', 'post_title' => '試験の作品' ), true );
		$this->assertIsInt( $id );
		$this->posts[] = $id;

		return $id;
	}

	/** 販売先 1 件 (DLsite)。 */
	private static function shop( string $release_at, array $more = array() ): array {
		return $more + array( 'service' => 'dlsite', 'product_id' => 'RJ01726121', 'release_at' => $release_at );
	}

	public function test_future_release_is_published_now_not_scheduled(): void {
		$id   = $this->insert(
			array(
				'post_status' => 'publish',
				'post_date'   => '2099-01-01 00:00:00', // コアはこれを予約 (future) にするが、ルールが公開に戻す
				'meta_input'  => array( 'doujin_shops' => array( self::shop( '2099-01-01T00:00:00+09:00' ) ) ),
			)
		);
		$post = get_post( $id );
		$this->assertSame( 'publish', $post->post_status );
		$this->assertEqualsWithDelta( time(), strtotime( $post->post_date_gmt . ' UTC' ), 10 );
		$this->assertSame( '2099-01-01T00:00:00+09:00', get_post_meta( $id, 'doujin_shops', true )[0]['release_at'] );
	}

	public function test_past_release_becomes_the_publish_date(): void {
		$id   = $this->insert(
			array(
				'post_status' => 'publish',
				'meta_input'  => array( 'doujin_shops' => array( self::shop( '2026-01-12' ), self::shop( '2026-01-10', array( 'service' => 'fanza', 'product_id' => 'd_1' ) ) ) ), // いちばん早い店。 日付だけ → サイトのタイムゾーン (Asia/Tokyo) の 0 時
			)
		);
		$post = get_post( $id );
		$this->assertSame( '2026-01-09 15:00:00', $post->post_date_gmt );
		$this->assertSame( '2026-01-10 00:00:00', $post->post_date );
		$this->assertSame( '2026-01-10T00:00:00+09:00', get_post_meta( $id, 'doujin_shops', true )[1]['release_at'] ); // 正規化される
	}

	public function test_drafts_and_posts_without_release_keep_core_dates(): void {
		$draft = get_post( $this->insert( array( 'post_status' => 'draft', 'meta_input' => array( 'doujin_shops' => array( self::shop( '2026-01-10T00:00:00+09:00' ) ) ) ) ) );
		$this->assertSame( 'draft', $draft->post_status );
		$this->assertNotSame( '2026-01-09 15:00:00', $draft->post_date_gmt );

		$plain = get_post( $this->insert( array( 'post_status' => 'publish' ) ) );
		$this->assertEqualsWithDelta( time(), strtotime( $plain->post_date_gmt . ' UTC' ), 10 );
	}

	public function test_changing_release_meta_later_resaves_the_publish_date(): void {
		$id = $this->insert( array( 'post_status' => 'publish' ) );
		update_post_meta( $id, 'doujin_shops', array( self::shop( '2026-01-10T00:00:00+09:00' ) ) ); // REST と同じ順 (投稿のあとにメタ)
		$this->assertSame( '2026-01-09 15:00:00', get_post( $id )->post_date_gmt );

		update_post_meta( $id, 'doujin_shops', array( self::shop( '2026-03-01T12:00:00+09:00' ) ) );
		$this->assertSame( '2026-03-01 03:00:00', get_post( $id )->post_date_gmt );
	}

	public function test_rest_create_applies_the_rule_and_schema(): void {
		$response = $this->rest(
			'POST',
			'/wp/v2/posts',
			array(
				'status' => 'publish',
				'title'  => 'REST の作品',
				'meta'   => array( 'doujin_shops' => array( self::shop( '2026-01-10T00:00' ) ), 'doujin_release_label' => ' 1月 ', 'doujin_sample_ids' => array( 5, 5, 7 ) ),
			)
		);
		$this->assertSame( 201, $response->get_status(), wp_json_encode( $response->get_data() ) );
		$data          = $response->get_data();
		$this->posts[] = $data['id'];
		$this->assertSame( 'publish', $data['status'] );
		$this->assertSame( '2026-01-09T15:00:00', $data['date_gmt'] );
		$this->assertSame( array( 'service' => 'dlsite', 'product_id' => 'RJ01726121', 'release_at' => '2026-01-10T00:00:00+09:00', 'state' => '', 'url' => '', 'label' => '', 'sponsored' => false ), $data['meta']['doujin_shops'][0] );
		$this->assertArrayNotHasKey( 'doujin_release_at', $data['meta'], '前の版のメタは REST に出さない' );
		$this->assertSame( '1月', $data['meta']['doujin_release_label'] );
		$this->assertSame( array( 5, 7 ), $data['meta']['doujin_sample_ids'] );

		// スキーマ: https でない URL と知らないサービスは REST が 400 で断る (壊れた値を保存しない)
		$bad = $this->rest( 'POST', '/wp/v2/posts', array( 'title' => 'x', 'meta' => array( 'doujin_shops' => array( array( 'service' => 'booth', 'url' => 'http://insecure/' ) ) ) ) );
		$this->assertSame( 400, $bad->get_status(), wp_json_encode( $bad->get_data() ) );
		$this->assertStringStartsWith( 'rest_', $bad->get_data()['code'] );
		$bad = $this->rest( 'POST', '/wp/v2/posts', array( 'title' => 'x', 'meta' => array( 'doujin_shops' => array( array( 'service' => 'nope', 'url' => 'https://a/' ) ) ) ) );
		$this->assertSame( 400, $bad->get_status(), wp_json_encode( $bad->get_data() ) );
	}

	public function test_meta_sanitizers_run_on_update_post_meta(): void {
		$id = $this->insert( array( 'post_status' => 'draft' ) );
		update_post_meta(
			$id,
			'doujin_shops',
			array(
				array( 'service' => 'fanza', 'product_id' => ' D_801879 ', 'url' => 'https://x/', 'sponsored' => 'true' ),
				array( 'service' => 'nope', 'url' => 'https://a/', 'label' => ' <b>店</b> ' ),
				array( 'service' => 'dlsite', 'product_id' => 'RJ01726121', 'release_at' => 'nonsense', 'state' => 'upcoming' ),
				array( 'url' => 'http://insecure/' ),
				'junk',
			)
		);
		$empty = array( 'product_id' => '', 'release_at' => '', 'state' => '', 'url' => '', 'label' => '', 'sponsored' => false );
		$this->assertEquals(
			array(
				array( 'service' => 'fanza', 'product_id' => 'd_801879' ) + $empty,
				array( 'service' => 'other', 'url' => 'https://a/', 'label' => '店' ) + $empty,
				array( 'service' => 'dlsite', 'product_id' => 'RJ01726121', 'state' => 'upcoming' ) + $empty,
			),
			get_post_meta( $id, 'doujin_shops', true )
		);

		update_post_meta( $id, 'doujin_sample_ids', array( 3, '3', 0, 'x', 5 ) );
		$this->assertSame( array( 3, 5 ), get_post_meta( $id, 'doujin_sample_ids', true ) );

		update_post_meta( $id, 'doujin_release_label', ' <em>5月下旬</em> ' );
		$this->assertSame( '5月下旬', get_post_meta( $id, 'doujin_release_label', true ) );
	}

	public function test_upcoming_work_is_reordered_once_at_its_release(): void {
		$at = strtotime( '2099-01-01T00:00:00+09:00' );
		$id = $this->insert( array( 'post_status' => 'publish', 'post_content' => '<!-- wp:doujin-profile/work-card /-->', 'meta_input' => array( 'doujin_shops' => array( self::shop( '2099-01-01T00:00:00+09:00' ), self::shop( '2099-02-01T00:00:00+09:00', array( 'service' => 'fanza', 'product_id' => 'd_1' ) ) ) ) ) );
		$this->assertSame( $at, wp_next_scheduled( DOUJIN_PROFILE_REORDER_HOOK, array( $id ) ), 'いちばん早い発売日時に 1 回' );

		// 発売日時を変えたら予定も入れ替わる (メタだけの保存でも)。
		update_post_meta( $id, 'doujin_shops', array( self::shop( '2099-03-01T00:00:00+09:00' ) ) );
		$this->assertSame( strtotime( '2099-03-01T00:00:00+09:00' ), wp_next_scheduled( DOUJIN_PROFILE_REORDER_HOOK, array( $id ) ) );

		// 下書きに戻したら予定は無くなり、もう一度公開すると入る。
		wp_update_post( array( 'ID' => $id, 'post_status' => 'draft' ) );
		$this->assertFalse( wp_next_scheduled( DOUJIN_PROFILE_REORDER_HOOK, array( $id ) ) );
		wp_update_post( array( 'ID' => $id, 'post_status' => 'publish' ) );
		$this->assertNotFalse( wp_next_scheduled( DOUJIN_PROFILE_REORDER_HOOK, array( $id ) ) );

		// 発売日時を過ぎたあとに予定が動いたとき (ログイン中のユーザなし): 発売日時の順に並び、本文は変わらない。
		global $wpdb;
		$wpdb->update( $wpdb->postmeta, array( 'meta_value' => serialize( doujin_profile_sanitize_shops( array( self::shop( '2026-01-10T00:00:00+09:00' ) ) ) ) ), array( 'post_id' => $id, 'meta_key' => 'doujin_shops' ) ); // phpcs:ignore
		clean_post_cache( $id );
		wp_cache_delete( $id, 'post_meta' );
		wp_set_current_user( 0 );
		doujin_profile_reorder( $id );
		$post = get_post( $id );
		$this->assertSame( '2026-01-09 15:00:00', $post->post_date_gmt );
		$this->assertSame( '<!-- wp:doujin-profile/work-card /-->', $post->post_content );
		$this->assertFalse( wp_next_scheduled( DOUJIN_PROFILE_REORDER_HOOK, array( $id ) ), '済んだら予定は残らない' );
	}

	public function test_released_without_a_date_does_not_move_the_work(): void {
		$id     = $this->insert( array( 'post_status' => 'publish', 'post_date' => '2025-05-01 00:00:00' ) );
		$before = get_post( $id )->post_date;
		update_post_meta( $id, 'doujin_shops', array( array( 'service' => 'fanza', 'product_id' => 'd_1', 'state' => 'released' ), self::shop( '2099-01-01T00:00:00+09:00' ) ) );
		$this->assertSame( '2025-05-01 00:00:00', $before );
		$this->assertSame( $before, get_post( $id )->post_date, '既刊が、ほかの店の日時で先頭へ動かない' );
		$this->assertFalse( wp_next_scheduled( DOUJIN_PROFILE_REORDER_HOOK, array( $id ) ) );
	}

	/** 戻せる期間のあいだ、前の版のメタにも同じ内容を書いておく (includes/data/legacy.php)。 */
	public function test_previous_version_can_still_read_the_work(): void {
		$ids = get_option( 'doujin_profile_affiliate_ids' );
		update_option( 'doujin_profile_affiliate_ids', array( 'fanza' => 'ftsf-005', 'dlsite' => 'ftsf2' ) );
		$id = $this->insert( array( 'post_status' => 'publish' ) );
		update_post_meta( $id, 'doujin_shops', array( array( 'service' => 'fanza', 'product_id' => 'd_801879', 'release_at' => '2026-01-10T00:00:00+09:00' ), self::shop( '2099-01-01T00:00:00+09:00' ) ) );
		$this->assertSame( '2026-01-10T00:00:00+09:00', get_post_meta( $id, 'doujin_release_at', true ) );
		$this->assertSame(
			array(
				array( 'service' => 'fanza', 'url' => 'https://al.fanza.co.jp/?lurl=https%3A%2F%2Fwww.dmm.co.jp%2Fdc%2Fdoujin%2F-%2Fdetail%2F%3D%2Fcid%3Dd_801879%2F&af_id=ftsf-005&ch=toolbar&ch_id=link', 'label' => '', 'sponsored' => true ),
				array( 'service' => 'dlsite', 'url' => 'https://www.dlsite.com/maniax/announce/=/product_id/RJ01726121.html', 'label' => '', 'sponsored' => false ),
			),
			get_post_meta( $id, 'doujin_shop_links', true )
		);
		update_option( 'doujin_profile_affiliate_ids', $ids );
	}

	public function test_owner_can_change_the_affiliate_ids(): void {
		$before = get_option( 'doujin_profile_affiliate_ids' );
		$this->loginAs( 'owner' );
		$response = $this->rest( 'POST', '/wp/v2/settings', array( 'doujin_profile_affiliate_ids' => array( 'fanza' => 'ftsf-005', 'dlsite' => 'ftsf2' ) ) );
		$this->assertSame( 200, $response->get_status(), wp_json_encode( $response->get_data() ) );
		$this->assertSame( array( 'fanza' => 'ftsf-005', 'dlsite' => 'ftsf2' ), doujin_profile_affiliate_ids() );
		foreach ( array( array( 'fanza' => 'a&b=c' ), array( 'booth' => 'x' ) ) as $bad ) {
			$this->assertSame( 400, $this->rest( 'POST', '/wp/v2/settings', array( 'doujin_profile_affiliate_ids' => $bad ) )->get_status() );
		}
		update_option( 'doujin_profile_affiliate_ids', $before );
	}

	public function test_site_links_setting_via_option_and_rest(): void {
		$before = get_option( 'doujin_profile_links' );

		update_option( 'doujin_profile_links', array( 'shops' => array( array( 'service' => 'booth', 'url' => 'https://b.booth.pm/' ), array( 'url' => 'ftp://x/' ) ), 'extra' => 1 ) );
		$this->assertSame(
			array( 'shops' => array( array( 'service' => 'booth', 'url' => 'https://b.booth.pm/', 'label' => '', 'sponsored' => false ) ), 'accounts' => array() ),
			get_option( 'doujin_profile_links' )
		);

		$response = $this->rest( 'POST', '/wp/v2/settings', array( 'doujin_profile_links' => array( 'shops' => array(), 'accounts' => array( array( 'service' => 'x', 'url' => 'https://x.com/a' ) ) ) ) );
		$this->assertSame( 200, $response->get_status(), wp_json_encode( $response->get_data() ) );
		$this->assertSame( 'https://x.com/a', $response->get_data()['doujin_profile_links']['accounts'][0]['url'] );
		$this->assertArrayHasKey( 'doujin_profile_preparing', $response->get_data() );

		update_option( 'doujin_profile_links', $before );
	}
}
