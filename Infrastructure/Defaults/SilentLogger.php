<?php

declare(strict_types=1);

namespace Plugins\SchoolAiPlanner\Infrastructure\Defaults;

use AlfacodeTeam\PhpServicePlatform\Kernel\Ports\LoggerPort;

/**
 * A LoggerPort that discards. Used only when the project binds no logger, so
 * the services can always log without a branch at every call site. A project
 * that wants the warnings binds its own LoggerPort and this is never used.
 */
final class SilentLogger implements LoggerPort
{
    public function emergency(string|\Stringable $message, array $context = []): void {}
    public function alert(string|\Stringable $message, array $context = []): void {}
    public function critical(string|\Stringable $message, array $context = []): void {}
    public function error(string|\Stringable $message, array $context = []): void {}
    public function warning(string|\Stringable $message, array $context = []): void {}
    public function notice(string|\Stringable $message, array $context = []): void {}
    public function info(string|\Stringable $message, array $context = []): void {}
    public function debug(string|\Stringable $message, array $context = []): void {}
    public function log(string $level, string|\Stringable $message, array $context = []): void {}
}
