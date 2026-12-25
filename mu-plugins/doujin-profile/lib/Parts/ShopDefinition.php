<?php
/**
 * 販売サイトの定義: 販売サイト 1 つに 1 件のデータ (docs/domain.md)。どのサークル・どの作品にも共通。
 *
 * 販売サイトごとの違いは、ここと、販売サイトからの読み方 (lib/Import/*Reader.php) だけに書く。ほかの所で、販売サイトの名前で分岐しない。
 * マイページの JS にも同じものを渡すので (toArray())、定義は 1 か所。販売サイトを足すときは、LIST に 1 件足す。
 *
 * URL のひな形は {id} = 番号 と {aid} = アフィリエイト ID を置き換えるだけ (エンコード済みで書く)。
 */

declare( strict_types=1 );

namespace DoujinProfile\Parts;

use DoujinProfile\Domain\ReleaseStatus;

final readonly class ShopDefinition {

	private const string OTHER = 'other';

	/**
	 * @param string        $key                 保存する値 (例 fanza)。
	 * @param string        $name                名前 (例 FANZA)。
	 * @param string        $homepage            アイコンを探すトップページ。空ならリンク先のサイト。
	 * @param IdFormat|null $productId           商品 ID の形。番号からリンクを作れない販売サイトは null。
	 * @param string        $productPage         商品ページ。
	 * @param string        $announcePage        予告ページ。無い販売サイトは空。
	 * @param string        $affiliateLink       商品ページへのアフィリエイトリンク。
	 * @param IdFormat|null $circleId            サークル ID の形。
	 * @param string        $circlePage          サークルページ。
	 * @param string        $affiliateCircleLink サークルページへのアフィリエイトリンク。
	 * @param string        $affiliateIdExample  アフィリエイト ID の記入例 (架空の ID。ほかの人の ID を例にしない)。
	 */
	public function __construct(
		public string $key,
		public string $name,
		public string $homepage = '',
		public ?IdFormat $productId = null,
		public string $productPage = '',
		public string $announcePage = '',
		public string $affiliateLink = '',
		public ?IdFormat $circleId = null,
		public string $circlePage = '',
		public string $affiliateCircleLink = '',
		public string $affiliateIdExample = '',
	) {}

	/**
	 * すべての販売サイト。
	 *
	 * @return array<string, self> キー → 定義。
	 */
	public static function all(): array {
		static $all = null;

		return $all ??= array_column(
			array(
				new self(
					key: 'fanza',
					name: 'FANZA',
					homepage: 'https://www.dmm.co.jp/dc/doujin/',
					productId: new IdFormat( pattern: '^d_[a-z0-9_]{1,40}$', upper: false, example: 'd_801879', inUrl: '/cid=(d_[a-z0-9_]{1,40})' ),
					productPage: 'https://www.dmm.co.jp/dc/doujin/-/detail/=/cid={id}/',
					affiliateLink: 'https://al.fanza.co.jp/?lurl=https%3A%2F%2Fwww.dmm.co.jp%2Fdc%2Fdoujin%2F-%2Fdetail%2F%3D%2Fcid%3D{id}%2F&af_id={aid}&ch=toolbar&ch_id=link',
					circleId: new IdFormat( pattern: '^[0-9]{1,10}$', upper: false, example: '29820', inUrl: '/article=maker/id=([0-9]{1,10})' ),
					circlePage: 'https://www.dmm.co.jp/dc/doujin/-/list/=/article=maker/id={id}/',
					affiliateCircleLink: 'https://al.fanza.co.jp/?lurl=https%3A%2F%2Fwww.dmm.co.jp%2Fdc%2Fdoujin%2F-%2Flist%2F%3D%2Farticle%3Dmaker%2Fid%3D{id}%2F&af_id={aid}&ch=toolbar&ch_id=text',
					affiliateIdExample: 'circle-001',
				),
				new self(
					key: 'dlsite',
					name: 'DLsite',
					homepage: 'https://www.dlsite.com/maniax/',
					productId: new IdFormat( pattern: '^[A-Z]{2}[0-9]{6,8}$', upper: true, example: 'RJ01726121', inUrl: '/(?:product_id|id)/([A-Z]{2}[0-9]{6,8})[.]html' ),
					productPage: 'https://www.dlsite.com/maniax/work/=/product_id/{id}.html',
					announcePage: 'https://www.dlsite.com/maniax/announce/=/product_id/{id}.html',
					affiliateLink: 'https://dlaf.jp/maniax/dlaf/=/t/m/link/work/aid/{aid}/id/{id}.html',
					circleId: new IdFormat( pattern: '^[A-Z]{2}[0-9]{4,8}$', upper: true, example: 'RG25306', inUrl: '/maker_id/([A-Z]{2}[0-9]{4,8})[.]html' ),
					circlePage: 'https://www.dlsite.com/maniax/circle/profile/=/maker_id/{id}.html',
					affiliateCircleLink: 'https://dlaf.jp/maniax/dlaf/=/aid/{aid}/url/https%3A%2F%2Fwww.dlsite.com%2Fmaniax%2Fcircle%2Fprofile%2F%3D%2Fmaker_id%2F{id}.html%2F%3Futm_medium%3Daffiliate%26utm_campaign%3Dbnlink%26utm_content%3Dtext',
					affiliateIdExample: 'circle1',
				),
				new self( key: 'melonbooks', name: 'メロンブックス', homepage: 'https://www.melonbooks.co.jp/' ),
				new self( key: 'toranoana', name: 'とらのあな', homepage: 'https://ecs.toranoana.jp/' ),
				new self( key: 'booth', name: 'BOOTH', homepage: 'https://booth.pm/' ),
				new self( key: 'fantia', name: 'Fantia', homepage: 'https://fantia.jp/' ),
				new self( key: self::OTHER, name: 'その他' ),
			),
			null,
			'key'
		);
	}

	/**
	 * キーから。知らない販売サイトは null。
	 */
	public static function find( mixed $key ): ?self {
		return is_string( $key ) ? self::all()[ $key ] ?? null : null;
	}

	/**
	 * 「その他」(この一覧に無い販売サイト)。
	 */
	public static function other(): self {
		return self::all()[ self::OTHER ];
	}

	/**
	 * 予告ページのある販売サイトか (発売の前後でリンクが変わる)。
	 */
	public function hasAnnouncePage(): bool {
		return '' !== $this->announcePage;
	}

	/**
	 * 文の中での呼び方。「その他」は名前ではないので「販売サイト」。
	 */
	public function calledInText(): string {
		return self::OTHER === $this->key ? '販売サイト' : $this->name;
	}

	/**
	 * 商品へのボタンの、ふつうの文言。
	 */
	public function buttonText(): string {
		return $this->calledInText() . 'で見る';
	}

	/**
	 * 商品へのリンク (docs/domain.md §3.2)。
	 *
	 * @param string        $productId   商品 ID (形は検査済み)。
	 * @param string        $affiliateId この販売サイトのアフィリエイト ID。未設定なら空。
	 * @param ReleaseStatus $status      いまの状態。
	 */
	public function productLink( string $productId, string $affiliateId, ReleaseStatus $status ): Link {
		if ( ReleaseStatus::Upcoming === $status && $this->hasAnnouncePage() ) {
			return new Link( self::fill( $this->announcePage, $productId ), $this->calledInText() . 'で予告を見る', false );
		}
		$template = '' !== $affiliateId ? $this->affiliateLink : $this->productPage;

		return new Link( self::fill( $template, $productId, $affiliateId ), $this->buttonText(), '' !== $affiliateId );
	}

	/**
	 * サークルページへのリンク。
	 *
	 * @param string $circleId    サークル ID (形は検査済み)。
	 * @param string $affiliateId この販売サイトのアフィリエイト ID。未設定なら空。
	 */
	public function circleLink( string $circleId, string $affiliateId ): Link {
		$template = '' !== $affiliateId ? $this->affiliateCircleLink : $this->circlePage;

		return new Link( self::fill( $template, $circleId, $affiliateId ), $this->name, '' !== $affiliateId );
	}

	private static function fill( string $template, string $id, string $affiliateId = '' ): string {
		return strtr( $template, array( '{id}' => $id, '{aid}' => $affiliateId ) );
	}

	/**
	 * JS に渡す形。
	 *
	 * @return array<string, mixed>
	 */
	public function toArray(): array {
		return array(
			'name'               => $this->name,
			'calledInText'       => $this->calledInText(),
			'productId'          => $this->productId?->toArray(),
			'productPage'        => $this->productPage,
			'announcePage'       => $this->announcePage,
			'affiliateLink'      => $this->affiliateLink,
			'circleId'           => $this->circleId?->toArray(),
			'affiliateIdExample' => $this->affiliateIdExample,
		);
	}
}
