<?php

namespace App\Infrastructure\Logging;

use Illuminate\Log\Logger as IlluminateLogger;
use Monolog\Formatter\JsonFormatter;
use Monolog\Logger as MonologLogger;

class ConfigureStructuredLogging
{
    public function __construct(
        private readonly RequestContextLogProcessor $processor,
    ) {
    }

    public function __invoke(IlluminateLogger $logger): void
    {
        $baseLogger = $logger->getLogger();

        if (! $baseLogger instanceof MonologLogger) {
            return;
        }

        foreach ($baseLogger->getHandlers() as $handler) {
            $handler->setFormatter(new JsonFormatter());
            $handler->pushProcessor($this->processor);
        }
    }
}
