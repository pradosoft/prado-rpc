<?php

/**
 * @author Robin J. Rogge <rrogge@bigpoint.net>
 * @link https://github.com/pradosoft/prado-rpc
 * @license https://github.com/pradosoft/prado/blob/master/LICENSE
 * @since 3.2.0
 */

namespace Prado\IO\Rpc;

use Prado\Exceptions\TApplicationException;
use Prado\IO\Http\TRequest;
use Prado\IO\HttpClient\THttpClient;
use Prado\Prado;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Prado\TPropertyValue;

/**
 * TRpcClient class
 *
 * TRpcClient is the base class for consuming a remote RPC server. It encodes a
 * method call, sends it as an HTTP POST through a PSR-18 HTTP client, and
 * decodes the response. Two protocols are provided by the subclasses
 * {@see TJsonRpcClient} (JSON-RPC 1.0 and 2.0) and {@see TXmlRpcClient} (XML-RPC).
 *
 * ## Calling remote methods
 *
 * Remote methods are invoked as native PHP method calls. The base class routes
 * an unknown method through `__call` in each subclass, which encodes the name
 * and arguments, performs the request, and returns the decoded result.
 *
 * ```php
 * use Prado\IO\Rpc\TRpcClient;
 *
 * // Factory: 'json' or 'xml' selects the protocol subclass.
 * $client = TRpcClient::create('json', 'https://api.example.com/rpc');
 *
 * $sum  = $client->add(2, 3);                 // POST {"method":"add","params":[2,3],...}
 * $user = $client->getUser(42);               // decoded result (array, scalar, etc.)
 *
 * // One-liner.
 * $pong = TRpcClient::create('xml', 'https://api.example.com/rpc')->ping();
 *
 * // A concrete subclass may be constructed directly.
 * $client = new \Prado\IO\Rpc\TXmlRpcClient('https://api.example.com/rpc');
 * ```
 *
 * ## Notifications
 *
 * A notification is a call whose response is ignored. Enable it with
 * {@see setIsNotification() IsNotification}; the next and every following call
 * returns `true` without decoding a response, until the flag is set back to
 * `false`.
 *
 * ```php
 * $client->setIsNotification(true);
 * $client->logEvent('user.login', $userId);   // returns true, response discarded
 * $client->setIsNotification(false);
 * ```
 *
 * ## Transport
 *
 * On PRADO 4.4 the transport is a PSR-18 client, {@see \Prado\IO\HttpClient\THttpClient}
 * by default, created on first use by {@see getHttpClient()}. Replace it with
 * {@see setHttpClient()} to set timeouts, add headers, use a
 * {@see \Prado\IO\HttpClient\TCachedHttpClient}, or use any other
 * `Psr\Http\Client\ClientInterface`.
 *
 * PRADO 4.3 has no HTTP client, so the request is posted through a PHP stream
 * ({@see performStreamRequest()}).
 *
 * ```php
 * $transport = new \Prado\IO\HttpClient\THttpClient();
 * $transport->setTimeout(5);
 * $client->setHttpClient($transport);
 * ```
 *
 * ## Error handling
 *
 * | Condition | Exception |
 * |---|---|
 * | Connection failure, timeout, or non-2xx HTTP status | {@see TRpcClientRequestException} |
 * | Server fault, or an empty or unparseable response | {@see TRpcClientResponseException} |
 *
 * ```php
 * use Prado\IO\Rpc\TRpcClientRequestException;
 * use Prado\IO\Rpc\TRpcClientResponseException;
 *
 * try {
 *     $result = $client->getUser(42);
 * } catch (TRpcClientResponseException $e) {
 *     // $e->getMessage() is the fault string; $e->getErrorCode() the fault code.
 * } catch (TRpcClientRequestException $e) {
 *     // transport-level failure; the server was not reached or returned non-2xx.
 * }
 * ```
 *
 * @author Robin J. Rogge <rrogge@bigpoint.net>
 * @since 3.2.0
 * @phpstan-consistent-constructor
 */
class TRpcClient extends \Prado\TApplicationComponent
{
	/**
	 * @var string url of the RPC server
	 */
	private string $_serverUrl;

	/**
	 * @var bool whether the request is a notification and therefore should not care about the result (default: false)
	 */
	private bool $_isNotification = false;

	/**
	 * @var ?ClientInterface PSR-18 HTTP transport, lazily created on first use.
	 */
	private ?ClientInterface $_httpClient = null;

	// magics

	/**
	 * @param string $serverUrl url to RPC server
	 * @param bool $isNotification whether requests are considered to be notifications (completely ignoring the response) (default: false)
	 */
	public function __construct(string $serverUrl, bool $isNotification = false)
	{
		$this->setServerUrl($serverUrl);
		$this->setIsNotification($isNotification);
		parent::__construct();
	}

	// methods

	/**
	 * Creates an RPC client of the given type.
	 * @param string $type protocol type key, case-insensitive (e.g. `'json'`, `'xml'`)
	 * @param string $serverUrl RPC server URL
	 * @param bool $isNotification whether requests are notifications (default: false)
	 * @throws TApplicationException when the type key does not match a known protocol
	 * @return TRpcClient
	 */
	public static function create($type, $serverUrl, $isNotification = false): self
	{
		$handler = match (strtolower((string) $type)) {
			'json' => TJsonRpcClient::class,
			'xml' => TXmlRpcClient::class,
			default => throw new TApplicationException('rpcclient_unsupported_handler', (string) $type),
		};

		return Prado::createComponent($handler, $serverUrl, $isNotification);
	}

	/**
	 * Performs the HTTP POST request.
	 *
	 * Sends the request through the {@see getHttpClient() HttpClient} on PRADO 4.4,
	 * and through {@see performStreamRequest()} on PRADO 4.3. Throws
	 * {@see TRpcClientRequestException} on both transport-level failures and
	 * non-2xx HTTP responses.
	 *
	 * @param string $serverUrl RPC server URL
	 * @param string $payload encoded request body
	 * @param string $mimeType Content-Type header value
	 * @throws TRpcClientRequestException on transport failure or non-2xx HTTP response.
	 * @return string raw response body
	 */
	protected function performRequest(string $serverUrl, string $payload, string $mimeType): string
	{
		if (!self::getHasHttpClient()) {
			return $this->performStreamRequest($serverUrl, $payload, $mimeType);
		}

		$request = new TRequest('POST', $serverUrl, ['Content-Type' => $mimeType], $payload);
		try {
			$response = $this->getHttpClient()->sendRequest($request);
		} catch (ClientExceptionInterface $e) {
			throw new TRpcClientRequestException('Request failed ("' . $e->getMessage() . '")');
		}

		$status = $response->getStatusCode();
		if ($status < 200 || $status > 299) {
			throw new TRpcClientRequestException('Request failed ("HTTP ' . $status . '")');
		}

		return (string) $response->getBody();
	}

	/**
	 * Performs the HTTP POST request through a PHP stream.
	 *
	 * This is the transport on PRADO 4.3, which has no HTTP client. The HTTP status
	 * is read from the response headers; a stream wrapper that reports no status,
	 * such as `file://`, is taken as successful.
	 *
	 * @param string $serverUrl RPC server URL
	 * @param string $payload encoded request body
	 * @param string $mimeType Content-Type header value
	 * @throws TRpcClientRequestException on transport failure or non-2xx HTTP response.
	 * @return string raw response body
	 * @since 1.1.0
	 */
	protected function performStreamRequest(string $serverUrl, string $payload, string $mimeType): string
	{
		$context = stream_context_create([
			'http' => [
				'method' => 'POST',
				'header' => 'Content-Type: ' . $mimeType,
				'content' => $payload,
				'ignore_errors' => true,
			],
		]);

		$error = null;
		set_error_handler(function (int $errno, string $errstr) use (&$error): bool {
			$error = $errstr;
			return true;
		});
		try {
			$stream = fopen($serverUrl, 'r', false, $context);
			$body = $stream === false ? false : stream_get_contents($stream);
			$headers = $stream === false ? null : (stream_get_meta_data($stream)['wrapper_data'] ?? null);
		} finally {
			if (isset($stream) && is_resource($stream)) {
				fclose($stream);
			}
			restore_error_handler();
		}
		if ($body === false) {
			throw new TRpcClientRequestException('Request failed ("' . ($error ?? 'unknown error') . '")');
		}

		$status = self::parseStatusCode(is_array($headers) ? $headers : null);
		if ($status !== null && ($status < 200 || $status > 299)) {
			throw new TRpcClientRequestException('Request failed ("HTTP ' . $status . '")');
		}

		return $body;
	}

	/**
	 * Returns the HTTP status code of the last response in a list of stream response headers.
	 * A redirect adds one status line per response, so the last status line is used.
	 * @param ?array $headers the response headers of an HTTP stream, or null when there are none
	 * @return ?int the status code, or null when the headers carry no status line
	 * @since 1.1.0
	 */
	protected static function parseStatusCode(?array $headers): ?int
	{
		$status = null;
		foreach ($headers ?? [] as $header) {
			if (preg_match('#^HTTP/\S+\s+(\d{3})#', (string) $header, $match)) {
				$status = (int) $match[1];
			}
		}
		return $status;
	}

	/**
	 * Returns whether the framework provides the PSR-18 HTTP client,
	 * {@see \Prado\IO\HttpClient\THttpClient}. PRADO 4.4 provides it; PRADO 4.3 does not.
	 * @return bool whether the HTTP client is available
	 * @since 1.1.0
	 */
	public static function getHasHttpClient(): bool
	{
		return is_a(THttpClient::class, ClientInterface::class, true);
	}

	// getter/setter

	/**
	 * @return bool whether requests are considered to be notifications (completely ignoring the response)
	 */
	public function getIsNotification(): bool
	{
		return $this->_isNotification;
	}

	/**
	 * @param bool|string $bool boolean whether the requests are considered to be notifications (completely ignoring the response) (default: false)
	 */
	public function setIsNotification($bool): void
	{
		$this->_isNotification = TPropertyValue::ensureBoolean($bool);
	}

	/**
	 * @return string url of the RPC server
	 */
	public function getServerUrl(): string
	{
		return $this->_serverUrl;
	}

	/**
	 * @param string $value url of the RPC server
	 */
	public function setServerUrl(string $value): void
	{
		$this->_serverUrl = $value;
	}

	/**
	 * Returns the PSR-18 HTTP transport, creating a {@see \Prado\IO\HttpClient\THttpClient}
	 * on first access.
	 * @throws TApplicationException when the framework has no HTTP client (PRADO 4.3).
	 * @return ClientInterface the HTTP transport
	 * @since 1.1.0
	 */
	public function getHttpClient(): ClientInterface
	{
		$this->ensureHttpClient();
		return $this->_httpClient ??= new THttpClient();
	}

	/**
	 * Replaces the PSR-18 HTTP transport; null restores the default.
	 * @param ?ClientInterface $value the HTTP transport, or null for the default
	 * @throws TApplicationException when the framework has no HTTP client (PRADO 4.3).
	 * @since 1.1.0
	 */
	public function setHttpClient(?ClientInterface $value): void
	{
		$this->ensureHttpClient();
		$this->_httpClient = $value;
	}

	/**
	 * Returns the HTTP transport.
	 * @throws TApplicationException when the framework has no HTTP client (PRADO 4.3).
	 * @return ClientInterface the HTTP transport
	 * @deprecated 1.1.0 Use {@see getHttpClient()}.
	 */
	public function getDownloader(): ClientInterface
	{
		return $this->getHttpClient();
	}

	/**
	 * Replaces the HTTP transport.
	 * @param ClientInterface $value the HTTP transport
	 * @throws TApplicationException when the framework has no HTTP client (PRADO 4.3).
	 * @deprecated 1.1.0 Use {@see setHttpClient()}.
	 */
	public function setDownloader(ClientInterface $value): void
	{
		$this->setHttpClient($value);
	}

	/**
	 * Throws when the framework has no HTTP client to send the request messages with.
	 * @throws TApplicationException when the framework has no HTTP client (PRADO 4.3).
	 * @since 1.1.0
	 */
	protected function ensureHttpClient(): void
	{
		if (!self::getHasHttpClient()) {
			throw new TApplicationException('rpcclient_httpclient_unavailable');
		}
	}
}
