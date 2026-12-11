<?php
/**
 * Router for the PHP built-in web server that the RPC client transport tests start.
 *
 * | Query | Response |
 * |---|---|
 * | `status=<code>` | that HTTP status, with the echo body |
 * | `redirect=<code>` | a 302 to `?status=<code>` |
 * | `reply=json` | a JSON-RPC 2.0 result holding the request's params |
 * | `reply=xml` | an XML-RPC response holding the string `pong` |
 * | none | 200 and the echo body: the request's method, Content-Type, and body as JSON |
 */

$body = (string) file_get_contents('php://input');

if (isset($_GET['redirect'])) {
	header('Location: /?status=' . (int) $_GET['redirect'], true, 302);
	return true;
}

$reply = $_GET['reply'] ?? null;
if ($reply === 'json') {
	$request = json_decode($body, true);
	header('Content-Type: application/json');
	echo json_encode(['jsonrpc' => '2.0', 'result' => $request['params'] ?? null, 'id' => $request['id'] ?? null]);
	return true;
}
if ($reply === 'xml') {
	header('Content-Type: text/xml');
	echo '<?xml version="1.0"?><methodResponse><params><param><value><string>pong</string></value></param></params></methodResponse>';
	return true;
}

http_response_code((int) ($_GET['status'] ?? 200));
header('Content-Type: application/json');
echo json_encode([
	'method' => $_SERVER['REQUEST_METHOD'],
	'contentType' => $_SERVER['CONTENT_TYPE'] ?? null,
	'body' => $body,
]);
return true;
