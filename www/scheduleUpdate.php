<?php
	require_once(__DIR__ . '/functions.php');

	if (!$enableScheduledUpdates) { die('FAIL'. "\n"); }

	use PhpAmqpLib\Connection\AMQPStreamConnection;
	use PhpAmqpLib\Message\AMQPMessage;

	// See $scheduleMode in config.php.
	//
	// Self-triggering schedules the instance in the URL. A push request (webhook
	// or ?repo=) is passed on to the runner, which works out which instances it
	// affects (see checkPush.php).
	$force = isset($_REQUEST['force']);
	$push = $force ? null : getPushRequest(function_exists('getallheaders') ? getallheaders() : [], file_get_contents('php://input'), $_POST, $_GET);

	$selfTrigger = $force || in_array($scheduleMode, ['selftrigger', 'both']);
	$smart = !$force && in_array($scheduleMode, ['smart', 'both']) && isset($push['event']);

	$done = [];
	if ($selfTrigger || $smart) {
		$connection = new AMQPStreamConnection($rabbitmq['server'], $rabbitmq['port'], $rabbitmq['username'], $rabbitmq['password'], $rabbitmq['vhost']);
		$channel = $connection->channel();

		$channel->exchange_declare('events', 'topic', false, false, false);

		if ($selfTrigger) {
			$msg = new AMQPMessage(json_encode(['event' => 'run-instance', 'instance' => $instanceid]));
			$channel->basic_publish($msg, 'events', 'event.run-instance');

			if (isset($instanceid) && !empty($instanceid) && file_exists($schedulerStateFile)) {
				$schedulerState = json_decode(file_get_contents($schedulerStateFile), true);
				$schedulerState[$instanceid]['time'] = time();
				file_put_contents($schedulerStateFile, json_encode($schedulerState));
			}

			$done[] = 'scheduled ' . $instanceid;
		}

		if ($smart) {
			// No 'instance' key, so that older consumers don't treat this as a run request.
			$push['via'] = $instanceid;
			$msg = new AMQPMessage(json_encode($push));
			$channel->basic_publish($msg, 'events', 'event.push');

			$done[] = 'push queued for ' . $push['repos'][0];
		}
	}

	if (empty($done)) {
		$done[] = isset($push['ignore']) ? 'ignored (' . $push['ignore'] . ')' : 'nothing to do';
	}

	echo 'OK: ', implode(', ', $done), "\n";
