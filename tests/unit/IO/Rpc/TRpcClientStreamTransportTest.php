<?php

use Prado\IO\HttpClient\THttpClient;
use Prado\IO\Rpc\TRpcClient;
use Prado\IO\Rpc\TRpcClientRequestException;

/**
 * Exposes the stream transport of TRpcClient.
 */
class StreamExposedTRpcClient extends TRpcClient
{
	public function exposePerformRequest(string $serverUrl, string $payload, string $mimeType): string
	{
		return $this->performRequest($serverUrl, $payload, $mimeType);
	}

	public function exposePerformStreamRequest(string $serverUrl, string $payload, string $mimeType): string
	{
		return $this->performStreamRequest($serverUrl, $payload, $mimeType);
	}

	public static function exposeParseStatusCode(?array $headers): ?int
	{
		return static::parseStatusCode($headers);
	}
}

/**
 * Tests the RPC client transports against a local PHP built-in web server.
 *
 * PRADO 4.3 has no HTTP client, so TRpcClient posts through a PHP stream there; PRADO 4.4
 * posts through THttpClient. The stream transport is tested on both lines, and
 * performRequest() is tested with the transport of the installed line.
 */
class TRpcClientStreamTransportTest extends PHPUnit\Framework\TestCase
{
	/** @var resource|null the built-in web server process */
	private static $server;

	private static string $baseUrl;

	public static function setUpBeforeClass(): void
	{
		$socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
		if ($socket === false) {
			throw new RuntimeException("No free port for the test web server: {$errstr}");
		}
		$name = (string) stream_socket_get_name($socket, false);
		fclose($socket);
		$port = (int) substr($name, strrpos($name, ':') + 1);

		$null = DIRECTORY_SEPARATOR === '\\' ? 'NUL' : '/dev/null';
		$router = dirname(__DIR__, 3) . '/test_tools/rpc_echo_router.php';
		self::$server = proc_open(
			[PHP_BINARY, '-S', '127.0.0.1:' . $port, $router],
			[0 => ['file', $null, 'r'], 1 => ['file', $null, 'w'], 2 => ['file', $null, 'w']],
			$pipes
		);
		self::$baseUrl = 'http://127.0.0.1:' . $port . '/';

		for ($i = 0; $i < 100; $i++) {
			$probe = @fsockopen('127.0.0.1', $port, $errno, $errstr, 0.1);
			if ($probe !== false) {
				fclose($probe);
				return;
			}
			usleep(50000);
		}
		throw new RuntimeException('The test web server did not start.');
	}

	public static function tearDownAfterClass(): void
	{
		if (is_resource(self::$server)) {
			proc_terminate(self::$server);
			proc_close(self::$server);
		}
		self::$server = null;
	}

	private function client(): StreamExposedTRpcClient
	{
		return new StreamExposedTRpcClient(self::$baseUrl);
	}

	// ── performStreamRequest ──────────────────────────────────────────────────

	public function testStreamRequestPostsThePayloadWithItsContentType(): void
	{
		$echo = json_decode($this->client()->exposePerformStreamRequest(self::$baseUrl, 'the-payload', 'text/xml'), true);
		$this->assertSame('POST', $echo['method']);
		$this->assertSame('text/xml', $echo['contentType']);
		$this->assertSame('the-payload', $echo['body']);
	}

	public function testStreamRequestThrowsOnAnHttpErrorStatus(): void
	{
		$this->expectException(TRpcClientRequestException::class);
		$this->expectExceptionMessage('Request failed ("HTTP 503")');
		$this->client()->exposePerformStreamRequest(self::$baseUrl . '?status=503', 'payload', 'application/json');
	}

	public function testStreamRequestAcceptsAnyTwoHundredStatus(): void
	{
		$echo = json_decode($this->client()->exposePerformStreamRequest(self::$baseUrl . '?status=201', 'payload', 'application/json'), true);
		$this->assertSame('payload', $echo['body']);
	}

	public function testStreamRequestUsesTheStatusOfTheLastRedirectResponse(): void
	{
		$this->expectException(TRpcClientRequestException::class);
		$this->expectExceptionMessage('Request failed ("HTTP 404")');
		$this->client()->exposePerformStreamRequest(self::$baseUrl . '?redirect=404', 'payload', 'application/json');
	}

	public function testStreamRequestThrowsOnAConnectionFailure(): void
	{
		$this->expectException(TRpcClientRequestException::class);
		$this->expectExceptionMessageMatches('/^Request failed \("(?!unknown error).+"\)$/');
		$this->client()->exposePerformStreamRequest('http://127.0.0.1:1/', 'payload', 'application/json');
	}

	public function testStreamRequestReadsAStreamWithoutAnHttpStatus(): void
	{
		$this->assertSame('hello', $this->client()->exposePerformStreamRequest('data://text/plain,hello', 'payload', 'text/plain'));
	}

	public function testStreamRequestRestoresTheErrorHandler(): void
	{
		$handler = static fn (): bool => false;
		set_error_handler($handler);
		try {
			try {
				$this->client()->exposePerformStreamRequest('http://127.0.0.1:1/', 'payload', 'application/json');
			} catch (TRpcClientRequestException) {
			}
			$this->assertSame($handler, set_error_handler(null));
		} finally {
			restore_error_handler();
			restore_error_handler();
		}
	}

	// ── parseStatusCode ───────────────────────────────────────────────────────

	public static function statusHeaderProvider(): array
	{
		return [
			'no headers' => [null, null],
			'empty headers' => [[], null],
			'no status line' => [['Content-Type: text/plain'], null],
			'one response' => [['HTTP/1.1 200 OK', 'Content-Type: text/plain'], 200],
			'HTTP/2' => [['HTTP/2 201'], 201],
			'redirected' => [['HTTP/1.1 302 Found', 'Location: /x', 'HTTP/1.0 404 Not Found'], 404],
		];
	}

	#[\PHPUnit\Framework\Attributes\DataProvider('statusHeaderProvider')]
	public function testParseStatusCodeReadsTheLastStatusLine(?array $headers, ?int $expected): void
	{
		$this->assertSame($expected, StreamExposedTRpcClient::exposeParseStatusCode($headers));
	}

	// ── performRequest with the transport of the installed PRADO line ─────────

	public function testHasHttpClientMatchesTheFramework(): void
	{
		$this->assertSame(is_a(THttpClient::class, \Psr\Http\Client\ClientInterface::class, true), TRpcClient::getHasHttpClient());
	}

	public function testPerformRequestPostsThroughTheDefaultTransport(): void
	{
		$echo = json_decode($this->client()->exposePerformRequest(self::$baseUrl, '{"a":1}', 'application/json'), true);
		$this->assertSame('POST', $echo['method']);
		$this->assertSame('application/json', $echo['contentType']);
		$this->assertSame('{"a":1}', $echo['body']);
	}

	public function testPerformRequestThrowsOnAnHttpErrorStatus(): void
	{
		$this->expectException(TRpcClientRequestException::class);
		$this->expectExceptionMessage('HTTP 500');
		$this->client()->exposePerformRequest(self::$baseUrl . '?status=500', 'payload', 'application/json');
	}

	public function testJsonRpcClientCallsTheServer(): void
	{
		$this->assertSame([2, 3], TRpcClient::create('json', self::$baseUrl . '?reply=json')->add(2, 3));
	}

	public function testXmlRpcClientCallsTheServer(): void
	{
		$this->assertSame('pong', TRpcClient::create('xml', self::$baseUrl . '?reply=xml')->ping());
	}
}
