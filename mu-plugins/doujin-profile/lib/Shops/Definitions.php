<?php
/**
 * 店の定義 (docs/shops-design.md §2.2)。商品 ID からリンクを作れる店の、ID の形とリンクのひな形。
 *
 * 店ごとの違いはここ (と、店の情報の読み方 lib/Import/) だけに置き、ほかのコードは店の名前で分岐しない。
 * ただのデータなので、マイページの JS (src/my-page/lib/shops.js) にも同じものを渡す。店を足すときは 1 件足す。
 *
 *   id_pattern  商品 ID の形 (正規表現。PHP と JS の両方で使える書き方で)
 *   id_case     そろえる向き (lower / upper)
 *   id_example  記入例
 *   id_in_url   その店の URL から商品 ID を取り出す形 (URL は 1 回デコードしてから当てる)
 *   page        作品のページ
 *   before      発売前のリンク。空なら発売後と同じ (発売の前後で変わらない店)
 *   after       発売後のリンク (アフィリエイト)。ID が未設定のときは page を使う
 *
 * ひな形は {id} = 商品 ID と {aid} = アフィリエイト ID を置き換えるだけ (エンコード済みで書く)。
 */

namespace DoujinProfile\Shops;

final class Definitions {

	/**
	 * 定義の一覧。キーがサービス種別 (lib/Data/Services.php のキー)。
	 *
	 * @return array<string, array<string, string>>
	 */
	public static function all(): array {
		return array(
			'fanza'  => array(
				'id_pattern' => '^d_[a-z0-9_]{1,40}$',
				'id_case'    => 'lower',
				'id_example' => 'd_801879',
				'id_in_url'  => '/cid=(d_[a-z0-9_]{1,40})',
				'page'       => 'https://www.dmm.co.jp/dc/doujin/-/detail/=/cid={id}/',
				'before'     => '',
				'after'      => 'https://al.fanza.co.jp/?lurl=https%3A%2F%2Fwww.dmm.co.jp%2Fdc%2Fdoujin%2F-%2Fdetail%2F%3D%2Fcid%3D{id}%2F&af_id={aid}&ch=toolbar&ch_id=link',
			),
			'dlsite' => array(
				'id_pattern' => '^[A-Z]{2}[0-9]{6,8}$',
				'id_case'    => 'upper',
				'id_example' => 'RJ01726121',
				'id_in_url'  => '/(?:product_id|id)/([A-Z]{2}[0-9]{6,8})[.]html',
				'page'       => 'https://www.dlsite.com/maniax/work/=/product_id/{id}.html',
				'before'     => 'https://www.dlsite.com/maniax/announce/=/product_id/{id}.html',
				'after'      => 'https://dlaf.jp/maniax/dlaf/=/t/m/link/work/aid/{aid}/id/{id}.html',
			),
		);
	}
}
