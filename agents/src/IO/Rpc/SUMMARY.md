# IO/Rpc/SUMMARY.md

Client side of prado-rpc plus the shared XML-RPC codec. Namespace `Prado\IO\Rpc`. Flow: `create('json'|'xml', $url)` → `__call` encodes → POST (`THttpClient` on PRADO 4.4, PHP stream on 4.3) → decode or throw.

## Classes

- **`TRpcClient`** — base client; `create()` factory, `performRequest()` POST via a PSR-18 `HttpClient` (4.4) or `performStreamRequest()` (4.3), `getHasHttpClient()`, notification mode, `setHttpClient()` transport (4.4).
- **`TJsonRpcClient`** — JSON-RPC 2.0 default; `setVersion('1.0')`; `MEDIA_TYPE`; `__call` decodes `result`/`error`.
- **`TXmlRpcClient`** — XML-RPC via `TXmlRpcCodec`; `MEDIA_TYPE`; `__call` decodes response or fault.
- **`TXmlRpcCodec`** — `final` static pure-PHP XML-RPC encoder/decoder; replaces PHP's removed `xmlrpc` extension; parse failure → `false`.
- **`TXmlRpcBase64`** — `final` value object wrapping binary for a `<base64>` element.
- **`TRpcClientRequestException`** — transport failure (connect error, non-2xx).
- **`TRpcClientResponseException`** — server fault or empty/unparseable response; carries a fault code.
