<?php

namespace Magicoli\AssistantMcpEngine\Filament\Auth\Pages;

use Filament\Auth\Pages\Login as BaseLogin;

/**
 * The application's login page. Empty for now — it exists as the seam for the emailed-code
 * login below, so that feature lands here rather than in a page created on the day.
 *
 * ## Planned: passwordless login by emailed code
 *
 * Not implemented. The intent is a second way in beside the password field: pick "Emailed code",
 * and the email address becomes the only input needed to request a short code and a one-time
 * link, sent together — the code typed back here, the link consumed by its own route (the
 * placeholder is already in routes/web.php). Password login stays exactly as it is; the page
 * would only branch when the chosen method says so.
 *
 * Why it matters here rather than as a nicety: this application is meant to reach a great deal of
 * private information, so the passwords guarding it have to be long and awkward by design — and
 * a long password with mixed case, digits and symbols is precisely what nobody wants to retype
 * from a computer onto a phone. A code sent by email is the practical way in from a mobile
 * without weakening the password itself.
 *
 * One implementation note worth keeping, learned the hard way: toggle the extra fields with
 * `->visible(Closure)` reading live form state, never by building a different array of fields
 * from a plain property. Sending the code resolves and caches the schema, so a field merely
 * ADDED to that array afterwards does not appear until the NEXT click — the button label and the
 * code field both end up one step behind. Closures sidestep it: only the schema STRUCTURE is
 * cached, never what the closures return, so state read inside them is always fresh.
 */
class Login extends BaseLogin {}
