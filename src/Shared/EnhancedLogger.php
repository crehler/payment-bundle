<?php

declare(strict_types=1);

/**
 * @copyright 2026 Crehler Sp. z o.o.
 * @link https://crehler.com/
 * @license proprietary
 * support@crehler.com
 */

namespace Crehler\PaymentBundle\Shared;

use Psr\Log\{AbstractLogger, LoggerInterface};
use Stringable;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Throwable;

use function count;
use function get_class;
use function implode;
use function sprintf;

/**
 * PSR-3 logger of the payment bundle (channel crehler_payment_bundle, file
 * var/log/crehler/payment_bundle.log). Provider plugins extend it to log to their
 * own channel while keeping the exception enrichment below.
 */
class EnhancedLogger extends AbstractLogger
{
    public function __construct(
        #[Autowire(service: 'monolog.logger.crehler_payment_bundle')]
        private readonly LoggerInterface $decoratedLogger,
    ) {
    }

    public function error(string|Stringable $message, array $context = []): void
    {
        $this->decoratedLogger->error(message: $message, context: $this->enrich($context));
    }

    public function critical(string|Stringable $message, array $context = []): void
    {
        $this->decoratedLogger->critical(message: $message, context: $this->enrich($context));
    }

    public function log(mixed $level, string|Stringable $message, array $context = []): void
    {
        if ($level === 'error') {
            $this->error($message, $context);

            return;
        }

        if ($level === 'critical') {
            $this->critical($message, $context);

            return;
        }

        $this->decoratedLogger->log($level, $message, $context);
    }

    /**
     * @param array<string, mixed> $context
     *
     * @return array<string, mixed>
     */
    private function enrich(array $context): array
    {
        if (!isset($context['exception']) || !$context['exception'] instanceof Throwable) {
            return $context;
        }

        $exception = $context['exception'];

        $context['trace'] = $this->traceWithoutArguments($exception);
        $context['exceptionClass'] = get_class($exception);
        $context['file'] = $exception->getFile();
        $context['line'] = $exception->getLine();

        return $context;
    }

    /**
     * Throwable::getTraceAsString() includes call arguments whenever
     * zend.exception_ignore_args is off (the dev default) — gateway secrets, BLIK
     * codes or card tokens passed down the stack would end up in the log. Render
     * frames without arguments instead.
     */
    private function traceWithoutArguments(Throwable $exception): string
    {
        $lines = [];

        foreach ($exception->getTrace() as $index => $frame) {
            $lines[] = sprintf(
                '#%d %s(%s): %s%s%s()',
                $index,
                $frame['file'] ?? '[internal]',
                $frame['line'] ?? '?',
                $frame['class'] ?? '',
                $frame['type'] ?? '',
                $frame['function'],
            );
        }

        $lines[] = sprintf('#%d {main}', count($lines));

        return implode("\n", $lines);
    }
}
