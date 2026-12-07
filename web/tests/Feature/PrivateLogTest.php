<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Log;
use RuntimeException;
use Tests\TestCase;

class PrivateLogTest extends TestCase
{
    public function test_sensitive_exception_and_request_values_are_not_written(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'log');
        try {
            config(['logging.channels.probe' => array_merge(config('logging.channels.single'), ['path' => $file])]);
            $log = Log::channel('probe');
            $log->error('private-marker', ['exception' => new RuntimeException('private-marker'), 'email' => 'private-marker']);
            $log->warning('private-marker', ['password' => 'private-marker']);
            $log->getLogger()->close();
            $this->assertStringContainsString(RuntimeException::class, file_get_contents($file));
            $this->assertStringNotContainsString('private-marker', file_get_contents($file));
        } finally {
            unlink($file);
        }
    }
}
