<?php
# кодування UTF-8
cb_require_trusted($userbot);

$metrics_host = '127.0.0.1';
$metrics_port = 20241;

if (!empty($object['port'])) {
	$req_port = (int)$object['port'];
	if ($req_port > 1024 && $req_port <= 65535) {
		$metrics_port = $req_port;
	}
}

function cf_fetch_local($url, $timeout = 2) {
	if (function_exists('curl_init')) {
		$ch = curl_init($url);
		curl_setopt_array($ch, [
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_TIMEOUT        => $timeout,
			CURLOPT_CONNECTTIMEOUT => $timeout,
			CURLOPT_PROXY          => '',
			CURLOPT_NOPROXY        => '*',
		]);
		$res = curl_exec($ch);
		curl_close($ch);
		return ($res !== false) ? (string)$res : '';
	}
	$ctx = stream_context_create([
		'http' => [
			'method'  => 'GET',
			'timeout' => $timeout
		]
	]);
	$res = @file_get_contents($url, false, $ctx);
	return ($res !== false) ? (string)$res : '';
}

function cf_probe_cb($cf_base, $timeout = 3) {
	$script = isset($_SERVER['SCRIPT_NAME']) ? (string)$_SERVER['SCRIPT_NAME'] : '/tg/cb.php';
	if ($script === '' || $script[0] !== '/') {
		$script = '/' . ltrim($script, '/');
	}
	$target = rtrim($cf_base, '/') . $script;
	$body   = json_encode([
		'method' => 'ping',
		'object' => []
	]);

	if (function_exists('curl_init')) {
		$ch = curl_init($target);
		curl_setopt_array($ch, [
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_POST           => true,
			CURLOPT_POSTFIELDS     => $body,
			CURLOPT_FOLLOWLOCATION => false,
			CURLOPT_CONNECTTIMEOUT => 2,
			CURLOPT_TIMEOUT        => $timeout,
			CURLOPT_HTTPHEADER     => [
				'Content-Type: application/json; charset=utf-8',
				'Cache-Control: no-cache'
			],
		]);
		$raw  = curl_exec($ch);
		$code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
		curl_close($ch);
		if ($raw === false || $code !== 200) {
			return false;
		}
	} else {
		$ctx = stream_context_create([
			'http' => [
				'method'          => 'POST',
				'timeout'         => $timeout,
				'ignore_errors'   => true,
				'follow_location' => 0,
				'header'          => "Content-Type: application/json; charset=utf-8\r\nCache-Control: no-cache\r\n",
				'content'         => $body,
			]
		]);
		$raw = @file_get_contents($target, false, $ctx);
		$st  = isset($http_response_header[0]) ? (string)$http_response_header[0] : '';
		if ($raw === false || !preg_match('~\s200(?:\s|$)~', $st)) {
			return false;
		}
	}

	$data = json_decode(ltrim((string)$raw, "\xEF\xBB\xBF \t\r\n"), true);
	return is_array($data) && isset($data['response']) && $data['response'] === 'ok';
}

$base_url = 'http://' . $metrics_host . ':' . $metrics_port;
$cf_url   = '';
$rx_host  = '/^[a-z0-9-]+\.trycloudflare\.com$/';
$rx_full  = '/https:\/\/[a-z0-9-]+\.trycloudflare\.com/';

$raw_qt = cf_fetch_local($base_url . '/quicktunnel', 2);
if ($raw_qt !== '') {
	$qt_data = json_decode($raw_qt, true);
	if (is_array($qt_data) && !empty($qt_data['hostname'])) {
		$host = strtolower(trim((string)$qt_data['hostname']));
		if (preg_match($rx_host, $host)) {
			$cf_url = 'https://' . $host;
		}
	}
}

if ($cf_url === '') {
	$raw_met = cf_fetch_local($base_url . '/metrics', 2);
	if ($raw_met !== '' && preg_match($rx_full, $raw_met, $m)) {
		$cf_url = strtolower($m[0]);
	}
}

if ($cf_url === '') {
	cb_error('cf tunnel offline', 30);
}

if (!cf_probe_cb($cf_url, 3)) {
	cb_error('cf tunnel dead', 31);
}

cb_ok([
	'status' => 'ok',
	'url'    => $cf_url
]);
