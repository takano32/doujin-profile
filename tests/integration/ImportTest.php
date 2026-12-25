<?php

namespace DoujinProfile\Tests\Integration;

use DoujinProfile\Import\DlsiteReader;
use WP_Error;

/**
 * 販売サイトからの取り込みと、発売日時の確認 (docs/domain.md §3.4)。FANZA・DLsite には行かず、pre_http_request で代える。
 */
final class ImportTest extends IntegrationTestCase {

	/** @var int 取り込み先の作品。 */
	private $work = 0;

	/** @var string 「販売サイトの画像」の代わりの JPEG。 */
	private $jpeg = '';

	/** @var string[] 代えた HTTP の記録 (メソッド URL)。 */
	private $http = array();

	/** @var bool FANZA の作品のページが読めるか。 */
	private $fanza_page = true;

	/** @var string DLsite の予告ページ。 */
	private $announce = '';

	/** @var callable */
	private $stub;

	protected function setUp(): void {
		parent::setUp();
		$this->useSite();
		$this->loginAs( 'owner' );
		$this->work = (int) wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'draft', 'post_title' => '取り込みの試験' ), true );
		$this->jpeg = self::makeJpeg();
		$this->http = array();
		$this->announce = (string) file_get_contents( __DIR__ . '/fixtures/dlsite-upcoming.html' );
		$this->stub = function ( $pre, $args, $url ) {
			return $this->fakeHttp( $args, $url );
		};
		add_filter( 'pre_http_request', $this->stub, 10, 3 );
	}

	protected function tearDown(): void {
		remove_filter( 'pre_http_request', $this->stub, 10 );
		foreach ( get_posts( array( 'post_type' => 'attachment', 'post_parent' => $this->work, 'posts_per_page' => -1, 'fields' => 'ids' ) ) as $id ) {
			wp_delete_attachment( $id, true );
		}
		wp_delete_post( $this->work, true );
		foreach ( array( 'dlsite_RJ01634826', 'dlsite_RJ00000002', 'dlsite_RJ00000004', 'fanza_d_737824' ) as $key ) {
			delete_transient( "doujin_profile_product_{$key}" );
			delete_transient( "doujin_profile_samples_{$key}" );
		}
		@unlink( $this->jpeg ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		parent::tearDown();
	}

	/**
	 * FANZA・DLsite の代わり。知らない URL は外に出さずに失敗にする。
	 *
	 * @param array  $args wp_remote_* の引数 (method・stream・filename)。
	 * @param string $url  URL。
	 * @return array|WP_Error
	 */
	private function fakeHttp( array $args, string $url ) {
		$method       = strtoupper( (string) ( $args['method'] ?? 'GET' ) );
		$this->http[] = "{$method} {$url}";
		$host         = (string) parse_url( $url, PHP_URL_HOST );

		if ( DlsiteReader::apiUrl( 'RJ01634826' ) === $url ) {
			$body = array(
				array(
					'work_name'     => ' DLsite の作品 ',
					'regist_date'   => '2026-02-03 00:00:00',
					'creaters'      => array( 'created_by' => array( array( 'name' => '作画の人' ) ), 'scenario_by' => array( array( 'name' => '脚本の人' ) ) ),
					'image_main'    => array( 'url' => '//img.dlsite.jp/x/RJ01634826_img_main.jpg' ),
					'image_samples' => array( array( 'url' => '//img.dlsite.jp/x/RJ01634826_img_smp1.jpg' ), array( 'url' => '//img.dlsite.jp/x/RJ01634826_img_smp2.jpg' ) ),
				),
			);

			return $this->response( 200, 'application/json', wp_json_encode( $body ) );
		}
		if ( 'https://www.dmm.co.jp/dc/doujin/-/detail/=/cid=d_737824/' === $url ) {
			$cookie = $args['headers']['Cookie'] ?? '';

			return 'age_check_done=1' === $cookie && $this->fanza_page
				? $this->response( 200, 'text/html', (string) file_get_contents( __DIR__ . '/fixtures/fanza-released.html' ) )
				: $this->response( 302, 'text/html', '', array( 'location' => 'https://www.dmm.co.jp/age_check/' ) );
		}
		if ( 'https://www.dmm.co.jp/dc/doujin/-/detail/=/cid=d_999999/' === $url ) {
			return $this->response( 404, 'text/html', '' );
		}
		if ( DlsiteReader::apiUrl( 'RJ00000004' ) === $url ) {
			return $this->response( 200, 'application/json', '[]' ); // 発売前
		}
		if ( DlsiteReader::announceUrl( 'RJ00000004' ) === $url ) {
			return $this->response( 200, 'text/html', $this->announce );
		}
		if ( DlsiteReader::announceUrl( 'RJ00000002' ) === $url ) {
			return $this->response( 404, 'text/html', '' );
		}
		if ( DlsiteReader::apiUrl( 'RJ00000002' ) === $url ) {
			return $this->response( 200, 'application/json', '[]' );
		}
		if ( DlsiteReader::apiUrl( 'RJ00000003' ) === $url ) {
			return new WP_Error( 'http_request_failed', '試験: つながらない' );
		}

		if ( in_array( $host, array( 'img.dlsite.jp', 'doujin-assets.dmm.co.jp' ), true ) ) {
			$is_image = ! preg_match( '/jp-(\d{3})\.jpg$/', $url, $m ) || (int) $m[1] <= 2; // FANZA のサンプルは 2 枚まで、3 枚目からは「準備中」へ 302
			if ( ! $is_image ) {
				return $this->response( 302, 'text/html', '', array( 'location' => 'https://doujin-assets.dmm.co.jp/now_printing.jpg' ) );
			}
			if ( 'GET' === $method && ! empty( $args['stream'] ) && ! empty( $args['filename'] ) ) {
				copy( $this->jpeg, $args['filename'] );
			}

			return $this->response( 200, 'image/jpeg', '' );
		}

		return new WP_Error( 'doujin_profile_test_blocked', "試験では外に出ない: {$url}" );
	}

	private function response( int $code, string $type, string $body, array $headers = array() ): array {
		return array(
			'headers'  => array( 'content-type' => $type ) + $headers,
			'body'     => $body,
			'response' => array( 'code' => $code, 'message' => 200 === $code ? 'OK' : 'Found' ),
			'cookies'  => array(),
			'filename' => null,
		);
	}

	private function attachments(): array {
		return get_posts( array( 'post_type' => 'attachment', 'post_parent' => $this->work, 'posts_per_page' => -1, 'orderby' => 'ID', 'order' => 'ASC' ) );
	}

	public function test_dlsite_cover_import_sets_the_thumbnail_and_returns_source_data(): void {
		$response = $this->rest( 'POST', "/doujin-profile/v1/works/{$this->work}/cover", array( 'shop' => 'dlsite', 'product_id' => 'rj01634826', 'title' => '入力中' ) );
		$this->assertSame( 200, $response->get_status(), wp_json_encode( $response->get_data() ) );
		$data = $response->get_data();

		$this->assertGreaterThan( 0, $data['featured_media'] );
		$this->assertSame( $data['featured_media'], (int) get_post_thumbnail_id( $this->work ) );
		$this->assertSame( 'dlsite', $data['shop'] );
		$this->assertSame( 'RJ01634826', $data['product_id'] );
		$this->assertSame( array( '作画の人' ), $data['artists'] );
		$this->assertSame( 'DLsite の作品', $data['title'] );
		$this->assertSame( '2026-02-03T00:00:00+09:00', $data['release_at'] );
		$this->assertStringContainsString( '/uploads/sites/', $data['cover_url'] );

		$attachment = get_post( $data['featured_media'] );
		$this->assertSame( $this->work, (int) $attachment->post_parent );
		$this->assertSame( 'DLsite の作品', $attachment->post_title );
		$this->assertSame( 'DLsite の作品', get_post_meta( $attachment->ID, '_wp_attachment_image_alt', true ) );
		$this->assertSame( 'https://img.dlsite.jp/x/RJ01634826_img_main.jpg', get_post_meta( $attachment->ID, '_doujin_profile_source_url', true ) );

		// 同じ番号をもう一度: 取りに行かず、同じ添付。
		$count = count( $this->http );
		$again = $this->rest( 'POST', "/doujin-profile/v1/works/{$this->work}/cover", array( 'shop' => 'dlsite', 'product_id' => 'RJ01634826' ) );
		$this->assertSame( $data['featured_media'], $again->get_data()['featured_media'] );
		$this->assertCount( 1, $this->attachments() );
		$this->assertCount( $count, $this->http, '作品情報はトランジェント、画像は照合で済む' );
	}

	public function test_reading_a_product_saves_nothing_and_has_the_same_shape_for_every_shop(): void {
		$read = fn( string $shop, string $id ) => $this->rest( 'GET', "/doujin-profile/v1/works/{$this->work}/product", array( 'shop' => $shop, 'product_id' => $id ) );
		$this->assertSame( array( 'shop' => 'dlsite', 'product_id' => 'RJ01634826', 'release_at' => '2026-02-03T00:00:00+09:00', 'undecided' => false, 'title' => 'DLsite の作品', 'artists' => array( '作画の人' ) ), $read( 'dlsite', 'rj01634826' )->get_data() );
		$this->assertSame( array( 'shop' => 'fanza', 'product_id' => 'd_737824', 'release_at' => '2026-03-26T00:00:00+09:00', 'undecided' => false, 'title' => '人生改変 & 薔薇色の日々', 'artists' => array( '作画の人' ) ), $read( 'fanza', 'd_737824' )->get_data() );
		$this->assertSame( '2026-12-26T00:00:00+09:00', $read( 'dlsite', 'RJ00000004' )->get_data()['release_at'], '発売前は予告ページから' );
		$this->assertSame( array(), $this->attachments() );
		$this->assertSame( array(), get_post_meta( $this->work, 'doujin_profile_shops', true ) );
		$this->assertSame( 400, $read( 'booth', '1' )->get_status(), '読み方の無い販売サイト' );
		$this->loginAs( 'reader' );
		$this->assertSame( 403, $read( 'dlsite', 'RJ01634826' )->get_status() );
	}

	/** 発売日時を販売サイトで確かめる (docs/domain.md §3.4)。 */
	public function test_release_dates_follow_the_shop(): void {
		$shops = static fn( int $id ): array => array_map( static fn( array $shop ): array => array( $shop['release_at'], $shop['release_at_auto'], $shop['status_without_date'] ), get_post_meta( $id, 'doujin_profile_shops', true ) );
		$soon  = gmdate( 'Y-m-d', time() + 5 * DAY_IN_SECONDS );
		update_post_meta(
			$this->work,
			'doujin_profile_shops',
			array(
				array( 'shop' => 'dlsite', 'product_id' => 'RJ00000004', 'release_at' => $soon, 'release_at_auto' => true ),
				array( 'shop' => 'fanza', 'product_id' => 'd_737824' ),
				array( 'shop' => 'dlsite', 'product_id' => 'RJ01634826', 'release_at' => $soon ),
				array( 'shop' => 'dlsite', 'product_id' => 'RJ00000003', 'release_at' => $soon, 'release_at_auto' => true ),
			)
		);
		wp_update_post( array( 'ID' => $this->work, 'post_status' => 'publish' ) );
		\DoujinProfile\check_all_releases();
		$this->assertSame(
			array(
				array( '2026-12-26T00:00:00+09:00', true, '' ),
				array( '2026-03-26T00:00:00+09:00', true, '' ),
				array( "{$soon}T00:00:00+09:00", false, '' ),
				array( "{$soon}T00:00:00+09:00", true, '' ),
			),
			$shops( $this->work ),
			'延期に合わせる・未入力を埋める・持ち主が入れた日時は変えない・つながらなければ変えない'
		);
		$this->assertSame( 'publish', get_post_status( $this->work ) );

		$this->announce = str_replace( array( '発売予定日', '2026年12月26日' ), array( '発売予定時期', '2099年5月下旬' ), $this->announce );
		update_post_meta( $this->work, 'doujin_profile_shops', array( array( 'shop' => 'dlsite', 'product_id' => 'RJ00000004', 'release_at' => gmdate( 'Y-m-d', time() - DAY_IN_SECONDS ), 'release_at_auto' => true ) ) );
		\DoujinProfile\on_release( $this->work );
		$this->assertSame( array( array( '', false, 'upcoming' ) ), $shops( $this->work ), '発売日時を過ぎてから延期に気付いたら、予告中に戻る' );
		$this->assertSame( 1, get_post( $this->work )->menu_order );
	}

	/** 販売サイトを読んでいるあいだに、持ち主がマイページで保存しても、それを元に戻さない。 */
	public function test_owner_edits_during_the_check_are_kept(): void {
		wp_update_post( array( 'ID' => $this->work, 'post_status' => 'publish', 'post_title' => '前の題', 'meta_input' => array( 'doujin_profile_shops' => array( array( 'shop' => 'dlsite', 'product_id' => 'RJ00000004' ), array( 'shop' => 'dlsite', 'product_id' => 'RJ01634826' ) ) ) ) );
		$edited = false;
		$owner  = function ( $pre ) use ( &$edited ) {
			if ( ! $edited ) {
				$edited = true;
				// 別のプロセスの保存: DB だけが変わり、こちらのキャッシュは古いまま。
				global $wpdb;
				$mine = \DoujinProfile\sanitize_shops( array( array( 'shop' => 'dlsite', 'product_id' => 'RJ00000004' ), array( 'shop' => 'dlsite', 'product_id' => 'RJ01634826', 'release_at' => '2099-01-01' ), array( 'shop' => 'booth', 'url' => 'https://b/' ) ) );
				$wpdb->update( $wpdb->posts, array( 'post_title' => '持ち主の題', 'post_status' => 'draft' ), array( 'ID' => $this->work ) );
				$wpdb->update( $wpdb->postmeta, array( 'meta_value' => serialize( $mine ) ), array( 'post_id' => $this->work, 'meta_key' => 'doujin_profile_shops' ) ); // phpcs:ignore
			}
			return $pre;
		};
		add_filter( 'pre_http_request', $owner, 5 );
		\DoujinProfile\on_release( $this->work );
		remove_filter( 'pre_http_request', $owner, 5 );

		clean_post_cache( $this->work );
		$shops = get_post_meta( $this->work, 'doujin_profile_shops', true );
		$this->assertTrue( $edited );
		$this->assertSame( array( '持ち主の題', 'draft' ), array( get_the_title( $this->work ), get_post_status( $this->work ) ) );
		$this->assertSame( array( '2026-12-26T00:00:00+09:00', '2099-01-01T00:00:00+09:00', '' ), array_column( $shops, 'release_at' ), '読んだ日時は、まだ未入力の販売先にだけ入る' );
		$this->assertSame( 'https://b/', $shops[2]['url'] );
	}

	/** 販売サイトで日付が決まっていない商品を、日時を入れずに保存していたら、日時なしの予告中にする。 */
	public function test_undecided_products_become_upcoming(): void {
		$this->announce = str_replace( array( '発売予定日', '2026年12月26日' ), array( '発売予定時期', '2099年5月下旬' ), $this->announce );
		$ids            = array( array( 'shop' => 'dlsite', 'product_id' => 'RJ00000004' ) );
		wp_update_post( array( 'ID' => $this->work, 'post_status' => 'publish', 'meta_input' => array( 'doujin_profile_shops' => $ids ) ) );
		\DoujinProfile\check_all_releases();
		$this->assertSame( 'upcoming', get_post_meta( $this->work, 'doujin_profile_shops', true )[0]['status_without_date'] );

		update_post_meta( $this->work, 'doujin_profile_shops', array( $ids[0] + array( 'status_without_date' => 'released' ) ) );
		\DoujinProfile\check_all_releases();
		$this->assertSame( 'released', get_post_meta( $this->work, 'doujin_profile_shops', true )[0]['status_without_date'], '持ち主が選んだ「発売済み」は変えない' );
	}

	public function test_replacing_the_cover_deletes_the_previous_imported_one(): void {
		$first = $this->rest( 'POST', "/doujin-profile/v1/works/{$this->work}/cover", array( 'shop' => 'dlsite', 'product_id' => 'RJ01634826' ) )->get_data()['featured_media'];
		$this->assertGreaterThan( 0, $first );

		$response = $this->rest( 'POST', "/doujin-profile/v1/works/{$this->work}/cover", array( 'shop' => 'fanza', 'product_id' => 'D_737824', 'title' => '入力中' ) );
		$this->assertSame( 200, $response->get_status(), wp_json_encode( $response->get_data() ) );
		$data = $response->get_data();
		$this->assertSame( 'fanza', $data['shop'] );
		$this->assertSame( 'd_737824', $data['product_id'] );
		// どの販売サイトも同じ形で返る (docs/domain.md §3.4)。
		$this->assertSame( '人生改変 & 薔薇色の日々', $data['title'] );
		$this->assertSame( array( '作画の人' ), $data['artists'] );
		$this->assertSame( '2026-03-26T00:00:00+09:00', $data['release_at'] );
		$this->assertSame( '人生改変 & 薔薇色の日々', html_entity_decode( get_post( $data['featured_media'] )->post_title ) );
		$this->assertNull( get_post( $first ), '前のパッケージ画像 (取り込んだもの) は消える' );
		$this->assertCount( 1, $this->attachments() );
		$this->assertContains( 'GET https://doujin-assets.dmm.co.jp/digital/comic/d_737824/d_737824pl.jpg', $this->http );
	}

	public function test_samples_are_listed_then_imported_one_at_a_time(): void {
		$this->fanza_page = false; // 商品ページが読めなくても、画像は番号から取れる。題は入力中のものを使う
		$list             = $this->rest( 'GET', "/doujin-profile/v1/works/{$this->work}/sample-pages", array( 'shop' => 'fanza', 'product_id' => 'd_737824', 'title' => '入力中' ) );
		$this->assertSame( 200, $list->get_status(), wp_json_encode( $list->get_data() ) );
		$this->assertSame( 'fanza', $list->get_data()['shop'] );
		$this->assertSame( array( array( 'index' => 1, 'attachment_id' => 0 ), array( 'index' => 2, 'attachment_id' => 0 ) ), $list->get_data()['pages'] );
		$this->assertCount( 2, get_transient( 'doujin_profile_samples_fanza_d_737824' ) );
		$this->assertContains( 'HEAD https://doujin-assets.dmm.co.jp/digital/comic/d_737824/d_737824jp-003.jpg', $this->http );

		$one = $this->rest( 'POST', "/doujin-profile/v1/works/{$this->work}/sample-pages", array( 'shop' => 'fanza', 'product_id' => 'd_737824', 'title' => '入力中', 'index' => 2 ) );
		$this->assertSame( 200, $one->get_status(), wp_json_encode( $one->get_data() ) );
		$this->assertSame( 2, $one->get_data()['index'] );
		$id = $one->get_data()['attachment_id'];
		$this->assertSame( '入力中 サンプル 02', get_post( $id )->post_title );

		$list = $this->rest( 'GET', "/doujin-profile/v1/works/{$this->work}/sample-pages", array( 'shop' => 'fanza', 'product_id' => 'd_737824' ) );
		$this->assertSame( $id, $list->get_data()['pages'][1]['attachment_id'] );

		// FANZA は番号から URL を組むので、無い番号は取るときに 302 で分かる (番号を確かめて、の 502)。
		$gone = $this->rest( 'POST', "/doujin-profile/v1/works/{$this->work}/sample-pages", array( 'shop' => 'fanza', 'product_id' => 'd_737824', 'index' => 3 ) );
		$this->assertSame( 502, $gone->get_status() );
		$this->assertSame( 'doujin_profile_download_failed', $gone->get_data()['code'] );
		$this->assertStringContainsString( '(HTTP 302)', $gone->get_data()['message'] );

		$dlsite = $this->rest( 'GET', "/doujin-profile/v1/works/{$this->work}/sample-pages", array( 'shop' => 'dlsite', 'product_id' => 'RJ01634826' ) );
		$this->assertCount( 2, $dlsite->get_data()['pages'] );
		$this->assertSame( 'DLsite の作品', $dlsite->get_data()['title'] );

		// DLsite は作品情報の一覧にある分だけ (無い番号は 404)。
		$none = $this->rest( 'POST', "/doujin-profile/v1/works/{$this->work}/sample-pages", array( 'shop' => 'dlsite', 'product_id' => 'RJ01634826', 'index' => 3 ) );
		$this->assertSame( 404, $none->get_status() );
		$this->assertSame( 'doujin_profile_no_sample', $none->get_data()['code'] );
	}

	public function test_validation_and_permissions(): void {
		$bad = $this->rest( 'POST', "/doujin-profile/v1/works/{$this->work}/cover", array( 'shop' => 'dlsite', 'product_id' => 'https://www.dlsite.com/' ) );
		$this->assertSame( 400, $bad->get_status() );
		$this->assertSame( 'doujin_profile_invalid_product_id', $bad->get_data()['code'] );
		$this->assertStringContainsString( 'DLsite の商品 ID の形が違います。例: RJ01726121', $bad->get_data()['message'] );

		$missing = $this->rest( 'POST', '/doujin-profile/v1/works/999999/cover', array( 'shop' => 'dlsite', 'product_id' => 'RJ01634826' ) );
		$this->assertSame( 404, $missing->get_status() );
		$this->assertSame( 'doujin_profile_no_work', $missing->get_data()['code'] );

		$this->loginAs( 'reader' );
		$forbidden = $this->rest( 'POST', "/doujin-profile/v1/works/{$this->work}/cover", array( 'shop' => 'dlsite', 'product_id' => 'RJ01634826' ) );
		$this->assertSame( 403, $forbidden->get_status() );
		$this->assertSame( 'doujin_profile_forbidden', $forbidden->get_data()['code'] );

		wp_set_current_user( 0 );
		$this->assertSame( 401, $this->rest( 'POST', "/doujin-profile/v1/works/{$this->work}/cover", array( 'shop' => 'dlsite', 'product_id' => 'RJ01634826' ) )->get_status() );
		$this->assertSame( array(), $this->attachments() );
	}

	public function test_unreachable_or_unknown_products_fail_cleanly(): void {
		$gone = $this->rest( 'POST', "/doujin-profile/v1/works/{$this->work}/cover", array( 'shop' => 'dlsite', 'product_id' => 'RJ00000002' ) );
		$this->assertSame( 404, $gone->get_status() );
		$this->assertSame( 'doujin_profile_not_found', $gone->get_data()['code'] );

		$none = $this->rest( 'POST', "/doujin-profile/v1/works/{$this->work}/cover", array( 'shop' => 'fanza', 'product_id' => 'd_999999' ) );
		$this->assertSame( 404, $none->get_status() );
		$this->assertStringContainsString( 'FANZA に商品 ID d_999999 の作品が見つかりません', $none->get_data()['message'] );

		$down = $this->rest( 'POST', "/doujin-profile/v1/works/{$this->work}/cover", array( 'shop' => 'dlsite', 'product_id' => 'RJ00000003' ) );
		$this->assertSame( 502, $down->get_status() );
		$this->assertSame( 'doujin_profile_fetch_failed', $down->get_data()['code'] );
		$this->assertStringContainsString( 'DLsite に接続できませんでした', $down->get_data()['message'] );

		$this->assertSame( array(), $this->attachments() );
		$this->assertSame( 0, (int) get_post_thumbnail_id( $this->work ) );
	}
}
