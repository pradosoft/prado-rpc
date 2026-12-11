<?php

namespace RpcTest\Fixtures;

/**
 * An API provider that only an autoloader loads, as Composer loads an application's provider.
 */
class AutoloadTestApiProvider extends \Prado\Web\Services\TRpcApiProvider
{
	public function registerMethods(): array
	{
		return [];
	}
}
