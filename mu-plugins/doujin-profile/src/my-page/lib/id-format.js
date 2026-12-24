/**
 * 販売サイトが付ける番号 (商品 ID・サークル ID)。形は販売サイトの定義が持つ (PHP の lib/Parts/IdFormat.php と同じ)。
 */

/**
 * 番号を整える。
 *
 * @param {Object} format { pattern, upper, example, inUrl }。
 * @param {*}      value  入力値。
 * @return {string} 形が違えば空。
 */
export function normalizeId( format, value ) {
	const text = String( value || '' ).trim();
	const id = format.upper ? text.toUpperCase() : text.toLowerCase();
	return new RegExp( format.pattern ).test( id ) ? id : '';
}

/**
 * URL (アフィリエイトの URL も) から番号を取り出す。
 *
 * @param {Object} format 番号の形。
 * @param {string} url    URL。
 * @return {string} 無ければ空。
 */
export function idFromUrl( format, url ) {
	let text = String( url || '' );
	try {
		text = decodeURIComponent( text );
	} catch {
		// 壊れたエンコードは、そのまま探す。
	}
	const found = text.match( new RegExp( format.inUrl, 'i' ) );
	return found ? normalizeId( format, found[ 1 ] ) : '';
}

/**
 * 番号の欄に入った文字を読む。URL を貼っても番号になる。どちらでもなければ入れたまま (保存の前に知らせる)。
 *
 * @param {Object} format 番号の形。
 * @param {string} text   入力。
 * @return {string}
 */
export function readId( format, text ) {
	return normalizeId( format, text ) || idFromUrl( format, text ) || text;
}
