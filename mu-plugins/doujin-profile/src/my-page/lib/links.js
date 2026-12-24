/**
 * サイトのリンク集 (shops / accounts) の決まり。作品の販売先は lib/shops.js。
 * 1 件はサービス種別・URL (https: のみ)・表示名・アフィリエイトの有無 (PHP 側の登録は includes/data/settings.php)。
 */

export const EMPTY_LINK = { service: 'other', url: '', label: '', sponsored: false };

/**
 * 保存の前に、URL が空の行を落とす (足しただけの行)。
 *
 * @param {Array} links リンク。
 * @return {Array}
 */
export function cleanLinks( links ) {
	return ( links || [] ).filter( ( link ) => link && String( link.url || '' ).trim() !== '' );
}

/**
 * 保存できない行があれば、その説明を返す (REST のスキーマが https: 以外を弾くため、先に知らせる)。
 *
 * @param {Array}  links リンク。
 * @param {string} where どの一覧か (文に入れる)。
 * @return {string|null}
 */
export function findBadLink( links, where ) {
	const bad = cleanLinks( links ).find( ( link ) => ! /^https:\/\/\S+$/.test( String( link.url ).trim() ) );
	if ( ! bad ) {
		return null;
	}
	return `${ where }の URL は https:// から始まるように入れてください (${ bad.url })。`;
}
