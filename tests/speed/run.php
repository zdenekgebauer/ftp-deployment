<?php declare(strict_types=1);

// Measures deployments to real hostings with deployment.phar and appends the times to results.csv, see readme.md

const Variants = [
	'ftp' => ['scheme' => 'ftp', 'curl' => false],
	'ftps-curl' => ['scheme' => 'ftps', 'curl' => true],
	'ftps-ext' => ['scheme' => 'ftps', 'curl' => false],
];

const Sets = ['small', 'large', 'mixed'];

// mixed mostly measures the uplink, as large does, and adds minutes to every variant
const DefaultSets = ['small', 'large'];

const CsvHeader = [
	'time', 'run', 'host', 'env', 'php', 'curl', 'phar', 'variant', 'set', 'scenario', 'rep',
	'files', 'bytes', 'seconds', 'files_per_s', 'kb_per_s', 'exit',
];


/** @return array<string, int>  relative path => size */
function fileList(string $set): array
{
	[$count, $dirs] = match ($set) {
		'small' => [500, 20],
		'large' => [1, 0],
		'mixed' => [200, 10],
	};
	$list = [];
	for ($i = 0; $i < $count; $i++) {
		$path = ($dirs ? sprintf('d%02d/', $i % $dirs) : '') . sprintf('f%03d.bin', $i);
		$list[$path] = match ($set) {
			'small' => 2 * 1024,
			'large' => 10 * 1024 * 1024,
			// log-uniform from 1 KB to 1 MB, the same in every run
			'mixed' => (int) round(1024 * 1024 ** (hexdec(substr(md5("mixed:$i"), 0, 8)) / 0x100000000)),
		};
	}
	return $list;
}


function content(string $seed, int $size): string
{
	$out = '';
	for ($k = 0; strlen($out) < $size; $k++) {
		$out .= hash('sha512', "$seed:$k", true);
	}
	return substr($out, 0, $size);
}


function removeTree(string $path): void
{
	if (is_dir($path) && !is_link($path)) {
		foreach (scandir($path) as $entry) {
			if ($entry !== '.' && $entry !== '..') {
				removeTree("$path/$entry");
			}
		}
		rmdir($path);
	} elseif (file_exists($path) || is_link($path)) {
		unlink($path);
	}
}


function writeSet(string $dir, string $set): void
{
	removeTree($dir);
	foreach (fileList($set) as $path => $size) {
		if (!is_dir(dirname("$dir/$path"))) {
			mkdir(dirname("$dir/$path"), recursive: true);
		}
		file_put_contents("$dir/$path", content("$set:$path", $size));
	}
}


/** @return array{int, int}  number of files and bytes */
function changeSet(string $dir, string $set, int $remainder, bool $delete): array
{
	$files = $bytes = 0;
	foreach (array_keys(fileList($set)) as $i => $path) {
		if ($i % 10 === $remainder) {
			$files++;
			if ($delete) {
				unlink("$dir/$path");
			} else {
				$bytes += strlen($data = content("$set:$path:changed", filesize("$dir/$path")));
				file_put_contents("$dir/$path", $data);
			}
		}
	}
	return [$files, $bytes];
}


/** @param list<float> $values */
function median(array $values): float
{
	sort($values);
	$n = count($values);
	return $n % 2 ? $values[intdiv($n, 2)] : ($values[$n / 2 - 1] + $values[$n / 2]) / 2;
}


function environment(): string
{
	if (is_file('/proc/version') && stripos(file_get_contents('/proc/version'), 'microsoft') !== false) {
		return 'WSL';
	}
	return PHP_OS_FAMILY;
}


function missingExtension(string $variant): ?string
{
	return match (true) {
		$variant === 'ftps-curl' && !extension_loaded('curl') => 'ext-curl',
		$variant === 'ftps-ext' && !function_exists('ftp_ssl_connect') => 'ext-ftp with SSL',
		$variant === 'ftp' && !extension_loaded('ftp') => 'ext-ftp',
		default => null,
	};
}


/**
 * Runs one deployment and returns its exit code; the log has the password masked.
 */
function deploy(
	string $phar,
	string $work,
	string $remote,
	bool $curl,
	bool $passiveMode,
	string $local,
	bool $allowDelete,
	string $log,
	bool $force = false,
): int
{
	$config = "$work/config.php";
	file_put_contents($config, '<?php return ' . var_export([
		'remote' => $remote,
		'local' => $local,
		'curl' => $curl,
		'passiveMode' => $passiveMode,
		'allowDelete' => $allowDelete,
		'log' => $log,
		'tempDir' => "$work/tmp",
		'progress' => false,
		'colors' => false,
	], true) . ';');

	$null = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
	$command = [PHP_BINARY, $phar, $config, '--no-progress', ...($force ? ['--force'] : [])];
	$process = proc_open($command, [0 => ['file', $null, 'r'], 1 => ['file', $null, 'w'], 2 => ['file', "$log.stderr", 'w']], $pipes);
	$exit = proc_close($process);
	unlink($config);

	$pass = (string) parse_url($remote, PHP_URL_PASS);
	foreach ([$log, "$log.stderr"] as $file) {
		if (is_file($file) && $pass !== '') {
			file_put_contents($file, str_replace([$pass, rawurldecode($pass)], '***', file_get_contents($file)));
		}
	}
	if (is_file("$log.stderr") && filesize("$log.stderr") === 0) {
		unlink("$log.stderr");
	}
	return $exit;
}


$options = getopt('', ['hosts:', 'host:', 'variants:', 'sets:', 'repeat:', 'work:', 'phar:', 'help']);
if (isset($options['help'])) {
	echo <<<'XX'
		Usage: php run.php [options]
		  --hosts=FILE      hostings, default hosts.ini next to this script
		  --host=A,B        only these sections of the hosts file
		  --variants=A,B    ftp, ftps-curl, ftps-ext (default all the host has a URL for)
		  --sets=A,B        small, large, mixed (default small, large)
		  --repeat=N        repetitions, default 1
		  --work=DIR        local working directory, default in the system temp
		  --phar=FILE       default deployment.phar next to this script

		XX;
	exit(0);
}

$list = fn(string $name, array $all): array => isset($options[$name])
	? array_values(array_intersect(array_map('trim', explode(',', $options[$name])), $all))
	: $all;
$hostsFile = $options['hosts'] ?? __DIR__ . '/hosts.ini';
$sourcePhar = $options['phar'] ?? __DIR__ . '/deployment.phar';
$work = rtrim($options['work'] ?? sys_get_temp_dir() . '/ftp-deployment-speed', '/\\');
$repeat = max(1, (int) ($options['repeat'] ?? 1));
$variants = $list('variants', array_keys(Variants));
$sets = isset($options['sets']) ? $list('sets', Sets) : DefaultSets;

if (!is_file($hostsFile)) {
	fwrite(STDERR, "Missing $hostsFile, copy hosts.sample.ini and fill it in.\n");
	exit(1);
} elseif (!is_file($sourcePhar)) {
	fwrite(STDERR, "Missing $sourcePhar, build it in WSL with speed.sh.\n");
	exit(1);
}
$hosts = parse_ini_file($hostsFile, process_sections: true) ?: throw new Exception("Unable to parse $hostsFile");
$hosts = array_intersect_key($hosts, array_flip($list('host', array_keys($hosts))));
if (!$hosts || !$variants || !$sets) {
	fwrite(STDERR, "Nothing to measure, check --host, --variants and --sets.\n");
	exit(1);
}

removeTree($work);
mkdir("$work/empty", recursive: true);
foreach (Sets as $set) {
	mkdir("$work/root/$set", recursive: true);
}
$phar = "$work/deployment.phar";
copy($sourcePhar, $phar);

$run = date('Ymd-His');
$logDir = __DIR__ . "/logs/$run";
mkdir($logDir, recursive: true);
$env = [
	'env' => environment(),
	'php' => PHP_VERSION,
	'curl' => extension_loaded('curl') ? curl_version()['version'] . ' ' . curl_version()['ssl_version'] : '-',
	'phar' => is_file("$sourcePhar.txt") ? trim(file_get_contents("$sourcePhar.txt")) : 'unknown',
];
echo "Run $run: $env[env], PHP $env[php], libcurl $env[curl], phar $env[phar]\nLogs in $logDir\n\n";

$csvFile = __DIR__ . '/results.csv';
$csv = fopen($csvFile, 'a');
if (filesize($csvFile) === 0) {
	fputcsv($csv, CsvHeader, escape: '');
}
$results = [];

foreach ($hosts as $hostName => $host) {
	$passiveMode = (bool) ($host['passiveMode'] ?? true);
	$active = [];
	foreach ($variants as $variant) {
		$scheme = Variants[$variant]['scheme'];
		if (empty($host[$scheme])) {
			continue;
		} elseif ($missing = missingExtension($variant)) {
			echo "$hostName $variant: skipped, PHP has no $missing\n";
			continue;
		}
		$base = rtrim($host[$scheme], '/');
		// creates the set directories, the remote root itself must exist
		$exit = deploy(
			$phar,
			$work,
			$base,
			Variants[$variant]['curl'],
			$passiveMode,
			"$work/root",
			false,
			"$logDir/$hostName-$variant-prepare.log",
			force: true,
		);
		if ($exit) {
			echo "$hostName $variant: skipped, connection failed, see $logDir/$hostName-$variant-prepare.log\n";
			continue;
		}
		$active[$variant] = $base;
	}

	$clean = [];
	for ($rep = 1; $rep <= $repeat; $rep++) {
		foreach ($active as $variant => $base) {
			$curl = Variants[$variant]['curl'];
			foreach ($sets as $set) {
				$remote = "$base/$set";
				$local = "$work/$set";
				$name = "$hostName-$variant-$set";
				if (empty($clean["$variant-$set"])) {
					deploy($phar, $work, $remote, $curl, $passiveMode, "$work/empty", true, "$logDir/$name-prepare.log", force: true);
				}

				writeSet($local, $set);
				$all = fileList($set);
				$deleted = 0;
				$ok = true;
				foreach (['fresh', 'nochange', 'incremental', 'delete', 'clean'] as $scenario) {
					[$files, $bytes] = match ($scenario) {
						'fresh' => [count($all), array_sum($all)],
						'nochange' => [0, 0],
						'incremental' => changeSet($local, $set, 0, delete: false),
						'delete' => [$deleted] = changeSet($local, $set, 1, delete: true),
						'clean' => [count($all) - $deleted, 0],
					};
					if ($scenario === 'delete' && $files === 0) {
						continue; // a set of one file has nothing to delete but everything
					}
					$log = "$logDir/$name-$scenario-$rep.log";
					$start = hrtime(true);
					$exit = deploy($phar, $work, $remote, $curl, $passiveMode, $scenario === 'clean' ? "$work/empty" : $local, true, $log);
					$seconds = (hrtime(true) - $start) / 1e9;
					$ok = $ok && $exit === 0;

					fputcsv($csv, [
						date('c'), $run, $hostName, $env['env'], $env['php'], $env['curl'], $env['phar'],
						$variant, $set, $scenario, $rep, $files, $bytes,
						round($seconds, 3), round($files / $seconds, 2), $bytes ? round($bytes / 1024 / $seconds) : '', $exit,
					], escape: '');
					fflush($csv);
					if ($exit === 0) {
						$results["$hostName|$variant|$set|$scenario"][] = $seconds;
					}
					printf(
						"%s %s %s %s #%d: %s\n",
						$hostName,
						$variant,
						$set,
						$scenario,
						$rep,
						$exit
							? "FAILED (exit $exit), see $log"
							: sprintf('%.2f s', $seconds) . ($files ? sprintf(', %.1f files/s', $files / $seconds) : '')
								. ($bytes ? sprintf(', %d KB/s', $bytes / 1024 / $seconds) : ''),
					);
				}
				$clean["$variant-$set"] = $ok;
			}
		}
	}
	echo "\n";
}

fclose($csv);
removeTree($work);

$summary = sprintf("%-30s %-10s %-7s %-12s %8s %5s\n", 'host', 'variant', 'set', 'scenario', 'median s', 'runs');
foreach ($results as $key => $times) {
	[$hostName, $variant, $set, $scenario] = explode('|', $key);
	$summary .= sprintf("%-30s %-10s %-7s %-12s %8.2f %5d\n", $hostName, $variant, $set, $scenario, median($times), count($times));
}
file_put_contents("$logDir/summary.txt", $summary);
echo $summary, "\nAppended to $csvFile\n";
