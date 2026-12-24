<?php

use Magicoli\AssistantMcpEngine\Support\Ai\ToolRecord;

test('the record of tools is taken out of a reply, also when cut short at its end', function () {
    expect(ToolRecord::strip("Bonjour.\n\n⟦tools used: get_skill(skill_id: 10)⟧"))->toBe('Bonjour.')
        ->and(ToolRecord::strip("Bonjour.\n⟦tools used: get_sk"))->toBe('Bonjour.')
        ->and(ToolRecord::strip("Un.\n⟦tools used: a()⟧\nDeux."))->toBe("Un.\nDeux.")
        ->and(ToolRecord::strip("⟦tools used: a()⟧\n\nBonjour."))->toBe('Bonjour.')
        ->and(ToolRecord::strip('Rien à retirer ⟦ici⟧.'))->toBe('Rien à retirer ⟦ici⟧.');
});
