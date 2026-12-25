<?php

namespace Magicoli\AssistantMcpEngine\Ai\Tasks;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Illuminate\Support\Sleep;
use Laravel\Ai\Tools\Request;
use Stringable;

/** Waits a few seconds within a background task, for something in-world to settle. */
class Wait implements Tool
{
    public const MAX = 60;

    public function name(): string
    {
        return 'wait';
    }

    public function description(): Stringable|string
    {
        return config('prompts.task_tools.wait');
    }

    public function schema(JsonSchema $schema): array
    {
        return ['seconds' => $schema->integer()->description('1 to '.self::MAX.'.')->required()];
    }

    public function handle(Request $request): Stringable|string
    {
        $seconds = max(1, min(self::MAX, $request->integer('seconds')));
        Sleep::for($seconds)->seconds();

        return "Waited {$seconds} s.";
    }
}
