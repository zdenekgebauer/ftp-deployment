# Fork zdenekgebauer/ftp-deployment

Fork [dg/ftp-deployment](https://github.com/dg/ftp-deployment). Dokumentace upstreamu: `AGENTS.md`, `docs/internals.md`, `readme.md`.

## Větve

- `master` = `upstream/master` + vlastní úpravy níže; z něj se builduje phar
- PR větve vždy od `upstream/master`, bez souborů jen pro fork (`FORK.md`, `build/`, `tests/servers/`, `tests/speed/`)

## Releasy

Tag `vX.Y.Z-zg.N` na `master`: `X.Y.Z` = verze upstreamu, na které fork stojí, `N` od 1 pro každou verzi upstreamu.
Push tagu spustí `.github/workflows/release.yml` (testy, `build-phar.sh`, GitHub Release s `deployment.phar`
a automaticky vygenerovanými poznámkami). Phar hlásí verzi upstreamu (`CliRunner::Version`), ne tag forku.

Postup: testy a kontroly stylu (`CLAUDE.md`), testy proti serverům v `tests/servers/` u změn v serverech, záznam níže,
commit, pak `git tag vX.Y.Z-zg.N && git push origin master vX.Y.Z-zg.N`. Po vydání zkopírovat `deployment.phar`
do projektů, které ho používají (pustejov, eshopvotim, Butiko).

| tag | základ | obsah |
|---|---|---|
| `v3.9.1-zg.1` | upstream v3.9.1 | fork přenesený na v3.9.1 (upstream převzal #197, #198, #199), včetně opravy falešného varování o reuse FTPS spojení ze `zg.1`; `v3.9.0-zg.2` nevyšla |
| `v3.9.0-zg.1` | upstream v3.9.0 | fork přenesený na v3.9.0 (upstream převzal #186, #188, #193, #194); `FtpServer` bez brzdy uploadu, s přesným progressem a `removeFile()` přes `SIZE` (#197); varování, když libcurl FTPS spojení znovu nepoužije (#198); `CurlServer` s méně requesty na soubor (#199). Ověřeno na projektech |
| `v3.8.1-zg.1` | upstream v3.8.1 | fork přenesený na přepsanou historii upstreamu; FTPS po výpadku spojení: zavření starého spojení (dřív fatal `SSL_shutdown failed`) a bezpečné opakování přejmenování; `finally[]` při zámku `.running` přeskočeno. Ověřeno full deployem pustejov na Wedos přes `ftps://` (2006 souborů, výpadek spojení zhruba každých 100–300 souborů) |
| `v3.7.0-zg.1`–`zg.3` | upstream v3.7.0 (před force-pushem) | build a release pharu, fallback `mkdir`/`chmod` přes shell, `finally[]`, `followRedirects`; tagy leží na staré historii, z `master` nejsou dosažitelné |

## Odchylky od upstreamu

| úprava | soubory | stav upstreamu |
|---|---|---|
| testovací FTP/SFTP servery v Dockeru; `.gitattributes` drží `*.conf` s LF (s `core.autocrlf=true` vsftpd na CRLF končí `bad bool value`) | `tests/servers/` | jen ve forku |
| měření rychlosti deploye na skutečných hostingech: `speed.sh` (WSL, sestaví phar) a `speed.ps1` (Windows) spouští `run.php`, varianty `ftp`, `ftps-curl`, `ftps-ext`, sady malých, velkých a smíšených souborů, scénáře od čistého deploye po smazání, výsledky do `results.csv` | `tests/speed/` | jen ve forku |
| záloha projektu do `/mnt/d/projekty-archiv/ftp-deployment-RRRRMMDD.tar.gz` (stejný skript jako v ostatních projektech, bez `vendor`, `tests/tmp`, `tests/output`, `tests/servers/data` a pharů) | `build/backup-project.sh` | jen ve forku |
| build pharu přes [Box](https://github.com/box-project/box) (`box` a `composer` v PATH): `./build-phar.sh [out.phar]` | `box.json`, `build-phar.sh`, `.gitignore` | upstream build skript nemá (`AGENTS.md` odkazuje na neexistující `create-phar/`) |
| release s pharem: tag `v*` → testy, `build-phar.sh`, GitHub Release s `deployment.phar`; ruční spuštění jen uloží phar jako artefakt | `.github/workflows/release.yml` | jen ve forku |
| volba `followRedirects` (výchozí `true`) pro `http(s)://` joby; při `false` je přesměrování chybou | `src/Deployment/Helpers.php`, `src/Deployment/JobRunner.php`, `src/Deployment/Deployer.php`, `src/Deployment/CliRunner.php`, `readme.md`, `deployment.sample.ini` | trvalá odchylka: PR [#187](https://github.com/dg/ftp-deployment/pull/187) upstream zavřel, místo volby doporučuje `local: curl --fail --max-redirs 0 …`; ve forku ponecháno |

## Převzato upstreamem

Upstream ve v3.8.0 převzal (po force-pushi `master`, fork je od v3.8.1 přenesený na novou historii):
`remote:` cesty relativní vůči `remote` (PR #181, issue #180 → `3107c08`), test přeskočených operací nezávislý na pořadí
(PR #182 → `d88a380`), klíč cache filtrů (PR #182 → `61053eb`), User-Agent bez ext-curl (PR #183 → `ec14741`);
CI matici PHP opravil sám.

Ve 3.8-dev převzal PR #189: FTPS `FtpServer` při reconnectu a v destruktoru staré spojení explicitně zavře
(dřív po výpadku fatal `SSL_shutdown failed`, Wedos) → `4047530`; `renameFile()` opakovaný po ztracené odpovědi
na `RNTO` nesmaže přejmenovaný soubor → `83ad7d1`. Testy proti serverům k nim zůstávají v `tests/servers/`
(`ftps-drop.sh`, `ftps-reset.php`, `rename-retry.php`).

Ve 3.8-dev přidal `CurlServer` (`da667ed`, `90cfca4`): `ftps://` jde přes cURL, když je načtené `ext-curl`, volba
`curl = no` vrací `FtpServer`, `verifyCertificate` ověří certifikát. `ftps-drop.sh` teď testuje `CurlServer`,
`ftps-reset.php` a `rename-retry.php` dál přímo `FtpServer`. S libcurl 8.5 (bez reuse FTPS spojení) stojí každá
operace celé TLS přihlášení: 200 souborů na lokální vsftpd 25 s přes cURL proti 6 s s `curl = no`.

Ve v3.9.0 převzal všechny zbývající PR forku (testy beze změny, upstream jen zkrátil komentáře):
`finally[]` joby (PR #188 → `e29d174`), fallback `mkdir`/`chmod` přes shell u `sftp://` a `phpsec://`
(PR #186 → `5ddf58b`), `CurlServer::connect()` s `CWD` a `PWD` v jednom requestu (PR #193 → `773d827`),
deploy beze změn nezávislý na pořadí souborů (PR #194 → `daab7ad`). Navíc přinesl `purge()` odolný proti souborům
smazaným mezi výpisem a mazáním (#195), volbu `requireCompressMark` (#191) a `Runner` z nette/command-line 2.0.1
(`--help`, `--version`, bez argumentů nápověda s kódem 0, chybná příkazová řádka kód 2).

Ve v3.9.1 převzal PR #197–#199, `src` se od upstreamu liší už jen volbou `followRedirects`:
- `FtpServer` (PR #197 → `d4317f2`, `443965e`, `d9a2567`): upload bez stropu 400 KB/s, progress podle skutečně odeslaných
  bajtů, `removeFile()` přes `SIZE`. Proti forku se upload přes `ftps://` připojuje znovu jen jednou (dřív třikrát), zbytek
  řeší `RetryServer`; upload bez postupu skončí chybou po zhruba 90 s
- varování, že libcurl FTPS spojení znovu nepoužívá (issue #196, PR #198 → `29a0a7b`): kontroluje se zvláštním `PWD` hned
  po připojení; nevypíše se s `verifyCertificate` ani bez `ext-ftp`, kde `curl = no` nepomůže
- `CurlServer::renameFile()` a `createDir()` v jednom requestu (PR #199 → `668c705`). `tests/speed`, sada `small` z WSL
  (libcurl 8.5.0 bez reuse): Wedos fresh 617 → 336 s, Forpsi 1308 → 716 s; s `ftps-ext` 117 s a 193 s

Navíc přinesl: `renameFile()` ve `FtpServer` neověřuje existenci cíle (`aa4c718`), ztracené spojení se nebere jako chybějící
soubor (`815c719`, `848d26d`), přerušený upload přes `ftps://` neshodí PHP (`6cde30e`).
