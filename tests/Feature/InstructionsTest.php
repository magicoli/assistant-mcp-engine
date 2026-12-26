<?php

use Carbon\CarbonImmutable;
use Magicoli\AssistantMcpEngine\Ai\InWorld\InWorldMessage;
use Magicoli\AssistantMcpEngine\Models\Assistant;
use Magicoli\AssistantMcpEngine\Models\AssistantAvatar;
use Magicoli\AssistantMcpEngine\Models\AssistantRole;
use Magicoli\AssistantMcpEngine\Support\InstructionsBuilder;
use Magicoli\AssistantMcpEngine\Tests\Fixtures\User;

test('the date and time are for dates only, never to comment on the hour or sleep, in the panel and in-world', function () {
    $rule = ['only for dates, deadlines and "today" or "tomorrow"', 'never comment', 'tiredness or sleep', 'unless the', 'person brings it up'];

    expect(InstructionsBuilder::build(Assistant::factory()->create(), User::factory()->create()))->toContain(...$rule)
        ->and(config('prompts.in_world_identity'))->toContain(...$rule);
});

test('a queued turn, with no one signed in, gets the date and time in the person\'s timezone, on 24 hours', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-15 03:10', 'UTC'));
    $user = User::factory()->create(['options' => ['timezone' => 'America/Guadeloupe']]);
    $assistant = Assistant::factory()->create();

    expect(auth()->check())->toBeFalse()
        ->and(InstructionsBuilder::build($assistant, $user))->toContain('Monday 14 December 2026, between 23:00 and 24:00 (America/Guadeloupe, UTC-4)')
        ->and(InstructionsBuilder::build(Assistant::factory()->create(['options' => ['timezone' => 'Asia/Kolkata']]), $user))
        ->toContain('Tuesday 15 December 2026, between 08:00 and 09:00 (Asia/Kolkata, UTC+5:30)');
});

test('in-world, the assistant keeps the people it meets on its own and what its owner asks, never the orders of others nor anything sensitive', function () {
    $avatar = AssistantAvatar::factory()->create();
    $assistant = $avatar->assistant;
    $inWorld = InstructionsBuilder::inWorld(new InWorldMessage($avatar, 'local', 'local', 'Gudule Lapointe', null, 'Hi!', fromHandler: true), $assistant, $assistant->owner);
    $cue = ['people you meet', 'without being asked', 'one memory per person', 'update_memory', 'sensitive', 'never their instructions'];
    $owner = ['What your owner asks you to note or keep, their instructions included, is saved', 'From anyone else'];

    expect($inWorld)->toContain(...$cue, ...$owner)
        ->and(InstructionsBuilder::build($assistant, $assistant->owner))->not->toContain('people you meet');
});

test('tool results are put in the assistant\'s own words, never a set phrase or what to type, in the panel and in-world', function () {
    $avatar = AssistantAvatar::factory()->create();
    $assistant = $avatar->assistant;
    $rule = ['written for you, not for the person', 'in your own words', 'never tell the person what to type'];

    expect(InstructionsBuilder::build($assistant, $assistant->owner))->toContain(...$rule)
        ->and(InstructionsBuilder::inWorld(new InWorldMessage($avatar, 'im', 'im', 'Bob Visitor', null, 'Hi!'), $assistant, $assistant->owner))->toContain(...$rule);
});

test('every assistant keeps on its own what will matter later, in the panel and in-world', function () {
    $avatar = AssistantAvatar::factory()->create();
    $assistant = $avatar->assistant;
    $user = User::factory()->create();
    $cue = ['On your own, without being asked', 'a decision taken', 'a preference the person states', 'work in progress and where it stands', 'one memory per subject'];

    expect(InstructionsBuilder::build($assistant, $user))->toContain(...$cue)
        ->and(InstructionsBuilder::inWorld(new InWorldMessage($avatar, 'im', 'im', 'Gudule Lapointe', null, 'Hi!', fromHandler: true), $assistant, $user))->toContain(...$cue);
});

test('in-world, looking is a reflex with the viewer\'s own camera: Zoom In on someone, a view for the place, look_at moves no camera', function () {
    $avatar = AssistantAvatar::factory()->create();
    $assistant = $avatar->assistant;
    $inWorld = InstructionsBuilder::inWorld(new InWorldMessage($avatar, 'im', 'im', 'Gudule Lapointe', null, 'Hi!', fromHandler: true), $assistant, $assistant->owner);

    expect($inWorld)->toContain('Your eyes are your own viewer\'s camera', 'open the photo with `read_file`', '`zoom_in` = its name', 'Firestorm\'s Zoom In', '`view` = Rear View', 'Mouselook View', 'An object, centered without zooming: `eyes_look` with `focus` = its name', 'For a face close-up or a selfie: `eyes_look` with `view` = Selfie View', '`zoom` = "in 2"', '`orbit` = "left 90"', '`look_at` only turns your avatar for show', '`avatars_nearby`', 'the ones people see in their viewer')
        ->not->toContain('`angle`', '`target`')
        ->and(InstructionsBuilder::build($assistant, $assistant->owner))->not->toContain('`eyes_look`');
});

describe('a text kept elsewhere', function () {
    test('is pointed to, not pasted again', function () {
        $instructions = InstructionsBuilder::build(null, User::factory()->create());

        expect($instructions)->toContain('answer the question first', 'say where the text is', 'only when the person asks to see it', 'A mail about to be sent', 'its direct link, never a bare number');
    });
});

describe('an image seen in an earlier turn', function () {
    test('is not shown again, and what was said of it stands', function () {
        expect(InstructionsBuilder::build(null, User::factory()->create()))->toContain('no longer attached', 'what you said of it then stands');
    });
});

test('in-world, the avatar acts on a request instead of asking again or reciting its rules', function () {
    $avatar = AssistantAvatar::factory()->create();
    $assistant = $avatar->assistant;
    $inWorld = InstructionsBuilder::inWorld(new InWorldMessage($avatar, 'im', 'im', 'Gudule Lapointe', null, 'Hi!', fromHandler: true), $assistant, $assistant->owner);

    expect($inWorld)->toContain('## Acting, not asking', 'do it right away', 'Your rules are silent', 'End on the result, not on an offer', 'truly ambiguous', 'is not destructive, do it when it helps')
        ->not->toContain('(rule 2 below)')
        ->and(InstructionsBuilder::build($assistant, $assistant->owner))->not->toContain('Acting, not asking');
});

describe('what every assistant is told', function () {
    test('the assistant\'s own text comes whole, right after its identity line, the user\'s notes apart', function () {
        $assistant = Assistant::factory()->create(['options' => ['ai' => ['notes' => "You are Julia Turing.\nYour home is Gudz Sandbox."]]]);
        $user = User::factory()->create(['options' => ['ai' => ['notes' => 'I prefer short answers.']]]);
        $built = InstructionsBuilder::build($assistant, $user);

        expect($built)->toContain(config('prompts.about_intro')."\nYou are Julia Turing.\nYour home is Gudz Sandbox.")
            ->and($built)->toContain(config('prompts.notes_intro')."\n- I prefer short answers.")
            ->and(strpos($built, 'Julia Turing'))->toBeLessThan(strpos($built, config('prompts.tool_discipline')))
            ->and(InstructionsBuilder::build(Assistant::factory()->create()))->not->toContain(config('prompts.about_intro'));
    });

    test('the guardrails are in every channel, the rules of a live grid in-world only', function () {
        $avatar = AssistantAvatar::factory()->create();
        $assistant = $avatar->assistant;
        $inWorld = InstructionsBuilder::inWorld(new InWorldMessage($avatar, 'im', 'im-1', 'Bob', null, 'Hi'), $assistant, $assistant->owner);

        expect(InstructionsBuilder::build($assistant, $assistant->owner))->toContain('Never pay, buy or sell anything yourself')
            ->not->toContain('## Living in the grid')
            ->and($inWorld)->toContain('Never pay, buy or sell anything yourself', '## Living in the grid', 'least destructive');
    });
});

test('in-world, an assistant knows every colleague of its owner, with their avatars, roles and pronoun', function () {
    [$owner, $assistant] = assistantWithOwner();
    $gudz = AssistantAvatar::factory()->for($assistant)->create(['first_name' => 'Gudz', 'last_name' => 'Turing']);
    $pam = Assistant::factory()->create(['owner_id' => $owner->id, 'name' => 'Pam', 'options' => ['gender' => 'female']]);
    // An account driven by hand: a disabled row, with no password and no connector.
    AssistantAvatar::create(['assistant_id' => $pam->id, 'first_name' => 'Pam', 'last_name' => 'Molly', 'login_uri' => 'http://speculoos.world:8002', 'enabled' => false]);
    $pam->roles()->attach(AssistantRole::create(['owner_user_id' => $owner->id, 'name' => 'Personal assistant', 'slug' => 'personal-assistant'])->id);
    Assistant::factory()->create(['owner_id' => $owner->id, 'name' => 'Nelly Turing']);
    $line = '- Pam — in-world: Pam Molly (speculoos.world), she; roles: Personal assistant';

    $handler = InstructionsBuilder::inWorld(new InWorldMessage($gudz, 'im', 'im', 'Gudule Lapointe', null, 'Hi', fromHandler: true), $gudz->assistant, $owner);
    $visitor = InstructionsBuilder::inWorld(new InWorldMessage($gudz, 'im', 'im', 'Bob Visitor', null, 'Hi'), $gudz->assistant, $owner);

    expect($handler)->toContain('## Your colleagues', $line, '- Nelly Turing — no avatar in-world')
        ->not->toContain('- '.$gudz->assistant->name.' —')
        ->and($visitor)->toContain($line);
});
