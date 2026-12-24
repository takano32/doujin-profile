/**
 * リンク集: サイト設定 doujin_profile_links の shops[] (販売ページ) と accounts[] (お知らせ・活動情報)、とアフィリエイト ID。
 * 保存は標準の wp/v2/settings (登録と検査は includes/data/settings.php)。
 */

import { useEntityProp } from '@wordpress/core-data';
import { Button, Card, CardBody, CardHeader, Spinner, TextControl } from '@wordpress/components';

import { data, StatusNotice } from './util';
import { cleanLinks, findBadLink } from './lib/links';
import { LinkList } from './link-list';
import { useSiteSave } from './site';

const LISTS = [
	{ key: 'shops', title: '販売ページ', help: 'FANZA・DLsite・BOOTH など、サークルのページへのリンク。' },
	{ key: 'accounts', title: 'お知らせ・活動情報', help: 'X・pixiv・Bluesky など、ふだん活動している所へのリンク。' },
];

/**
 * アフィリエイト ID (設定 doujin_profile_affiliate_ids)。サイトに 1 度だけ入れ、全作品の販売先のリンクに共通で使う。
 *
 * @param {Object}  props
 * @param {boolean} props.disabled 保存中など。
 */
function AffiliateIds( { disabled } ) {
	const [ ids, setIds ] = useEntityProp( 'root', 'site', 'doujin_profile_affiliate_ids' );
	const value = ids && typeof ids === 'object' ? ids : {};
	return (
		<section className="doujin-profile-section">
			<h3>アフィリエイト ID</h3>
			<p className="description">作品の販売先のリンクを作るときに、すべての作品で共通に使います。変えると、すべての作品のリンクが変わります。空なら、アフィリエイトなしのリンクになります。</p>
			{ Object.keys( data.shops || {} ).map( ( service ) => (
				<TextControl
					key={ service }
					__nextHasNoMarginBottom
					__next40pxDefaultSize
					label={ data.services[ service ] }
					maxLength={ 60 }
					value={ value[ service ] || '' }
					onChange={ ( id ) => setIds( { ...value, [ service ]: id.trim() } ) }
					disabled={ disabled }
				/>
			) ) }
		</section>
	);
}

export function LinksCard() {
	const [ links, setLinks ] = useEntityProp( 'root', 'site', 'doujin_profile_links' );
	const value = links && typeof links === 'object' ? links : {};

	const [ affiliateIds ] = useEntityProp( 'root', 'site', 'doujin_profile_affiliate_ids' );

	const beforeSave = () => {
		const badId = Object.values( affiliateIds || {} ).find( ( id ) => ! /^[A-Za-z0-9_-]{0,60}$/.test( id ) );
		if ( badId !== undefined ) {
			return `アフィリエイト ID に使えない文字があります (${ badId })。`;
		}
		for ( const list of LISTS ) {
			const problem = findBadLink( value[ list.key ], `「${ list.title }」` );
			if ( problem ) {
				return problem;
			}
		}
		// URL が空の行 (足しただけの行) は落として保存する。
		setLinks( {
			shops: cleanLinks( value.shops ),
			accounts: cleanLinks( value.accounts ),
		} );
		return null;
	};
	const { isLoaded, hasEdits, isSaving, save, notice, clearNotice } = useSiteSave( beforeSave );

	return (
		<Card>
			<CardHeader>
				<h2 className="doujin-profile-card-title">リンク集</h2>
			</CardHeader>
			<CardBody>
				{ ! isLoaded && <Spinner /> }
				{ isLoaded && (
					<>
						<StatusNotice notice={ notice } onRemove={ clearNotice } />
						{ LISTS.map( ( list ) => (
							<section key={ list.key } className="doujin-profile-section">
								<h3>{ list.title }</h3>
								<p className="description">{ list.help }</p>
								<LinkList
									links={ value[ list.key ] || [] }
									onChange={ ( next ) => setLinks( { shops: [], accounts: [], ...value, [ list.key ]: next } ) }
									addLabel="リンクを足す"
									disabled={ isSaving }
								/>
							</section>
						) ) }
						<AffiliateIds disabled={ isSaving } />
						<div className="doujin-profile-actions">
							<Button
								variant="primary"
								__next40pxDefaultSize
								onClick={ save }
								disabled={ ! hasEdits || isSaving }
								isBusy={ isSaving }
							>
								保存
							</Button>
						</div>
					</>
				) }
			</CardBody>
		</Card>
	);
}
