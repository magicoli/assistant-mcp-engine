<?php

namespace Magicoli\AssistantMcpEngine\Ai\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Str;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Magicoli\AssistantMcpEngine\Jobs\ErasePerson;
use Magicoli\AssistantMcpEngine\Jobs\TellGrid;
use Magicoli\AssistantMcpEngine\Models\AssistantGrid;
use Magicoli\AssistantMcpEngine\Models\AssistantIgnoredPerson;
use Stringable;

/**
 * Forgets the person whose in-world message is being answered, and ignores them from then on when that is what
 * they want, for every assistant. The person is set by the message, never by the model: nobody can have
 * someone else forgotten or ignored.
 */
class ForgetPerson implements Tool
{
    /** Starts the result whose text is sent to the person as it is (see sent()). */
    private const SENT = 'Done. This is sent to them as your answer:';

    public function __construct(private string $personId, private string $personName, private ?string $loginUri = null) {}

    public function name(): string
    {
        return 'forget_person';
    }

    public function description(): Stringable|string
    {
        return strtr((string) config('prompts.forget_person'), [':name' => $this->personName]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'ignore_from_now_on' => $schema->boolean()->description('false: only what was said until now is erased. true: they are also ignored from now on, by every assistant.')->required(),
            'only_here' => $schema->boolean()->description('true only when they said themselves that it is for here only. Otherwise false: it goes for every AI of the server.'),
            'language' => $schema->string()->description('The language they write in, as a two-letter code (en, fr…).')->required(),
        ];
    }

    public function handle(Request $request): Stringable|string
    {
        $ignore = $request->boolean('ignore_from_now_on');
        $scope = $request->boolean('only_here') ? AssistantIgnoredPerson::APP : AssistantIgnoredPerson::SERVER;
        $language = Str::lower(Str::substr(trim((string) $request->string('language')), 0, 2));
        $key = $ignore ? 'avatars.in_world.ignored' : 'avatars.in_world.forgotten';

        if ($ignore) {
            AssistantIgnoredPerson::ignore($this->personId, $this->personName, ['scope' => $scope]);
        }

        ErasePerson::dispatch($this->personId, $this->personName)->delay(now()->addSeconds(5));

        // The other AIs of the grid too, when it keeps a list for them.
        if ($grid = AssistantGrid::forLogin($this->loginUri)) {
            TellGrid::dispatch($grid->getKey(), $this->personId, $ignore, $scope);
        }

        return Lang::hasForLocale($key, $language)
            ? self::SENT."\n\n".__($key, locale: $language)
            : "Done. Tell them exactly this, in their language:\n\n".__($key, locale: 'en');
    }

    /** The text to send as it is, from the tool's result; null when the model says it itself. */
    public static function sent(string $result): ?string
    {
        return str_starts_with($result, self::SENT) ? trim(Str::after($result, self::SENT)) : null;
    }
}
