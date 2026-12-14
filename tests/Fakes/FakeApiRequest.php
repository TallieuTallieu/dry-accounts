<?php

namespace Tnt\Account\Tests\Fakes;

use Tnt\ExternalApi\Http\Request;

/**
 * An API request with Basic auth credentials, without a dry request behind it.
 */
class FakeApiRequest extends Request
{
    /**
     * @var array<string, string>
     */
    private $fakeHeaders;

    public function __construct(string $user, string $password)
    {
        $this->fakeHeaders = ['USER' => $user, 'PASSWORD' => $password];
    }

    public function getHeader(string $key)
    {
        return $this->fakeHeaders[$key] ?? null;
    }
}
