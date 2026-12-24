/**
 * 発売日時での切り替えの計算 (docs/shops-design.md §2.5)。DOM に触らないので vitest で試験できる。
 *
 * サーバは、発売前の販売先と発売日の表記に data-doujin-switch = { at (秒), date, link: { url, text, rel } } を入れておく。
 * 替えるのは発売前 → 発売後の一方向だけ。店の名前は見ない。
 */

// setTimeout は約 24.8 日を超えるとすぐ動いてしまうので、長い待ちは区切って掛け直す。
export const MAX_DELAY = 12 * 60 * 60 * 1000;

/**
 * 属性の JSON を読む。
 *
 * @param {string|undefined} value data-doujin-switch の値。
 * @return {Object|null} 読めなければ null。
 */
export function parseSwitch( value ) {
	try {
		const next = JSON.parse( value );
		return next && Number.isFinite( next.at ) ? next : null;
	} catch {
		return null;
	}
}

/**
 * もう替えてよいか (発売日時ちょうどを含む)。
 *
 * @param {Object|null} next parseSwitch() の結果。
 * @param {number}      now  今 (ミリ秒)。
 * @return {boolean}
 */
export function isDue( next, now ) {
	return !! next && next.at * 1000 <= now;
}

/**
 * 次に見直すまでの待ち (ミリ秒)。
 *
 * @param {Array}  list parseSwitch() の結果の一覧。
 * @param {number} now  今 (ミリ秒)。
 * @return {number|null} 待つものが無ければ null。
 */
export function nextDelay( list, now ) {
	const times = list.filter( ( next ) => next && ! isDue( next, now ) ).map( ( next ) => next.at * 1000 - now );
	return times.length ? Math.min( Math.min( ...times ), MAX_DELAY ) : null;
}
