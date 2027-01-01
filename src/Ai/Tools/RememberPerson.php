<?php

namespace Magicoli\AssistantMcpEngine\Ai\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Str;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Magicoli\AssistantMcpEngine\Models\Assistant;
use Magicoli\AssistantMcpEngine\Models\AssistantMemory;
use Stringable;

/**
 * Keeps a line about the person whose in-world message is being answered. The person is set by the message,
 * never by the model: a visitor can neither read nor write what is kept about someone else.
 */
class RememberPerson implements Tool
{
    public function __construct(private Assistant $assistant, private string $personId, private string $personName) {}

    public function name(): string
    {
        return 'remember_person';
    }

    public function description(): Stringable|string
    {
        return strtr((string) config('prompts.remember_person'), [':name' => $this->personName]);
    }

    public function schema(JsonSchema $schema): array
    {
        return ['note' => $schema->string()->description('One short fact, '.AssistantMemory::PERSON_NOTE_LENGTH.' characters at most.')->required()];
    }

    public function handle(Request $request): Stringable|string
    {
        $note = Str::squish((string) $request->string('note'));

        if ($note === '' || Str::length($note) > AssistantMemory::PERSON_NOTE_LENGTH) {
            return 'Not kept: give one fact, '.AssistantMemory::PERSON_NOTE_LENGTH.' characters at most.';
        }

        return AssistantMemory::rememberPerson($this->assistant, $this->personId, $this->personName, $note) ? 'Kept.' : 'Nothing is kept about this person.';
    }
}
