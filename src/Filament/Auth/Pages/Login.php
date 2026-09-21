<?php

namespace Magicoli\AssistantMcpEngine\Filament\Auth\Pages;

use Filament\Auth\Pages\Login as BaseLogin;

/**
 * The application's login page. Empty for now: the seam for a planned passwordless login by emailed
 * code, a second way in beside the password field. The email address alone requests a short code and a
 * one-time link (consumed by the route whose placeholder is in routes/web.php); password login stays
 * as it is.
 *
 * Implementation note: toggle the extra fields with ->visible(Closure) reading live form state, not by
 * building a different array of fields. The schema structure is cached after the first request, so a
 * field added to the array later appears one click late.
 */
class Login extends BaseLogin {}
