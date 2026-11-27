<?php

namespace DoujinProfile\Tests\Integration;

use WP_Error;

/**
 * リンクのカードのアイコン (T57.1): リンク集の保存で、サービスのトップページの指定からアイコンを取ってメディアに置き、
 * 表示の種類「カード」で描く。外には出ず、pre_http_request で代える。
 */
final class LinkIconsTest extends IntegrationTestCase {

	/** @var mixed 試験の前のリンク集。 */
	private $links;

	/** @var string[] 取りに行った URL。 */
	private $http = array();

	/** @var callable */
	private $stub;

	/** @var string 試験の PNG。 */
	private $png;

	protected function setUp(): void {
		parent::setUp();
		$this->useSite();
		$this->links = get_option( 'doujin_profile_links' );
		$this->png   = self::makePng();
		$this->http  = array();
		$this->stub  = function ( $pre, $args, $url ) {
			return $this->fakeHttp( $args, $url );
		};
		add_filter( 'pre_http_request', $this->stub, 10, 3 );
		$this->forgetIcons();
	}

	protected function tearDown(): void {
		remove_filter( 'pre_http_request', $this->stub, 10 );
		$this->forgetIcons();
		update_option( 'doujin_profile_links', $this->links );
		$this->forgetIcons(); // 戻した保存でまた取りに行った分 (外には出ないので失敗だけ) も消す
		@unlink( $this->png ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		parent::tearDown();
	}

	private function forgetIcons(): void {
		foreach ( doujin_profile_link_icons() as $id ) {
			wp_delete_attachment( $id, true );
		}
		delete_option( 'doujin_profile_link_icons' );
	}

	/**
	 * 各サービスのトップページと画像の代わり。知らない URL は外に出さずに失敗にする。
	 *
	 * @param array  $args wp_remote_* の引数。
	 * @param string $url  URL。
	 * @return array|WP_Error
	 */
	private function fakeHttp( array $args, string $url ) {
		$this->http[] = $url;
		$file         = function ( string $path ) use ( $args ) {
			if ( ! empty( $args['stream'] ) && ! empty( $args['filename'] ) ) {
				copy( $path, $args['filename'] );
			}
		};

		switch ( $url ) {
			case 'https://x.com/': // apple-touch-icon がある
				return $this->response( 200, 'text/html', '<link rel="icon" href="/favicon.ico"><link rel="apple-touch-icon" sizes="192x192" href="https://abs.example/x-192.png">' );
			case 'https://abs.example/x-192.png':
				$file( $this->png );
				return $this->response( 200, 'image/png', '' );
			case 'https://www.dmm.co.jp/dc/doujin/': // 指定が無い → /favicon.ico (ICO)
				return $this->response( 200, 'text/html', '<html><head><title>FANZA</title></head></html>' );
			case 'https://www.dmm.co.jp/favicon.ico':
				$ico = $this->makeIco();
				$file( $ico );
				@unlink( $ico ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				return $this->response( 200, 'image/x-icon', '' );
			case 'https://booth.pm/': // ページも favicon も無い → 頭文字
				return $this->response( 404, 'text/html', 'not found' );
		}

		return new WP_Error( 'doujin_profile_test_blocked', "試験では外に出ない: {$url}" );
	}

	private function response( int $code, string $type, string $body ): array {
		return array(
			'headers'  => array( 'content-type' => $type ),
			'body'     => $body,
			'response' => array( 'code' => $code, 'message' => 200 === $code ? 'OK' : 'Not Found' ),
			'cookies'  => array(),
			'filename' => null,
		);
	}

	private static function makePng(): string {
		$path  = tempnam( get_temp_dir(), 'doujin-profile-test-' ) . '.png';
		$image = imagecreatetruecolor( 64, 64 );
		imagefilledrectangle( $image, 0, 0, 64, 64, imagecolorallocate( $image, 20, 20, 20 ) );
		imagepng( $image, $path );
		imagedestroy( $image );

		return $path;
	}

	/** PNG を 1 枚入れた ICO (Vista 以降の形)。 */
	private function makeIco(): string {
		$png  = (string) file_get_contents( $this->png );
		$path = tempnam( get_temp_dir(), 'doujin-profile-test-' ) . '.ico';
		file_put_contents( $path, pack( 'vvv', 0, 1, 1 ) . pack( 'CCCCvvVV', 64, 64, 0, 0, 1, 32, strlen( $png ), 22 ) . $png );

		return $path;
	}

	public function test_saving_links_fetches_icons_and_cards_show_them(): void {
		update_option(
			'doujin_profile_links',
			array(
				'shops'    => array(
					array( 'service' => 'fanza', 'url' => 'https://al.fanza.co.jp/?lurl=x', 'label' => '', 'sponsored' => true ),
					array( 'service' => 'booth', 'url' => 'https://example.booth.pm/', 'label' => '', 'sponsored' => false ),
				),
				'accounts' => array(
					array( 'service' => 'x', 'url' => 'https://x.com/example', 'label' => '', 'sponsored' => false ),
				),
			)
		);

		$icons = doujin_profile_link_icons();
		$this->assertSame( array( 'fanza', 'x' ), array_keys( $icons ) );
		$this->assertContains( 'https://abs.example/x-192.png', $this->http );
		$this->assertNotContains( 'https://x.com/favicon.ico', $this->http, 'よい候補が取れたら先は試さない' );
		$this->assertContains( 'https://booth.pm/favicon.ico', $this->http );
		$this->assertStringEndsWith( '.png', (string) wp_get_attachment_url( $icons['x'] ) );
		$this->assertStringEndsWith( '.ico', (string) wp_get_attachment_url( $icons['fanza'] ) );
		$this->assertSame( 'https://abs.example/x-192.png', get_post_meta( $icons['x'], '_doujin_profile_source_url', true ) );

		$cards = self::renderBlocks( '<!-- wp:doujin-profile/links {"list":"shops","className":"is-style-cards"} /-->' );
		$this->assertStringContainsString( '<ul class="doujin-profile-link-cards">', $cards );
		$this->assertStringContainsString( 'doujin-profile-link-card doujin-profile-link--fanza', $cards );
		$this->assertStringContainsString( 'rel="noopener sponsored"', $cards );
		$this->assertMatchesRegularExpression( '#<img class="doujin-profile-link-card__icon" src="[^"]+\.ico"#', $cards );
		$this->assertStringContainsString( '<span class="doujin-profile-link-card__icon is-initial" aria-hidden="true">B</span><span class="doujin-profile-link-card__label">BOOTH</span>', $cards );
		$this->assertStringContainsString( '※ アフィリエイトリンクを含みます', $cards );

		$buttons = self::renderBlocks( '<!-- wp:doujin-profile/links {"list":"shops"} /-->' );
		$this->assertStringNotContainsString( 'doujin-profile-link-card', $buttons, '既定はボタンのまま' );

		// 同じリンク集をもう一度保存しても、取り直さない。
		$this->http = array();
		doujin_profile_fetch_link_icons( get_option( 'doujin_profile_links' ) );
		$this->assertSame( array( 'https://booth.pm/', 'https://booth.pm/favicon.ico' ), $this->http, '取れていない BOOTH だけをもう一度試す' );

		// 取り直すと、前のアイコンは消して入れ替える。
		$old     = $icons['x'];
		$results = doujin_profile_fetch_link_icons( get_option( 'doujin_profile_links' ), true );
		$this->assertInstanceOf( WP_Error::class, $results['booth'] );
		$this->assertNotSame( $old, doujin_profile_link_icons()['x'] );
		$this->assertNull( get_post( $old ) );
	}
}
