<?php

declare(strict_types=1);

namespace Plugins\SchoolAiPlanner\Application\Contracts;

use Plugins\SchoolAiPlanner\Application\Records\ModelReply;

/**
 * The external language model, as the application sees it.
 *
 * ONE method, one prompt in, one reply out. The adapter is an Infrastructure
 * concern (see OpenAiChatGateway). Every failure is a GatewayException: no
 * vendor exception crosses this boundary.
 */
interface ModelGateway
{
    /**
     * @throws \AlfacodeTeam\PhpServicePlatform\Kernel\Exceptions\GatewayException
     *         on refusal, timeout, an unusable envelope or an empty reply
     */
    public function complete(string $systemPrompt, float $temperature, int $timeoutSeconds): ModelReply;
}
