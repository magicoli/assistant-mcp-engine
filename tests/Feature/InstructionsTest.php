<?php

use Magicoli\AssistantMcpEngine\Models\Assistant;
use Magicoli\AssistantMcpEngine\Support\InstructionsBuilder;
use Magicoli\AssistantMcpEngine\Tests\Fixtures\User;

test('the date and time are for dates only, never to comment on the hour or sleep, in the panel and in-world', function () {
    $rule = ['only for dates, deadlines and "today" or "tomorrow"', 'never comment', 'tiredness or sleep', 'unless the', 'person brings it up'];

    expect(InstructionsBuilder::build(Assistant::factory()->create(), User::factory()->create()))->toContain(...$rule)
        ->and(config('prompts.in_world_identity'))->toContain(...$rule);
});
