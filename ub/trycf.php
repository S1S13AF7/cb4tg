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
		curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
		curl_setopt($ch, CURLOPT_TIMEOUT, $timeout);
		curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, $timeout);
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

cb_ok([
	'status' => 'ok',
	'url'    => $cf_url
]);
