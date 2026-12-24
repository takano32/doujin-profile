<?php

namespace DoujinProfile\Tests\Integration;

use WP_Query;
use function DoujinProfile\has_share_image;
use function DoujinProfile\make_share_image;
use const DoujinProfile\SHARE_SIZE;

/**
 * 作品の共有用の画像 (仕様 v0.2.0 の 7): パッケージ画像を登録・差し替えると作られ、og:image・twitter:image に出て、消すと一緒に消える。
 */
final class ShareImageTest extends IntegrationTestCase {

	/** @var int[] */
	private $posts = array();

	protected function setUp(): void {
		parent::setUp();
		$this->useSite();
		$this->loginAs( 'admin' );
	}

	protected function tearDown(): void {
		$this->useSite();
		foreach ( $this->posts as $id ) {
			'attachment' === get_post_type( $id ) ? wp_delete_attachment( $id, true ) : wp_delete_post( $id, true );
		}
		parent::tearDown();
	}

	private function upload( string $name = 'パッケージ.jpg', int $width = 560, int $height = 420 ): int {
		$image = imagecreatetruecolor( $width, $height );
		imagefill( $image, 0, 0, 0x3366cc );
		ob_start();
		imagejpeg( $image );
		$file = wp_upload_bits( $name, null, ob_get_clean() );
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$id = wp_insert_attachment( array( 'post_mime_type' => 'image/jpeg', 'post_title' => '見本' ), $file['file'] );
		wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $file['file'] ) );
		$this->posts[] = $id;

		return $id;
	}

	private static function shareFile( int $id ): string {
		return dirname( get_attached_file( $id ) ) . '/' . wp_get_attachment_metadata( $id )['sizes'][ SHARE_SIZE ]['file'];
	}

	/** 単体ページの head の meta (名前 → content)。 */
	private static function meta( int $post_id ): array {
		global $wp_query;
		$before   = $wp_query;
		$wp_query = new WP_Query( array( 'p' => $post_id, 'post_type' => 'any' ) ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		ob_start();
		\DoujinProfile\head_meta();
		preg_match_all( '/<meta (?:name|property)="([^"]+)" content="([^"]*)"/', ob_get_clean(), $m );
		$wp_query = $before; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

		return array_combine( $m[1], $m[2] );
	}

	public function test_saving_the_cover_makes_the_share_image_and_the_page_points_to_it(): void {
		$cover = $this->upload();
		$this->assertFalse( has_share_image( $cover ), 'パッケージ画像でない画像には作らない' );
		$original = md5_file( get_attached_file( $cover ) );

		// マイページと同じ、標準の REST での保存。
		$response = $this->rest( 'POST', '/wp/v2/posts', array( 'status' => 'publish', 'title' => '共有の見本', 'featured_media' => $cover ) );
		$this->assertSame( 201, $response->get_status(), wp_json_encode( $response->get_data() ) );
		$this->posts[] = $work = $response->get_data()['id'];

		$this->assertTrue( has_share_image( $cover ) );
		$this->assertSame( $original, md5_file( get_attached_file( $cover ) ), '元の画像は変えない' );
		$this->assertSame( array( 880, 462 ), array_slice( getimagesize( self::shareFile( $cover ) ), 0, 2 ) );
		$meta = self::meta( $work );
		$this->assertMatchesRegularExpression( '#^https?://[a-z.]+/[A-Za-z0-9/_.-]+/share-\d+-[0-9a-f]{8}\.jpg$#', $meta['og:image'], '英数字だけの絶対 URL' );
		$this->assertSame( array( $meta['og:image'], '880', '462', 'summary_large_image' ), array( $meta['twitter:image'], $meta['og:image:width'], $meta['og:image:height'], $meta['twitter:card'] ) );
		$this->assertStringNotContainsString( 'share-', get_the_post_thumbnail( $work, 'large' ), 'サイトの表示は、これまでどおりのパッケージ画像' );

		// 差し替え。
		$next = $this->upload( 'next.jpg' );
		$this->rest( 'POST', "/wp/v2/posts/{$work}", array( 'featured_media' => $next ) );
		$this->assertStringContainsString( "/share-{$next}-", self::meta( $work )['og:image'] );
	}

	public function test_it_disappears_with_the_cover_and_survives_regeneration(): void {
		$cover = $this->upload();
		$this->posts[] = $work = wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => '共有の見本 2' ) );
		set_post_thumbnail( $work, $cover );
		$file = self::shareFile( $cover );
		$this->assertFileExists( $file );

		wp_update_attachment_metadata( $cover, wp_generate_attachment_metadata( $cover, get_attached_file( $cover ) ) ); // wp media regenerate と同じ
		$this->assertTrue( has_share_image( $cover ) );

		wp_delete_attachment( $cover, true );
		$this->assertFileDoesNotExist( $file );
	}

	/** 管理画面の「画像を編集」は、添付 ID を変えずにファイルを替える。 */
	public function test_editing_the_cover_in_the_media_library_redraws_it(): void {
		$cover = $this->upload( 'edit.jpg' );
		$this->posts[] = $work = wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => '共有の見本 4' ) );
		set_post_thumbnail( $work, $cover );
		$before = self::shareFile( $cover );

		require_once ABSPATH . 'wp-admin/includes/image-edit.php';
		$_REQUEST = array( 'history' => wp_json_encode( array( array( 'r' => 180 ) ) ), 'target' => 'all', 'do' => 'save', 'context' => '' );
		$saved    = wp_save_image( $cover );
		$_REQUEST = array();
		$this->assertObjectNotHasProperty( 'error', $saved, wp_json_encode( $saved ) );
		$this->assertStringNotContainsString( '/edit.jpg', get_attached_file( $cover ) );
		$this->assertTrue( has_share_image( $cover ) );
		$this->assertNotSame( $before, self::shareFile( $cover ), '名前も変わるので、X に残った前の画像は使われない' );
		$this->assertFileDoesNotExist( $before );
		$this->assertStringContainsString( basename( self::shareFile( $cover ) ), self::meta( $work )['og:image'] );
	}

	public function test_it_never_shows_up_in_the_site_itself(): void {
		$cover = $this->upload( 'wide.jpg', 1200, 630 ); // 共有用の画像と同じ縦横比
		$this->posts[] = $work = wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => '共有の見本 5' ) );
		set_post_thumbnail( $work, $cover );
		$this->assertTrue( has_share_image( $cover ) );
		$html = get_the_post_thumbnail( $work, 'large' );
		$this->assertStringContainsString( 'srcset=', $html );
		$this->assertStringNotContainsString( 'share-', $html );
	}

	public function test_a_cover_that_cannot_be_read_is_reported_and_not_called_fixed(): void {
		$cover = $this->upload( 'broken.jpg' );
		file_put_contents( get_attached_file( $cover ), '画像ではない' );
		$this->posts[] = $work = wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => '共有の見本 6', 'post_content' => '<!-- wp:doujin-profile/work-card /-->' ) );
		set_post_thumbnail( $work, $cover );
		$this->assertFalse( has_share_image( $cover ) );
		$this->assertStringEndsWith( 'broken.jpg', self::meta( $work )['og:image'], 'パッケージ画像のまま' );
		$r = self::wpSite( 'dp doctor --fix' );
		$this->assertStringContainsString( "[NG] 作品「共有の見本 6」(ID {$work}) の共有用の画像 (X などに出るもの) がある → 直せなかった", $r['out'] );
	}

	public function test_without_a_share_image_the_cover_itself_is_used_and_doctor_makes_it(): void {
		$cover = $this->upload();
		$this->posts[] = $work = wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => '共有の見本 3', 'post_content' => '<!-- wp:doujin-profile/work-card /-->' ) );
		set_post_thumbnail( $work, $cover );
		unlink( self::shareFile( $cover ) ); // この仕組みより前からある作品・消えたファイル
		$this->assertStringNotContainsString( 'share-', self::meta( $work )['og:image'] );

		$r = self::wpSite( 'dp doctor --fix' );
		$this->assertStringContainsString( "[FIXED] 作品「共有の見本 3」(ID {$work}) の共有用の画像 (X などに出るもの) がある", $r['out'] );
		wp_cache_flush();
		$this->assertTrue( has_share_image( $cover ) );

		// 固定ページのアイキャッチ・画像でない添付には作らない。
		$this->posts[] = $page = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => '固定ページ' ) );
		$other = $this->upload( 'page.jpg' );
		set_post_thumbnail( $page, $other );
		$this->assertFalse( has_share_image( $other ) );
		$this->assertFalse( make_share_image( $page ) );
	}
}
