<?php
	require_once(__DIR__ . '/Participant.php');
	require_once(__DIR__ . '/config.php');

	if (file_exists(__DIR__ . '/vendor/autoload.php')) {
		require_once(__DIR__ . '/vendor/autoload.php');
	}
	use Symfony\Component\Yaml\Yaml as SymfonyYaml;
	require_once(__DIR__ . '/Spyc.php');

	function yaml_decode($str) {
		global $yamlParser;

		switch (strtolower($yamlParser)) {
			case 'php':
				return yaml_parse($str);

			case 'spyc':
				return Spyc::YAMLLoadString($str);

			case 'symphony':
				return SymfonyYaml::parse($str);

			default:
				throw new Exception('Unknown yaml parser: ' . $yamlParser);
		}
	}

	function yaml_decode_file($file) {
		global $yamlParser;
		switch (strtolower($yamlParser)) {
			case 'php':
				return yaml_parse_file($file);

			case 'spyc':
				return Spyc::YAMLLoad($file);

			case 'symphony':
				return SymfonyYaml::parseFile($file);

			default:
				throw new Exception('Unknown yaml parser: ' . $yamlParser);
		}
	}

	function yaml_encode($var) {
		global $yamlParser;
		switch (strtolower($yamlParser)) {
			case 'php':
				return yaml_emit($var);

			case 'spyc':
				return Spyc::YAMLDump($var);

			case 'symphony':
				return SymfonyYaml::dump($var);

			default:
				throw new Exception('Unknown yaml parser: ' . $yamlParser);
		}
	}

	function getLock() {
		global $lockfile, $__LOCK;

		if (!file_exists($lockfile)) { file_put_contents($lockfile, ''); }

		$__LOCK = fopen($lockfile, 'r+');
		if (!flock($__LOCK, LOCK_EX | LOCK_NB)) {
			echo 'Unable to get lock on ', $lockfile, "\n";
			exit(1);
		}
	}

	function getGlobalLock() {
		global $globalLockfile, $__GLOBALLOCK;

		if (!file_exists($globalLockfile)) { file_put_contents($globalLockfile, ''); }

		$__GLOBALLOCK = fopen($globalLockfile, 'r+');
		if (!flock($__GLOBALLOCK, LOCK_EX | LOCK_NB)) {
			echo 'Unable to get lock on ', $globalLockfile, "\n";
			exit(1);
		}
	}

	function loadData($file) {
		$data = ['results' => []];
		if (file_exists($file)) {
			$data = json_decode(file_get_contents($file), true);
		}

		return $data;
	}

	function getLastRun($data) {
		$latestTime = $data['starttime'];
		$lastRun = '';
		foreach ($data['results'] as $participant => $pdata) {
			foreach ($pdata['days'] as $day => $ddata) {
				if (isset($ddata['time']) && $ddata['time'] > $latestTime) {
					$latestTime = $ddata['time'];
					$lastRun = $participant. '/'.$day;
				}
			}
		}
		return [$lastRun, $latestTime];
	}

	// Save Data.
	function saveData($file, $data, $setTime = false) {
		global $dryRun;
		if ($dryRun) { return; }

		if ($setTime || !isset($data['time'])) { $data['time'] = time(); }

		// Output results to disk.
		$tempFile = $file . '.tmp';
		$jsonData = json_encode($data);
		// Make sure we actually have something to write.
		if (!empty($jsonData)) {
			file_put_contents($tempFile, $jsonData);

			// And then test that the data wrote successfully
			if (file_get_contents($tempFile) == $jsonData) {

				// then move it into place.
				unlink($file);
				rename($tempFile, $file);
			}
		}
	}

	function getOptionValueAll($short = NULL, $long = NULL, $default = '') {
		global $__CLIOPTS;

		$found = False;

		$val = [];
		if ($short !== NULL && array_key_exists($short, $__CLIOPTS)) {
			$found = true;
			$shortVal = $__CLIOPTS[$short];
			$val = array_merge($val, is_array($shortVal) ? $shortVal : [$shortVal]);
		}
		if ($long !== NULL && array_key_exists($long, $__CLIOPTS)) {
			$found = true;
			$longVal = $__CLIOPTS[$long];
			$val = array_merge($val, is_array($longVal) ? $longVal : [$longVal]);
		}

		if (!$found) {
			$val[] = $default;
		}

		if (count($val) == 1) { $val = array_pop($val); }

		return $val;
	}

	function getOptionValue($short = NULL, $long = NULL, $default = '') {
		$val = getOptionValueAll($short, $long, $default);

		if (is_array($val)) { $val = array_pop($val); }

		return $val;
	}

	function secondsToDuration($seconds) {
		$result = '';
		if ($seconds > 60 * 60) {
			$hours = floor($seconds / (60 * 60));
			$seconds -= $hours * 60 * 60;
			$result .= $hours . ' hour' . ($hours != 1 ? 's' : '');
		}

		if ($seconds > 60) {
			$minutes = floor($seconds / 60);
			$seconds -= $minutes * 60;
			$result .= ' ' . $minutes . ' minute' . ($minutes != 1 ? 's' : '');
		}

		$result .= ' ' . $seconds . ' second' . ($seconds != 1 ? 's' : '');

		return trim($result);
	}

	function parseTime($time) {
		if (preg_match('#^([0-9]+)m\s?([0-9]+).([0-9]+)s$#', $time, $match)) {
			list($all, $m, $s, $ms) = $match;

			$ms = str_pad($ms, 3, '0');
			$time = ("0.$ms" * 1000) + ($s * 1000) + ($m * 60 * 1000);

			return $time;
		}

		return NULL;
	}

	function formatTime($time, $format = 'DEFAULT') {
		if ($time === FALSE) { return ''; }

		switch (strtoupper($format)) {
			case 'SECONDS':
				return sprintf('%ss', number_format($time/1000, 3));

			case 'DEFAULT':
			case 'MILLISECONDS':
			default:
				return sprintf('%sms', number_format($time, 2));

			case 'MICROSECONDS':
				return sprintf('%sμs', number_format($time*1000, -1));

			case 'NANOSECONDS':
				return sprintf('%sns', number_format($time*1000*1000, 0));

			case 'PICOSECONDS':
			case 'FULL':
				return sprintf('%sps', number_format($time*1000*1000*1000, 0));

			case 'MINUTES':
				$newms = preg_replace('/^[0-9]+\./', '', sprintf('%s', $time));
				if ($newms == $time) { $newms = ''; }

				$m = $s = $ms = 0;

				if ($time > 60 * 1000) {
					$m = floor($time / (60 * 1000));
					$time -= ((int)$m) * 60 * 1000;
				}

				if ($time > 1000) {
					$s = floor($time / (1000));
					$time -= $s * 1000;
				}

				$ms = $time;
				return sprintf('%dm%d.%03d%ss', $m, $s, $ms, $newms);
		}
	}

	function getSortedTimes($times, $format = true) {
		$parsedTimes = [];
		foreach ($times as $time) {
			$time = parseTime($time);
			if ($time !== NULL) {
				$parsedTimes[] = $time;
			}
		}
		sort($parsedTimes);

		if ($format) {
			foreach ($parsedTimes as &$time) {
				$time = formatTime($time);
			}
		}

		return $parsedTimes;
	}

	function appexec($path, &$process, $stderr = false, $cwd = null, $env = null, $options = null) {
		$descriptorspec = array(0 => array("pty"),
		                        1 => array("pipe", "w"),
		                        2 => ($stderr ? array("pipe", "w") : array("file", "/dev/null", "a"))
		                       );
		$process = array();
		$process['process'] = proc_open($path, $descriptorspec, $process['pipes'], $cwd, $env, $options);
		return is_resource($process['process']);
	}

	function getLastContainerID() {
		$out = [];
		exec('docker ps -n 1', $out);
		return isset($out[1]) ? explode(' ', $out[1])[0] : '';
	}

	function dockerTimedExec($containerName, $command, &$output = array(), &$return_var = 0, $timeout = 0) {
		if ($containerName == null) { $before = getLastContainerID(); }

		appexec($command.' 2>&1', $proc, false);

		if ($containerName == null) {
			sleep(1);
			$after = getLastContainerID();
			if ($before != $after) {
				$containerName = $after;
			}
		}

		$commandout = '';
		$timedout = false;
		if ($timeout > 0) {
			$endtime = time() + $timeout;
			while (true) {
				$r = array($proc['pipes'][1]);
				$w = null;
				$e = null;
				$num = @stream_select($r, $w, $e, 0, 200000);
				if ($num !== false && $num > 0) {
					stream_set_blocking($proc['pipes'][1], 0);
					$line = fgets($proc['pipes'][1]);
					$commandout .= rtrim($line, "\r");
					if (strlen($line) == 0) { break; }
				}

				if (time() > $endtime) {
					$commandout .= "\n\n".'*** AOCBench Command timeout ('.$timeout.') exceeded.';
					$timedout = true;
					break;
				}
			}
		} else {
			$commandout = stream_get_contents($proc['pipes'][1]);
		}
		$commandout = explode("\n", trim($commandout));

		foreach ($proc['pipes'] as $p) { fclose($p); }
		if ($timedout) {
			if ($containerName != null) {
				// Kill the docker container (we think) we started.
				exec('docker kill ' . escapeshellarg($containerName));
			}

			proc_terminate($proc['process']);
			proc_close($proc['process']);
			$return_var = 124;
		} else {
			$return_var = proc_close($proc['process']);
		}
		$output = array_merge($output, $commandout);

		if ($timedout) {
			return FALSE;
		} else {
			$lines = count($commandout);
			return ($lines > 0) ? $commandout[$lines - 1] : '';
		}
	}

	// From https://www.php.net/rmdir
	function rrmdir($src) {
		if (empty($src) || empty(trim($src, '/'))) { return; }

		$dir = opendir($src);
		while (false !== ($file = readdir($dir))) {
			if (($file != '.') && ($file != '..')) {
				$full = $src . '/' . $file;
				if (is_dir($full)) {
					rrmdir($full);
				} else {
					unlink($full);
				}
			}
		}
		closedir($dir);
		rmdir($src);
	}

	/**
	 * Normalise a repo URL so that different ways of writing the same repo
	 * compare equal.
	 *
	 * https://github.com/a/b/, git@github.com:a/b.git and ssh://git@github.com/a/b
	 * all become github.com/a/b
	 *
	 * @param String $url Repo URL.
	 * @return String Normalised URL.
	 */
	function normaliseRepoURL($url) {
		$url = strtolower(trim($url));

		// scp-style: git@host:path
		if (preg_match('#^[^/@:]+@([^/:]+):(?!//)(.*)$#', $url, $m)) {
			$url = $m[1] . '/' . $m[2];
		}

		$url = preg_replace('#^[a-z0-9+.-]+://#', '', $url); // Scheme
		$url = preg_replace('#^[^/@]+@#', '', $url); // user@
		$url = preg_replace('#^([^/:]+):[0-9]+/#', '$1/', $url); // :port
		$url = rtrim($url, '/');
		$url = preg_replace('#\.git$#', '', $url);

		return rtrim($url, '/');
	}

	/**
	 * Turn a scheduleUpdate.php request into a push event, if it is one.
	 *
	 * Understands:
	 *  - URL parameters: ?repo=<url>[&branch=<name>][&commit=<sha>]
	 *  - GitHub, GitLab and Forgejo/Gitea/Gogs push webhooks, as JSON or as a
	 *    form-encoded `payload` field.
	 *
	 * @param Array $headers Request headers.
	 * @param String $body Raw request body.
	 * @param Array $post Form fields ($_POST).
	 * @param Array $get URL parameters ($_GET).
	 * @return Array|null null if this isn't a push request, ['ignore' => reason]
	 *                    for webhook events that need no action, or the event:
	 *                    ['event' => 'push', 'repos' => [...], 'ref' => 'refs/heads/x' or null, 'commit' => sha or null]
	 */
	function getPushRequest($headers, $body, $post, $get) {
		$validCommit = function($c) { return is_string($c) && preg_match('#^[0-9a-f]{4,64}$#i', $c) ? strtolower($c) : null; };

		if (!empty($get['repo']) && is_string($get['repo'])) {
			$branch = $get['branch'] ?? '';
			return ['event' => 'push',
			        'repos' => [$get['repo']],
			        'ref' => (is_string($branch) && $branch !== '') ? 'refs/heads/' . $branch : null,
			        'commit' => $validCommit($get['commit'] ?? null),
			       ];
		}

		if (isset($post['payload']) && is_string($post['payload'])) {
			$payload = json_decode($post['payload'], true);
		} else {
			$payload = json_decode($body, true);
		}
		if (!is_array($payload)) { return null; }

		$headers = array_change_key_case($headers, CASE_LOWER);
		$eventType = null;
		foreach (['x-github-event', 'x-gitlab-event', 'x-forgejo-event', 'x-gitea-event', 'x-gogs-event'] as $h) {
			if (isset($headers[$h])) {
				$eventType = strtolower($headers[$h]);
				break;
			}
		}

		if ($eventType !== null && !in_array($eventType, ['push', 'push hook'])) {
			return ['ignore' => 'event: ' . $eventType];
		}
		if (!isset($payload['ref']) || !array_key_exists('after', $payload)) {
			return ($eventType === null) ? null : ['ignore' => 'no ref in payload'];
		}

		$ref = $payload['ref'];
		if (!is_string($ref) || !str_starts_with($ref, 'refs/heads/')) {
			return ['ignore' => 'not a branch push'];
		}

		$commit = $payload['checkout_sha'] ?? $payload['after'];
		if (!empty($payload['deleted']) || !is_string($commit) || preg_match('#^0+$#', $commit)) {
			return ['ignore' => 'branch deleted'];
		}

		$repos = [];
		foreach (['repository', 'project'] as $k) {
			if (!isset($payload[$k]) || !is_array($payload[$k])) { continue; }
			foreach (['html_url', 'clone_url', 'ssh_url', 'git_url', 'url', 'web_url', 'homepage', 'git_http_url', 'git_ssh_url'] as $f) {
				if (isset($payload[$k][$f]) && is_string($payload[$k][$f]) && $payload[$k][$f] !== '') {
					$repos[] = $payload[$k][$f];
				}
			}
		}
		$repos = array_values(array_unique($repos));
		if (empty($repos)) { return ['ignore' => 'no repository in payload']; }

		return ['event' => 'push', 'repos' => $repos, 'ref' => $ref, 'commit' => $validCommit($commit)];
	}

	/**
	 * Work out which of this instance's participants are affected by a push.
	 *
	 * A participant is affected if the push is to its repo and to the branch it
	 * tracks, and the files changed since the version last benchmarked (its
	 * checkout's HEAD) include any it depends on: its day, input and answer
	 * paths, or its common files.
	 *
	 * This fetches in the participant checkouts (which never touches their
	 * working trees), but not while this instance is running. Anything that
	 * can't be worked out counts as affected.
	 *
	 * @param Array $event Push event (see getPushRequest()).
	 * @return Array [participant name => reason] for affected participants.
	 */
	function getPushAffectedParticipants($event) {
		global $participants;

		$wanted = array_map('normaliseRepoURL', $event['repos'] ?? []);
		$ref = $event['ref'] ?? null;
		$commit = $event['commit'] ?? null;
		if ($commit !== null && !preg_match('#^[0-9a-f]{4,64}$#i', $commit)) { $commit = null; }
		$running = file_exists(__DIR__ . '/.running');

		putenv('GIT_TERMINAL_PROMPT=0');
		$cwd = getcwd();

		$affected = [];
		foreach ($participants as $participant) {
			if (!in_array(normaliseRepoURL($participant->getRepo()), $wanted)) { continue; }

			try {
				$result = checkParticipantPush($participant, $ref, $commit, $running);
			} catch (Throwable $e) {
				$result = 'error checking: ' . $e->getMessage();
			}
			chdir($cwd);

			if ($result !== false) {
				$affected[$participant->getName()] = $result;
			}
		}

		return $affected;
	}

	/**
	 * Check one participant against a push. See getPushAffectedParticipants().
	 *
	 * @return String|false Why it is affected, or false if it isn't.
	 */
	function checkParticipantPush($participant, $ref, $commit, $running) {
		$dir = $participant->getDirName(true);
		if (!file_exists($dir . '/.git')) { return 'not cloned yet'; }
		chdir($dir);

		$git = function($args, &$output = null) {
			$output = [];
			exec('git ' . $args . ' 2>/dev/null', $output, $ret);
			return $ret;
		};

		$tracked = $participant->getBranch();
		if (empty($tracked)) {
			if ($git('rev-parse --abbrev-ref @{upstream}', $out) != 0 || empty($out[0])) {
				return 'could not work out the tracked branch';
			}
			$tracked = preg_replace('#^[^/]+/#', '', $out[0]);
		}
		if ($ref !== null && $ref !== 'refs/heads/' . $tracked) { return false; }

		// Don't fetch alongside a running bench; it will need to run again anyway.
		if ($running) { return 'instance is running, so re-run after'; }

		$hasCommit = function($c) use ($git) { return $git('cat-file -e ' . escapeshellarg($c . '^{commit}')) == 0; };

		if ($commit === null || !$hasCommit($commit)) {
			if ($git('fetch -q') != 0) { return 'fetch failed'; }
		}

		$target = '@{upstream}';
		if ($commit !== null) {
			if (!$hasCommit($commit)) { return 'commit ' . $commit . ' not found'; }

			// Without a branch, only commits that bench would actually see count.
			if ($ref === null) {
				$ret = $git('merge-base --is-ancestor ' . escapeshellarg($commit) . ' @{upstream}');
				if ($ret == 1) { return false; }
				if ($ret != 0) { return 'could not check commit ' . $commit . ' is on ' . $tracked; }
			}
			$target = $commit;
		}

		if ($git('diff --name-only --no-renames HEAD ' . escapeshellarg($target), $changed) != 0) {
			return 'could not diff against ' . $target;
		}
		if (empty($changed)) { return false; }

		$watched = getParticipantWatchedPaths($participant);
		foreach ($changed as $path) {
			foreach ($watched as $w) {
				if (pushPathMatches($path, $w)) {
					return 'changed ' . $path . ' (watching ' . $w . ')';
				}
			}
		}

		return false;
	}

	/**
	 * Paths (relative to the repo) whose changes affect a participant's results.
	 * Must be called from within the participant's checkout.
	 *
	 * @return Array of paths, which may be globs.
	 */
	function getParticipantWatchedPaths($participant) {
		$hasCommonFiles = method_exists($participant, 'getCommonFiles');
		$paths = $hasCommonFiles ? $participant->getCommonFiles() : [];
		if ($participant instanceof V2Participant) {
			// Config changes are versioned per-day by getConfigVersion(),
			// but we still need to run to find out which days changed.
			$paths[] = '.aocbench.yaml';
			$paths[] = '.aocbench.yml';
		}
		for ($day = 1; $day <= 25; $day++) {
			// Per-day overrides may have their own common files.
			if ($hasCommonFiles) {
				$paths = array_merge($paths, $participant->getCommonFiles($day));
			}
			$dayFile = $participant->getDayFilename($day);
			$paths[] = $dayFile;
			// WIP markers next to a day file (see Participant::isWIP()). Ones
			// inside a day directory are already covered by the directory.
			if (is_scalar($dayFile)) {
				$paths[] = $dayFile . '.wip';
				$paths[] = $dayFile . '.nobench';
			}
			$paths[] = $participant->getInputFilename($day);
			$paths[] = $participant->getInputAnswerFilename($day);
		}

		$result = [];
		foreach ($paths as $p) {
			if (!is_scalar($p)) { continue; }
			$p = rtrim(preg_replace('#^(\./)+#', '', (string)$p), '/');
			if ($p !== '') { $result[] = $p; }
		}

		return array_values(array_unique($result));
	}

	/**
	 * Does a changed path affect a watched path?
	 *
	 * True if they're the same, either is inside the other (a directory, or a
	 * submodule whose pointer moved), or the watched path is a glob that
	 * matches.
	 */
	function pushPathMatches($changed, $watched) {
		if ($changed === $watched) { return true; }
		if (str_starts_with($changed, $watched . '/')) { return true; }
		if (str_starts_with($watched, $changed . '/')) { return true; }
		if (strpbrk($watched, '*?[') !== false) {
			return fnmatch($watched, $changed) || fnmatch($watched . '/*', $changed);
		}
		return false;
	}
