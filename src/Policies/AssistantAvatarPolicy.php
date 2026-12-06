<?php

namespace Magicoli\AssistantMcpEngine\Policies;

use Magicoli\AssistantMcpEngine\Contracts\AssistantUser;
use Magicoli\AssistantMcpEngine\Models\Assistant;
use Magicoli\AssistantMcpEngine\Models\AssistantAvatar;

/**
 * An avatar holds grid credentials: only who may update its Assistant (see AssistantPolicy::update())
 * manages it. Auto-discovered by Laravel's Model->Policy naming convention, like AssistantPolicy.
 */
class AssistantAvatarPolicy
{
    public function viewAny(AssistantUser $user): bool
    {
        return $this->managesCurrentAssistant($user);
    }

    public function create(AssistantUser $user): bool
    {
        return $this->managesCurrentAssistant($user);
    }

    public function view(AssistantUser $user, AssistantAvatar $avatar): bool
    {
        return $this->manages($user, $avatar->assistant);
    }

    public function update(AssistantUser $user, AssistantAvatar $avatar): bool
    {
        return $this->manages($user, $avatar->assistant);
    }

    public function delete(AssistantUser $user, AssistantAvatar $avatar): bool
    {
        return $this->manages($user, $avatar->assistant);
    }

    public function deleteAny(AssistantUser $user): bool
    {
        return $this->managesCurrentAssistant($user);
    }

    private function managesCurrentAssistant(AssistantUser $user): bool
    {
        return $this->manages($user, Assistant::current($user));
    }

    private function manages(AssistantUser $user, ?Assistant $assistant): bool
    {
        return $assistant !== null && $user->can('update', $assistant);
    }
}
