<?php

namespace DoujinProfile\Tests\Unit\Import;

use DoujinProfile\Failure;
use DoujinProfile\Import\DlsiteReader;
use DoujinProfile\Import\FanzaReader;
use DoujinProfile\Import\Html;
use DoujinProfile\Import\HttpClient;
use DoujinProfile\Import\HttpResponse;
use DoujinProfile\Import\ListedSamples;
use DoujinProfile\Import\NumberedSamples;
use DoujinProfile\Import\ProductInfo;
use PHPUnit\Framework\TestCase;

/**
 * 販売サイトの商品情報の読み方。どの販売サイトも同じ形で返す。
 */
final class ReadersTest extends TestCase {

	private const FANZA  = 'https://www.dmm.co.jp/dc/doujin/-/detail/=/cid=d_737824/';
	private const DLSITE = 'RJ01634826';

	/** 決まった応答を返す HTTP。知らない URL は「接続できない」。 */
	private function http( array $responses ): HttpClient {
		return new class( $responses ) implements HttpClient {
			public array $log = array();

			public function __construct( private array $responses ) {}

			public function get( string $url, array $headers = array() ): HttpResponse {
				$this->log[] = array( $url, $headers );
				return $this->responses[ $url ] ?? new HttpResponse( 0 );
			}

			public function head( string $url ): HttpResponse {
				return $this->get( $url );
			}
		};
	}

	private static function page( string $name ): HttpResponse {
		return new HttpResponse( 200, (string) file_get_contents( dirname( __DIR__, 3 ) . "/integration/fixtures/{$name}.html" ) );
	}

	private function fanza( HttpResponse ...$page ): ProductInfo|Failure {
		return ( new FanzaReader( $this->http( $page ? array( self::FANZA => $page[0] ) : array() ) ) )->read( 'd_737824' );
	}

	private function dlsite( mixed $json, int $status = 200, ?HttpResponse $announce = null ): ProductInfo|Failure {
		$http = $this->http( array_filter( array( DlsiteReader::apiUrl( self::DLSITE ) => new HttpResponse( $status, json_encode( $json ) ), DlsiteReader::announceUrl( self::DLSITE ) => $announce ) ) );
		return ( new DlsiteReader( $http ) )->read( self::DLSITE );
	}

	private function work( array $overrides = array() ): array {
		return array(
			$overrides + array(
				'work_name'     => ' <b>作品名</b> ',
				'regist_date'   => '2026-05-29 00:00:00',
				'creaters'      => array( 'created_by' => array( array( 'name' => '作画' ) ), 'illust_by' => array( array( 'name' => '作画' ), array( 'name' => ' 絵師 ' ), array( 'id' => 1 ) ), 'scenario_by' => array( array( 'name' => '脚本' ) ) ),
				'image_main'    => array( 'url' => '//img.dlsite.jp/x/RJ01634826_img_main.jpg' ),
				'image_samples' => array( array( 'url' => '//img.dlsite.jp/x/smp1.jpg' ), array( 'url' => '//evil.example/smp2.jpg' ), array( 'nope' => 1 ), 'x', array( 'url' => 'https://img.dlsite.jp/x/smp3.jpg' ) ),
			),
		);
	}

	public function test_fanza_after_release(): void {
		$http = $this->http( array( self::FANZA => self::page( 'fanza-released' ) ) );
		$info = ( new FanzaReader( $http ) )->read( 'd_737824' );
		$this->assertSame( array( '人生改変 & 薔薇色の日々', array( '作画の人' ), '2026-03-26T00:00:00+09:00', false ), array( $info->title, $info->artists, $info->releaseAt->format( DATE_ATOM ), $info->undecided ), 'シナリオの人は作画担当ではない' );
		$this->assertSame( array( array( self::FANZA, array( 'Cookie' => 'age_check_done=1' ) ) ), $http->log );
	}

	public function test_fanza_before_release_has_no_day(): void {
		$info = $this->fanza( self::page( 'fanza-upcoming' ) );
		$this->assertSame( array( '予告の作品', null, true ), array( $info->title, $info->releaseAt, $info->undecided ), '「2027年01月上旬」。予告開始日は発売日ではない' );
	}

	public function test_fanza_images_do_not_need_the_page(): void {
		foreach ( array( $this->fanza(), $this->fanza( new HttpResponse( 302 ) ) ) as $info ) {
			$this->assertSame( array( '', array(), null, false ), array( $info->title, $info->artists, $info->releaseAt, $info->undecided ) );
			$this->assertSame( 'https://doujin-assets.dmm.co.jp/digital/comic/d_737824/d_737824pl.jpg', $info->coverUrl );
			$this->assertSame( 'https://doujin-assets.dmm.co.jp/digital/comic/d_737824/d_737824jp-012.jpg', $info->samples->url( 12 ) );
		}
		$this->assertSame( 404, $this->fanza( new HttpResponse( 404 ) )->status );
	}

	public function test_dlsite_after_release(): void {
		$info = $this->dlsite( $this->work() );
		$this->assertSame( array( '作品名', array( '作画', '絵師' ), '2026-05-29T00:00:00+09:00', false ), array( $info->title, $info->artists, $info->releaseAt->format( DATE_ATOM ), $info->undecided ), '作者とイラスト。シナリオは入れない・重なりは 1 つに' );
		$this->assertSame( 'https://img.dlsite.jp/x/RJ01634826_img_main.jpg', $info->coverUrl );
		$this->assertSame( array( 'https://img.dlsite.jp/x/smp1.jpg', 'https://img.dlsite.jp/x/smp3.jpg' ), $info->samples->urls( $this->http( array() ), 80 ), 'ほかのホストと壊れた件は捨てる' );
	}

	public function test_dlsite_before_release_reads_the_announce_page(): void {
		$info = $this->dlsite( array(), 200, self::page( 'dlsite-upcoming' ) );
		$this->assertSame( array( '予告の作品 [特装版]', array( '作画の人', '絵の人' ), '2026-12-26T00:00:00+09:00', false ), array( $info->title, $info->artists, $info->releaseAt->format( DATE_ATOM ), $info->undecided ) );
		$this->assertSame( 'https://img.dlsite.jp/modpub/images2/ana/doujin/RJ01635000/RJ01634826_ana_img_main.jpg', $info->coverUrl );

		$html      = str_replace( array( '発売予定日', '2026年12月26日' ), array( '発売予定時期', '2027年5月下旬' ), self::page( 'dlsite-upcoming' )->body );
		$undecided = $this->dlsite( array(), 200, new HttpResponse( 200, $html ) );
		$this->assertSame( array( null, true ), array( $undecided->releaseAt, $undecided->undecided ) );
	}

	public function test_dlsite_failures(): void {
		$this->assertSame( 'doujin_profile_not_found', $this->dlsite( array(), 200, new HttpResponse( 404 ) )->code );
		$foreign = $this->dlsite( $this->work( array( 'image_main' => array( 'url' => '//img.dlsite.jp.evil.example/a.jpg' ) ) ) );
		$this->assertSame( '', $foreign->coverUrl, '決まったホストの画像だけ' );
		$this->assertNotNull( $foreign->releaseAt, '画像が読めなくても、発売日時は読める' );
		$this->assertStringContainsString( 'DLsite から商品情報を取れませんでした (HTTP 503)', $this->dlsite( array(), 503 )->message );
		$this->assertStringContainsString( 'DLsite に接続できませんでした', $this->dlsite( array() )->message, '予告ページにつながらない' );
		$sparse = $this->dlsite( $this->work( array( 'work_name' => null, 'regist_date' => 'bad', 'image_samples' => 'nope', 'creaters' => array() ) ) );
		$this->assertSame( array( '', array(), null, '' ), array( $sparse->title, $sparse->artists, $sparse->releaseAt, $sparse->samples->url( 1 ) ) );
	}

	public function test_dates_as_shops_write_them(): void {
		foreach ( array( '2026/11/29 00:00' => '2026-11-29T00:00:00+09:00', '2025/12/13 16:00' => '2025-12-13T16:00:00+09:00', '2026年1月5日' => '2026-01-05T00:00:00+09:00', '2027年01月上旬' => null, '2026年12月下旬' => null, '未定' => null, '' => null, '2026/02/31 00:00' => null ) as $text => $expected ) {
			$this->assertSame( $expected, Html::date( $text )?->format( DATE_ATOM ), $text );
		}
	}

	public function test_samples(): void {
		$image    = new HttpResponse( 200, '', 'image/jpeg' );
		$numbered = new NumberedSamples( 'https://img/%03d.jpg' );
		$three    = $this->http( array( 'https://img/001.jpg' => $image, 'https://img/002.jpg' => $image, 'https://img/003.jpg' => $image, 'https://img/004.jpg' => new HttpResponse( 302, '', 'text/html' ) ) );
		$this->assertSame( array( 'https://img/001.jpg', 'https://img/002.jpg', 'https://img/003.jpg' ), $numbered->urls( $three, 80 ) );
		$this->assertCount( 4, $three->log, '画像でない応答で止まる' );
		$this->assertCount( 2, $numbered->urls( $three, 2 ), '上限で止まる' );
		$this->assertNull( $numbered->urls( $this->http( array() ), 80 ), '接続できない' );

		$listed = new ListedSamples( array( 'https://a/1.jpg', 'https://a/2.jpg' ) );
		$this->assertSame( array( 'https://a/2.jpg', '' ), array( $listed->url( 2 ), $listed->url( 3 ) ) );
		$this->assertSame( array( 'https://a/1.jpg' ), $listed->urls( $this->http( array() ), 1 ) );
	}
}
