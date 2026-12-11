<?php

use Prado\Exceptions\TApplicationException;
use Prado\IO\Http\TResponse;
use Prado\IO\HttpClient\THttpClient;
use Prado\IO\HttpClient\THttpClientException;
use Prado\IO\HttpClient\THttpNetworkException;
use Prado\IO\Rpc\TJsonRpcClient;
use Prado\IO\Rpc\TRpcClient;
use Prado\IO\Rpc\TRpcClientRequestException;
use Prado\IO\Rpc\TXmlRpcClient;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

// ── Mock HTTP transport ───────────────────────────────────────────────────────

// PRADO 4.3 has no HTTP client, so the mock is declared only where the PSR-18 client exists.
if (TRpcClient::getHasHttpClient()) {
	/**
	 * Recording PSR-18 client for TRpcClient transport tests.
	 */
	class RpcMockHttpClient implements ClientInterface
	{
		/** @var RequestInterface[] the requests sent, in order */
		public array $calls = [];
		public ?ClientExceptionInterface $throwException = null;
		public ResponseInterface $response;

		public function __construct(?ResponseInterface $response = null)
		{
			$this->response = $response ?? new TResponse(200);
		}

		public function sendRequest(RequestInterface $request): ResponseInterface
		{
			$this->calls[] = $request;
			if ($this->throwException !== null) {
				throw $this->throwException;
			}
			return $this->response;
		}
	}
}

// ── Testable subclasses ───────────────────────────────────────────────────────

/**
 * Exposes performRequest for real-transport tests.
 */
class ExposedTRpcClient extends TRpcClient
{
	public function exposePerformRequest(string $serverUrl, string $payload, string $mimeType): string
	{
		return $this->performRequest($serverUrl, $payload, $mimeType);
	}
}

/**
 * Intercepts performRequest for higher-level tests.
 */
class TestableTRpcClient extends TRpcClient
{
	public array $calls = [];
	public ?string $nextResponse = null;
	public bool $shouldFail = false;

	protected function performRequest(string $serverUrl, string $payload, string $mimeType): string
	{
		$this->calls[] = compact('serverUrl', 'payload', 'mimeType');
		if ($this->shouldFail) {
			throw new TRpcClientRequestException('Request failed ("HTTP/1.1 503 Service Unavailable")');
		}
		return (string) ($this->nextResponse ?? '');
	}
}

// ── TRpcClientTest ────────────────────────────────────────────────────────────

/**
 * Tests for TRpcClient — properties, factory, HttpClient, and performRequest.
 */
class TRpcClientTest extends PHPUnit\Framework\TestCase
{
	private TestableTRpcClient $client;

	protected function setUp(): void
	{
		$this->client = new TestableTRpcClient('http://example.test/rpc');
	}

	/**
	 * Ends a test of the HTTP client transport on PRADO 4.3, which has no HTTP client,
	 * after it has asserted that the HttpClient is unavailable there.
	 */
	private function requireHttpClient(): void
	{
		if (!TRpcClient::getHasHttpClient()) {
			$this->expectException(TApplicationException::class);
			$this->expectExceptionMessage('requires PRADO 4.4');
			$this->client->getHttpClient();
		}
	}

	/**
	 * Returns a client whose transport is a mock answering with the given response.
	 */
	private function createMockedClient(?ResponseInterface $response, ?RpcMockHttpClient &$mock): ExposedTRpcClient
	{
		$mock = new RpcMockHttpClient($response);
		$client = new ExposedTRpcClient('http://example.test/rpc');
		$client->setHttpClient($mock);
		return $client;
	}

	// ── Constructor ───────────────────────────────────────────────────────────

	public function testConstructorSetsServerUrl(): void
	{
		$this->assertSame('http://example.test/rpc', $this->client->getServerUrl());
	}

	public function testConstructorDefaultIsNotificationFalse(): void
	{
		$this->assertFalse($this->client->getIsNotification());
	}

	public function testConstructorSetsIsNotification(): void
	{
		$c = new TestableTRpcClient('http://example.test/rpc', true);
		$this->assertTrue($c->getIsNotification());
	}

	// ── getServerUrl / setServerUrl ───────────────────────────────────────────

	public function testSetServerUrlUpdatesValue(): void
	{
		$this->client->setServerUrl('http://other.test/api');
		$this->assertSame('http://other.test/api', $this->client->getServerUrl());
	}

	// ── getIsNotification / setIsNotification ─────────────────────────────────

	public function testSetIsNotificationTrue(): void
	{
		$this->client->setIsNotification(true);
		$this->assertTrue($this->client->getIsNotification());
	}

	public function testSetIsNotificationFalse(): void
	{
		$this->client->setIsNotification(true);
		$this->client->setIsNotification(false);
		$this->assertFalse($this->client->getIsNotification());
	}

	public function testSetIsNotificationCoercesStringTrue(): void
	{
		$this->client->setIsNotification('1');
		$this->assertTrue($this->client->getIsNotification());
	}

	public function testSetIsNotificationCoercesStringFalse(): void
	{
		$this->client->setIsNotification(true);
		$this->client->setIsNotification('0');
		$this->assertFalse($this->client->getIsNotification());
	}

	// ── getHttpClient / setHttpClient ─────────────────────────────────────────

	public function testGetHttpClientReturnsHttpClient(): void
	{
		$this->requireHttpClient();
		$this->assertInstanceOf(THttpClient::class, $this->client->getHttpClient());
	}

	public function testGetHttpClientReturnsSameInstanceOnRepeatCalls(): void
	{
		$this->requireHttpClient();
		$first = $this->client->getHttpClient();
		$this->assertSame($first, $this->client->getHttpClient());
	}

	public function testSetHttpClientReplacesHttpClient(): void
	{
		$this->requireHttpClient();
		$mock = new RpcMockHttpClient();
		$this->client->setHttpClient($mock);
		$this->assertSame($mock, $this->client->getHttpClient());
	}

	public function testSetHttpClientNullRestoresDefault(): void
	{
		$this->requireHttpClient();
		$this->client->setHttpClient(new RpcMockHttpClient());
		$this->client->setHttpClient(null);
		$this->assertInstanceOf(THttpClient::class, $this->client->getHttpClient());
	}

	public function testSetHttpClientThrowsWithoutHttpClient(): void
	{
		if (TRpcClient::getHasHttpClient()) {
			$this->client->setHttpClient(null);
			$this->assertInstanceOf(THttpClient::class, $this->client->getHttpClient());
			return;
		}
		$this->expectException(TApplicationException::class);
		$this->expectExceptionMessage('requires PRADO 4.4');
		$this->client->setHttpClient(null);
	}

	public function testGetDownloaderIsHttpClient(): void
	{
		$this->requireHttpClient();
		$this->assertSame($this->client->getHttpClient(), $this->client->getDownloader());
	}

	public function testSetDownloaderSetsHttpClient(): void
	{
		$this->requireHttpClient();
		$mock = new RpcMockHttpClient();
		$this->client->setDownloader($mock);
		$this->assertSame($mock, $this->client->getHttpClient());
	}

	// ── create() factory ──────────────────────────────────────────────────────

	public function testCreateReturnsJsonClientForLowercaseType(): void
	{
		$c = TRpcClient::create('json', 'http://example.test/rpc');
		$this->assertInstanceOf(TJsonRpcClient::class, $c);
	}

	public function testCreateReturnsXmlClientForLowercaseType(): void
	{
		$c = TRpcClient::create('xml', 'http://example.test/rpc');
		$this->assertInstanceOf(TXmlRpcClient::class, $c);
	}

	public function testCreateIsCaseInsensitiveForJson(): void
	{
		$c = TRpcClient::create('JSON', 'http://example.test/rpc');
		$this->assertInstanceOf(TJsonRpcClient::class, $c);
	}

	public function testCreateIsCaseInsensitiveForXml(): void
	{
		$c = TRpcClient::create('XML', 'http://example.test/rpc');
		$this->assertInstanceOf(TXmlRpcClient::class, $c);
	}

	public function testCreateSetsServerUrl(): void
	{
		$c = TRpcClient::create('json', 'http://factory.test/rpc');
		$this->assertSame('http://factory.test/rpc', $c->getServerUrl());
	}

	public function testCreatePropagatesIsNotificationTrue(): void
	{
		$c = TRpcClient::create('json', 'http://example.test/rpc', true);
		$this->assertTrue($c->getIsNotification());
	}

	public function testCreatePropagatesIsNotificationDefault(): void
	{
		$c = TRpcClient::create('json', 'http://example.test/rpc');
		$this->assertFalse($c->getIsNotification());
	}

	public function testCreateThrowsForUnknownType(): void
	{
		$this->expectException(TApplicationException::class);
		TRpcClient::create('soap', 'http://example.test/rpc');
	}

	public function testCreateWithEmptyStringTypeThrows(): void
	{
		$this->expectException(TApplicationException::class);
		TRpcClient::create('', 'http://example.test/rpc');
	}

	public function testCreateWithMixedCaseTypeWorks(): void
	{
		$c = TRpcClient::create('Json', 'http://example.test/rpc');
		$this->assertInstanceOf(TJsonRpcClient::class, $c);
	}

	// ── performRequest — PSR-18 transport via RpcMockHttpClient ──────────────

	public function testPerformRequestReturnsBodyOnSuccess(): void
	{
		$this->requireHttpClient();
		$client = $this->createMockedClient(new TResponse(200, [], 'response-body'), $mock);
		$result = $client->exposePerformRequest('http://example.test/rpc', 'payload', 'application/json');
		$this->assertSame('response-body', $result);
	}

	public function testPerformRequestAcceptsAny2xxStatus(): void
	{
		$this->requireHttpClient();
		$client = $this->createMockedClient(new TResponse(299, [], 'edge'), $mock);
		$this->assertSame('edge', $client->exposePerformRequest('http://example.test/rpc', 'payload', 'application/json'));
	}

	public function testPerformRequestSendsPostToServerUrl(): void
	{
		$this->requireHttpClient();
		$client = $this->createMockedClient(null, $mock);
		$client->exposePerformRequest('http://example.test/rpc/path?q=1', 'payload', 'application/json');
		$this->assertCount(1, $mock->calls);
		$this->assertSame('POST', $mock->calls[0]->getMethod());
		$this->assertSame('http://example.test/rpc/path?q=1', (string) $mock->calls[0]->getUri());
	}

	public function testPerformRequestSendsContentTypeHeader(): void
	{
		$this->requireHttpClient();
		$client = $this->createMockedClient(null, $mock);
		$client->exposePerformRequest('http://example.test/rpc', 'payload', 'text/xml');
		$this->assertSame('text/xml', $mock->calls[0]->getHeaderLine('Content-Type'));
	}

	public function testPerformRequestForwardsPayload(): void
	{
		$this->requireHttpClient();
		$client = $this->createMockedClient(null, $mock);
		$client->exposePerformRequest('http://example.test/rpc', 'my-payload', 'application/json');
		$this->assertSame('my-payload', (string) $mock->calls[0]->getBody());
	}

	public function testPerformRequestThrowsOnTransportFailure(): void
	{
		$this->requireHttpClient();
		$client = $this->createMockedClient(null, $mock);
		$mock->throwException = new THttpClientException('connection refused');
		try {
			$client->exposePerformRequest('http://example.test/rpc', 'payload', 'application/json');
			$this->fail('Expected TRpcClientRequestException');
		} catch (TRpcClientRequestException $e) {
			$this->assertStringContainsString('Request failed', $e->getMessage());
			$this->assertStringContainsString('connection refused', $e->getMessage());
		}
	}

	public function testPerformRequestThrowsOnNetworkFailure(): void
	{
		$this->requireHttpClient();
		$client = $this->createMockedClient(null, $mock);
		$client->setHttpClient(new class () implements ClientInterface {
			public function sendRequest(RequestInterface $request): ResponseInterface
			{
				throw new THttpNetworkException($request, 'timeout');
			}
		});
		$this->expectException(TRpcClientRequestException::class);
		$client->exposePerformRequest('http://example.test/rpc', 'payload', 'application/json');
	}

	public function testPerformRequestThrowsOnHttpError(): void
	{
		$this->requireHttpClient();
		$client = $this->createMockedClient(new TResponse(503, [], 'Service Unavailable'), $mock);
		$this->expectException(TRpcClientRequestException::class);
		$client->exposePerformRequest('http://example.test/rpc', 'payload', 'application/json');
	}

	public function testPerformRequestThrowsOnRedirectStatus(): void
	{
		$this->requireHttpClient();
		$client = $this->createMockedClient(new TResponse(302, ['Location' => '/elsewhere']), $mock);
		$this->expectException(TRpcClientRequestException::class);
		$client->exposePerformRequest('http://example.test/rpc', 'payload', 'application/json');
	}

	public function testPerformRequestThrowsExceptionMessageContainsStatusCode(): void
	{
		$this->requireHttpClient();
		$client = $this->createMockedClient(new TResponse(404), $mock);
		try {
			$client->exposePerformRequest('http://example.test/rpc', 'payload', 'application/json');
			$this->fail('Expected TRpcClientRequestException');
		} catch (TRpcClientRequestException $e) {
			$this->assertStringContainsString('HTTP 404', $e->getMessage());
		}
	}
}
