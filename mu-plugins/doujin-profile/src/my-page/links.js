/**
 * リンク集: 販売サイトのサークルページ (販売ページ)・ソーシャルアカウント (活動情報)・アフィリエイト ID。
 * 保存は標準の wp/v2/settings (登録は includes/data/circle.php)。
 */

import { useEntityProp } from '@wordpress/core-data';
import { Button, Card, CardBody, CardHeader, Spinner, TextControl } from '@wordpress/components';

import { data, StatusNotice } from './util';
import { CirclePagesField, SocialAccountsField } from './circle-links';
import { useSiteSave } from './site';

export function LinksCard() {
	const definitions = data.shopDefinitions || {};
	const [ circlePages, setCirclePages ] = useEntityProp( 'root', 'site', 'doujin_profile_circle_pages' );
	const [ socialAccounts, setSocialAccounts ] = useEntityProp( 'root', 'site', 'doujin_profile_social_accounts' );
	const [ affiliateIds, setAffiliateIds ] = useEntityProp( 'root', 'site', 'doujin_profile_affiliate_ids' );
	const ids = affiliateIds && typeof affiliateIds === 'object' ? affiliateIds : {};

	const { isLoaded, hasEdits, isSaving, save, notice, clearNotice } = useSiteSave();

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
						<section className="doujin-profile-section">
							<h3>販売ページ</h3>
							<p className="description">FANZA・DLsite・BOOTH などの中にある、サークルのページです。作品ごとの販売先は「作品」で入れます。</p>
							<CirclePagesField pages={ circlePages } onChange={ setCirclePages } disabled={ isSaving } />
						</section>
						<section className="doujin-profile-section">
							<h3>活動情報</h3>
							<p className="description">X・pixiv・Bluesky など、ふだん活動している所のアカウントです。</p>
							<SocialAccountsField accounts={ socialAccounts } onChange={ setSocialAccounts } disabled={ isSaving } />
						</section>
						<section className="doujin-profile-section">
							<h3>アフィリエイト ID</h3>
							<p className="description">販売ページと、すべての作品の販売先のリンクに使います。変えると、全部のリンクが変わります。空なら、アフィリエイトなしのリンクになります。</p>
							{ Object.keys( ids ).map( ( shop ) => (
								<TextControl
									key={ shop }
									__nextHasNoMarginBottom
									__next40pxDefaultSize
									label={ definitions[ shop ] ? definitions[ shop ].name : shop }
									help={ definitions[ shop ] && definitions[ shop ].affiliateIdExample ? `例: ${ definitions[ shop ].affiliateIdExample }` : undefined }
									maxLength={ 60 }
									value={ ids[ shop ] || '' }
									onChange={ ( id ) => setAffiliateIds( { ...ids, [ shop ]: id.trim() } ) }
									disabled={ isSaving }
								/>
							) ) }
						</section>
						<div className="doujin-profile-actions">
							<Button variant="primary" __next40pxDefaultSize onClick={ save } disabled={ ! hasEdits || isSaving } isBusy={ isSaving }>
								保存
							</Button>
						</div>
					</>
				) }
			</CardBody>
		</Card>
	);
}
