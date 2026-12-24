# docs — 文書の地図

doujin-profile は `https://profile.xwp.jp/<slug>/` にユーザごとの同人サークル紹介サイトを出す WordPress mu-plugin。
いまは仕様をまとめている段階。コードは配備スクリプトなど(`scripts/`)だけ。守りは配布物のプラグイン(spec §10.3)。

**このリポジトリは公開**。パスワード・ログイン URL の変更値・メールアドレス・サポートとのやり取りの原文・DB ダンプは入れない。

| 文書 | 役割 | 書き方 |
|---|---|---|
| [`../TASKS.md`](../TASKS.md) | **仕事と未決の台帳**(T 番号) | 状態を `[ ]` `[~]` `[?]` `[x]` `[-]` で。完了した親タスクは `tasks/` へ移し、1 行の索引を残す |
| [`tasks/`](tasks/) | **完了・取り下げた親タスク**(子・孫ごと、1 親 1 ファイル `Txx.md`) | 台帳から移したときのまま。索引は `TASKS.md` の末尾 |
| [`spec.md`](spec.md) | 仕様の**現在形**。何を・どう作るか、要決定事項 | 裁定が出たら本文を更新し、末尾の改訂履歴に残す |
| [`specs/`](specs/) | **受け取った仕様の原文**(版ごと。`v0.1.0.md` は 2026-10-24 に `ftsf` から届いた追加機能 5 件、`v0.2.0.md` は「更新のお願い(第2案)」、`v0.2.1.md` は GA4 の再導入) | 原文のまま置き、書き換えない。**衝突するところは新しい版が優先**(ユーザ裁定 2026-12-25)。どう作るかは `spec.md` へ |
| [`design-log.md`](design-log.md) | 設計の**過程**。いつ何を調べ、何を比べ、誰が何を決めたか | 追記のみ・時系列。裁定は「ユーザ裁定 YYYY-MM-DD」 |
| [`original-image-storage.md`](original-image-storage.md) | 元の大きい画像の置き場所の調査(T51) | 調査日 2026-10-24 |
| [`owner-editor-design.md`](owner-editor-design.md) | かんたん編集画面の設計案と決めごと(T36。提案) | 裁定が出たら spec へ |
| [`domain.md`](domain.md) | **ドメインの定義**: 言葉・関係・決まり。誰の事実か、いくつあるか、無いときどうなるか | 言葉はここが正。コードの名前と仕様書を合わせる |
| [`shops-design.md`](shops-design.md) | **販売先の設計**(T58)。なぜ DLsite が付け足しになったかの分析と、直した形・移し替え・戻し方 | 実装したら spec へ要点を移す |
| [`environment.md`](environment.md) | 導入先で**実測した事実**と作業ガード | 確かめたことだけ。調査日と方法を明記 |
| [`xserver-inquiry.md`](xserver-inquiry.md) | ホスト(Xserver)への**問い合わせ文案**と、回答ごとの次の動き | 送るのはサイト所有者。回答の原文は公開リポジトリに載せず、design-log には日付と要旨だけ |
| [`multisite-trial.md`](multisite-trial.md) | 旧ホストでの Multisite 化の検証(T47)の**手順・結果・戻し方** | 変更の前に手順と戻し方を書き、実施後に結果を足す |
| [`caddy-front-trial.md`](caddy-front-trial.md) | 前段 Caddy + サブドメイン型 Multisite(`*.dp.no32.tk`)の仮運用の**手順・結果・戻し方** | 変更の前に手順と戻し方を書き、実施後に結果を足す |
| [`hosting-research.md`](hosting-research.md) | **移転先ホスティングの調査**(成人向けコンテンツを許容する WordPress 環境) | 各社の公式ページの原文と出典。調査日を明記。規約は変わるので契約前に再確認 |

読む順番: いまの仕事は `TASKS.md`。はじめてなら `spec.md` の §0(要約)→ `design-log.md`(なぜそうなったか)。本番を触る前に `environment.md` の §10。
