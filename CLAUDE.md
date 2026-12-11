# CLAUDE.md

This file provides guidance to Agents when working with code in this repository.

## What This Is

**prado-rpc** is a PRADO 4 extension that adds **JSON-RPC** (1.0/2.0) and **XML-RPC** to the [PRADO framework](https://github.com/pradosoft/prado), as both a server-side web service and client classes. All source lives under `src/` (PSR-4 namespace `Prado\`, split between `Prado\Web\Services` for the server side and `Prado\IO\Rpc` for the client side). Tests mirror that under `tests/unit/`. Current release: **1.0.1**; next release: **1.1.0**. The package has its own `1.x` release line, independent of the PRADO version, tagged without a `v` prefix (`1.0`, `1.0.1`); patch releases carry backward-compatible fixes. One code base supports PRADO 4.3.3 and PRADO 4.4.0.

The classes originated in the PRADO framework (since PRADO 3.2). PRADO 4.3.3 and 4.4 remove them, so an application that uses RPC requires this package on either line. The server namespace (`Prado\Web\Services`) is unchanged. The clients were `Prado\Util\*` in PRADO 4.3 and are `Prado\IO\Rpc\*` here (`TRpcClientTypesEnumerable` is gone).

## Commands

```bash
# Code style (tabs, PSR-12) — check, then fix
vendor/bin/php-cs-fixer fix --dry-run src/
vendor/bin/php-cs-fixer fix src/

# Static analysis
vendor/bin/phpstan analyse src/ --memory-limit=512M

# Unit tests
composer unittest        # vendor/bin/phpunit --testsuite unit
```

### Full Check (required before git commit)

Run these in order — all must pass:

1. `php -l` on changed files
2. `vendor/bin/php-cs-fixer fix --dry-run src/`
3. `vendor/bin/phpstan analyse src/ --memory-limit=512M`
4. `composer unittest`

> **Never add or change phpunit command options** — run only the `unittest` script. When testing one class/cluster, use `--filter <name>`.

## Architecture

### Server side — `Prado\Web\Services` (`src/Web/Services/`)

Request flow: `TRpcService → TRpcServer → TRpcProtocol → TRpcApiProvider`

| Class | Role |
|---|---|
| `TRpcService` | The PRADO service: parses `<rpcapi>` config (XML or PHP array), selects the protocol by request `Content-Type`, instantiates the provider |
| `TRpcServer` | Moves data between the service and the provider; subclass for logging, filtering, request/response transformation |
| `TRpcProtocol` | Abstract wire format: method registry (`addMethod`) and dispatch (`callMethod`) |
| `TJsonRpcProtocol` | JSON-RPC 1.0 and 2.0 (`application/json`) |
| `TXmlRpcProtocol` | XML-RPC (`text/xml`), using `TXmlRpcCodec` |
| `TRpcApiProvider` | Abstract API provider; subclasses declare methods via `registerMethods()` |
| `TRpcException` | An RPC fault carrying a protocol-level fault code (JSON-RPC reserves -32768 to -32000) |

### Client side — `Prado\IO\Rpc` (`src/IO/Rpc/`)

| Class | Role |
|---|---|
| `TRpcClient` | Base client: `create()` factory (`'json'`/`'xml'`, case-insensitive), HTTP POST (a PSR-18 `HttpClient`, `Prado\IO\HttpClient\THttpClient` by default, on PRADO 4.4; a PHP stream on 4.3), notification mode |
| `TJsonRpcClient` | JSON-RPC 2.0 by default; `setVersion('1.0')` for JSON-RPC 1.0 |
| `TXmlRpcClient` | XML-RPC |
| `TXmlRpcCodec` | `final` XML-RPC value encoder/decoder (shared by client and server protocol) |
| `TXmlRpcBase64` | Wrapper marking a string for `<base64>` encoding |
| `TRpcClientRequestException` | Transport-level failure (connect error, non-2xx status) |
| `TRpcClientResponseException` | Server fault or unparseable response |

Remote methods are invoked through `__call`, so a client call reads like a native method call. On PRADO 4.4 the HTTP transport is pluggable via `setHttpClient()` (any PSR-18 `ClientInterface`, including `TCachedHttpClient`; null restores the default). `performRequest()` sends a `Prado\IO\Http\TRequest` through `sendRequest()`, and a `ClientExceptionInterface` or a non-2xx status throws `TRpcClientRequestException`. `getDownloader()` / `setDownloader()` shipped in 1.0 and are deprecated aliases. PRADO 4.3 has no HTTP client: `performRequest()` calls the protected `performStreamRequest()`, and `getHttpClient()` / `setHttpClient()` throw `TApplicationException` (`rpcclient_httpclient_unavailable`). `TRpcClient::getHasHttpClient()` reports which applies: it is true when `THttpClient` implements `Psr\Http\Client\ClientInterface`. `parseStatusCode()` (protected, static) reads the last HTTP status line of the stream headers.

### Dual-version support (PRADO 4.3.3 and 4.4.0)

- Do not reference 4.4-only classes (`TMediaType`, `THttpHeaderName`) in `src/`. `TRpcClient` uses `THttpClient`, `TRequest`, and the `Psr\Http\Client` interfaces only when `getHasHttpClient()` is true. Use the `MEDIA_TYPE` constants on `TJsonRpcProtocol`, `TXmlRpcProtocol`, `TJsonRpcClient`, and `TXmlRpcClient`.
- `TRpcService::run()` calls `ensureCsrfToken()` only when it exists (`EnableCsrfValidation` is PRADO 4.4).
- `TRpcService::resolveClass()` falls back to autoloading for a namespaced class that `Prado::usingClass()` does not return (null when not yet loaded).
- The 405 response sends `Allow: POST` through `appendHeader('Allow: POST')`.
- `phpstan.neon.dist` ignores the `class.notFound` errors for `THttpClient`, `TRequest`, and the `Psr\Http` interfaces in `TRpcClient.php`, which appear against PRADO 4.3.

## Naming Conventions

| Thing | Convention | Example |
|---|---|---|
| Classes | `TPascalCase` | `TRpcService` |
| Methods | `camelCase` | `registerMethods` |
| Variables | `camelCase` | `$serverUrl` |
| Class Constants | `SCREAMING_SNAKE_CASE` | `BASE_API_PROVIDER` |
| Class properties | `_camelCase` | `$_serverUrl` |
| Namespaces | `Prado\{Module}` | `Prado\IO\Rpc` |

## Important Rules

- **Namespaces** `Prado\Web\Services` and `Prado\IO\Rpc`, PSR-4 → `src/`. Composer PSR-4 autoloading resolves classes by their fully-qualified name.
- **`extra.prado` in `composer.json`** declares the two integration points that PRADO's `TApplicationConfiguration` reads from every installed extension:
  - `class-map` → `config/classes.json`: maps short Prado names (`TRpcService`, `TXmlRpcClient`, …) to FQNs so app configs may reference `class="TRpcService"`. Add an entry here whenever a new public class is added.
  - `error-messages` → `config/messages.txt`: the `rpc*` exception message codes. There is **no** bootstrap module; both files load system-wide for any application that installs the package.
- **Error codes** are `rpc*` keys in `config/messages.txt`. The framework `messages.txt` is not used. New codes describe the failure; `{0}`, `{1}` are positional parameters. PRADO 4.4 formats message files with ICU MessageFormat, while PRADO 4.3 only substitutes `{0}`. Quote a placeholder with double quotes (`"{0}"`), which reads the same on both; do not use the ICU-escaped `''{0}''` form.
- **cs-fixer = tabs** (`@PSR12` + `setIndent("\t")`). If cs-fixer suddenly wants to convert tabs → spaces across *every* file, `.php-cs-fixer.dist.php` has been clobbered by a php-cs-fixer scaffold (the `@auto` default); restore the tab-based config (it matches the sibling extensions).
- **`if` statements** always use a block (`{}`), never a single-line body.
- **`@since`** records the version that introduced the class or method: the twelve classes extracted from the framework carry `@since 3.2.0` (verified against the framework git history — added 2010-03-27 in commit `25da68e7`, first released in PRADO 3.2.0, and tagged `@since 3.2` in the framework docblocks); `TXmlRpcCodec` and `TXmlRpcBase64` are new in this package and carry `@since 4.4.0`. Members added for the dual-version support carry `@since 1.1.0`. New classes/methods use the next package release (`1.1.0`), which is independent of the PRADO version; omit the method tag when it matches the class tag.
- **Backward compatibility** — all changes must be backward compatible within a point release. The public API (class names, namespaces, method signatures) matches what shipped in the PRADO framework; applications migrating to the package must not need code changes.
- Method docblocks are **tight** and carry at least one descriptive sentence (not only `@param`/`@return`).

## Testing

- **Unit** (`tests/unit`, `composer unittest`) — self-contained PHPUnit tests; no `TApplication` is created. Protocol tests drive encode/decode round-trips; service tests exercise configuration parsing, including provider classes autoloaded from `tests/unit/Web/Services/Fixtures/`.
- **Client transport tests** start a local PHP built-in web server routed by `tests/test_tools/rpc_echo_router.php` (query `status=`, `redirect=`, `reply=json|xml`, or an echo of the request). `TRpcClientStreamTransportTest` covers `performStreamRequest()` and `parseStatusCode()`. Tests that need the HTTP client inject a recording PSR-18 mock (`RpcMockHttpClient`) on PRADO 4.4; on PRADO 4.3 the corresponding tests assert the 4.3 behavior (`getHttpClient()` throws) instead of skipping.
- **No skips.** CI fails the build on any skipped test, so a test must run on both PRADO lines.
- The bootstrap (`tests/test_tools/phpunit_bootstrap.php`) loads composer's autoloader and registers `config/messages.txt` directly. In a running application `TApplicationConfiguration` registers it from `extra.prado.error-messages` instead; standalone tests have no `TApplication`, so the bootstrap stands in.
- New code includes tests for typical **and** edge cases, and for error/exception paths. Tests are isolated (no shared state).

## Code Style

- Indentation: **tabs** (not spaces). Line endings: Unix (`\n`). PHP minimum: 8.1 (CI tests PRADO 4.3.3 on PHP 8.1 and 8.3, and PRADO 4.4.0 on PHP 8.2 and 8.4; PRADO 4.4 requires PHP 8.2). PSR-12 enforced via php-cs-fixer. Use `?` for single nullable types and in doc blocks.

### Documentation Style (enforced)

Docblocks are technical documentation: direct statements, present tense, American English, clear and brief.

_Banned constructions_:
- **Antithesis** ("not just X, it Ys", "is not a Y, it's a Z", "rather than X, it Ys"). State what it does, once.
- **Em-dash dramatic asides** for emphasis. Use a period or a plain clause.
- **Editorializing / filler.**
- **Rule-of-three rhetorical lists** and build-up sentences. One fact per sentence.

Prefer subject-verb-object declaratives and `condition → result` lists.

## Development Environment

- PHP 8.1+ with `ext-simplexml` and `ext-dom`.
- `pradosoft/prado` is a regular requirement (`"^4.3.3@dev"`, under `require`), providing `TService`/`TModule`/`TComponent` and, on PRADO 4.4, the `IO/HttpClient` layer. `composer.json` resolves it from a sibling checkout `../prado` through a `path` repository (symlinked), under `"minimum-stability": "dev"` / `"prefer-stable": true`. The branch checked out in `../prado` selects the line under test: `prado-4.3` (4.3.3) or `master` (4.4.0).
- CI (`.github/workflows/prado-rpc.yml`) checks out `pradosoft/prado` into `../prado` at `prado-4.3` (PHP 8.1, 8.3) and `master` (PHP 8.2, 8.4), runs `composer update`, and also runs weekly.
- An application runs `composer require pradosoft/prado-rpc` on PRADO 4.3.3+ or 4.4. Until PRADO 4.4 is on Packagist, a 4.4 application needs dev stability and the framework's VCS repository.
- Presume project dependencies are installed.

## Anti-Patterns (Required Safeguards)

- **Never** run `git clone/checkout/mv/restore/rm/branch/add/commit/merge/rebase/reset/pull/push/fetch` without developer approval first.
- **Never** run `rm` on any path without developer approval first.
- **Never** remove `composer --dev` dependencies.
- **Never** erase or overwrite files during unit testing — the file changes being tested must be preserved.
