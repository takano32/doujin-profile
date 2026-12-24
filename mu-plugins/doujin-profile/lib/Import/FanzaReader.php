<?php
/**
 * FANZA (同人) の商品情報の読み方。画像の URL は商品 ID から組み、ほかは商品ページの HTML から読む。
 *
 * 発売後の商品ページには「配信開始日」(日時) がある。発売前 (「配信予告作品」) のページには「配信予定」があり、
 * 「2027年01月上旬」「未定」のように、日までは出ない (2026-12-25 に 14 作品で確認)。
 * ページは年齢確認済みの Cookie が要る (無いと 302)。ページが読めなくても画像は番号から取れるので、題などを空にするだけで失敗にはしない。
 * 無い画像は「準備中」の画像へ 302 で転送されるので、取るときは転送を追わない。
 */

declare( strict_types=1 );

namespace DoujinProfile\Import;

use DoujinProfile\Failure;
use DoujinProfile\Parts\ShopDefinition;
use DoujinProfile\Parts\Text;

final readonly class FanzaReader implements ProductReader {

	private const string COOKIE = 'age_check_done=1';

	public function __construct( private HttpClient $http ) {}

	public function read( string $productId ): ProductInfo|Failure {
		$shop     = ShopDefinition::find( 'fanza' );
		$response = $this->http->get( strtr( $shop->productPage, array( '{id}' => $productId ) ), array( 'Cookie' => self::COOKIE ) );
		if ( 404 === $response->status ) {
			return ProductFailure::notFound( $shop->name, $productId );
		}

		$html       = 200 === $response->status ? $response->body : '';
		$planned    = Text::fromHtml( Html::field( $html, '配信予定' ) );
		$release_at = Html::date( Text::fromHtml( Html::field( $html, '配信開始日' ) ) ) ?? Html::date( $planned );
		$image      = "https://doujin-assets.dmm.co.jp/digital/comic/{$productId}/{$productId}";

		return new ProductInfo(
			title: Html::og( $html, 'title' ),
			artists: Html::names( Html::field( $html, '作者' ) ),
			releaseAt: $release_at,
			undecided: ! $release_at && '' !== $planned,
			coverUrl: "{$image}pl.jpg",
			samples: new NumberedSamples( "{$image}jp-%03d.jpg" ),
		);
	}
}
