/**
 * Google アナリティクスの測定 ID (設定 doujin_profile_ga4_id) の決まり。サーバの検査は lib/Head/GoogleAnalytics.php。
 */

/**
 * 入力を整える (前後の空白を除き、大文字に)。
 *
 * @param {*} value 入力値。
 * @return {string}
 */
export function cleanGa4Id( value ) {
	return String( value || '' ).trim().toUpperCase();
}

/**
 * 保存の前の検査。
 *
 * @param {*} value 入力値。
 * @return {string|null} 問題があればその文。空は「計測しない」なのでよい。
 */
export function ga4Problem( value ) {
	const id = cleanGa4Id( value );
	return ! id || /^G-[A-Z0-9]{4,20}$/.test( id ) ? null : 'Google アナリティクスの測定 ID は G- で始まる番号です (例 G-XXXXXXXXXX)。';
}
