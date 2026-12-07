<?php

namespace App\Logging;

use Illuminate\Log\Logger;
use Monolog\LogRecord;
use Throwable;

final class ProtectLog
{
    public function __invoke(Logger $logger): void
    {
        $logger->getLogger()->pushProcessor(static function (LogRecord $record): LogRecord {
            $error = $record->context['exception'] ?? null;
            if ($error instanceof Throwable) {
                return $record->with(
                    message: $error::class,
                    context: ['file' => basename($error->getFile()), 'line' => $error->getLine()],
                    extra: [],
                );
            }

            // Never interpolate request data, SQL or free text into persistent logs.
            return $record->with(message: 'Evento de aplicación', context: [
                'source' => substr(hash('sha256', $record->message), 0, 16),
            ], extra: []);
        });
    }
}
