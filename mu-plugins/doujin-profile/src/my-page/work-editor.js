/**
 * 作品の編集 (spec §8.2)。
 *
 * 投稿の標準の項目 (title・excerpt・featured_media・status・artist) とメタ (doujin_*) を core-data で編集し、
 * 保存は標準の wp/v2/posts 1 回 (検査は includes/data/ の登録に任せる)。
 * 公開日時は保存時にサーバのルールで決まる (いちばん早い発売日時と今の早いほう)。
 * 販売先の決まりと、店から読んだ情報の受け方 (lib/shops.js)・サンプルの足し方 (lib/list.js) は純粋なロジック。
 */

import { useSelect, useDispatch, useRegistry } from '@wordpress/data';
import { store as coreStore } from '@wordpress/core-data';
import { addQueryArgs } from '@wordpress/url';
import {
	Button,
	Card,
	CardBody,
	CardHeader,
	ExternalLink,
	Spinner,
	TextControl,
	TextareaControl,
	ToggleControl,
} from '@wordpress/components';

import { data, StatusNotice, WORK_CARD_BLOCK, useNotice, useShopContext } from './util';
import { ensureArtist } from './artist-terms';
import { errorText } from './lib/errors';
import { appendUnique } from './lib/list';
import { cleanShops, productEdits, shopsProblem, upcomingShops } from './lib/shops';
import { workStatus } from './lib/status';
import { ArtistField } from './artists';
import { CoverField } from './cover';
import { SamplesField } from './samples';
import { ShopsField } from './shops';

/**
 * @param {Object}   props
 * @param {number}   props.id     作品の投稿 ID。
 * @param {Function} props.onBack 一覧へ戻る。
 */
export function WorkEditor( { id, onBack } ) {
	const registry = useRegistry();
	const { work, saved, hasResolved, hasEdits, isSaving, isDeleting } = useSelect(
		( select ) => {
			const store = select( coreStore );
			return {
				work: store.getEditedEntityRecord( 'postType', 'post', id ),
				saved: store.getEntityRecord( 'postType', 'post', id ),
				hasResolved: store.hasFinishedResolution( 'getEntityRecord', [ 'postType', 'post', id ] ),
				hasEdits: store.hasEditsForEntityRecord( 'postType', 'post', id ),
				isSaving: store.isSavingEntityRecord( 'postType', 'post', id ),
				isDeleting: store.isDeletingEntityRecord( 'postType', 'post', id ),
			};
		},
		[ id ]
	);
	const { editEntityRecord, saveEditedEntityRecord, deleteEntityRecord } = useDispatch( coreStore );
	const [ notice, setNotice, clearNotice ] = useNotice();
	const ctx = useShopContext();

	if ( hasResolved && ! saved ) {
		return (
			<Card>
				<CardBody>
					<p>この作品は見つかりませんでした (消されたか、開く権限がありません)。</p>
					<Button variant="secondary" __next40pxDefaultSize onClick={ onBack }>
						作品の一覧へ戻る
					</Button>
				</CardBody>
			</Card>
		);
	}
	if ( ! hasResolved || ! work ) {
		return (
			<Card>
				<CardBody>
					<Spinner />
				</CardBody>
			</Card>
		);
	}

	const meta = work.meta || {};
	const locked = isSaving || isDeleting;
	const edit = ( patch ) => editEntityRecord( 'postType', 'post', id, patch );
	const setMeta = ( key, value ) => edit( { meta: { [ key ]: value } } ); // meta は部分的に書いてもマージされる。
	const isPublic = 'publish' === work.status;
	const status = workStatus( work, upcomingShops( meta.doujin_shops, ctx, Date.now() / 1000 ) );

	const save = async () => {
		setNotice( null );
		const problem = shopsProblem( meta.doujin_shops, ctx );
		if ( problem ) {
			setNotice( { status: 'error', text: problem } );
			return;
		}
		const edits = { meta: { doujin_shops: cleanShops( meta.doujin_shops, ctx ) } };
		if ( ! String( work.content || '' ).trim() ) {
			edits.content = WORK_CARD_BLOCK; // 本文が空なら作品カードを 1 つ置く (spec §6.2)。
		}
		edit( edits );
		const result = await saveEditedEntityRecord( 'postType', 'post', id );
		if ( result ) {
			setNotice( { status: 'success', text: isPublic ? '保存しました。公開ページに反映されています。' : '下書きとして保存しました。' } );
		} else {
			const error = registry.select( coreStore ).getLastEntitySaveError( 'postType', 'post', id );
			setNotice( { status: 'error', text: errorText( error, '保存できませんでした。もう一度お試しください。' ) } );
		}
	};

	const remove = async () => {
		// eslint-disable-next-line no-alert
		if ( ! window.confirm( 'この作品を削除しますか？\n(投稿のゴミ箱へ移します。画像はメディアに残ります)' ) ) {
			return;
		}
		setNotice( null );
		const done = await deleteEntityRecord( 'postType', 'post', id );
		if ( done ) {
			onBack();
		} else {
			const error = registry.select( coreStore ).getLastEntityDeleteError( 'postType', 'post', id );
			setNotice( { status: 'error', text: errorText( error, '削除できませんでした。' ) } );
		}
	};

	const current = () => registry.select( coreStore ).getEditedEntityRecord( 'postType', 'post', id );

	// 店から読んだ情報 (shops.js・import.js)。待つあいだに入れた内容を消さないよう、閉じ込めた work ではなくストアの今の値に足す。
	// アイキャッチはサーバが設定済み。販売先・題・作家は空いている欄だけを編集として受け、「保存」で書く。
	const onProduct = async ( info ) => {
		edit( productEdits( current(), info, ctx ) );
		if ( ! ( current().artist || [] ).length && info.artists && info.artists.length ) {
			try {
				const artist = await Promise.all( info.artists.map( ensureArtist ) );
				if ( ! ( current().artist || [] ).length ) {
					edit( { artist } );
				}
			} catch ( error ) {
				setNotice( { status: 'warning', text: `作家「${ info.artists.join( '・' ) }」を登録できませんでした。手で入れてください。` } );
			}
		}
	};

	// サンプルの取り込み (import.js)。1 枚ずつ続けて届くので、閉じ込めた meta ではなくストアの今の並びに足す。
	// まだ入っていない ID だけを末尾に足し、足したあとの枚数を返す (上限の判定は呼ぶ側)。
	const appendSamples = ( newIds ) => {
		const now = current();
		const list = now && now.meta && Array.isArray( now.meta.doujin_sample_ids ) ? now.meta.doujin_sample_ids : [];
		const { list: next } = appendUnique( list, newIds, data.maxSamples || 80 );
		if ( next.length !== list.length ) {
			setMeta( 'doujin_sample_ids', next );
		}
		return next.length;
	};

	const viewUrl = saved && saved.link ? ( isPublic ? saved.link : addQueryArgs( saved.link, { preview: true } ) ) : '';

	return (
		<Card>
			<CardHeader>
				<Button variant="tertiary" __next40pxDefaultSize icon="arrow-left-alt2" onClick={ onBack } disabled={ locked }>
					作品の一覧
				</Button>
				<span className={ `doujin-profile-status doujin-profile-status-${ status.key }` }>{ status.label }</span>
			</CardHeader>
			<CardBody>
				<StatusNotice notice={ notice } onRemove={ clearNotice } />
				<ShopsField
					entries={ meta.doujin_shops }
					ctx={ ctx }
					workId={ id }
					title={ work.title }
					onChange={ ( shops ) => setMeta( 'doujin_shops', shops ) }
					onProduct={ onProduct }
					onSamples={ appendSamples }
					disabled={ locked }
				/>
				<TextControl
					__nextHasNoMarginBottom
					__next40pxDefaultSize
					label="タイトル"
					value={ work.title || '' }
					onChange={ ( title ) => edit( { title } ) }
					disabled={ locked }
				/>
				<ArtistField value={ work.artist } onChange={ ( artist ) => edit( { artist } ) } disabled={ locked } />
				<TextareaControl
					__nextHasNoMarginBottom
					label="あらすじ"
					help="作品ページに出ます。検索結果や SNS の説明文にも使われます。"
					value={ work.excerpt || '' }
					onChange={ ( excerpt ) => edit( { excerpt } ) }
					rows={ 5 }
					disabled={ locked }
				/>
				<CoverField
					workId={ id }
					value={ work.featured_media || 0 }
					onChange={ ( featured_media ) => edit( { featured_media } ) }
					disabled={ locked }
				/>
				<TextControl
					__nextHasNoMarginBottom
					__next40pxDefaultSize
					label="発売日の表記"
					help="空なら、販売先の発売日時から自動で作ります。「2026年5月下旬」のような書き方にしたいときだけ。"
					maxLength={ 200 }
					value={ meta.doujin_release_label || '' }
					onChange={ ( value ) => setMeta( 'doujin_release_label', value ) }
					disabled={ locked }
				/>
				<SamplesField
					workId={ id }
					ids={ meta.doujin_sample_ids || [] }
					onChange={ ( ids ) => setMeta( 'doujin_sample_ids', ids ) }
					disabled={ locked }
				/>
				<ToggleControl
					__nextHasNoMarginBottom
					label="公開する"
					help={ isPublic ? 'オフにして保存すると下書きに戻ります (自分だけが見られます)。' : 'オンにして保存すると、サイトに出ます。' }
					checked={ isPublic }
					onChange={ ( checked ) => edit( { status: checked ? 'publish' : 'draft' } ) }
					disabled={ locked }
				/>
				<div className="doujin-profile-actions doujin-profile-editor-actions">
					<Button variant="primary" __next40pxDefaultSize onClick={ save } disabled={ ! hasEdits || locked } isBusy={ isSaving }>
						保存
					</Button>
					{ viewUrl && <ExternalLink href={ viewUrl }>{ isPublic ? 'この作品を見る' : 'この作品を見る (下書き)' }</ExternalLink> }
					<Button variant="tertiary" __next40pxDefaultSize isDestructive onClick={ remove } disabled={ locked } isBusy={ isDeleting } className="doujin-profile-delete">
						削除
					</Button>
				</div>
			</CardBody>
		</Card>
	);
}
