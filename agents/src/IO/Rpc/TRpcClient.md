# TRpcClient

### Directories
[prado-rpc](../../../INDEX.md) / [src/IO/Rpc](./INDEX.md) / **`TRpcClient`**

## Class Info
**Location:** `src/IO/Rpc/TRpcClient.php`
**Namespace:** `Prado\IO\Rpc`
**Extends:** `Prado\TApplicationComponent`

## Overview
Base class for consuming a remote RPC server. Encodes a method call, sends it as an HTTP POST, and decodes the response. The POST goes through the PRADO HTTP client (`THttpClient`) on PRADO 4.4 and through a PHP stream on PRADO 4.3, which has no HTTP client. Subclasses `TJsonRpcClient` and `TXmlRpcClient` implement protocol-specific encode/decode in `__call`.

## Core Properties

| Member | Description |
|---|---|
| `$_serverUrl` | RPC server URL. |
| `$_isNotification` | when true, calls ignore the response and return `true` (sticky until reset). |
| `$_httpClient` | PSR-18 `ClientInterface` transport, lazily a `THttpClient` on PRADO 4.4; stays null on 4.3. |

## Core Methods

| Method | Description |
|---|---|
| `create($type, $url, $isNotification = false)` | static factory; `'json'` → `TJsonRpcClient`, `'xml'` → `TXmlRpcClient`; unknown type throws `TApplicationException`. Uses `Prado::createComponent`. |
| `performRequest($url, $payload, $mimeType)` | sends a `TRequest` POST through `getHttpClient()->sendRequest()`, or uses `performStreamRequest()` when `getHasHttpClient()` is false; throws `TRpcClientRequestException` on a `ClientExceptionInterface` or a non-2xx status. Returns the raw body. |
| `performStreamRequest($url, $payload, $mimeType)` | protected, `@since 1.1.0`. PRADO 4.3 transport: POSTs through a PHP stream (`ignore_errors`, temporary error handler). Connection failure → `Request failed ("<php warning>")`; non-2xx → `Request failed ("HTTP <code>")`; a stream with no HTTP status (`data://`, `file://`) is success. |
| `parseStatusCode(?array $headers)` | protected static, `@since 1.1.0`. Status code of the last `HTTP/…` line in the stream headers (the last wins after redirects); `null` when there is none. |
| `getHasHttpClient()` | public static, `@since 1.1.0`. `is_a(THttpClient::class, ClientInterface::class, true)`: true on PRADO 4.4, false on 4.3 and on a 4.4 snapshot without the PSR-18 client. |
| `getIsNotification()` / `setIsNotification($b)` | notification mode. |
| `getServerUrl()` / `setServerUrl($v)` | server URL. |
| `getHttpClient()` / `setHttpClient(?ClientInterface $v)` | `@since 1.1.0`. The PSR-18 transport; lazily `new THttpClient()` on first read; null restores the default. Both throw `TApplicationException` (`rpcclient_httpclient_unavailable`) on PRADO 4.3, through protected `ensureHttpClient()`. |
| `getDownloader()` / `setDownloader(ClientInterface $v)` | `@deprecated 1.1.0`. Aliases of `getHttpClient()` / `setHttpClient()`; shipped in 1.0 typed `THttpClient`. |

## Usage

```php
$client = TRpcClient::create('json', 'https://api.example.com/rpc');
$result = $client->add(2, 3);              // __call → request → decoded result
```

## Gotchas

- `__call` lives in the subclasses, not here; the base provides transport, factory, and accessors.
- Notification mode is sticky.
- Replace the transport with `setHttpClient()` (PRADO 4.4) to set timeouts, wrap in `TCachedHttpClient`, or use another PSR-18 client.
- The request header is the literal `Content-Type`, and the media types come from the `MEDIA_TYPE` constants of the subclasses, so the class references no 4.4-only `TMediaType` or `THttpHeaderName`.
- `sendRequest()` returns any status without throwing, so `performRequest()` checks 2xx itself; a `ClientExceptionInterface` becomes `TRpcClientRequestException`.
- `phpstan.neon.dist` ignores the `class.notFound` errors for `THttpClient`, `TRequest`, and the `Psr\Http` interfaces in this file, which appear against PRADO 4.3.
- `create()` is `: self` and resolves the handler from FQN class constants; subclasses override `create()` as `: static` via `Prado::createComponent(static::class, …)`.

## See Also
- [`TJsonRpcClient`](./TJsonRpcClient.md) · [`TXmlRpcClient`](./TXmlRpcClient.md)
- [`TRpcClientRequestException`](./TRpcClientRequestException.md) · [`TRpcClientResponseException`](./TRpcClientResponseException.md)
- [Client guide](../../../../docs/client.md)
