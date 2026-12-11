# PRADO RPC Extension Agent Guidelines

`prado-rpc` is a PRADO 4 extension that adds JSON-RPC (1.0/2.0) and XML-RPC to PRADO as a server-side web service (`Prado\Web\Services`) and client classes (`Prado\IO\Rpc`), under the PSR-4 root `Prado\` (`src/`). See `CLAUDE.md` for the architecture.

## Build, Lint, and Test Commands

- **Unit tests**: `composer unittest` (`vendor/bin/phpunit --testsuite unit`) — self-contained, no `TApplication`. Client transport tests start a local PHP web server (`tests/test_tools/rpc_echo_router.php`). CI fails on any skipped test.
- **Test filter**: `vendor/bin/phpunit --testsuite unit --filter <function|class>`.
- **PHPStan**: `vendor/bin/phpstan analyse src/ --memory-limit=512M`.
- **PHP CS Fixer**: `vendor/bin/php-cs-fixer fix --dry-run src/` (check) / `vendor/bin/php-cs-fixer fix src/` (apply).
- **Install / update deps**: `composer install` / `composer update`.
- A **full check** is, in order: `php -l` compile → php-cs-fixer → phpstan → phpunit (`unittest`). All must pass before a commit.
- NEVER add or change phpunit command options; only run the `unittest` script. When testing one class or cluster, run only its tests via `--filter`.

## Code Style Guidelines

### PHP Coding Standards
- PHP 8.1 minimum (CI: PRADO 4.3.3 on PHP 8.1 and 8.3, PRADO 4.4.0 on PHP 8.2 and 8.4). PSR-12 via php-cs-fixer. `composer.json` requires `pradosoft/prado` `^4.3.3@dev` from the sibling checkout `../prado`.
- Indentation: **1 tab**, never spaces. Line endings: Unix (`\n`). All files begin with `<?php`.
- `if` always has a `{}` block (no single-line bodies).
- Use `?` for single nullable types and in doc blocks.
- All class properties declare visibility; properties are `private` or `protected` `_camelCase`.

### Naming Conventions
- Classes: `TPascalCase` (`TRpcService`, `TJsonRpcClient`); interfaces `IPascalCase`.
- Methods/variables: `camelCase` (`registerMethods`, `$serverUrl`).
- Class constants: `SCREAMING_SNAKE_CASE` (`BASE_API_PROVIDER`).
- Class properties: `_camelCase` (`$_serverUrl`).
- Namespaces: `Prado\Web\Services` (server side), `Prado\IO\Rpc` (client side).

### Documentation Standards
- Every public method has a PHPDoc block with `@param`/`@return`/`@throws` as applicable, plus at least one descriptive sentence.
- Classes have a clear top docblock (what/why/how, an example where useful) with `@author` and `@since`.
- `@since` records the version that introduced the class or method: classes extracted from the framework carry `@since 3.2.0` (per the framework git history; the framework docblocks said `@since 3.2`), `TXmlRpcCodec` and `TXmlRpcBase64` carry `@since 4.4.0`. New code uses the next package release (`1.1.0`). The package has its own 1.x release line and does not track the PRADO version.

### Compatibility
- One code base supports PRADO 4.3.3 and 4.4.0. Do not reference 4.4-only classes in `src/` (`TMediaType`, `THttpHeaderName`); `THttpClient`, `TRequest`, and the `Psr\Http\Client` interfaces are used only when `TRpcClient::getHasHttpClient()` is true, and the client posts through a PHP stream otherwise.
- The server API (class names, namespaces, signatures) matches what shipped in the PRADO framework. The clients moved from `Prado\Util` (PRADO 4.3) to `Prado\IO\Rpc`.
- Message placeholders in `config/messages.txt` use double quotes (`"{0}"`), not the ICU-escaped `''{0}''`.
- Integration is declared in `composer.json` under `extra.prado`: `class-map` → `config/classes.json` (short Prado name → FQN, keeping `class="TRpcService"` working) and `error-messages` → `config/messages.txt` (the `rpc*` codes). No bootstrap module; both load system-wide for any consuming application. Add a `config/classes.json` entry whenever a new public class is added.
