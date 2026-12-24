<?php

namespace DoujinProfile\Tests\Unit\Parts;

use DoujinProfile\Domain\ReleaseStatus;
use DoujinProfile\Parts\IdFormat;
use DoujinProfile\Parts\JapanTime;
use DoujinProfile\Parts\ShopDefinition;
use DoujinProfile\Parts\Text;
use PHPUnit\Framework\TestCase;

final class PartsTest extends TestCase {

	/** 販売サイトの名前を知らないまま、定義だけで動く (架空の販売サイトで)。 */
	public function test_a_new_shop_needs_only_a_definition(): void {
		$shop = new ShopDefinition( key: 'third', name: '三番館', productId: new IdFormat( '^t-[0-9]+$', false, 't-1', '/item/(t-[0-9]+)' ), productPage: 'https://third.example/item/{id}', announcePage: 'https://third.example/soon/{id}', affiliateLink: 'https://third.example/go?to={id}&a={aid}' );
		$this->assertSame( 't-42', $shop->productId->normalize( ' T-42 ' ) );
		$this->assertSame( 't-42', $shop->productId->fromUrl( 'https://third.example/item/T-42?x=1' ) );
		$this->assertSame( array( 'url' => 'https://third.example/soon/t-42', 'text' => '三番館で予告を見る', 'rel' => 'noopener', 'sponsored' => false ), $shop->productLink( 't-42', 'me', ReleaseStatus::Upcoming )->toArray() );
		$this->assertSame( array( 'url' => 'https://third.example/go?to=t-42&a=me', 'text' => '三番館で見る', 'rel' => 'noopener sponsored', 'sponsored' => true ), $shop->productLink( 't-42', 'me', ReleaseStatus::Released )->toArray() );
	}

	public function test_find(): void {
		$this->assertSame( 'FANZA', ShopDefinition::find( 'fanza' )->name );
		$this->assertNull( ShopDefinition::find( 'x' ), 'SNS は販売サイトではない' );
		$this->assertNull( ShopDefinition::find( null ) );
		$this->assertSame( 'その他', ShopDefinition::other()->name );
	}

	/** @dataProvider times */
	public function test_release_time_is_japan_time_and_strict( string $text, string $expected ): void {
		$this->assertSame( $expected, JapanTime::parse( $text )?->format( DATE_ATOM ) ?? '' );
	}

	public function times(): array {
		return array(
			'入力欄の形'   => array( '2026-12-24T00:00', '2026-12-24T00:00:00+09:00' ),
			'日付だけ'     => array( ' 2026-12-24 ', '2026-12-24T00:00:00+09:00' ),
			'ほかの時差'   => array( '2026-12-23T15:00:00Z', '2026-12-24T00:00:00+09:00' ),
			'保存する形'   => array( '2026-12-24T00:00:00+09:00', '2026-12-24T00:00:00+09:00' ),
			'無い日付'     => array( '2026-02-31', '' ),
			'年だけ'       => array( '2026', '' ),
			'言葉'         => array( 'tomorrow', '' ),
			'桁の多い年'   => array( '20261-12-24T00:00', '' ),
			'空'           => array( '', '' ),
		);
	}

	public function test_day_is_japanese_day(): void {
		$this->assertSame( '2026年12月24日', JapanTime::day( strtotime( '2026-12-23T15:00:00Z' ) ) );
	}

	public function test_text(): void {
		$this->assertSame( 'あ い', Text::plain( " <b>あ</b>\t\n い\x07 " ) );
		$this->assertSame( array( '', '' ), array( Text::plain( array( 'x' ) ), Text::plain( "\xff" ) ) );
		$this->assertSame( 3, mb_strlen( Text::plain( 'あいうえお', 3 ) ) );
		$this->assertSame( '人生 & 日々', Text::fromHtml( '<span>人生 &amp; 日々</span>' ) );
	}

	public function test_https_url(): void {
		$this->assertSame( 'https://example.com/a?b=1&c=%20#d', Text::httpsUrl( ' https://example.com/a?b=1&c=%20#d ' ) );
		$table = json_decode( (string) file_get_contents( dirname( __DIR__, 3 ) . '/fixtures/domain.json' ), true );
		foreach ( $table['https_urls'] as $row ) {
			$this->assertSame( $row['ok'] ? trim( $row['url'] ) : '', Text::httpsUrl( $row['url'] ), $row['url'] );
		}
		foreach ( array( null, 'https://a/' . str_repeat( 'a', 2000 ), 'https://a/' . str_repeat( 'あ', 700 ) ) as $bad ) {
			$this->assertSame( '', Text::httpsUrl( $bad ) );
		}
	}
}
