<?php
/**
 * DLsite の商品情報の読み方 (2026-12-25 に確認)。
 *
 * 発売後は、作品情報の JSON にすべてある: [ { work_name, regist_date, creaters: { created_by: [ { name } ], … }, image_main: { url }, image_samples: [ { url } ] } ]。
 * 発売前は JSON が空 ([]) なので、予告ページの HTML を読む。「発売予定日」(日付) か「発売予定時期」(「2027年5月下旬」) がある。
 * 無い番号の予告ページは 404。画像の URL は、ホストが img.dlsite.jp でなければ受けない。
 */

declare( strict_types=1 );

namespace DoujinProfile\Import;

use DoujinProfile\Failure;
use DoujinProfile\Parts\JapanTime;
use DoujinProfile\Parts\ShopDefinition;
use DoujinProfile\Parts\Text;

final readonly class DlsiteReader implements ProductReader {

	/** 画像を受けるホスト。 */
	private const string IMAGE_HOST = 'img.dlsite.jp';

	/** 作画担当: 「作者」と「イラスト」。シナリオや声優は入れない (作家は作画担当。docs/domain.md §2)。 */
	private const array ARTIST_ROLES = array( 'created_by', 'illust_by' );

	public function __construct( private HttpClient $http ) {}

	/**
	 * 作品情報の JSON の URL。
	 */
	public static function apiUrl( string $productId ): string {
		return 'https://www.dlsite.com/maniax/api/=/product.json?workno=' . rawurlencode( $productId );
	}

	/**
	 * 予告ページの URL。
	 */
	public static function announceUrl( string $productId ): string {
		return strtr( ShopDefinition::find( 'dlsite' )->announcePage, array( '{id}' => $productId ) );
	}

	public function read( string $productId ): ProductInfo|Failure {
		$response = $this->http->get( self::apiUrl( $productId ) );
		if ( 200 !== $response->status ) {
			return ProductFailure::http( 'DLsite', $response->status );
		}
		$json = json_decode( $response->body, true );
		$info = is_array( $json ) && is_array( $json[0] ?? null ) ? $this->released( $json[0] ) : $this->announced( $productId );
		if ( $info instanceof ProductInfo && '' === $info->coverUrl ) {
			return new Failure( 'doujin_profile_bad_image_url', 'DLsite の画像の置き場所が想定と違うため、取り込みを中止しました。画像を手でドロップしてください。', 502 );
		}

		return $info;
	}

	/**
	 * 発売後: 作品情報の JSON から。
	 *
	 * @param array<string, mixed> $work 作品情報。
	 */
	private function released( array $work ): ProductInfo {
		$samples = array_map( static fn( mixed $image ): string => self::imageUrl( is_array( $image ) ? $image['url'] ?? null : null ), is_array( $work['image_samples'] ?? null ) ? $work['image_samples'] : array() );
		$names   = array();
		foreach ( self::ARTIST_ROLES as $role ) {
			foreach ( is_array( $work['creaters'][ $role ] ?? null ) ? $work['creaters'][ $role ] : array() as $creator ) {
				$names[] = Text::plain( $creator['name'] ?? null );
			}
		}

		return new ProductInfo(
			title: Text::plain( $work['work_name'] ?? null ),
			artists: Html::unique( $names ),
			releaseAt: is_string( $work['regist_date'] ?? null ) ? JapanTime::parse( str_replace( ' ', 'T', $work['regist_date'] ) ) : null, // 例 2026-11-30 00:00:00
			undecided: false,
			coverUrl: self::imageUrl( $work['image_main']['url'] ?? null ),
			samples: new ListedSamples( Html::unique( $samples ) ),
		);
	}

	/**
	 * 発売前: 予告ページの HTML から。
	 */
	private function announced( string $productId ): ProductInfo|Failure {
		$response = $this->http->get( self::announceUrl( $productId ) );
		if ( 404 === $response->status ) {
			return ProductFailure::notFound( 'DLsite', $productId );
		}
		if ( 200 !== $response->status ) {
			return ProductFailure::http( 'DLsite', $response->status );
		}
		$html       = (string) preg_replace( '/<!--.*?-->/s', '', $response->body ); // 描画の印のコメントが値の間に入っている。
		$release_at = Html::date( Text::fromHtml( Html::field( $html, '発売予定日' ) ) );

		return new ProductInfo(
			title: (string) preg_replace( '/ \[[^\]]*\] \| DLsite$/u', '', Html::og( $html, 'title' ) ), // 例 題名 [サークル名] | DLsite
			artists: Html::unique( array( ...Html::names( Html::field( $html, '作者' ) ), ...Html::names( Html::field( $html, 'イラスト' ) ) ) ),
			releaseAt: $release_at,
			undecided: ! $release_at && '' !== Html::field( $html, '発売予定時期' ),
			coverUrl: self::imageUrl( Html::og( $html, 'image' ) ),
			samples: new ListedSamples(),
		);
	}

	/**
	 * 画像の URL を整える (// 始まりなら https: を補う)。https で img.dlsite.jp のものだけ通す。
	 */
	private static function imageUrl( mixed $url ): string {
		$url = is_string( $url ) ? (string) preg_replace( '~^//~', 'https://', $url ) : '';

		return str_starts_with( $url, 'https://' ) && self::IMAGE_HOST === parse_url( $url, PHP_URL_HOST ) ? $url : '';
	}
}
