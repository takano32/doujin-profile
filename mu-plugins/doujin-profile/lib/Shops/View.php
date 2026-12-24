<?php
/**
 * 作品の販売先を、公開側で描く形にする (docs/shops-design.md §2.5・§2.8)。
 *
 * 発売前の販売先には、いつ (at)・何に (リンク・文言・rel・日付) 替わるかを一緒に持たせ、表示側の JS が時刻で替える。
 * 日付は、すべての店が同じ日なら上に 1 つ (release)、違えば店ごと。手書きの表記があればそれだけを上に出す。
 */

namespace DoujinProfile\Shops;

use DateTimeZone;
use DoujinProfile\Blocks\LinkLabel;
use DoujinProfile\Data\ReleaseLabel;

final class View {

	/**
	 * @param array[]               $entries       正規化済みの販売先。
	 * @param array<string, string> $affiliate_ids 店 → アフィリエイト ID。
	 * @param string                $label         手書きの発売日の表記 (無ければ空)。
	 * @param int                   $now           今 (UNIX 時刻)。
	 * @param DateTimeZone          $timezone      サイトのタイムゾーン。
	 * @param callable              $format_date   UNIX 時刻を「Y年n月j日」の形にする (fn( int ): string)。
	 * @return array{release: array|null, shops: array[]}
	 *         release: { text, later: { at, date } | null }。
	 *         shops の 1 件: { service, name, upcoming, date, link: { url, text, rel } | null, later: { at, date, link } | null }。
	 */
	public static function build( array $entries, array $affiliate_ids, string $label, int $now, DateTimeZone $timezone, callable $format_date ): array {
		$entries = array_values( $entries );
		$states  = Release::states( $entries, $now, $timezone );
		$dates   = array_map( static fn( $state ) => null === $state['at'] ? '' : (string) $format_date( $state['at'] ), $states );
		$release = null;

		if ( '' !== $label ) {
			$release = array(
				'text'  => $label,
				'later' => null,
			);
		} elseif ( $dates && '' !== $dates[0] && 1 === count( array_unique( $dates ) ) ) {
			$at      = min( array_column( $states, 'at' ) );
			$release = array(
				'text'  => ReleaseLabel::auto( $dates[0], $at > $now ),
				'later' => $at > $now ? array(
					'at'   => $at,
					'date' => ReleaseLabel::auto( $dates[0], false ),
				) : null,
			);
		}

		$shops = array();
		foreach ( $entries as $i => $entry ) {
			$shop  = Shop::of( $entry['service'] );
			$links = $shop->links( $entry, $affiliate_ids[ $entry['service'] ] ?? '' );
			$state = $states[ $i ];
			$date  = static fn( bool $upcoming ) => $release || '' === $dates[ $i ] ? '' : ReleaseLabel::auto( $dates[ $i ], $upcoming );

			$shops[] = array(
				'service'  => $entry['service'],
				'name'     => $shop->name,
				'upcoming' => $state['upcoming'],
				'date'     => $date( $state['upcoming'] ),
				'link'     => $links ? self::link( $links[ $state['upcoming'] ? 'before' : 'after' ] ) : null,
				'later'    => $state['upcoming'] && null !== $state['at'] ? array(
					'at'   => $state['at'],
					'date' => $date( false ),
					'link' => $links ? self::link( $links['after'] ) : null,
				) : null,
			);
		}

		return array(
			'release' => $release,
			'shops'   => $shops,
		);
	}

	/**
	 * リンクを描く形にする。
	 *
	 * @param array{url: string, text: string, sponsored: bool} $link Shop::links() の片方。
	 * @return array{url: string, text: string, rel: string}
	 */
	private static function link( array $link ): array {
		return array(
			'url'  => $link['url'],
			'text' => $link['text'],
			'rel'  => LinkLabel::rel( $link['sponsored'] ),
		);
	}
}
