# 前段 Caddy + サブドメイン型 Multisite の仮運用 — 手順・結果・戻し方

`https://<名前>.dp.no32.tk/` でユーザごとのサイトを出す構成を、仮運用の環境で確かめる。
**変更の前に手順と戻し方を書き、実施後に結果を足す**(`multisite-trial.md` と同じ書き方)。

| 項目 | 値 |
|---|---|
| 根拠 | ユーザ裁定 2026-10-24:仮運用は米国の e2-micro の Caddy を前段にする。本番では国内に Caddy を立てる(Caddy と WordPress の同居が理想だが難しい見込み)。規約は判断材料にしない・当面は非公開 |
| 前段 | e2-micro(`ssh takano32@35.212.198.233`、Caddy 2.6.2。`environment.md` §C) |
| 裏側 | ターゲット `sakura`(`~/www/doujin-profile/`、WordPress 単一サイト・初期データだけ。`environment.md` §S) |
| DNS | `dp.no32.tk` と `*.dp.no32.tk` は e2-micro を向いている(追加は要らない) |
| 状態 | T27.2・B・C と `ask` は実施済み(2026-10-24、結果は §4)。ログインも確認済み(§4)(各段階の前に、サイト所有者の了承を得る) |

名前: サーバ上に置くファイル・環境変数・ヘッダには、なるべく `doujin-profile` を入れる(ユーザ指示 2026-10-24「あとで忘れるでしょ」)。

秘匿値の扱い: Caddy とさくらのあいだの共有の秘密(下の `DOUJIN_PROFILE_PROXY_SECRET`)は、サーバの上にだけ置く。リポジトリ・チャットには書かない。

---

## 0. 通り道

```
訪問者 ──https──> Caddy (e2-micro)                ──https──> さくらの nginx ──> Apache + PHP (WordPress)
  Host: ftsf.dp.no32.tk   on-demand TLS で証明書          Host: doujin-profile.no32.tk(さくらに登録済みの名前)
                          X-Doujin-Profile-Host: ftsf.dp.no32.tk     X-Doujin-Profile-Host / X-Doujin-Profile-Client-IP / X-Doujin-Profile-Secret を付ける
```

- さくらは登録していないホスト名に 403 を返すので(`environment.md` §C)、Caddy からは**登録済みの名前で、https で**つなぐ。
- WordPress には `wp-config.php` の数行で、秘密が一致したときだけ `X-Doujin-Profile-Host` を `HTTP_HOST` に、`X-Doujin-Profile-Client-IP` を `REMOTE_ADDR` に入れる。Multisite はその `HTTP_HOST` でサイトを見分ける(コア標準のサブドメイン型)。
- 仮運用では、経路が日本 → 米国 → 日本になるので遅い。本番では Caddy を国内に置く。

## 1. T27.2: さくらの nginx がヘッダを通すかの確認(変更は一時ファイル 1 つ)

```sh
# 確認用の PHP を置く(名前は推測されにくいものにする)
scripts/remote.sh 'cat > doujin-profile-header-probe-XXXX.php <<"EOF"
<?php
header( "Content-Type: text/plain" );
foreach ( $_SERVER as $k => $v ) {
	if ( strpos( $k, "HTTP_X_" ) === 0 || in_array( $k, [ "HTTP_HOST", "REMOTE_ADDR", "HTTPS", "SERVER_PORT" ], true ) ) {
		echo "$k=$v\n";
	}
}
EOF'
curl -sS https://doujin-profile.no32.tk/doujin-profile-header-probe-XXXX.php -H 'X-Doujin-Profile-Host: ftsf.dp.no32.tk' -H 'X-Doujin-Profile-Client-IP: 192.0.2.1'
scripts/remote.sh 'rm -f doujin-profile-header-probe-XXXX.php'    # 確認したらすぐ消す
```

見ること: `HTTP_X_DOUJIN_PROFILE_HOST` が届くか、`REMOTE_ADDR` が何になるか(さくらの nginx の IP か、送り元の IP か)、`HTTPS` が `on` か。
戻し方: ファイルを消すだけ。

## 2. T27.3: Caddy の設定(e2-micro)

```sh
sudo cp -p /etc/caddy/Caddyfile /etc/caddy/Caddyfile.bak-$(date +%Y%m%d-%H%M)
```

足すブロック(同居しているサービスのブロックには触れない。既存の `doujin-profile.no32.tk` のブロックは DNS が向いていないので残しても害は無いが、紛らわしいので消すかはその時に決める):

```caddyfile
dp.no32.tk, *.dp.no32.tk {
	tls {
		on_demand
	}
	reverse_proxy https://tsff.sakura.ne.jp {
		header_up Host doujin-profile.no32.tk
		header_up X-Doujin-Profile-Host {host}
		header_up X-Doujin-Profile-Client-IP {remote_host}
		header_up X-Doujin-Profile-Secret {env.DOUJIN_PROFILE_PROXY_SECRET}
		transport http {
			tls_server_name doujin-profile.no32.tk
		}
	}
}
```

- `DOUJIN_PROFILE_PROXY_SECRET` は `/etc/caddy/doujin-profile.env`(root の 600)に置き、systemd の上書き設定 `/etc/systemd/system/caddy.service.d/doujin-profile.conf` の `EnvironmentFile=` で読ませる。
- on-demand TLS は、仮運用では `ask` を付けずに始める(誰でも任意のサブドメインで証明書の発行を起こせてしまうので、Let's Encrypt のレート制限に当たりうる)。Multisite ができたら、存在するサイトだけ許可する `ask` を足す。
- 証明書は **on-demand TLS(サイトごと)** に決めた(ユーザ裁定 2026-10-24。サイト名が CT ログに載ることは構わない)。ワイルドカード証明書の案(CNAME 委任)は design-log に記録してあり、後から乗り換えられる。
- 反映は `caddy validate --config /etc/caddy/Caddyfile` が通ってから `sudo systemctl reload caddy`。

戻し方: 退避した Caddyfile を戻して `sudo systemctl reload caddy`。

## 3. T27.4: さくらの WordPress をサブドメイン型の Multisite に

1. 退避: `~/dumps/<日時>/` に DB・`wp-config.php`・`.htaccess`(700)。
2. `wp-config.php` の先頭近く(`ABSPATH` の定義より前)に、前段のヘッダを受け取る数行と `DOUJIN_PROFILE_PROXY_SECRET` を足す:

   ```php
   // 前段の Caddy が渡す本当のホスト名と訪問者の IP を使う。秘密が一致したときだけ信用する
   if ( isset( $_SERVER['HTTP_X_DOUJIN_PROFILE_SECRET'], $_SERVER['HTTP_X_DOUJIN_PROFILE_HOST'] )
   	&& hash_equals( DOUJIN_PROFILE_PROXY_SECRET, $_SERVER['HTTP_X_DOUJIN_PROFILE_SECRET'] )
   	&& preg_match( '/^([a-z0-9-]+\.)?dp\.no32\.tk$/', $_SERVER['HTTP_X_DOUJIN_PROFILE_HOST'] ) ) {
   	$_SERVER['HTTP_HOST'] = $_SERVER['HTTP_X_DOUJIN_PROFILE_HOST'];
   	if ( ! empty( $_SERVER['HTTP_X_DOUJIN_PROFILE_CLIENT_IP'] ) ) {
   		$_SERVER['REMOTE_ADDR'] = $_SERVER['HTTP_X_DOUJIN_PROFILE_CLIENT_IP'];
   	}
   }
   ```

3. `siteurl` / `home` を `https://dp.no32.tk` にする(`wp search-replace` ではなく `wp option update`。中身は初期データだけ)。
4. `wp core multisite-convert --subdomains`、`.htaccess` の WordPress ブロックをサブドメイン型のものに替える。
5. 試しのサイトを作る → `https://<試しの名前>.dp.no32.tk/` の表示・ログイン・画像のアップロード・ログアウトを確かめる → 試しのサイトを消す。

戻し方: 退避した DB・`wp-config.php`・`.htaccess` を戻す(`wp db import`)。

## 4. 結果

### T27.2(2026-10-24 12:43 JST、ユーザ了承「A いいよ」)

確認用の PHP(推測されにくい名前)を `~/www/doujin-profile/` に置き、3 通りに送って、すぐ消した(消したあとは 404)。

| 送り方 | `HTTP_X_DP_*` | `REMOTE_ADDR` | ほか |
|---|---|---|---|
| 手元から `https://doujin-profile.no32.tk/` へ直接 | 3 つとも届いた | 手元の IP | `HTTPS=on`、`HTTP_X_REAL_IP` と `HTTP_X_SAKURA_FORWARDED_FOR` も手元の IP |
| 手元から `tsff.sakura.ne.jp` へ、SNI と Host は `doujin-profile.no32.tk`(Caddy と同じつなぎ方) | 届いた | 手元の IP | 同上 |
| **e2-micro から**同じつなぎ方 | **届いた** | **e2-micro の IP**(`35.212.198.233`) | 同上 |

分かったこと:

- **独自のヘッダは PHP まで届く。** T27.4 の `wp-config.php` の受け取り方で成り立つ。
- `REMOTE_ADDR` は、さくらの nginx に直接つないだ相手の IP になる(さくらが置き換えている)。前段を通すと Caddy の IP になるので、訪問者の IP は `X-DP-Client-IP` で受け取る必要がある。
- **送った `X-Forwarded-For` は PHP に届かなかった**(さくらの nginx が消している)。標準的な `X-Forwarded-For` には頼れず、独自のヘッダで渡すのが正しい。
- 秘密に加えて「`REMOTE_ADDR` が Caddy の IP であること」も条件にできる(ただし本番で Caddy の IP が変わると直す場所が増えるので、秘密を主にする)。

### T27.3(2026-10-24 12:50 JST、ユーザ了承「B を進めて良い」)

e2-micro で行ったこと:

| 変更 | 内容 | 戻し方 |
|---|---|---|
| Caddyfile の退避 | `/etc/caddy/Caddyfile.bak-20261024-0350` | これを `/etc/caddy/Caddyfile` に戻す |
| 合言葉 | `/etc/caddy/dp-proxy.env`(**同日 `doujin-profile.env` に改名**。下の「名前をそろえた」)(root の 600。`DP_PROXY_SECRET=…`)。値は画面にも出していない | ファイルを消す |
| systemd の上書き | `/etc/systemd/system/caddy.service.d/dp-proxy.conf`(`EnvironmentFile=/etc/caddy/dp-proxy.env`) | ファイルを消して `sudo systemctl daemon-reload` |
| Caddyfile | 末尾に `dp.no32.tk, *.dp.no32.tk` のブロック(§2 のとおり)を足した。既存の 2 つのブロックはそのまま | 退避を戻す |
| 反映 | 環境変数を読ませるため reload ではなく `restart`(同居サービスは数秒止まった) | `sudo systemctl restart caddy` |

確かめたこと:

- `caddy validate` は通った(「整形されていない」の警告は以前から)。
- `https://dp.no32.tk/` は 200 で、`~/www/doujin-profile/` の WordPress(タイトル「同人プロフィール」)が返った。証明書は on-demand で Let's Encrypt から取れた(初回アクセスで約 4 秒)。
- 同居サービスの `e2-micro.no32.tk` は変更前と同じ応答(`/` は 404)。
- 予想どおりの警告: 「on-demand TLS is enabled, but no protections are in place」。T27.4 のあとで `ask` を足して解消する。
- WordPress はまだ単一サイトで `home` が `http://doujin-profile.no32.tk` なので、ページ内のリンクは `doujin-profile.no32.tk` を指す。T27.4 で直る。

### T27.4(2026-10-24 12:54〜13:00 JST、ユーザ了承「C を進めてよい」)

| 変更 | 内容 |
|---|---|
| 退避 | `~/dumps/pre-multisite-20261024-1254/`(700): `db.sql`(12 テーブル、`Dump completed` あり)・`wp-config.php`・`htaccess`。変換直後の `wp-config.php` も `wp-config.after-stage-c.php` として同じ場所に |
| `wp-config.php` | 「編集が必要なのはここまでです」の直前に、①前段のヘッダを受け取る数行と合言葉の定数、②Multisite の定数(`SUBDOMAIN_INSTALL` true、`DOMAIN_CURRENT_SITE` `dp.no32.tk`)。合言葉は e2-micro からパイプで運び、画面には出していない。区切りが日本語なので WP-CLI の自動追記は使わず(`--skip-config`)、手で足した |
| URL | `siteurl` / `home` を `https://dp.no32.tk` に |
| 変換 | `wp core multisite-convert --subdomains --title="同人プロフィール" --skip-config` |
| `.htaccess` | WordPress のブロックをサブドメイン型の標準のものに替えた(さくらの圧縮・キャッシュのブロックはそのまま) |

確かめたこと:

| 確認 | 結果 |
|---|---|
| `https://dp.no32.tk/` | 200。ページ内のリンクはすべて `https://dp.no32.tk` |
| 試しのサイト `dptest`(blog_id 2)を作って `https://dptest.dp.no32.tk/` | 200、タイトル「試しのサイト」、リンクは `https://dptest.dp.no32.tk`。初回は証明書の取得込みで 5.7 秒 |
| 存在しないサブドメイン | 302 → `https://dp.no32.tk/wp-signup.php?new=<名前>`(コア標準の動き。WordPress が本当のホスト名を受け取れている証拠) |
| `https://doujin-profile.no32.tk/` に直接 | 302 → `wp-signup.php?new=doujin-profile.no32.tk`(ネットワークに無い名前として扱われる) |
| 画像のアップロード(REST API、一時ユーザのアプリケーションパスワード) | **201**。`/wp-content/uploads/sites/2/2026/10/` に保存された。Authorization ヘッダも Caddy・さくらを通った |
| ログイン(`wp-login.php` に POST) | **403(さくらの nginx)**。下記 |

**ログインの 403**: e2-micro(米国)から直接 `wp-login.php`・`wp-admin/` を開いても 403、`readme.html` は 200。国内の手元からは通る。さくらの「国外 IP アドレスフィルタ」(海外からの WordPress の管理系 URL を拒む機能)と見られる。仮運用のあいだはコントロールパネルでこのフィルタを切るか、本番どおり国内の Caddy を通せば解ける。訪問者の IP の受け取り(`REMOTE_ADDR` の差し替え)は、ログインのセッション記録で確かめる予定だったので、これも未確認。

気づいたこと:

- **WP-CLI で作ったサイトの URL が `http://` で登録された**(CLI には https の文脈が無いため)。サイトの `home` / `siteurl` を https に直す必要がある。spec の `wp dp invite` では、作成直後に https にそろえる。
- 存在しないサブドメインでも on-demand で証明書が発行される(`ask` が無いため)。`ask` を足すのは残作業。
- 存在しない名前を登録ページへ送るのが嫌なら、`NOBLOGREDIRECT` で転送先を決められる(コア標準)。

片づけ: 一時ユーザ `dptmpuser` とアプリケーションパスワードを消し、試しのサイト `dptest` を消した(アップロードした画像もサイトと一緒に消える)。いまのネットワークは `https://dp.no32.tk/`(blog_id 1)だけ、ユーザは `takano32` だけ。

### 名前をそろえた(2026-10-24 13:00 JST、ユーザ指示)

| 前 | 後 |
|---|---|
| `/etc/caddy/dp-proxy.env`(`DP_PROXY_SECRET`) | `/etc/caddy/doujin-profile.env`(`DOUJIN_PROFILE_PROXY_SECRET`) |
| `/etc/systemd/system/caddy.service.d/dp-proxy.conf` | `…/caddy.service.d/doujin-profile.conf` |
| ヘッダ `X-DP-Host` / `X-DP-Client-IP` / `X-DP-Secret` | `X-Doujin-Profile-Host` / `X-Doujin-Profile-Client-IP` / `X-Doujin-Profile-Secret` |
| `wp-config.php` の定数 `DP_PROXY_SECRET` | `DOUJIN_PROFILE_PROXY_SECRET` |

Caddyfile の退避は `/etc/caddy/Caddyfile.bak-20261024-0357`(改名の直前)。改名のあとも、`dp.no32.tk` は 200、同居サービスは変わらず、存在しないサブドメインは登録ページへ(= ヘッダが届いている)。

### 戻し方(T27.3・C をまとめて)

1. さくら: `cd ~/www/doujin-profile && wp db import ~/dumps/pre-multisite-20261024-1254/db.sql`、`cp -p ~/dumps/pre-multisite-20261024-1254/wp-config.php wp-config.php`、`cp -p ~/dumps/pre-multisite-20261024-1254/htaccess .htaccess`
2. e2-micro: `sudo cp -p /etc/caddy/Caddyfile.bak-20261024-0350 /etc/caddy/Caddyfile`、`sudo rm -f /etc/caddy/doujin-profile.env /etc/systemd/system/caddy.service.d/doujin-profile.conf`、`sudo systemctl daemon-reload && sudo systemctl restart caddy`

### `ask` を足した(2026-10-24 13:05 JST、ユーザ了承「2. やっていい」)

Caddyfile の退避は `/etc/caddy/Caddyfile.bak-20261024-0400`。足したもの(既存のブロックはそのまま):

- 先頭の全体設定: `on_demand_tls { ask http://localhost:5381/doujin-profile-tls-ask }`
- 末尾に `http://localhost:5381`(127.0.0.1 だけで待ち受け)。`/doujin-profile-tls-ask?domain=<名前>` を受けると、`X-Doujin-Profile-Host: <名前>` を付けてさくらのトップページを取りに行き、**2xx なら 200、それ以外なら 404** を返す。サイトが無い名前は WordPress が登録ページへ 302 するので断られる。WordPress 側のコードは要らない。

| 確認 | 結果 |
|---|---|
| `ask` に `dp.no32.tk` | 200 |
| `ask` に存在しない名前 / `evil.example.com` / 空 | 404 |
| 外から存在しない名前の `https://` | TLS の時点で失敗(証明書が出ない) |
| サイト `dpask` を作って `https://dpask.dp.no32.tk/` | 200(証明書の取得込みで 4.9 秒)。確認後にサイトを消した |
| `dp.no32.tk` / 同居サービス | 変わらず |

戻し方: `sudo cp -p /etc/caddy/Caddyfile.bak-20261024-0400 /etc/caddy/Caddyfile && sudo systemctl reload caddy`。

### ログインの確認と、転送先の書き戻し(2026-10-24 13:14 JST)

サイト所有者が、さくらの国外 IP アドレスフィルタで e2-micro の IP アドレスを許可した(フィルタ自体は有効のまま)。e2-micro から `wp-login.php` が 403 → 302 に変わった。

| 確認 | 結果 |
|---|---|
| 一時ユーザ(購読者)で `https://dp.no32.tk/wp-login.php` に POST | 302 → `/wp-admin/profile.php`、そのページが 200 |
| セッションの記録の IP(`wp user session list`) | **訪問者の本当の IP**(Caddy の IP ではない)。`X-Doujin-Profile-Client-IP` の受け取りが働いている |
| `https://dp.no32.tk/wp-admin`(末尾スラッシュ無し) | 301 → `https://doujin-profile.no32.tk/wp-admin/` (**さくら側の名前に漏れていた**) |

転送先の漏れは、さくらの Apache がディレクトリの末尾スラッシュの転送を自分の名前で作るため。Caddy の `reverse_proxy` に次の 1 行を足した(退避は `/etc/caddy/Caddyfile.bak-20261024-0414`):

```caddyfile
		header_down Location https://doujin-profile.no32.tk https://{host}
```

足したあと: `/wp-admin` → `https://dp.no32.tk/wp-admin/`、`/wp-content` → `https://dp.no32.tk/wp-content/`。一時ユーザは削除した(ユーザは `takano32` だけ)。

注意: 前段を通る要求は、さくらからはすべて e2-micro の IP に見える。だから**前段経由では国外からのログインもフィルタを通る**。ログインの守りの本体は 2 段階認証(TASKS T19)。

## 5. 前段を a1-free に移した(2026-11-26)

サイト所有者が DNS の `dp.no32.tk` と `*.dp.no32.tk` を `a1-free.no32.tk` への CNAME にして、「a1-free:opt/caddy-docker に dp.no32.tk を向けました / 設定できますか」。**向けた時点では a1-free に設定が無く、`https://dp.no32.tk/` と各サイトは TLS で失敗していた**(そこから復旧までの数十分は止まっていた)。

| 変更 | 内容 | 戻し方 |
|---|---|---|
| 退避 | `~/opt/caddy-compose/Caddyfile.bak-doujin-profile-20261126-1606` | これを `Caddyfile` に**上書きで**戻して reload |
| 合言葉 | e2-micro の `/etc/caddy/doujin-profile.env` から値だけをパイプで運び、`~/opt/caddy-compose/config/doujin-profile-proxy-secret`(600)へ。画面には出していない | ファイルを消す |
| Caddyfile | 先頭に全体設定 `{ on_demand_tls { ask http://localhost:5381/doujin-profile-tls-ask } }`、末尾に §2・§4 と同じ `dp.no32.tk, *.dp.no32.tk`(`header_down Location` の書き戻しも)と `http://localhost:5381` のブロック。合言葉だけ `{env.…}` を `{file./config/doujin-profile-proxy-secret}` に替えた | 退避を戻す |
| 反映 | `caddy validate` → `caddy reload`(コンテナは作り直していない。同居サービスは止まっていない) | — |

確かめたこと:

| 確認 | 結果 |
|---|---|
| `https://dp.no32.tk/`・`https://ftsf.dp.no32.tk/` | 200(初回は証明書の取得込みで 10〜12 秒)。タイトルはそれぞれ「同人プロフィール」と f_tsf のもの(= 本当のホスト名が届いている) |
| 証明書 | Let's Encrypt(YE1)、on-demand で取れた |
| `ask` | `ftsf.dp.no32.tk`・`dp.no32.tk` は 200、無い名前は 404。無いサブドメインに https でつなぐと TLS で断られる |
| `wp-login.php` | 200(国内なので国外 IP フィルタに掛からない) |
| `/wp-admin` | 301 → `https://ftsf.dp.no32.tk/wp-admin/`(書き戻しが効いている)。その先は 302 でログインへ |
| 画像 | 200 `image/jpeg` |
| `wp dp doctor` | NG なし |
| 同居サービス | `a1-free.no32.tk` 200、`nilkani06`・`zerozari00` 401(変更前と同じ) |

残したもの・気づいたこと:

- e2-micro の Caddy の doujin-profile のブロックと合言葉はそのまま(DNS を戻せば切り戻せる)。片づけるかは T55.3。
- **DNS を CNAME にしたので `dp.no32.tk` の SPF の TXT(`v=spf1 a:www1191.sakura.ne.jp ~all`)が引けなくなった**(CNAME は同じ名前に他のレコードを持てない)。招待メールの差出人と Return-Path は `noreply@dp.no32.tk` で、DKIM もまだ無いので、Gmail に断られうる(2026-10-25 と同じ `550-5.7.26`)。直すには `dp.no32.tk` だけ CNAME をやめて A(161.33.196.121)と TXT にする(`*.dp.no32.tk` は CNAME のままでよい)。T55.2。
- 訪問者の IP の受け取り(`REMOTE_ADDR`)は、設定が e2-micro と同じなので働くはずだが、ログインのセッションの記録ではまだ確かめていない。T55.1。
- 2026-11-27: サイト所有者が `dp.no32.tk` を A `161.33.196.121` と TXT `v=spf1 a:www1191.sakura.ne.jp ~all` にした(`*.dp.no32.tk` は CNAME のまま)。手元・8.8.8.8・1.1.1.1 で引け、`dp.no32.tk`・`ftsf.dp.no32.tk` は 200。**a1-free の IP が変わったら `dp.no32.tk` の A も直す。**

## 6. 独自ドメイン `ftsf.me` を ftsf のサイトに割り当てる(T41・T8。2026-11-27)

サイト所有者「ftsf.me を ftsf.dp.no32.tk に向けるから ftsf.me が ftsf.dp.no32.tk の内容を表示するようにしたい」。spec §11 のとおり、コア標準の独自ドメイン(サイトのアドレスを書き換える)で行う。サイトのアドレスは 1 つなので、**切り替えたあとは `ftsf.me` が正のアドレスになり、`ftsf.dp.no32.tk` は `https://ftsf.me/` へ 301 で送る**(Caddy で)。`www.ftsf.me` も `ftsf.me` へ 301。

事前の調べ(2026-11-27): `ftsf.me` は A `219.94.129.231`(TTL 3600。DNS は dns.ne.jp)で今の f_tsf のサイトが出ている。`www.ftsf.me` は `ftsf.me` への CNAME。ftsf のサイトの DB で旧アドレスが出てくるのは、`home`・`siteurl` と `wp_blogs` の `domain`、それに投稿の `guid`(81 件。guid は書き換えないのが WordPress の流儀なので触らない)だけ。本文やメタには無い。

**メールに注意**: `ftsf.me` の MX は `10 ftsf.me.`(= `ftsf.me` の A、さくら)で、SPF は `v=spf1 a:www1191.sakura.ne.jp mx ~all`。**A だけを a1-free に変えると、`@ftsf.me` 宛てのメールが a1-free(MTA なし)へ行って受け取れなくなる**。A を変える前か同時に、MX を `10 www1191.sakura.ne.jp.` にする(SPF の `mx` もそれで www1191 を指し、送信の照合は変わらない)。

### 6.1 向ける前(いまの表示は変わらない)。2026-11-27 04:20 JST 実施

結果: 退避は `~/dumps/pre-doujin-profile-custom-domain-20261127/wp-config.php` と a1-free の `Caddyfile.bak-doujin-profile-20261127-0423`。どちらのあとも `dp.no32.tk`・`ftsf.dp.no32.tk` は 200、同居サービスは変わらず。`ask` は `ftsf.me` に 404(まだサイトが無い)なので、a1-free で `ftsf.me` を受けても証明書は出ない(TLS で断る)。


1. さくら: `wp-config.php` を `~/dumps/pre-doujin-profile-custom-domain-20261127/` に退避(700/600)。前段のヘッダの受け取りの正規表現を `dp.no32.tk` 系だけから、**ホスト名の形をしたもの全般**(`/^[a-z0-9-]+(\.[a-z0-9-]+)+$/`)に広げる。合言葉の一致が本当の守り(spec §11)。
   戻し方: 退避した `wp-config.php` を戻す。
2. a1-free: Caddyfile を退避し、末尾に `https://`(ほかのブロックに合わない名前すべて)を on-demand TLS で受けて、`dp.no32.tk` と同じくさくらへ中継するブロックを足す。証明書は `ask` が「ネットワークにサイトがある名前」にしか出さないので、ほかの名前で濫用されない。
   戻し方: 退避した Caddyfile を上書きで戻して reload。

### 6.2 切り替え(サイト所有者が `ftsf.me` の A を `161.33.196.121` にして、a1-free を向いたのを確かめてから)

1. さくら: DB を `~/dumps/pre-doujin-profile-custom-domain-20261127/db.sql` に退避。
2. サイトのアドレスを書き換える: `wp_blogs` の `domain` を `ftsf.me` に、サイト 4 の `home`・`siteurl` を `https://ftsf.me` に(`wp search-replace 'ftsf.dp.no32.tk' 'ftsf.me' --url=ftsf.dp.no32.tk --skip-columns=guid`)。
3. a1-free: `ftsf.dp.no32.tk` を `https://ftsf.me{uri}` へ 301 するブロックと、`www.ftsf.me` を同じく 301 するブロックを足す(どちらも通常の証明書。DNS が向いたあとに足すので取得は失敗しない)。 **ブロックに `tls force_automate` が要る**(Caddy 2.10 以降は、`*.dp.no32.tk` に含まれる名前の証明書を個別に用意しない。これが無くて旧アドレスが開けなくなり、2026-12-25 に足した)。
4. 確かめる: `https://ftsf.me/` の表示・証明書・画像・`/wp-admin`・ログイン画面、`https://ftsf.dp.no32.tk/` と `https://www.ftsf.me/` の 301、`wp dp doctor`。
5. 気をつけること: ログインの Cookie はドメインごと。ftsf さんは `https://ftsf.me/wp-login.php` でログインし直す。

戻し方: `wp search-replace 'ftsf.me' 'ftsf.dp.no32.tk' --url=ftsf.me --skip-columns=guid`(または DB の退避を戻す)、Caddyfile の退避を戻して reload、DNS の A を `219.94.129.231` に戻す。

### 6.3 切り替えの結果(2026-11-27)

サイト所有者「ftsf.me から引けるようにしたけどアクセスできなくね？」(A が a1-free を向いたが、サイトのアドレスがまだ旧のままで `ask` が断り、TLS で失敗していた)→ すぐ 6.2 を行った。

| 変更 | 内容 |
|---|---|
| 退避 | `~/dumps/pre-doujin-profile-custom-domain-20261127/db.sql`(`Dump completed` あり) |
| サイトのアドレス | `wp search-replace 'ftsf.dp.no32.tk' 'ftsf.me' --url=ftsf.dp.no32.tk --skip-columns=guid` で 3 か所(`wp_blogs` の domain、`home`・`siteurl`) |
| a1-free | Caddyfile を `Caddyfile.bak-doujin-profile-20261127-0636` に退避し、`ftsf.dp.no32.tk, www.ftsf.me { redir https://ftsf.me{uri} 301 }` を足して reload |

| 確認 | 結果 |
|---|---|
| `https://ftsf.me/` | 200(初回は証明書の取得込みで 12 秒)。ページ内に旧アドレスは 0、canonical と og:url は `https://ftsf.me/` |
| 証明書 | `ftsf.me`・`www.ftsf.me` とも Let's Encrypt |
| `https://ftsf.dp.no32.tk/works/` | 301 → `https://ftsf.me/works/` |
| `https://www.ftsf.me/` | 301 → `https://ftsf.me/` |
| `/wp-admin`・`wp-login.php` | 301 → `https://ftsf.me/wp-admin/`、200 |
| 画像・`wp dp doctor`・`dp.no32.tk`・同居サービス | 200・NG なし・200・変わらず |

MX: サイト所有者が `10 www1191.sakura.ne.jp.` に直した(「MX 更新してみた」)。dns.ne.jp・8.8.8.8・1.1.1.1 で引け、www1191 の 25 番は開いている。A を変えてから MX を直すまでの間に `@ftsf.me` 宛てに送られたメールは、送り手の側で再送されるか戻っているはず(a1-free は 25 番で受けていない)。

## 7. e2-micro の doujin-profile の設定を消した(2026-11-27、T55.3)

サイト所有者「e2-micro にある dp の Caddy 設定を消していいよ」。消す前に確かめたこと: `dp.no32.tk`・`*.dp.no32.tk`・`ftsf.me` はどれも a1-free(161.33.196.121)を向き、e2-micro の Caddy のログには直近 24 時間 doujin-profile へのアクセスが 0 件。

| 変更 | 内容 |
|---|---|
| 退避 | `/etc/caddy/Caddyfile.bak-doujin-profile-20261127-0721`。合言葉のファイルと systemd の上書きは `/root/doujin-profile-removed-20261127/`(root の 700。合言葉が入っているので、要らなくなったら消す) |
| Caddyfile | 全体設定(`on_demand_tls` の `ask`)・`dp.no32.tk, *.dp.no32.tk`・`http://localhost:5381` の 3 つを消し、同居の `e2-micro.no32.tk` のブロックだけに。`caddy validate` を通してから置いた |
| ほか | `/etc/caddy/doujin-profile.env` と `/etc/systemd/system/caddy.service.d/doujin-profile.conf`(と空になったディレクトリ)を消して `daemon-reload`。反映は `reload`(同居サービスを止めない。読み込み済みの環境変数は次の再起動で消える) |

確かめたこと: Caddy は active、`e2-micro.no32.tk` は前と同じ応答(`/` 404、`/cxx_chatwork` 200)、`dp.no32.tk`・`ftsf.me` は a1-free 経由で 200。

戻し方: 退避した Caddyfile を戻し、`/root/doujin-profile-removed-20261127/` の 2 つを元の場所へ戻して `daemon-reload` と `restart`(DNS も e2-micro に戻すなら)。

残り: さくらの国外 IP アドレスフィルタでの e2-micro の許可(T55.3.1。パネルの作業)。
