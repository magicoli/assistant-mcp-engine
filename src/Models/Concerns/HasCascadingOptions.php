<?php

namespace Magicoli\AssistantMcpEngine\Models\Concerns;

trait HasCascadingOptions
{
    /**
     * This user's own override of a cascaded preference (see settings()) — their cross-assistant
     * default, a sparse map in `options`, deep-merged onto whatever the caller already resolved
     * below it (the app-wide setting, else config()). A blank override inherits $default
     * entirely; see cascade_merge(). Distinct from `custom_fields`, an admin's own free-form
     * bag if the consumer has one — this one the user sets on their own Edit Profile page.
     */
    public function option(string $key, mixed $default = null): mixed
    {
        return cascade_merge($default, data_get($this->options, $key));
    }
}
