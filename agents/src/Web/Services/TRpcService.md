# TRpcService

### Directories
[prado-rpc](../../../INDEX.md) / [src/Web/Services](./INDEX.md) / **`TRpcService`**

## Class Info
**Location:** `src/Web/Services/TRpcService.php`
**Namespace:** `Prado\Web\Services`
**Extends:** `Prado\TService`

## Overview
The PRADO service that exposes an API over JSON-RPC and XML-RPC. On each request it resolves the API provider by id, verifies the method is POST, reads `Content-Type`, selects the protocol, instantiates the provider, and writes the encoded response.

## Core Properties

| Member | Description |
|---|---|
| `$protocolHandlers` | `array` mime → protocol class. Holds FQNs: `TJsonRpcProtocol::MEDIA_TYPE => TJsonRpcProtocol::class`, `TXmlRpcProtocol::MEDIA_TYPE => TXmlRpcProtocol::class`. |
| `$apiProviders` | `array` of configured provider descriptors, keyed by id. |
| `BASE_API_PROVIDER` | const; every provider must extend `TRpcApiProvider`. |
| `BASE_RPC_SERVER` | const; default server class `TRpcServer`. |

## Core Methods

| Method | Description |
|---|---|
| `init($config)` | Parses `<rpcapi>` / `apis` config via `loadConfig()`. |
| `loadConfig($config)` | Reads provider descriptors from XML element or PHP array. |
| `run()` | Resolves provider id, checks POST, reads `Content-Type`, selects protocol, dispatches, writes response. |
| `createApiProvider(TRpcProtocol $handler, $providerId)` | Resolves provider + server class via `resolveClass()`, instantiates the provider with its server, applies extra properties. |
| `resolveClass(string $class)` | protected, `@since 1.1.0`. `Prado::usingClass()` result, with an autoload fallback: a namespaced class that `usingClass()` returns null for (not loaded yet, e.g. Composer-autoloaded) is resolved with `class_exists()`. Returns `null\|false\|string`. |

## Configuration

```xml
<service id="rpc" class="Prado\Web\Services\TRpcService">
    <rpcapi id="customers" class="Application.Api.CustomersApi" />
</service>
```

```php
'services' => ['rpc' => [
    'class' => 'Prado\Web\Services\TRpcService',
    'apis'  => ['customers' => ['class' => 'Application\Api\CustomersApi']],
]],
```

Per-provider `server="…"` overrides the default `TRpcServer`.

## Dispatch rules

- `EnableCsrfValidation` (inherited from `TService`, off by default) on and a POST without a valid CSRF token → `THttpException` 400 (`service_csrf_token_invalid`), via `ensureCsrfToken()` at the start of `run()`. PRADO 4.4 only: PRADO 4.3 has no such property, and `run()` calls `ensureCsrfToken()` only when the method exists.
- Non-POST request → `THttpException` 405, with an `Allow: POST` response header (`appendHeader('Allow: POST')`).
- Missing/unknown provider id → 400 / 404.
- Missing `Content-Type` → 415; unsupported type → 415.
- `application/json` → `TJsonRpcProtocol`; `text/xml` → `TXmlRpcProtocol`.

## Gotchas

- `$protocolHandlers` is FQN-keyed, so protocol instantiation works under pure PSR-4; the class map is not required at runtime.
- Provider/server class names come from app config and resolve through `resolveClass()`: `Prado::usingClass()` (dot, short, or loaded FQN), then autoload for a namespaced class. Before 1.1.0, a Composer-autoloaded provider and the not-yet-loaded default `Prado\Web\Services\TRpcServer` were rejected with `rpcservice_apiprovider_invalid` / `rpcservice_rpcserver_invalid`.
- Error codes are `rpcservice_*` in `config/messages.txt`. A quoted placeholder is written `"{0}"`, which reads the same under PRADO 4.3 (plain `{0}` substitution) and 4.4 (ICU MessageFormat).

## See Also
- [`TRpcServer`](./TRpcServer.md) · [`TRpcApiProvider`](./TRpcApiProvider.md) · [`TRpcProtocol`](./TRpcProtocol.md)
- [Server guide](../../../../docs/server.md)
