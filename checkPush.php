#!/usr/bin/php
<?php
	require_once(__DIR__ . '/functions.php');

	// Get CLI Options.
	$__CLIOPTS = getopt('h', ['help', 'repo:', 'branch:', 'commit:', 'payload:', 'header:']);

	if (getOptionValue('h', 'help', NULL) !== NULL) {
		echo 'AoCBench push checker.', "\n";
		echo "\n";
		echo 'Reports whether a push affects any participants in this instance, ie', "\n";
		echo 'whether this instance needs a run.', "\n";
		echo "\n";
		echo 'Usage: ', $_SERVER['argv'][0], ' [options]', "\n";
		echo '', "\n";
		echo 'With no options, a push event (JSON, as published by scheduleUpdate.php)', "\n";
		echo 'is read from stdin.', "\n";
		echo '', "\n";
		echo 'Valid options:', "\n";
		echo '  -h, --help                    Show this help output', "\n";
		echo '      --repo <url>              Check a push to <url>', "\n";
		echo '      --branch <name>           ... to branch <name> (default: any branch,', "\n";
		echo '                                as long as it is the one tracked)', "\n";
		echo '      --commit <sha>            ... of commit <sha> (default: the latest', "\n";
		echo '                                commit on the tracked branch)', "\n";
		echo '      --payload <file>          Check a saved webhook body (JSON, or form', "\n";
		echo '                                encoded with a payload= field)', "\n";
		echo '      --header <header>         Request header to go with --payload, eg', "\n";
		echo '                                "X-GitHub-Event: push" (repeatable)', "\n";
		echo '', "\n";
		echo 'Exits 0 if this instance is affected, 1 if not, 2 for bad input.', "\n";
		die(0);
	}

	$repo = getOptionValue(NULL, 'repo', NULL);
	$payloadFile = getOptionValue(NULL, 'payload', NULL);

	if ($repo !== NULL) {
		$event = getPushRequest([], '', [], ['repo' => $repo,
		                                    'branch' => getOptionValue(NULL, 'branch', ''),
		                                    'commit' => getOptionValue(NULL, 'commit', NULL)]);
	} else if ($payloadFile !== NULL) {
		$body = @file_get_contents($payloadFile);
		if ($body === false) {
			echo 'Unable to read: ', $payloadFile, "\n";
			exit(2);
		}

		$headers = [];
		$headerOpts = getOptionValueAll(NULL, 'header', []);
		foreach ((is_array($headerOpts) ? $headerOpts : [$headerOpts]) as $h) {
			if (is_string($h) && str_contains($h, ':')) {
				[$name, $value] = explode(':', $h, 2);
				$headers[trim($name)] = trim($value);
			}
		}

		$post = [];
		if (str_starts_with(ltrim($body), 'payload=')) { parse_str($body, $post); }

		$event = getPushRequest($headers, $body, $post, []);
	} else {
		$event = json_decode(stream_get_contents(STDIN), true);
	}

	if (!is_array($event)) {
		echo 'Not a push.', "\n";
		exit(2);
	}
	if (isset($event['ignore'])) {
		echo 'Ignored: ', $event['ignore'], "\n";
		exit(1);
	}
	if (($event['event'] ?? '') != 'push' || empty($event['repos'])) {
		echo 'Not a push event.', "\n";
		exit(2);
	}

	$affected = getPushAffectedParticipants($event);
	if (empty($affected)) {
		echo 'Not affected.', "\n";
		exit(1);
	}

	foreach ($affected as $name => $reason) {
		echo $name, ': ', $reason, "\n";
	}
	exit(0);
