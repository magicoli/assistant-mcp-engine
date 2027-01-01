<?php

use Laravel\Ai\Tools\Request as ToolRequest;
use Laravel\Mcp\Request;
use Magicoli\AssistantMcpEngine\Ai\InWorld\InWorldMessage;
use Magicoli\AssistantMcpEngine\Ai\Tools\RememberPerson;
use Magicoli\AssistantMcpEngine\Mcp\Tools\UpdateMemoryTool;
use Magicoli\AssistantMcpEngine\Models\Assistant;
use Magicoli\AssistantMcpEngine\Models\AssistantAvatar;
use Magicoli\AssistantMcpEngine\Models\AssistantMemory;
use Magicoli\AssistantMcpEngine\Support\InstructionsBuilder;
use Magicoli\AssistantMcpEngine\Tests\Fixtures\User;

const SUSANNAH = '99999999-2222-3333-4444-555555555555';
const ANNIE = '88888888-2222-3333-4444-555555555555';

beforeEach(function () {
    $this->assistant = Assistant::factory()->create(['owner_id' => User::factory()->create()->id]);
    $avatar = AssistantAvatar::factory()->for($this->assistant)->create();
    $this->heard = fn (?string $id, bool $fromHandler = false, bool $fromMember = false): string => InstructionsBuilder::inWorld(
        new InWorldMessage($avatar, 'local', 'local', 'Someone', $id, 'Hi!', fromHandler: $fromHandler, fromMember: $fromMember),
        $this->assistant,
        $this->assistant->owner,
    );
    $this->remember = fn (string $note, string $id = SUSANNAH): ?AssistantMemory => AssistantMemory::rememberPerson($this->assistant, $id, 'Susannah Avonside', $note);
});

describe('people met in-world', function () {
    test('a note is kept with its date, for that person only', function () {
        $this->travelTo('2027-01-01 12:00');
        $tool = new RememberPerson($this->assistant, strtoupper(SUSANNAH), 'Susannah Avonside');

        expect((string) $tool->handle(new ToolRequest(['note' => "Builds a\nWelsh village."])))->toBe('Kept.')
            ->and((string) $tool->handle(new ToolRequest(['note' => 'Likes folk music.'])))->toBe('Kept.')
            ->and((string) $tool->handle(new ToolRequest(['note' => str_repeat('x', 301)])))->toStartWith('Not kept')
            ->and(AssistantMemory::aboutPerson($this->assistant, SUSANNAH))
            ->name->toBe('Susannah Avonside')
            ->category->toBe('people')
            ->content->toBe("- 2027-01-01: Builds a Welsh village.\n- 2027-01-01: Likes folk music.")
            ->and(AssistantMemory::aboutPerson($this->assistant, ANNIE))->toBeNull();
    });

    test('someone wakes what they said themselves, and nothing of the owner\'s', function () {
        AssistantMemory::factory()->of($this->assistant->owner, $this->assistant)->create(['name' => 'Secret project']);
        ($this->remember)('Builds a Welsh village.');

        expect(($this->heard)(SUSANNAH))->toContain('Builds a Welsh village.')->not->toContain('Secret project')
            ->and(($this->heard)(SUSANNAH, fromMember: true))->toContain('Builds a Welsh village.')
            ->and(($this->heard)(ANNIE))->toContain('you have not kept anything about them')->not->toContain('Welsh')
            ->and(($this->heard)(null))->not->toContain('What you know of this person')
            ->and(($this->heard)(ANNIE, fromHandler: true))->toContain('Secret project', 'Susannah Avonside')->not->toContain('Welsh', 'What you know of this person');
    });

    test('another assistant of the same owner has not met them', function () {
        ($this->remember)('Builds a Welsh village.');

        expect(AssistantMemory::aboutPerson(Assistant::factory()->create(['owner_id' => $this->assistant->owner_id]), SUSANNAH))->toBeNull();
    });

    test('the oldest lines go past the limit', function () {
        foreach (range(1, AssistantMemory::PERSON_LINES + 2) as $n) {
            ($this->remember)("Note {$n}.");
        }
        $lines = explode("\n", AssistantMemory::aboutPerson($this->assistant, SUSANNAH)->content);

        expect($lines)->toHaveCount(AssistantMemory::PERSON_LINES)->and($lines[0])->toEndWith('Note 3.');
    });

    test('a memory its owner turned off is neither shown nor added to', function () {
        $memory = ($this->remember)('One.');
        $memory->update(['is_active' => false]);

        expect(($this->remember)('Two.'))->toBeNull()
            ->and($memory->refresh()->content)->not->toContain('Two.')
            ->and(($this->heard)(SUSANNAH))->not->toContain('One.');
    });

    test('what others say about them never goes in what they are shown, a wrong line can go', function () {
        $memory = ($this->remember)('One.');
        $update = fn (array $data): bool => (new UpdateMemoryTool($this->assistant->owner, $this->assistant))->handle(new Request(['memory_id' => $memory->id, ...$data]))->isError();

        expect($update(['insert_text' => '- Talks too much.']))->toBeTrue()
            ->and($memory->refresh()->content)->not->toContain('Talks')
            ->and($update(['old_str' => $memory->content, 'new_str' => '']))->toBeFalse()
            ->and($memory->refresh()->content)->toBe('');
    });

    test('the list names the latest people only', function () {
        foreach (range(1, 32) as $n) {
            $this->travel(1)->minutes();
            AssistantMemory::rememberPerson($this->assistant, sprintf('99999999-2222-3333-4444-%012d', $n), "Visitor N{$n}.", 'Hello.');
        }

        expect(($this->heard)(null, fromHandler: true))->toContain('Visitor N32.', 'Visitor N3.')->not->toContain('Visitor N2.');
    });

    test('an assistant knows its own gender, with its owner and with visitors', function () {
        expect(($this->heard)(SUSANNAH))->not->toContain('You are « she »');

        $this->assistant->update(['options' => ['gender' => 'female']]);

        expect(($this->heard)(SUSANNAH))->toContain('You are « she »')
            ->and(($this->heard)(ANNIE, fromHandler: true))->toContain('You are « she »');
    });

    test('what is kept of someone is never said where others hear it', function () {
        ($this->remember)('Plays jazz on Sundays.');
        $said = fn (string $channel): string => InstructionsBuilder::inWorld(
            new InWorldMessage(AssistantAvatar::first(), $channel, $channel, 'Someone', SUSANNAH, 'Hi!'), $this->assistant, $this->assistant->owner,
        );

        expect($said('local'))->toContain('Plays jazz on Sundays.', 'Everyone around hears your answer here.')
            ->and($said('group'))->toContain('Everyone around hears your answer here.')
            ->and($said('im'))->toContain('Plays jazz on Sundays.')->not->toContain('Everyone around hears your answer here.');
    });
});
