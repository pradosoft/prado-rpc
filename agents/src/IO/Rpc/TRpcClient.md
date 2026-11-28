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
| `$_downloader` | `THttpClient` transport, lazily created on PRADO 4.4; stays null on 4.3. |

## Core Methods

| Method | Description |
|---|---|
| `create($type, $url, $isNotification = false)` | static factory; `'json'` → `TJsonRpcClient`, `'xml'` → `TXmlRpcClient`; unknown type throws `TApplicationException`. Uses `Prado::createComponent`. |
| `performRequest($url, $payload, $mimeType)` | POSTs via `getDownloader()`, or via `performStreamRequest()` when no downloader is set and `getHasHttpClient()` is false; throws `TRpcClientRequestException` on transport failure or non-2xx. Returns the raw body. |
| `performStreamRequest($url, $payload, $mimeType)` | protected, `@since 1.1.0`. PRADO 4.3 transport: POSTs through a PHP stream (`ignore_errors`, temporary error handler). Connection failure → `Request failed ("<php warning>")`; non-2xx → `Request failed ("HTTP <code>")`; a stream with no HTTP status (`data://`, `file://`) is success. |
| `parseStatusCode(?array $headers)` | protected static, `@since 1.1.0`. Status code of the last `HTTP/…` line in the stream headers (the last wins after redirects); `null` when there is none. |
| `getHasHttpClient()` | public static, `@since 1.1.0`. `class_exists(THttpClient::class)`: true on PRADO 4.4, false on 4.3. |
| `getIsNotification()` / `setIsNotification($b)` | notification mode. |
| `getServerUrl()` / `setServerUrl($v)` | server URL. |
| `getDownloader()` / `setDownloader($v)` | the `THttpClient` transport; lazily `THttpClient::create()` on first read. On PRADO 4.3, `getDownloader()` throws `TApplicationException` (`rpcclient_httpclient_unavailable`) and `setDownloader()` needs 4.4. |

## Usage

```php
$client = TRpcClient::create('json', 'https://api.example.com/rpc');
$result = $client->add(2, 3);              // __call → request → decoded result
```

## Gotchas

- `__call` lives in the subclasses, not here; the base provides transport, factory, and accessors.
- Notification mode is sticky.
- Replace the transport with `setDownloader()` (PRADO 4.4) to set timeouts or wrap in `TCachedHttpClient`.
- The request header is the literal `Content-Type`, and the media types come from the `MEDIA_TYPE` constants of the subclasses, so the class references no 4.4-only `TMediaType` or `THttpHeaderName`.
- With a downloader set, `performRequest()` uses it on either PRADO line; `THttpClientException` becomes `TRpcClientRequestException`.
- `phpstan.neon.dist` ignores the `THttpClient` `class.notFound` errors in this file, which appear against PRADO 4.3.
- `create()` is `: self` and resolves the handler from FQN class constants; subclasses override `create()` as `: static` via `Prado::createComponent(static::class, …)`.

## See Also
- [`TJsonRpcClient`](./TJsonRpcClient.md) · [`TXmlRpcClient`](./TXmlRpcClient.md)
- [`TRpcClientRequestException`](./TRpcClientRequestException.md) · [`TRpcClientResponseException`](./TRpcClientResponseException.md)
- [Client guide](../../../../docs/client.md)
