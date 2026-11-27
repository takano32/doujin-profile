<?php
/**
 * リンクのカードに出すアイコンの出どころ (T57.1)。
 *
 * 決め打ちの画像の URL は版の印が入っていて壊れるので、サービスのトップページ (種別ごとに決めた URL。
 * 「その他」と Misskey はリンク先のサイトのトップ) を読み、<link rel="apple-touch-icon"> / <link rel="icon"> から
 * 大きいものの順に候補を出す。最後は /favicon.ico。取って保存するのは糊 (includes/links/icons.php)。
 */

namespace DoujinProfile\Links;

final class IconSource {

	/** 種別ごとのトップページ (アイコンを探しに行く所)。ここに無い種別はリンク先のサイトのトップ。 */
	public const HOMEPAGES = array(
		'fanza'      => 'https://www.dmm.co.jp/dc/doujin/',
		'dlsite'     => 'https://www.dlsite.com/maniax/',
		'melonbooks' => 'https://www.melonbooks.co.jp/',
		'toranoana'  => 'https://ecs.toranoana.jp/',
		'booth'      => 'https://booth.pm/',
		'pixiv'      => 'https://www.pixiv.net/',
		'x'          => 'https://x.com/',
		'note'       => 'https://note.com/',
		'circlems'   => 'https://portal.circle.ms/',
		'bluesky'    => 'https://bsky.app/',
		'fantia'     => 'https://fantia.jp/',
		'fanbox'     => 'https://www.fanbox.cc/',
		'skeb'       => 'https://skeb.jp/',
		'youtube'    => 'https://www.youtube.com/',
	);

	/**
	 * アイコンを持つ単位の名前。決まったトップページのある種別は種別そのもの、ほかは「種別:ホスト名」
	 * (「その他」や Misskey はサイトごとにアイコンが違うため)。
	 *
	 * @param string $service 種別。
	 * @param string $url     リンクの URL。
	 * @return string 空ならアイコンを持てない (URL が読めない)。
	 */
	public static function key( string $service, string $url ): string {
		if ( isset( self::HOMEPAGES[ $service ] ) ) {
			return $service;
		}
		$host = self::host( $url );

		return '' === $host ? '' : $service . ':' . $host;
	}

	/**
	 * アイコンを探しに行くページ。
	 *
	 * @param string $service 種別。
	 * @param string $url     リンクの URL。
	 * @return string 空なら探せない。
	 */
	public static function homepage( string $service, string $url ): string {
		if ( isset( self::HOMEPAGES[ $service ] ) ) {
			return self::HOMEPAGES[ $service ];
		}
		$host = self::host( $url );

		return '' === $host ? '' : 'https://' . $host . '/';
	}

	/**
	 * ページの HTML からアイコンの候補を、よいものの順に出す。最後に /favicon.ico を足す。
	 *
	 * 順: apple-touch-icon (大きく、角の背景がある) → 大きさの書かれた icon の大きい順 → そのほかの icon → /favicon.ico。
	 * SVG は除く (WordPress のメディアに置けない)。https の URL だけ。
	 *
	 * @param string $html     ページの HTML (読めなければ空)。
	 * @param string $page_url そのページの URL (相対の道筋の起点)。
	 * @return string[]
	 */
	public static function candidates( string $html, string $page_url ): array {
		$scored = array();
		if ( preg_match_all( '/<link\b[^>]*>/i', $html, $tags ) ) {
			foreach ( $tags[0] as $order => $tag ) {
				$rel  = strtolower( self::attribute( $tag, 'rel' ) );
				$href = self::attribute( $tag, 'href' );
				if ( '' === $href || ! preg_match( '/(^|\s)(icon|shortcut icon|apple-touch-icon|apple-touch-icon-precomposed)(\s|$)/', $rel ) ) {
					continue;
				}
				$type = strtolower( self::attribute( $tag, 'type' ) );
				$url  = self::resolve( $href, $page_url );
				if ( '' === $url || 'image/svg+xml' === $type || preg_match( '/\.svg(\?|$)/i', $url ) ) {
					continue;
				}
				$size = self::size( self::attribute( $tag, 'sizes' ) );
				if ( str_contains( $rel, 'apple-touch-icon' ) ) {
					$score = 100000 + ( $size ? $size : 180 );
				} elseif ( preg_match( '/\.ico(\?|$)/i', $url ) || str_contains( $type, 'icon' ) ) {
					$score = 1;
				} else {
					$score = 10 + ( $size ? $size : 32 );
				}
				// 同じ点なら先に書かれたもの。
				$scored[] = array( $score, -$order, $url );
			}
		}
		usort(
			$scored,
			static function ( $a, $b ) {
				return array( $b[0], $b[1] ) <=> array( $a[0], $a[1] );
			}
		);

		$list = array_column( $scored, 2 );
		$host = self::host( $page_url );
		if ( '' !== $host ) {
			$list[] = 'https://' . $host . '/favicon.ico';
		}

		return array_values( array_unique( $list ) );
	}

	/**
	 * 頭文字 (アイコンが取れなかったときの丸に入れる)。
	 *
	 * @param string $label 表示名。
	 * @return string
	 */
	public static function initial( string $label ): string {
		$label = trim( $label );
		if ( '' === $label ) {
			return '?';
		}

		return mb_strtoupper( mb_substr( $label, 0, 1 ) );
	}

	/**
	 * href をページの URL に対して解く。https の URL にならなければ空。
	 *
	 * @param string $href     href の値 (HTML の実体参照のまま)。
	 * @param string $page_url 起点。
	 * @return string
	 */
	public static function resolve( string $href, string $page_url ): string {
		$href = trim( html_entity_decode( $href, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
		$host = self::host( $page_url );
		if ( '' === $href || str_starts_with( $href, 'data:' ) ) {
			return '';
		}
		if ( str_starts_with( $href, '//' ) ) {
			$href = 'https:' . $href;
		} elseif ( str_starts_with( $href, '/' ) ) {
			$href = '' === $host ? '' : 'https://' . $host . $href;
		} elseif ( ! preg_match( '#^[a-z][a-z0-9+.-]*:#i', $href ) ) {
			$path = (string) parse_url( $page_url, PHP_URL_PATH );
			$dir  = '' === $path ? '/' : substr( $path, 0, (int) strrpos( $path, '/' ) + 1 );
			$href = '' === $host ? '' : 'https://' . $host . $dir . $href;
		}

		return str_starts_with( $href, 'https://' ) && '' !== self::host( $href ) ? $href : '';
	}

	/**
	 * URL のホスト名 (https の URL でなければ空)。
	 *
	 * @param string $url URL。
	 * @return string
	 */
	private static function host( string $url ): string {
		if ( 'https' !== strtolower( (string) parse_url( $url, PHP_URL_SCHEME ) ) ) {
			return '';
		}

		return strtolower( (string) parse_url( $url, PHP_URL_HOST ) );
	}

	/**
	 * タグから属性の値を取る (無ければ空)。
	 *
	 * @param string $tag  タグ。
	 * @param string $name 属性名。
	 * @return string
	 */
	private static function attribute( string $tag, string $name ): string {
		if ( preg_match( '/\s' . preg_quote( $name, '/' ) . '\s*=\s*("([^"]*)"|\'([^\']*)\'|([^\s>]+))/i', $tag, $m ) ) {
			// 引用符の種類ごとに組が分かれていて、当たるのはどれか 1 つ。
			return ( $m[2] ?? '' ) . ( $m[3] ?? '' ) . ( $m[4] ?? '' );
		}

		return '';
	}

	/**
	 * sizes の値から大きさ (いちばん大きい辺)。書かれていない・any なら 0。
	 *
	 * @param string $sizes sizes の値 (例 "180x180"、"16x16 32x32")。
	 * @return int
	 */
	private static function size( string $sizes ): int {
		$max = 0;
		if ( preg_match_all( '/(\d+)x(\d+)/i', $sizes, $m, PREG_SET_ORDER ) ) {
			foreach ( $m as $pair ) {
				$max = max( $max, (int) $pair[1], (int) $pair[2] );
			}
		}

		return $max;
	}
}
