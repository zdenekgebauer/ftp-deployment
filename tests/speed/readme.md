# Deployment speed on real hostings

Measures how long `deployment.phar` takes to deploy generated files to the hostings in `hosts.ini`, with each FTP
variant, and appends one row per deployment to `results.csv`. The same phar runs from WSL and from Windows, which use
different libcurl builds: whether libcurl reuses the FTPS connection decides how fast `CurlServer` is.

```bash
cp hosts.sample.ini hosts.ini        # fill in the hostings, each with its own empty test directory
./speed.sh                           # WSL: builds deployment.phar from the working tree, then measures
./speed.sh --no-build --host=wedos --sets=small,mixed --repeat=2
./speed.sh --build-only              # only builds the phar, e.g. for speed.ps1
```

```powershell
powershell -ExecutionPolicy Bypass -File \\wsl.localhost\Ubuntu-24.04\home\zdene\projekty\ftp-deployment\tests\speed\speed.ps1 -Php C:\php\php.exe --sets=small
```

`php run.php --help` lists the options; `speed.sh` and `speed.ps1` pass them on. Windows PHP needs `ext-ftp`,
`ext-openssl` and `ext-curl` enabled in `php.ini`; a variant whose extension is missing is skipped. The working
files are generated in the local temp directory, not on `\\wsl.localhost`, so scanning them does not go through 9P.

Variants: `ftp` (`FtpServer`, only with an `ftp` URL in the host), `ftps-curl` (`CurlServer`) and `ftps-ext`
(`FtpServer`, `curl = no`). Sets: `small` 500 × 2 KB in 20 directories (the per-file overhead), `large` 1 × 10 MB
(throughput) and, only with `--sets`, `mixed` 200 files of 1 KB to 1 MB (log-uniform, ~28 MB) in 10 directories.
The content is the same in every run. Each set goes through these deployments, each measured as a whole process run
(connecting, scanning, hashing included):

| scenario | what is deployed |
|---|---|
| `fresh` | all files to an empty directory |
| `nochange` | nothing changed: connecting and reading `.htdeployment` |
| `incremental` | every 10th file changed |
| `delete` | every 10th file deleted (not in `large`, whose only file `clean` deletes) |
| `clean` | everything deleted, leaves the directory empty for the next repetition |

One repetition by default: repeated runs on a hosting differed by 3 % at most. Repetitions run variant after variant,
so a slower period on the network does not hit only one of them. Rows of all runs stay in `results.csv` (columns
`env`, `php`, `curl` = libcurl and its TLS library, `phar` = `git describe` of the build, a `-dirty` one with the hash of the uncommitted changes in `src/`); `logs/<run>/` keeps the deployment logs with the password masked and `summary.txt`
with the medians.

Do not run WSL and Windows at the same time against the same hosting: they share its test directory. A run
interrupted with Ctrl+C leaves `.htdeployment.running` behind; the next run starts by cleaning with `--force`.
