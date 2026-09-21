<?php

namespace Magicoli\AssistantMcpEngine\Models\Concerns;

trait HasCascadingOptions
{
    /**
     * This user's own override of a cascaded preference (see settings()): their cross-assistant default, a
     * sparse map in `options`, deep-merged onto what the caller already resolved below it (the app-wide
     * setting, config()). A blank override inherits $default entirely; see cascade_merge(). The user sets
     * it on their own Edit Profile page, unlike an admin's `custom_fields`.
     */
    public function option(string $key, mixed $default = null): mixed
    {
        return cascade_merge($default, data_get($this->options, $key));
    }
}
