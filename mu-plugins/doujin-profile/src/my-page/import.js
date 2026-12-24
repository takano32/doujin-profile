/**
 * 販売サイトからの取り込み (docs/domain.md §3.4)。発売日時・題・作家と、パッケージ画像・サンプルのページ。どの販売サイトも同じ。
 *
 * 独自の REST (includes/import/rest.php) を呼ぶ唯一の所。パッケージ画像はサーバがメディアに保存してアイキャッチにする。
 * サンプルはまず枚数を聞き、1 枚ずつ取る (さくらの実行時間の上限に収めるため)。
 * どれも、投稿に書く分 (販売先・題・作家・サンプルのページの並び) は親が未保存の編集として受け、持ち主が「保存」で書く。
 * 応答の読み方と知らせの文は lib/import.js。
 */

import { useEffect, useRef, useState } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { addQueryArgs } from '@wordpress/url';
import { Button } from '@wordpress/components';

import { data, StatusNotice, useNotice } from './util';
import { errorText } from './lib/errors';
import { importPath, importedIds, samplesNotice } from './lib/import';

/**
 * 販売サイトの商品情報を読む (画像は取らない)。
 *
 * @param {number} workId    作品の投稿 ID。
 * @param {string} shop      販売サイト。
 * @param {string} productId 商品 ID。
 * @return {Promise<Object>} { shop, product_id, release_at, undecided, title, artists }。
 */
export function readProduct( workId, shop, productId ) {
	return apiFetch( { path: addQueryArgs( importPath( data.productPath, workId ), { shop, product_id: productId } ) } );
}

/**
 * パッケージ画像とサンプルの取り込みのボタン (販売先 1 件の中に置く)。
 *
 * @param {Object}   props
 * @param {number}   props.workId        作品の投稿 ID。
 * @param {string}   props.title         入力中のタイトル (販売サイトから題を取れないときの、添付の題名に使う)。
 * @param {string}   props.shop          販売サイト。
 * @param {string}   props.productId     商品 ID (形は検査済み)。
 * @param {string}   props.name          販売サイトの名前。
 * @param {Function} props.onProduct     読んだ情報 (パッケージ画像の取り込みの応答) を受け取る。
 * @param {Function} props.onSamplePages 取り込んだサンプルのページの添付 ID を受け取り、足したあとの並びを返す。
 * @param {boolean}  props.disabled      保存中など。
 */
export function ImportButtons( { workId, title, shop, productId, name, onProduct, onSamplePages, disabled } ) {
	const [ busy, setBusy ] = useState( '' ); // '' | 'cover' | 'samples'
	const [ progress, setProgress ] = useState( null ); // { done, total }
	const [ notice, setNotice, clearNotice ] = useNotice();
	const cancelled = useRef( false );
	const max = data.maxSamplePages || 80;
	const locked = disabled || !! busy;
	const common = { shop, product_id: productId, title: String( title || '' ).trim() };

	// 欄が消えたら (作品を閉じた・番号を変えた)、サンプルの続きを取らず、取っている途中の 1 枚も足さない。
	const gone = useRef( false );
	useEffect( () => () => ( gone.current = true ), [] );

	const importCover = async () => {
		setBusy( 'cover' );
		setNotice( null );
		try {
			const result = await apiFetch( {
				path: importPath( data.coverPath, workId ),
				method: 'POST',
				data: common,
			} );
			onProduct( result );
			setNotice( { status: 'success', text: 'パッケージ画像を取り込んで、この作品に付けました。ほかの欄も変わっていたら「保存」を押してください。' } );
		} catch ( error ) {
			setNotice( { status: 'error', text: errorText( error, '取り込めませんでした。しばらくしてからもう一度お試しください。' ) } );
		}
		setBusy( '' );
	};

	const importSamples = async () => {
		const path = importPath( data.samplePagesPath, workId );
		setBusy( 'samples' );
		setNotice( null );
		cancelled.current = false;
		let done = 0;
		let total = 0;
		try {
			const list = await apiFetch( { path: addQueryArgs( path, common ) } );
			const pages = Array.isArray( list.pages ) ? list.pages : [];
			total = pages.length;
			if ( ! total ) {
				setNotice( { status: 'warning', text: 'この作品のサンプル画像は見つかりませんでした。' } );
			}
			// 別の販売サイトから取り込んだページなどがあると、同じページが重なる。
			const imported = importedIds( pages );
			const others = onSamplePages( [] ).filter( ( id ) => ! imported.includes( id ) ).length;
			// eslint-disable-next-line no-alert
			if ( total && others > 0 && ! window.confirm( `サンプルには、もう ${ others } ページ入っています。続けて ${ total } ページを足しますか？\n(同じページが重なるときは、あとで外してください)` ) ) {
				total = 0;
				pages.length = 0;
			}
			// 取り込み済みの分はそのまま並びに足し、残りを 1 枚ずつ取る。
			let count = onSamplePages( importedIds( pages ) ).length;
			let full = false;
			for ( const page of pages ) {
				if ( cancelled.current || gone.current ) {
					break;
				}
				if ( ! page.attachment_id ) {
					if ( count >= max ) {
						full = true;
						break;
					}
					const result = await apiFetch( { path, method: 'POST', data: { ...common, index: page.index } } );
					if ( gone.current ) {
						break;
					}
					count = onSamplePages( [ result.attachment_id ] ).length;
				}
				done += 1;
				setProgress( { done, total } );
			}
			const summary = samplesNotice( { done, total, full, max } );
			if ( summary ) {
				setNotice( summary );
			}
		} catch ( error ) {
			const partial = done ? ` (${ done } / ${ total } 枚までは取り込めています)` : '';
			setNotice( { status: 'error', text: errorText( error, '取り込めませんでした。しばらくしてからもう一度お試しください。' ) + partial } );
		}
		setBusy( '' );
		setProgress( null );
	};

	return (
		<div className="doujin-profile-import">
			<StatusNotice notice={ notice } onRemove={ clearNotice } />
			<div className="doujin-profile-actions">
				<Button variant="secondary" __next40pxDefaultSize onClick={ importCover } disabled={ locked } isBusy={ busy === 'cover' }>
					{ name } からパッケージ画像を取り込む
				</Button>
				<Button variant="secondary" __next40pxDefaultSize onClick={ importSamples } disabled={ locked } isBusy={ busy === 'samples' }>
					{ name } からサンプルを取り込む
				</Button>
				{ busy === 'samples' && (
					<>
						<span className="description" role="status">
							{ progress ? `${ progress.done } / ${ progress.total } 枚…` : '枚数を調べています…' }
						</span>
						<Button variant="tertiary" __next40pxDefaultSize onClick={ () => ( cancelled.current = true ) }>
							中止
						</Button>
					</>
				) }
			</div>
		</div>
	);
}
