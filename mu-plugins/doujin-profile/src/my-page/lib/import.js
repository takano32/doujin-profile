/**
 * 販売サイトからの取り込み (includes/import/rest.php) の道筋と知らせの文。読んだ情報の受け方は shop-list.js の productEdits()。
 */

/**
 * 独自 REST の道筋 (%d に作品の投稿 ID を入れる)。
 *
 * @param {string} template PHP 側が渡す道筋 (例 /doujin-profile/v1/works/%d/cover)。
 * @param {number} workId   作品の投稿 ID。
 * @return {string}
 */
export function importPath( template, workId ) {
	return template.replace( '%d', String( workId ) );
}

/**
 * サンプルの一覧 (GET の応答) のうち、取り込み済みの添付 ID。
 *
 * @param {Array} pages [ { index, attachment_id } ]。
 * @return {number[]}
 */
export function importedIds( pages ) {
	return pages.filter( ( page ) => page.attachment_id > 0 ).map( ( page ) => page.attachment_id );
}

/**
 * サンプルの取り込みが終わったあとの知らせ。
 *
 * @param {Object}  progress
 * @param {number}  progress.done  進んだ枚数。
 * @param {number}  progress.total 全体の枚数。
 * @param {boolean} progress.full  上限で止めたか。
 * @param {number}  progress.max   上限。
 * @return {{ status: string, text: string }|null} 枚数が 0 なら null (「見つからない」は先に出している)。
 */
export function samplesNotice( { done, total, full, max } ) {
	if ( ! total ) {
		return null;
	}
	const tail = '並びを確かめて「保存」を押してください。';
	if ( full ) {
		return { status: 'warning', text: `サンプル画像は ${ max } 枚までなので、${ done } / ${ total } 枚で止めました。${ tail }` };
	}
	if ( done < total ) {
		return { status: 'warning', text: `${ done } / ${ total } 枚で中止しました。取り込めた分は並びに入っています。${ tail }` };
	}
	return { status: 'success', text: `サンプル画像を ${ total } 枚取り込みました。${ tail }` };
}

/**
 * 商品 ID を入れて販売サイトを読んだあとの知らせ。
 *
 * @param {Object}  info    読んだ情報 (release_at・undecided)。
 * @param {boolean} applied 発売日時を欄に入れたか (持ち主が入れたものがあれば入れない)。
 * @param {string}  name    販売サイトの名前。
 * @return {string}
 */
export function readNotice( info, applied, name ) {
	if ( info.release_at ) {
		return applied ? `${ name } の発売日時を読みました。違っていたら直してください。` : `${ name } の発売日時も読めましたが、いま入っているものを残しています。`;
	}
	return info.undecided ? `${ name } では、発売日がまだ決まっていません。決まったら自動で入ります。` : `${ name } から発売日時を読めませんでした。手で入れてください。`;
}
