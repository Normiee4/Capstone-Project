<?php

namespace Tests\Unit\OrderTracking;

use App\Modules\OrderTracking\Chain\ClientRecord;
use App\Modules\OrderTracking\Chain\CheckFailure;
use PHPUnit\Framework\TestCase;

class ClientRecordHandlerTest extends TestCase
{
    public function test_it_passes_when_the_bitrix24_client_reference_exists(): void
    {
        $handler = new ClientRecord();

        $this->assertNull($handler->handle([
            'bitrix_client_ref' => 'CLIENT-100',
            'client_exists' => true,
        ]));
    }

    public function test_it_fails_when_the_client_does_not_exist_in_bitrix24(): void
    {
        $handler = new ClientRecord();

        $failure = $handler->handle([
            'bitrix_client_ref' => 'CLIENT-404',
            'client_exists' => false,
        ]);

        $this->assertInstanceOf(CheckFailure::class, $failure);
        $this->assertSame('ClientRecord', $failure->checkName);
        $this->assertSame('The client does not exist in Bitrix24.', $failure->reason);
    }
}
