/**
 * URL の検査。サーバ (PHP の lib/Parts/Text.php の httpsUrl()) と同じ決まり。ゆるいと、サーバが黙って落とす URL を「保存しました」にしてしまう。
 */

const MAX_BYTES = 2000;

/**
 * 保存できる https の URL か。
 *
 * @param {*} value 入力値。
 * @return {boolean}
 */
export function isHttpsUrl( value ) {
	const url = String( value || '' ).trim();
	return new TextEncoder().encode( url ).length <= MAX_BYTES && /^https:\/\/[^\s/?#"'<>\\]+[^\s"'<>\\]*$/.test( url );
}

/**
 * 保存できない URL の説明。
 *
 * @param {string} where どの欄か (「BOOTH」など)。
 * @param {string} url   入力。
 * @return {string}
 */
export function urlProblem( where, url ) {
	return `${ where }の URL を確かめてください (${ url })。https:// から始まり、空白や引用符などの入らないものを入れます。`;
}
